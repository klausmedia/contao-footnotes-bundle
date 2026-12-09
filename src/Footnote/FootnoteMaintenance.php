<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Footnote;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use FOS\HttpCache\CacheInvalidator;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Usage counts, orphan detection and placeholder removal for the backend module.
 */
class FootnoteMaintenance implements ResetInterface
{
    /** @var array<string, array<string, int>> */
    private array $usageCache = [];

    public function __construct(
        private readonly Connection $db,
        private readonly FootnoteManager $manager,
        private readonly ScopeResolver $scopeResolver,
        private readonly FootnoteRepository $repository,
        private readonly PageTree $pageTree,
        private readonly ?CacheInvalidator $cacheInvalidator = null,
        private readonly ?ElementVersions $elementVersions = null,
    ) {
    }

    /**
     * @return array<string, int> alias => number of content elements using it (hidden ones included);
     *                            empty if the records of this scope are no longer used (see groupForStorage())
     */
    public function usageCounts(Scope $storage): array
    {
        if (isset($this->usageCache[$storage->key()])) {
            return $this->usageCache[$storage->key()];
        }

        $counts = [];
        $group = $this->manager->groupForStorage($storage);

        foreach ($group ? $this->manager->elements($group) : [] as $element) {
            foreach (array_unique(FootnoteParser::extractAliases($element->text)) as $alias) {
                $counts[$alias] = ($counts[$alias] ?? 0) + 1;
            }
        }

        return $this->usageCache[$storage->key()] = $counts;
    }

    /**
     * Footnotes that are no longer used: their alias does not occur on their page, news item or group,
     * the page or news item is gone, or the page now belongs to a group with another root page.
     *
     * @return list<array{id: int, ptable: string, pid: int, alias: string, content: string}>
     */
    public function findOrphans(): array
    {
        $orphans = [];

        foreach ($this->db->fetchAllAssociative('SELECT id, ptable, pid, alias, content FROM tl_footnotes ORDER BY ptable, pid, id') as $row) {
            $row['id'] = (int) $row['id'];
            $row['pid'] = (int) $row['pid'];

            $storage = $this->createScope((string) $row['ptable'], $row['pid']);

            if (null === $storage || !isset($this->usageCounts($storage)[$row['alias']])) {
                $orphans[] = $row;
            }
        }

        return $orphans;
    }

    /**
     * @param list<int> $ids
     */
    public function delete(array $ids): int
    {
        if (!$ids) {
            return 0;
        }

        $deleted = (int) $this->db->executeStatement(
            'DELETE FROM tl_footnotes WHERE id IN (?)',
            [$ids],
            [ArrayParameterType::INTEGER],
        );

        $this->repository->invalidate($ids);
        $this->reset();

        return $deleted;
    }

    /**
     * Removes the placeholders of a footnote from all content elements of its page, news item or group.
     *
     * @return int number of updated content elements
     */
    public function removePlaceholders(Scope $storage, string $alias): int
    {
        $group = $this->manager->groupForStorage($storage);

        // Records that are no longer used must not touch the texts, which refer to the group's records
        if (null === $group) {
            return 0;
        }

        $updated = [];
        $pages = [];

        foreach ($this->manager->elements($group) as $element) {
            if (!\in_array($alias, FootnoteParser::extractAliases($element->text), true)) {
                continue;
            }

            $data = [];

            // "text", other rich text fields and the JSON of Rocksolid Custom Elements
            foreach ($element->sources() as $column => $value) {
                $cleaned = FootnoteFields::removeAlias($column, $value, $alias);

                if ($cleaned !== $value) {
                    $data[$column] = $cleaned;
                }
            }

            if (!$data) {
                continue;
            }

            // Versions before and after, so that the text with the placeholder can be restored
            $this->elementVersions?->before($element->id, $element->container);

            $this->db->update('tl_content', $data + ['tstamp' => time()], ['id' => $element->id]);

            $this->elementVersions?->after($element->id, $element->container);

            $updated[] = $element->id;

            if ('tl_page' === Scope::fromKey($element->unit)?->ptable) {
                $pages[] = Scope::fromKey($element->unit)->pid;
            }
        }

        if ($updated && null !== $this->cacheInvalidator) {
            $this->cacheInvalidator->invalidateTags([
                ...array_map(static fn (int $id): string => 'contao.db.tl_content.'.$id, $updated),
                ...CacheTags::pages($pages),
            ]);
        }

        $this->reset();

        return \count($updated);
    }

    /**
     * Number of pages of the group stored in this scope, or 0 if it is not the root page of a group.
     */
    public function groupSize(Scope $storage): int
    {
        if ('tl_page' !== $storage->ptable || !$this->pageTree->isGroupRoot($storage->pid)) {
            return 0;
        }

        return \count($this->pageTree->groupPageIds($storage->pid));
    }

    public function createScope(string $ptable, int $pid): ?Scope
    {
        return Scope::isSupportedTable($ptable) && $pid > 0 ? new Scope($ptable, $pid) : null;
    }

    public function reset(): void
    {
        $this->usageCache = [];
        $this->scopeResolver->reset();
        $this->repository->reset();
        $this->manager->reset();
        $this->pageTree->reset();
    }
}
