<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\EventListener\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Doctrine\DBAL\Connection;
use FOS\HttpCache\CacheInvalidator;
use KlausMedia\ContaoFootnotesBundle\Footnote\CacheTags;
use KlausMedia\ContaoFootnotesBundle\Footnote\ScopeResolver;

/**
 * Contao only invalidates the cache tags of the changed element and its article. With continuous
 * numbering other pages depend on it as well, so the tag of the page is added (see CacheTags).
 */
class CacheTagCallback
{
    public function __construct(
        private readonly ScopeResolver $scopeResolver,
        private readonly Connection $db,
        private readonly ?CacheInvalidator $cacheInvalidator = null,
    ) {
    }

    #[AsCallback(table: 'tl_content', target: 'config.oninvalidate_cache_tags')]
    public function onContentInvalidate(DataContainer $dc, array $tags): array
    {
        return [...$tags, ...$this->getContentTags((int) $dc->id)];
    }

    // The record cannot be resolved anymore when Contao invalidates the tags after deleting it
    #[AsCallback(table: 'tl_content', target: 'config.ondelete')]
    public function onContentDelete(DataContainer $dc): void
    {
        $this->invalidate($this->getContentTags((int) $dc->id));
    }

    #[AsCallback(table: 'tl_article', target: 'config.oninvalidate_cache_tags')]
    public function onArticleInvalidate(DataContainer $dc, array $tags): array
    {
        return [...$tags, ...$this->getArticleTags((int) $dc->id)];
    }

    #[AsCallback(table: 'tl_article', target: 'config.ondelete')]
    public function onArticleDelete(DataContainer $dc): void
    {
        $this->invalidate($this->getArticleTags((int) $dc->id));
    }

    #[AsCallback(table: 'tl_page', target: 'config.oninvalidate_cache_tags')]
    public function onPageInvalidate(DataContainer $dc, array $tags): array
    {
        return [...$tags, CacheTags::page((int) $dc->id)];
    }

    /**
     * @return list<string>
     */
    private function getContentTags(int $id): array
    {
        $unit = $id > 0 ? $this->scopeResolver->forContentElementId($id) : null;

        return 'tl_page' === $unit?->ptable ? [CacheTags::page($unit->pid)] : [];
    }

    /**
     * @return list<string>
     */
    private function getArticleTags(int $id): array
    {
        $pageId = $id > 0 ? (int) $this->db->fetchOne('SELECT pid FROM tl_article WHERE id = ?', [$id]) : 0;

        return $pageId > 0 ? [CacheTags::page($pageId)] : [];
    }

    /**
     * @param list<string> $tags
     */
    private function invalidate(array $tags): void
    {
        if ($tags) {
            $this->cacheInvalidator?->invalidateTags($tags);
        }
    }
}
