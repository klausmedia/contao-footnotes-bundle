<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\EventListener;

use Contao\CoreBundle\DataContainer\PaletteManipulator;
use Contao\CoreBundle\DependencyInjection\Attribute\AsHook;

/**
 * Adds the setting "continuous footnote numbering" to the page types that can be the root of a group.
 *
 * Done in the hook instead of the DCA file, because the folder page bundle may be loaded after this bundle.
 */
#[AsHook('loadDataContainer')]
class PagePaletteListener
{
    private const PALETTES = ['regular', 'root', 'rootfallback', 'folder'];

    public function __invoke(string $table): void
    {
        if ('tl_page' !== $table) {
            return;
        }

        $manipulator = PaletteManipulator::create()
            ->addLegend('footnote_legend', 'publish_legend', PaletteManipulator::POSITION_BEFORE, true)
            ->addField('fn_continuous', 'footnote_legend', PaletteManipulator::POSITION_APPEND)
        ;

        foreach (self::PALETTES as $palette) {
            if (isset($GLOBALS['TL_DCA']['tl_page']['palettes'][$palette])) {
                $manipulator->applyToPalette($palette, 'tl_page');
            }
        }
    }
}
