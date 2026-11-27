<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Footnote;

use Contao\Controller;
use Contao\CoreBundle\Framework\ContaoFramework;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Content element types whose palette contains the "text" field. Contao keeps the text when the type of an
 * element is changed (e.g. from "text" to "headline") but no longer outputs it, so its footnotes must not count.
 */
class TextElementTypes implements ResetInterface
{
    /** @var array<string, string>|null type => palette */
    private ?array $palettes = null;

    /** @var array<string, bool> */
    private array $cache = [];

    public function __construct(private readonly ContaoFramework $framework)
    {
    }

    public function hasText(string $type): bool
    {
        if (isset($this->cache[$type])) {
            return $this->cache[$type];
        }

        $palettes = $this->getPalettes();

        // Without palettes (DCA not available) nothing is excluded
        if (!$palettes) {
            return true;
        }

        $palette = $palettes[$type] ?? null;

        return $this->cache[$type] = \is_string($palette) && 1 === preg_match('/(?:^|[,;])text(?=[,;]|$)/', $palette);
    }

    public function reset(): void
    {
        $this->palettes = null;
        $this->cache = [];
    }

    /**
     * @return array<string, string>
     */
    private function getPalettes(): array
    {
        if (null === $this->palettes) {
            $this->framework->initialize();
            $this->framework->getAdapter(Controller::class)->loadDataContainer('tl_content');
            $this->palettes = array_filter($GLOBALS['TL_DCA']['tl_content']['palettes'] ?? [], 'is_string');
        }

        return $this->palettes;
    }
}
