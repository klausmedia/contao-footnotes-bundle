<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Footnote;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Routing\ContentUrlGenerator;
use Contao\PageModel;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Exception\ExceptionInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * URLs of other pages of a group, for back links from the footnote list.
 */
class PageUrlResolver implements ResetInterface
{
    /** @var array<int, string|null> */
    private array $cache = [];

    public function __construct(
        private readonly ContaoFramework $framework,
        #[Autowire(service: 'contao.routing.content_url_generator')]
        private readonly ContentUrlGenerator $urlGenerator,
    ) {
    }

    public function url(int $pageId): ?string
    {
        if (\array_key_exists($pageId, $this->cache)) {
            return $this->cache[$pageId];
        }

        $this->framework->initialize();
        $page = $this->framework->getAdapter(PageModel::class)->findById($pageId);

        try {
            $url = $page instanceof PageModel ? $this->urlGenerator->generate($page) : null;
        } catch (ExceptionInterface) {
            $url = null;
        }

        return $this->cache[$pageId] = $url;
    }

    public function reset(): void
    {
        $this->cache = [];
    }
}
