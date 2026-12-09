<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Footnote;

use Contao\CoreBundle\Security\Authentication\Token\TokenChecker;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Determines the page or news item of a content element and collects the elements of pages and
 * news items in rendering order.
 */
class ScopeResolver implements ResetInterface
{
    private const MAX_DEPTH = 20;

    /** @var array<string, list<ScopeElement>> */
    private array $elementCache = [];

    public function __construct(
        private readonly Connection $db,
        #[Autowire(service: 'contao.security.token_checker')]
        private readonly TokenChecker $tokenChecker,
        private readonly ?FootnoteFields $fields = null,
    ) {
    }

    public function forContentElementId(int $id): ?Scope
    {
        $row = $this->db->fetchAssociative('SELECT pid, ptable FROM tl_content WHERE id = ?', [$id]);

        return $row ? $this->forParent((int) $row['pid'], (string) $row['ptable']) : null;
    }

    /**
     * @param int    $pid    parent ID of a content element
     * @param string $ptable parent table of a content element
     */
    public function forParent(int $pid, string $ptable): ?Scope
    {
        // Nested elements (element groups etc.): walk up to the root container
        for ($depth = 0; 'tl_content' === $ptable && $depth < self::MAX_DEPTH; ++$depth) {
            $row = $this->db->fetchAssociative('SELECT pid, ptable FROM tl_content WHERE id = ?', [$pid]);

            if (!$row) {
                return null;
            }

            $pid = (int) $row['pid'];
            $ptable = (string) $row['ptable'];
        }

        if ('tl_article' === $ptable) {
            $pageId = (int) $this->db->fetchOne('SELECT pid FROM tl_article WHERE id = ?', [$pid]);

            return $pageId > 0 ? new Scope('tl_page', $pageId) : null;
        }

        return Scope::isSupportedTable($ptable) && $pid > 0 ? new Scope($ptable, $pid) : null;
    }

    /**
     * The elements of a page or news item. Whether the page itself is published is not considered here.
     *
     * @return list<ScopeElement>
     */
    public function elements(Scope $scope): array
    {
        $this->preload([$scope]);

        return $this->elementCache[$this->cacheKey($scope)];
    }

    /**
     * Loads the elements of several pages and news items with a few queries.
     *
     * @param iterable<Scope> $scopes
     */
    public function preload(iterable $scopes): void
    {
        $preview = $this->tokenChecker->isPreviewMode();
        $pageIds = [];
        $newsIds = [];

        foreach ($scopes as $scope) {
            if (isset($this->elementCache[$this->cacheKey($scope)])) {
                continue;
            }

            if ('tl_page' === $scope->ptable) {
                $pageIds[$scope->pid] = $scope->pid;
            } else {
                $newsIds[$scope->pid] = $scope->pid;
            }
        }

        if (!$pageIds && !$newsIds) {
            return;
        }

        // Root containers per scope: [ptable, id, visible]
        $roots = [];
        $articles = [];

        if ($pageIds) {
            $rows = $this->db->fetchAllAssociative(
                'SELECT id, pid, published, start, stop FROM tl_article WHERE pid IN (?) ORDER BY pid, sorting',
                [array_values($pageIds)],
                [ArrayParameterType::INTEGER],
            );

            foreach ($rows as $row) {
                $roots['tl_page.'.$row['pid']][] = ['tl_article', (int) $row['id'], $preview || $this->isPublished($row)];
                $articles[] = (int) $row['id'];
            }
        }

        if ($newsIds) {
            $rows = $this->db->fetchAllAssociative(
                'SELECT id, published, start, stop FROM tl_news WHERE id IN (?)',
                [array_values($newsIds)],
                [ArrayParameterType::INTEGER],
            );

            foreach ($rows as $row) {
                $roots['tl_news.'.$row['id']][] = ['tl_news', (int) $row['id'], $preview || $this->isPublished($row)];
            }
        }

        $children = $this->loadContent(['tl_article' => $articles, 'tl_news' => array_values($newsIds)]);

        foreach ([...array_map(static fn (int $id): string => 'tl_page.'.$id, $pageIds), ...array_map(static fn (int $id): string => 'tl_news.'.$id, $newsIds)] as $key) {
            $elements = [];

            foreach ($roots[$key] ?? [] as [$ptable, $id, $visible]) {
                $this->collect($children, $ptable.'.'.$id, $visible, $preview, $key, $ptable.'.'.$id, $elements);
            }

            $this->elementCache[$key.($preview ? '.preview' : '')] = $elements;
        }
    }

