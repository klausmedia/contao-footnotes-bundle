<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Footnote;

/**
 * A page (all of its articles) or a news item. Used both for the rendered unit and for the place
 * where footnote records are stored (for a group of pages: the group's root page).
 */
final class Scope
{
    public const TABLES = ['tl_page', 'tl_news'];

    public function __construct(
        public readonly string $ptable,
        public readonly int $pid,
    ) {
        if (!self::isSupportedTable($ptable) || $pid < 1) {
            throw new \InvalidArgumentException(sprintf('Invalid footnote scope "%s.%d".', $ptable, $pid));
        }
    }

    public static function isSupportedTable(string $ptable): bool
    {
        return \in_array($ptable, self::TABLES, true);
    }

    public static function fromKey(string $key): ?self
    {
        [$ptable, $pid] = explode('.', $key, 2) + [1 => ''];

        return self::isSupportedTable($ptable) && (int) $pid > 0 ? new self($ptable, (int) $pid) : null;
    }

    public function key(): string
    {
        return $this->ptable.'.'.$this->pid;
    }
}
