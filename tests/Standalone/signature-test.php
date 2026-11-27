<?php

declare(strict_types=1);

// Loads the bundle classes that extend framework classes against the signatures of Contao 5.7 and 6.0
// (stubs/<version>/). PHP checks method declarations and name collisions when a class is loaded, so an
// incompatible override fails here the same way as on the server.
// Usage: php tests/Standalone/signature-test.php

use KlausMedia\ContaoFootnotesBundle\Controller\ContentElement\FootnoteListController;
use KlausMedia\ContaoFootnotesBundle\DataContainer\FootnoteTable;

const CLASSES = [FootnoteListController::class, FootnoteTable::class];

// Child process: load the stubs of one version and the classes
if (isset($argv[1])) {
    require __DIR__.'/bootstrap.php';

    foreach (glob(__DIR__.'/stubs/'.basename($argv[1]).'/*.php') as $stub) {
        require $stub;
    }

    fn_register_bundle_autoloader();

    foreach (CLASSES as $class) {
        class_exists($class);
    }

    exit(0);
}

$fail = 0;

foreach (glob(__DIR__.'/stubs/*', GLOB_ONLYDIR) as $dir) {
    $version = basename($dir);
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($version).' 2>&1', $output, $code);

    if (0 === $code) {
        echo "OK   classes compatible with Contao $version\n";
    } else {
        ++$fail;
        echo "FAIL classes not compatible with Contao $version\n".implode("\n", $output)."\n";
    }

    $output = [];
}

exit($fail ? 1 : 0);
