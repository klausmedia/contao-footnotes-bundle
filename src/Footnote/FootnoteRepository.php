<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Footnote;

use Doctrine\DBAL\Connection;
use FOS\HttpCache\CacheInvalidator;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Reads and writes the records of tl_footnotes.
 */
class FootnoteRepository implements ResetInterface
{
    /** @var array<string, array<string, array{id: int, alias: string, content: string}>> */
    private array $cache = [];

    public function __construct(
        private readonly Connection $db,
        private readonly ?CacheInvalidator $cacheInvalidator = null,
    ) {
    }

    /**
     * @return array<string, array{id: int, alias: string, content: string}> alias => record, oldest first
     */
    public function findByScope(Scope $scope): array
    {
        if (isset($this->cache[$scope->key()])) {
            return $this->cache[$scope->key()];
        }

        $rows = $this->db->fetchAllAssociative(
            'SELECT id, alias, content FROM tl_footnotes WHERE ptable = ? AND pid = ? ORDER BY id',
            [$scope->ptable, $scope->pid],
        );

        $records = [];

        foreach ($rows as $row) {
            $records[(string) $row['alias']] = [
                'id' => (int) $row['id'],
                'alias' => (string) $row['alias'],
                'content' => (string) $row['content'],
            ];
        }

        return $this->cache[$scope->key()] = $records;
    }

    /**
     * Creates or updates the footnote with the given alias and returns its ID.
     */
    public function save(Scope $scope, string $alias, string $content): int
    {
        $id = (int) $this->db->fetchOne(
            'SELECT id FROM tl_footnotes WHERE ptable = ? AND pid = ? AND alias = ?',
            [$scope->ptable, $scope->pid, $alias],
        );

        $data = ['tstamp' => time(), 'content' => $content];

        if ($id > 0) {
            $this->db->update('tl_footnotes', $data, ['id' => $id]);
        } else {
            $this->db->insert('tl_footnotes', $data + ['ptable' => $scope->ptable, 'pid' => $scope->pid, 'alias' => $alias]);
            $id = (int) $this->db->lastInsertId();
        }

        unset($this->cache[$scope->key()]);
        $this->invalidate([$id]);

        return $id;
    }

    /**
     * Copies the most recent footnote with the given alias from another scope into the scope.
     */
    public function copyFromOtherScope(Scope $scope, string $alias): bool
    {
        $content = $this->db->fetchOne(
            'SELECT content FROM tl_footnotes WHERE alias = ? AND NOT (ptable = ? AND pid = ?) ORDER BY tstamp DESC, id DESC LIMIT 1',
            [$alias, $scope->ptable, $scope->pid],
        );

        if (false === $content || null === $content) {
            return false;
        }

        $this->save($scope, $alias, (string) $content);

        return true;
    }

    /**
     * @param list<int> $ids
     */
    public function invalidate(array $ids): void
    {
        if (null === $this->cacheInvalidator || [] === $ids) {
            return;
        }

        $this->cacheInvalidator->invalidateTags(array_map(static fn (int $id): string => 'contao.db.tl_footnotes.'.$id, $ids));
    }

    public function reset(): void
    {
        $this->cache = [];
    }
}
