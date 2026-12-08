<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Controller\ContentElement;

use Contao\ContentModel;
use Contao\CoreBundle\Controller\ContentElement\AbstractContentElementController;
use Contao\CoreBundle\DependencyInjection\Attribute\AsContentElement;
use Contao\CoreBundle\InsertTag\InsertTagParser;
use Contao\CoreBundle\Twig\FragmentTemplate;
use Contao\PageModel;
use Contao\StringUtil;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteManager;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteNumberer;
use KlausMedia\ContaoFootnotesBundle\Footnote\PageTree;
use KlausMedia\ContaoFootnotesBundle\Footnote\PageUrlResolver;
use KlausMedia\ContaoFootnotesBundle\Footnote\RenderedUnits;
use KlausMedia\ContaoFootnotesBundle\Footnote\Scope;
use KlausMedia\ContaoFootnotesBundle\Footnote\ScopeResolver;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Shows the footnotes of the page or news item the list belongs to.
 *
 * A list that is not part of the displayed content (content element of the theme in the page layout,
 * or an element of another page) shows the footnotes of the displayed page; on a news reader page
 * without footnotes of its own, those of the news item rendered before.
 */
#[AsContentElement(type: 'footnote_list', category: 'footnotes', template: 'content_element/footnote_list')]
class FootnoteListController extends AbstractContentElementController
{
    public function __construct(
        private readonly ScopeResolver $scopeResolver,
        private readonly FootnoteManager $manager,
        private readonly PageTree $pageTree,
        private readonly PageUrlResolver $pageUrlResolver,
        private readonly RenderedUnits $renderedUnits,
        private readonly RequestStack $requestStack,
        private readonly TranslatorInterface $translator,
        private readonly InsertTagParser $insertTagParser,
    ) {
    }

    protected function getResponse(FragmentTemplate $template, ContentModel $model, Request $request): Response
    {
        $ownUnit = $this->scopeResolver->forParent((int) $model->pid, (string) $model->ptable);

        if ('backend' === $this->requestStack->getMainRequest()?->attributes->get('_scope')) {
            if (null === $ownUnit) {
                return new Response(sprintf('<p class="tl_gray">%s</p>', htmlspecialchars($this->translator->trans('MSC.footnotes.layoutHint', [], 'contao_default'))));
            }

            $content = (string) $this->renderList($template, $ownUnit, $request, true)->getContent();

            // Marked for the live update (backend-footnotes.js), which replaces the preview when the hash changes
            return new Response(\sprintf('<div data-fn-list="%d" data-fn-list-hash="%s" data-fn-scope="%s">%s</div>', $model->id, md5($content), $ownUnit->key(), $content));
        }

        $currentPage = $this->getCurrentPage();

        if (null !== $ownUnit && ('tl_page' !== $ownUnit->ptable || null === $currentPage || $ownUnit->key() === $currentPage->key())) {
            return $this->renderList($template, $ownUnit, $request);
        }

        $candidates = array_filter(
            [$currentPage, ...$this->renderedUnits->all()],
            static fn (?Scope $unit): bool => null !== $unit && ('tl_news' === $unit->ptable || $unit->key() === $currentPage?->key()),
        );

        foreach ($candidates as $unit) {
            if (!$this->manager->listEntries($this->manager->group($unit), $unit)) {
                continue;
            }

            // The page or news item already shows its own list
            if ($this->manager->hasVisibleList($unit)) {
                return new Response();
            }

            return $this->renderList($template, $unit, $request);
        }

        return new Response();
    }

    /**
     * @param bool $backend in the backend preview, links point to the fragment only, so the output does not depend
     *                      on the URL of the request (preview page or live update endpoint)
     */
    private function renderList(FragmentTemplate $template, Scope $unit, Request $request, bool $backend = false): Response
    {
        $group = $this->manager->group($unit);
        $baseUri = $backend ? '' : explode('#', $request->getRequestUri())[0];
        $items = [];

        foreach ($this->manager->listEntries($group, $unit) as $entry) {
            $backlinks = $this->getBacklinks($entry['occurrences'], $unit, $baseUri);

            $items[] = [
                'id' => 'fn-'.$entry['number'],
                'number' => $entry['number'],
                'backlinks' => $backlinks,
                'backHref' => $backlinks[0]['href'] ?? '',
                // Insert tags are replaced here: Contao 6 no longer replaces them in the page output, and the Twig
                // filter differs between the versions (insert_tag_raw in 5.7, insert_tag_html in 6).
                // Fragment-only links would resolve against <base href>
                'content' => preg_replace('/href="#([^"]+)"/', 'href="'.htmlspecialchars($baseUri, ENT_QUOTES).'#$1"', $this->insertTagParser->replaceInline(StringUtil::restoreBasicEntities($entry['content']))),
            ];
        }

        if (!$items) {
            return new Response();
        }

        $template->set('items', $items);
        $template->set('start', $items[0]['number']);
        $template->set('label_jump_back', $this->translator->trans('CFB.footnoteJumpBack', [], 'contao_default'));

        return $template->getResponse();
    }

    /**
     * The page being displayed. The main request is used, because the element may be rendered in a sub request.
     */
    private function getCurrentPage(): ?Scope
    {
        $pageModel = $this->requestStack->getMainRequest()?->attributes->get('pageModel') ?? ($GLOBALS['objPage'] ?? null);

        $pageId = match (true) {
            $pageModel instanceof PageModel => (int) $pageModel->id,
            is_numeric($pageModel) => (int) $pageModel,
            default => 0,
        };

        return $pageId > 0 ? new Scope('tl_page', $pageId) : null;
    }

    /**
     * One back link per place where the footnote is used: "↑" for a single place, "a b c …" for several.
     *
     * @param list<array{unit: string, element: int, index: int, id: string}> $occurrences
     *
     * @return list<array{href: string, label: string, title: string}>
     */
    private function getBacklinks(array $occurrences, Scope $unit, string $baseUri): array
    {
        $multiple = \count($occurrences) > 1;
        $links = [];

        foreach ($occurrences as $position => $occurrence) {
            $occurrenceUnit = Scope::fromKey($occurrence['unit']);
            $local = $occurrence['unit'] === $unit->key();

            if (!$local && 'tl_page' !== $occurrenceUnit?->ptable) {
                continue;
            }

            $url = $local ? $baseUri : $this->pageUrlResolver->url($occurrenceUnit->pid);

            if (null === $url) {
                continue;
            }

            $label = $multiple ? FootnoteNumberer::backlinkLabel($position) : '↑';

            $title = $local
                ? $this->translator->trans('CFB.footnoteJumpBack', [], 'contao_default')
                : $this->translator->trans('CFB.footnoteJumpBackPage', [$this->pageTree->title($occurrenceUnit->pid)], 'contao_default');

            $links[] = [
                'href' => $url.'#'.$occurrence['id'],
                'label' => $label,
                'title' => $multiple ? $title.' ('.$label.')' : $title,
            ];
        }

        return $links;
    }
}