    public function reset(): void
    {
        $this->elementCache = [];
    }

    /**
     * Loads the content elements level by level (articles/news items, then nested elements).
     *
     * @param array<string, list<int>> $parents ptable => parent IDs
     *
     * @return array<string, list<array<string, mixed>>> "ptable.pid" => rows sorted by "sorting"
     */
    private function loadContent(array $parents): array
    {
        $children = [];

        // The values are only needed if they contain a placeholder
        $columns = $this->fields?->columns() ?? ['text'];

        if ($this->fields?->hasRsceColumn()) {
            $columns[] = FootnoteFields::RSCE_COLUMN;
        }

        $values = implode(', ', array_map(
            function (string $column): string {
                $quoted = $this->db->quoteIdentifier($column);

                return "CASE WHEN $quoted LIKE '%footnote-link%' THEN $quoted ELSE NULL END AS $quoted";
            },
            $columns,
        ));

        for ($depth = 0; $depth < self::MAX_DEPTH; ++$depth) {
            $next = [];

            foreach ($parents as $ptable => $ids) {
                if (!$ids) {
                    continue;
                }

                $rows = $this->db->fetchAllAssociative(
                    "SELECT id, pid, ptable, type, sorting, invisible, start, stop, $values FROM tl_content WHERE ptable = ? AND pid IN (?) ORDER BY pid, sorting",
                    [$ptable, $ids],
                    [ParameterType::STRING, ArrayParameterType::INTEGER],
                );

                foreach ($rows as $row) {
                    $children[$ptable.'.'.$row['pid']][] = $row;
                    $next[] = (int) $row['id'];
                }
            }

            if (!$next) {
                break;
            }

            $parents = ['tl_content' => $next];
        }

        return $children;
    }

    /**
     * @param array<string, list<array<string, mixed>>> $children
     * @param list<ScopeElement>                         $elements
     */
    private function collect(array $children, string $parentKey, bool $parentVisible, bool $preview, string $unit, string $container, array &$elements): void
    {
        foreach ($children[$parentKey] ?? [] as $row) {
            $visible = $parentVisible && ($preview || (!$row['invisible'] && $this->isWithinPeriod($row)));

            // Values that remained after changing the type of the element are not output by Contao
            $sources = $this->fields?->sources($row) ?? array_filter(['text' => (string) ($row['text'] ?? '')], FootnoteParser::containsPlaceholder(...));

            $elements[] = new ScopeElement((int) $row['id'], FootnoteFields::combinedText($sources), $visible, $parentVisible, $unit, (string) $row['type'], $container, $parentKey, $sources);

            $this->collect($children, 'tl_content.'.$row['id'], $visible, $preview, $unit, $container, $elements);
        }
    }

    private function cacheKey(Scope $scope): string
    {
        return $scope->key().($this->tokenChecker->isPreviewMode() ? '.preview' : '');
    }

    private function isPublished(array $row): bool
    {
        return (bool) $row['published'] && $this->isWithinPeriod($row);
    }

    private function isWithinPeriod(array $row): bool
    {
        $time = time();
        $start = (int) $row['start'];
        $stop = (int) $row['stop'];

        return ($start <= 0 || $start <= $time) && ($stop <= 0 || $stop > $time);
    }
}
