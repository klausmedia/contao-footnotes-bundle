<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Footnote;

use Contao\CoreBundle\Security\Authentication\Token\TokenChecker;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Reads the site structure: groups with continuous numbering ("fn_continuous") and the order of their pages.
 */
class PageTree implements ResetInterface
{
    private const COLUMNS = 'id, pid, sorting, title, published, start, stop, fn_continuous';

    private const MAX_DEPTH = 50;

    /** @var array<int, array{id: int, pid: int, title: string, published: bool, start: int, stop: int, group: bool}|null> */
    private array $pages = [];

    /** @var array<int, list<int>> direct children (sorted) of the pages whose children have been loaded */
    private array $children = [];

    public function __construct(
        private readonly Connection $db,
        #[Autowire(service: 'contao.security.token_checker')]
        private readonly TokenChecker $tokenChecker,
    ) {
    }

    /**
     * The closest page (the page itself included) with continuous numbering enabled.
     */
    public function groupRootId(int $pageId): ?int
    {
        foreach ($this->ancestorIds($pageId) as $id) {
            if ($this->pages[$id]['group']) {
                return $id;
            }
        }

        return null;
    }

    public function isGroupRoot(int $pageId): bool
    {
        return (bool) ($this->page($pageId)['group'] ?? false);
    }

    /**
     * @return list<int> the page itself, then its parent, grandparent …
     */
    public function ancestorIds(int $pageId): array
    {
        $ids = [];

        for ($id = $pageId, $depth = 0; $id > 0 && $depth < self::MAX_DEPTH; ++$depth) {
            $page = $this->page($id);

            if (null === $page) {
                break;
            }

            $ids[] = $id;
            $id = $page['pid'];
        }

        return $ids;
    }

    /**
     * @return list<int> the group's root page, then all pages below in the order of the site structure.
     *                   Subpages with their own continuous numbering (and their subpages) form a separate group.
     */
    public function groupPageIds(int $rootId): array
    {
        return $this->walk($rootId, true);
    }

    /**
     * @return list<int> the page and all pages below in the order of the site structure
     */
    public function subtreePageIds(int $pageId): array
    {
        return $this->walk($pageId, false);
    }

    public function isVisible(int $pageId): bool
    {
        if ($this->tokenChecker->isPreviewMode()) {
            return true;
        }

        $page = $this->page($pageId);

        if (null === $page || !$page['published']) {
            return false;
        }

        $time = time();

        return ($page['start'] <= 0 || $page['start'] <= $time) && ($page['stop'] <= 0 || $page['stop'] > $time);
    }

    public function title(int $pageId): string
    {
        return $this->page($pageId)['title'] ?? '';
    }

    public function reset(): void
    {
        $this->pages = [];
        $this->children = [];
    }

    /**
     * @return array{id: int, pid: int, title: string, published: bool, start: int, stop: int, group: bool}|null
     */
    private function page(int $pageId): ?array
    {
        if (!\array_key_exists($pageId, $this->pages)) {
            $row = $this->db->fetchAssociative('SELECT '.self::COLUMNS.' FROM tl_page WHERE id = ?', [$pageId]);
            $this->pages[$pageId] = $row ? $this->normalize($row) : null;
        }

        return $this->pages[$pageId];
    }

    /**
     * @return list<int>
     */
    private function walk(int $rootId, bool $stopAtGroups): array
    {
        if (null === $this->page($rootId)) {
            return [];
        }

        $this->loadDescendants($rootId);

        $ids = [];
        $stack = [$rootId];

        while ($stack) {
            $id = array_pop($stack);
            $ids[] = $id;

            $children = array_filter(
                $this->children[$id] ?? [],
                fn (int $childId): bool => !$stopAtGroups || !$this->pages[$childId]['group'],
            );

            // Reversed, so that the first child is processed next
            foreach (array_reverse($children) as $childId) {
                $stack[] = $childId;
            }
        }

        return $ids;
    }

    private function loadDescendants(int $rootId): void
    {
        $parents = [$rootId];

        for ($depth = 0; $parents && $depth < self::MAX_DEPTH; ++$depth) {
            $missing = array_values(array_filter($parents, fn (int $id): bool => !isset($this->children[$id])));

            if ($missing) {
                foreach ($missing as $id) {
                    $this->children[$id] = [];
                }

                $rows = $this->db->fetchAllAssociative(
                    'SELECT '.self::COLUMNS.' FROM tl_page WHERE pid IN (?) ORDER BY pid, sorting',
                    [$missing],
                    [ArrayParameterType::INTEGER],
                );

                foreach ($rows as $row) {
                    $page = $this->normalize($row);
                    $this->pages[$page['id']] = $page;
                    $this->children[$page['pid']][] = $page['id'];
                }
            }

            $next = [];

            foreach ($parents as $id) {
                array_push($next, ...$this->children[$id]);
            }

            $parents = $next;
        }
    }

    /**
     * @return array{id: int, pid: int, title: string, published: bool, start: int, stop: int, group: bool}
     */
    private function normalize(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'pid' => (int) $row['pid'],
            'title' => (string) $row['title'],
            'published' => (bool) $row['published'],
            'start' => (int) $row['start'],
            'stop' => (int) $row['stop'],
            'group' => (bool) $row['fn_continuous'],
        ];
    }
}
