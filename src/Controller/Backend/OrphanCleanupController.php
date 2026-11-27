<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Controller\Backend;

use Contao\CoreBundle\Exception\RedirectResponseException;
use Contao\Message;
use Contao\StringUtil;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteMaintenance;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Backend module key "cleanup" (do=footnotes&key=cleanup): lists orphaned footnotes and deletes them after confirmation.
 */
class OrphanCleanupController
{
    private const FORM_ID = 'tl_footnotes_cleanup';

    public function __construct(
        private readonly FootnoteMaintenance $maintenance,
        private readonly RequestStack $requestStack,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'contao.csrf.token_manager')]
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        #[Autowire('%contao.csrf_token_name%')]
        private readonly string $csrfTokenName,
    ) {
    }

    public function run(): string
    {
        $request = $this->requestStack->getCurrentRequest();
        $backUrl = $this->urlGenerator->generate('contao_backend', ['do' => 'footnotes']);
        $orphans = $this->maintenance->findOrphans();

        // The request token is checked by Contao for regular form posts
        if ($request?->isMethod('POST') && self::FORM_ID === $request->request->get('FORM_SUBMIT')) {
            $deleted = $this->maintenance->delete(array_column($orphans, 'id'));
            Message::addConfirmation($this->trans('cleanupDone', [$deleted]));

            throw new RedirectResponseException($backUrl);
        }

        $html = sprintf(
            '<div id="tl_buttons"><a href="%s" class="header_back" accesskey="b">%s</a></div>',
            StringUtil::specialchars($backUrl),
            $this->translator->trans('MSC.backBT', [], 'contao_default'),
        );

        $html .= sprintf('<div class="tl_listing_container"><h2 class="sub_headline">%s</h2>', $this->trans('cleanup.0'));

        if (!$orphans) {
            return $html.sprintf('<p class="tl_info">%s</p></div>', $this->trans('cleanupNone'));
        }

        $html .= sprintf('<p class="tl_info">%s</p><ul class="fn-orphans">', $this->trans('cleanupConfirm', [\count($orphans)]));

        foreach ($orphans as $orphan) {
            $html .= sprintf(
                '<li><code>%s.%d</code> %s</li>',
                StringUtil::specialchars($orphan['ptable']),
                $orphan['pid'],
                StringUtil::specialchars(StringUtil::substr(trim(strip_tags(StringUtil::decodeEntities($orphan['content']))), 120)),
            );
        }

        $html .= '</ul></div>';

        return $html.sprintf(
            '<form method="post" class="tl_form"><input type="hidden" name="FORM_SUBMIT" value="%s"><input type="hidden" name="REQUEST_TOKEN" value="%s"><div class="tl_formbody_submit"><div class="tl_submit_container"><button type="submit" class="tl_submit">%s</button></div></div></form>',
            self::FORM_ID,
            StringUtil::specialchars($this->csrfTokenManager->getToken($this->csrfTokenName)->getValue()),
            $this->trans('cleanupSubmit'),
        );
    }

    private function trans(string $key, array $params = []): string
    {
        return $this->translator->trans('tl_footnotes.'.$key, $params, 'contao_tl_footnotes');
    }
}
