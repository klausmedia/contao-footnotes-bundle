<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\EventListener;

use Contao\ContentModel;
use Contao\CoreBundle\DependencyInjection\Attribute\AsHook;
use FOS\HttpCache\ResponseTagger;
use KlausMedia\ContaoFootnotesBundle\Footnote\CacheTags;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteGroup;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteManager;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteNumberer;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteParser;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteRepository;
use KlausMedia\ContaoFootnotesBundle\Footnote\PageTree;
use KlausMedia\ContaoFootnotesBundle\Footnote\RenderedUnits;
use KlausMedia\ContaoFootnotesBundle\Footnote\Scope;
use KlausMedia\ContaoFootnotesBundle\Footnote\ScopeResolver;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Replaces footnote placeholders with numbered references when a content element is rendered.
 */
#[AsHook('getContentElement')]
class FootnoteRenderListener
{
    public function __construct(
        private readonly ScopeResolver $scopeResolver,
        private readonly FootnoteManager $manager,
        private readonly FootnoteRepository $repository,
        private readonly PageTree $pageTree,
        private readonly RenderedUnits $renderedUnits,
        private readonly RequestStack $requestStack,
        private readonly Environment $twig,
        private readonly TranslatorInterface $translator,
        private readonly ?ResponseTagger $responseTagger = null,
    ) {
    }

    public function __invoke(ContentModel $model, string $buffer): string
    {
        if (!FootnoteParser::containsPlaceholder($buffer)) {
            return $buffer;
        }

        $unit = $this->scopeResolver->forParent((int) $model->pid, (string) $model->ptable);

        if (null === $unit) {
            return $buffer;
        }

        $group = $this->manager->group($unit);
        $request = $this->requestStack->getCurrentRequest();

        if ($request && 'backend' === $request->attributes->get('_scope')) {
            return $this->renderBackend($buffer, $group, $unit, (int) $model->id);
        }

        $this->renderedUnits->add($unit);

        return $this->renderFrontend($buffer, $group, $unit, (int) $model->id);
    }

    private function renderFrontend(string $buffer, FootnoteGroup $group, Scope $unit, int $elementId): string
    {
        $numbers = $this->manager->numbers($group, $unit);
        $records = $this->repository->findByScope($group->storage);
        $baseUri = $this->getBaseUri();
        $label = $this->translator->trans('CFB.footnoteJumpTo', [], 'contao_default');
        $indexes = [];
        $tags = [];

        $html = FootnoteParser::replacePlaceholders(
            $buffer,
            function (string $alias) use ($numbers, $records, $baseUri, $label, $elementId, &$indexes, &$tags): string {
                if (!isset($numbers[$alias])) {
                    return '';
                }

                $number = $numbers[$alias];
                $index = $indexes[$alias] = ($indexes[$alias] ?? 0) + 1;
                $tags[] = 'contao.db.tl_footnotes.'.$records[$alias]['id'];

                return trim($this->twig->render('@Contao/component/_footnote.html.twig', [
                    'id' => FootnoteNumberer::referenceId($number, $elementId, $index),
                    'fn_id' => 'fn-'.$number,
                    'href' => $baseUri.'#fn-'.$number,
                    'num' => $number,
                    'label_jump_to' => $label,
                ]));
            },
        );

        if ($tags) {
            $this->responseTagger?->addTags(array_values(array_unique([...$tags, ...$this->getPageTags($group, $unit)])));
        }

        return $html;
    }

    private function renderBackend(string $buffer, FootnoteGroup $group, Scope $unit, int $elementId): string
    {
        $numbers = $this->manager->numbers($group, $unit);
        $records = $this->repository->findByScope($group->storage);
        $visible = $this->manager->editorState($group, $unit, $elementId)['visible'];

        return FootnoteParser::replacePlaceholders(
            $buffer,
            static function (string $alias) use ($unit, $numbers, $records, $visible, $elementId): string {
                $label = match (true) {
                    !isset($records[$alias]) => '?',
                    !$visible || !isset($numbers[$alias]) => '–',
                    default => (string) $numbers[$alias],
                };

                return sprintf(
                    '<sup class="fn-reference" data-fn-alias="%s" data-fn-scope="%s" data-fn-ce="%d">[%s]</sup>',
                    htmlspecialchars($alias, ENT_QUOTES),
                    $unit->key(),
                    $elementId,
                    $label,
                );
            },
        );
    }

    /**
     * Numbers and back links depend on all pages of the group; the ancestors decide about the group.
     *
     * @return list<string>
     */
    private function getPageTags(FootnoteGroup $group, Scope $unit): array
    {
        if ('tl_page' !== $unit->ptable) {
            return [];
        }

        return CacheTags::pages([
            ...$this->pageTree->ancestorIds($unit->pid),
            ...array_map(static fn (Scope $groupUnit): int => $groupUnit->pid, $group->units),
        ]);
    }

    private function getBaseUri(): string
    {
        $request = $this->requestStack->getMainRequest();

        return $request ? explode('#', $request->getRequestUri())[0] : '';
    }
}
