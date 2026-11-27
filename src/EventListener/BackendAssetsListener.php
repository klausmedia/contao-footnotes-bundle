<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\EventListener;

use Contao\CoreBundle\DependencyInjection\Attribute\AsHook;
use Contao\CoreBundle\Routing\ScopeMatcher;
use KlausMedia\ContaoFootnotesBundle\Footnote\EditorConfigProvider;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Loads the live update script for footnote numbers and the scripts of the backend module.
 */
#[AsHook('initializeSystem')]
class BackendAssetsListener
{
    public function __construct(
        private readonly RequestStack $requestStack,
        #[Autowire(service: 'contao.routing.scope_matcher')]
        private readonly ScopeMatcher $scopeMatcher,
        private readonly EditorConfigProvider $editorConfigProvider,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function __invoke(): void
    {
        $request = $this->requestStack->getCurrentRequest();

        if (!$request || !$this->scopeMatcher->isBackendRequest($request) || $request->isXmlHttpRequest()) {
            return;
        }

        // The URL is passed via query string, because the script must not depend on inline code (CSP)
        $script = $this->editorConfigProvider->asset('js/backend-footnotes.js');
        $script .= (str_contains($script, '?') ? '&' : '?').'numbers='.rawurlencode($this->urlGenerator->generate('klausmedia_footnotes_numbers'));

        $GLOBALS['TL_JAVASCRIPT']['klausmedia_footnotes'] = $script;

        if ('footnotes' === $request->query->get('do')) {
            $GLOBALS['TL_JAVASCRIPT']['klausmedia_footnotes_overview'] = $this->editorConfigProvider->asset('js/backend-footnote-overview.js');
        }

        $GLOBALS['TL_CSS']['klausmedia_footnotes'] = $this->editorConfigProvider->asset('css/backend-footnotes.css');
    }
}
