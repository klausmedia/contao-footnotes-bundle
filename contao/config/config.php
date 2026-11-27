<?php

declare(strict_types=1);

use KlausMedia\ContaoFootnotesBundle\Controller\Backend\OrphanCleanupController;
use KlausMedia\ContaoFootnotesBundle\Model\FootnoteModel;

$GLOBALS['TL_MODELS']['tl_footnotes'] = FootnoteModel::class;

$GLOBALS['BE_MOD']['content']['footnotes'] = [
    'tables' => ['tl_footnotes'],
    'cleanup' => [OrphanCleanupController::class, 'run'],
];
