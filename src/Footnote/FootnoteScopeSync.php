<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Footnote;

/**
 * Makes sure every footnote used on a page or news item exists in the place where its group stores
 * the footnotes, e.g. after an article has been copied or moved to another page, or after continuous
 * numbering has been switched on or off.
 */
class FootnoteScopeSync
{
    public function __construct(
        private readonly ScopeResolver $scopeResolver,
        private readonly FootnoteRepository $repository,
        private readonly FootnoteManager $manager,
        private readonly PageTree $pageTree,
    ) {
    }

    /**
     * @return int number of copied footnotes
     */
    public function sync(?Scope $unit): int
    {
        if (null === $unit) {
            return 0;
        }

        $this->resetCaches();

        return $this->syncUnits([$unit]);
    }

    /**
     * Synchronizes a page and all pages below it.
     */
    public function syncSubtree(int $pageId): int
    {
        $this->resetCaches();

        $units = array_map(static fn (int $id): Scope => new Scope('tl_page', $id), $this->pageTree->subtreePageIds($pageId));

        return $this->syncUnits($units);
    }

    /**
     * @param list<Scope> $units
     */
    private function syncUnits(array $units): int
    {
        $this->scopeResolver->preload($units);
        $copied = 0;

        foreach ($units as $unit) {
            $storage = $this->manager->group($unit)->storage;
            $records = $this->repository->findByScope($storage);

            foreach ($this->scopeResolver->elements($unit) as $element) {
                foreach (array_unique(FootnoteParser::extractAliases($element->text)) as $alias) {
                    if (!isset($records[$alias]) && $this->repository->copyFromOtherScope($storage, $alias)) {
                        $records[$alias] = true;
                        ++$copied;
                    }
                }
            }
        }

        return $copied;
    }

    // Pages, elements and records may have changed earlier in this request (copy, cut, save)
    private function resetCaches(): void
    {
        $this->scopeResolver->reset();
        $this->repository->reset();
        $this->manager->reset();
        $this->pageTree->reset();
    }
}
