<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Footnote;

/**
 * Cache tags for pages whose footnote numbers depend on other pages.
 *
 * A response is tagged with the pages it depends on; changes to a page, its articles or its
 * content elements invalidate the tag of that page.
 */
final class CacheTags
{
    public static function page(int $pageId): string
    {
        return 'klausmedia.footnotes.page.'.$pageId;
    }

    /**
     * @param iterable<int> $pageIds
     *
     * @return list<string>
     */
    public static function pages(iterable $pageIds): array
    {
        $tags = [];

        foreach ($pageIds as $pageId) {
            $tags[self::page($pageId)] = true;
        }

        return array_keys($tags);
    }
}
