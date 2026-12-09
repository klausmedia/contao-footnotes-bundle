<?php

declare(strict_types=1);

use Contao\DataContainer;
use KlausMedia\ContaoFootnotesBundle\DataContainer\FootnoteTable;

$GLOBALS['TL_DCA']['tl_footnotes'] = [
    'config' => [
        // Shows the footnotes in the site structure
        'dataContainer' => FootnoteTable::class,
        'notCreatable' => true,
        // No "notCopyable": together with "notCreatable" Contao denies restoring deleted footnotes (System → Restore).
        // Copying is blocked in FootnoteTable instead.
        'enableVersioning' => true,
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'ptable,pid,alias' => 'unique',
            ],
        ],
    ],
    'list' => [
        // Not used by the tree view, but Contao needs them elsewhere (cache tags, record label for "Restore")
        'sorting' => [
            'mode' => DataContainer::MODE_SORTED,
            'fields' => ['ptable', 'pid', 'id'],
            'flag' => DataContainer::SORT_ASC,
        ],
        'label' => [
            'fields' => ['content'],
            'maxCharacters' => 100,
        ],
        'lazyLoadOperations' => false,
        'global_operations' => [
            'cleanup' => [
                'href' => 'key=cleanup',
                'icon' => 'delete.svg',
            ],
        ],
        // editElement and elementList depend on the page the footnote is shown on (FootnoteOperationsCallback)
        'operations' => [
            'edit',
            'editElement' => ['icon' => 'editor.svg', 'primary' => true],
            'elementList' => ['icon' => 'children.svg', 'primary' => true],
            'delete',
            'show',
        ],
    ],
    'palettes' => [
        'default' => '{footnote_legend},content',
    ],
    'fields' => [
        'id' => [
            'sql' => ['type' => 'integer', 'unsigned' => true, 'autoincrement' => true],
        ],
        'pid' => [
            'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
        ],
        // tl_page or tl_news
        'ptable' => [
            'options' => ['tl_page', 'tl_news'],
            'reference' => &$GLOBALS['TL_LANG']['tl_footnotes']['ptables'],
            'sql' => ['type' => 'string', 'length' => 64, 'default' => 'tl_page'],
        ],
        'tstamp' => [
            'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
        ],
        // Links the placeholders in the texts to the record, therefore not editable (shown in "Details" only)
        'alias' => [
            'sql' => "varchar(128) BINARY NOT NULL default ''",
        ],
        'content' => [
            'inputType' => 'textarea',
            'eval' => ['mandatory' => true, 'rte' => 'tinyMCE', 'helpwizard' => true, 'tl_class' => 'clr'],
            'explanation' => 'insertTags',
            'sql' => ['type' => 'text', 'length' => 16777215, 'notnull' => false],
        ],
    ],
];
