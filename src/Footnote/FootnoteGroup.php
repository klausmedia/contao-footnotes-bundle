<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Footnote;

/**
 * Pages (or a single news item) whose footnotes are numbered together.
 *
 * Without continuous numbering a group consists of one page or news item, which is also the storage.
 * With continuous numbering the storage is the group's root page and the units are the root page and
 * all of its subpages in the order of the site structure.
 */
final class FootnoteGroup
{
    /**
     * @param list<Scope>         $units      in reading order
     * @param array<string, bool> $visibility unit key => page is published
     */
    public function __construct(
        public readonly Scope $storage,
        public readonly array $units,
        public readonly array $visibility = [],
        public readonly bool $continuous = false,
    ) {
    }

    public function key(): string
    {
        return $this->storage->key();
    }

    public function isUnitVisible(Scope $unit): bool
    {
        return $this->visibility[$unit->key()] ?? true;
    }
}
