<?php

declare(strict_types=1);

// Added to the palettes in KlausMedia\ContaoFootnotesBundle\EventListener\PagePaletteListener
$GLOBALS['TL_DCA']['tl_page']['fields']['fn_continuous'] = [
    'exclude' => true,
    'inputType' => 'checkbox',
    'eval' => ['tl_class' => 'w50'],
    'sql' => ['type' => 'boolean', 'default' => false],
];
