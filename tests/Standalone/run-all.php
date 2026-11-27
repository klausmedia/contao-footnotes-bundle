<?php

declare(strict_types=1);

// Runs all standalone tests: php tests/Standalone/run-all.php

require __DIR__.'/bootstrap.php';

$php = escapeshellarg(PHP_BINARY);
$dir = __DIR__;
$results = [];

$run = static function (string $name, string $command) use (&$results): void {
    echo "\n=== $name\n";
    passthru($command, $code);
    $results[$name] = $code;
};

// Written by twig-test.php and read by js/overview-test.mjs; an old file must not be tested again
$overviewHtml = fn_test_tmp('overview.html');
@unlink($overviewHtml);

$run('PHPUnit tests', "$php ".escapeshellarg("$dir/run-unit-tests.php"));
$run('Signatures Contao 5.7/6.0', "$php ".escapeshellarg("$dir/signature-test.php"));
$run('Integration test', "$php ".escapeshellarg("$dir/integration-test.php"));
$run('Twig template', "$php ".escapeshellarg("$dir/twig-test.php"));

exec('node --version', $output, $nodeMissing);

if ($nodeMissing) {
    echo "\n=== JS tests skipped (node not found)\n";
} else {
    $run('TinyMCE plugin', 'node '.escapeshellarg("$dir/js/plugin-test.mjs"));
    $run('Backend live update', 'node '.escapeshellarg("$dir/js/backend-test.mjs"));

    if (!is_dir("$dir/js/node_modules/jsdom")) {
        echo "\n=== Backend module tree skipped (run 'npm install' in tests/Standalone/js)\n";
    } elseif (!is_file($overviewHtml)) {
        echo "\n=== Backend module tree skipped (no HTML from the Twig test)\n";
    } else {
        // The path is passed, because PHP and Node may use different temp directories
        $run('Backend module tree', 'node '.escapeshellarg("$dir/js/overview-test.mjs").' '.escapeshellarg($overviewHtml));
    }
}

echo "\n";

foreach ($results as $name => $code) {
    echo ($code ? 'FAIL ' : 'OK   ').$name."\n";
}

exit(array_filter($results) ? 1 : 0);
