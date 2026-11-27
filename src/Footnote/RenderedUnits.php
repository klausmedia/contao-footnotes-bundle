<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Footnote;

use Symfony\Contracts\Service\ResetInterface;

/**
 * Pages and news items whose footnotes have been rendered in the current request, in order.
 *
 * A footnote list in the page layout uses it to find the news item shown on a news reader page.
 */
class RenderedUnits implements ResetInterface
{
    /** @var array<string, Scope> */
    private array $units = [];

    public function add(Scope $unit): void
    {
        $this->units[$unit->key()] ??= $unit;
    }

    /**
     * @return list<Scope>
     */
    public function all(): array
    {
        return array_values($this->units);
    }

    public function reset(): void
    {
        $this->units = [];
    }
}
