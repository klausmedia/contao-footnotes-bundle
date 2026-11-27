<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Footnote;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\Versions;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Contao versions of content elements that the bundle changes directly in the database (removing the placeholders
 * of a deleted footnote), so that the previous text can be restored via the version dropdown of the element.
 */
class ElementVersions
{
    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly RequestStack $requestStack,
        private readonly Security $security,
    ) {
    }

    /**
     * Before the change: stores the current state if the element has no version yet.
     *
     * @param string $container article or news item of the element, e.g. "tl_article.120"
     */
    public function before(int $elementId, string $container): void
    {
        $this->versions($elementId, $container)->initialize();
    }

    /**
     * After the change: stores the new state as a version of the current user.
     */
    public function after(int $elementId, string $container): void
    {
        $this->versions($elementId, $container)->create(null === $this->security->getUser());
    }

    private function versions(int $elementId, string $container): Versions
    {
        $this->framework->initialize();

        $versions = new Versions('tl_content', $elementId);

        // Otherwise the version would link to the current URL (the footnotes module)
        $versions->setEditUrl($this->editUrl($elementId, $container));

        return $versions;
    }

    /**
     * Same format as Versions::getEditUrl(): path without leading slash and query string.
     */
    private function editUrl(int $elementId, string $container): string
    {
        $path = ltrim($this->requestStack->getCurrentRequest()?->getPathInfo() ?? '/contao', '/');
        $query = [
            'do' => str_starts_with($container, 'tl_news.') ? 'news' : 'article',
            'table' => 'tl_content',
            'act' => 'edit',
            'id' => $elementId,
        ];

        return $path.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
}
