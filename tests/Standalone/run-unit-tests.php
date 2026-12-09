<?php

declare(strict_types=1);

// Runs the PHPUnit tests in tests/Footnote/ without PHPUnit (only assertSame is used there).

namespace PHPUnit\Framework {
    abstract class TestCase
    {
        public function assertSame(mixed $expected, mixed $actual): void
        {
            if ($expected !== $actual) {
                throw new \Exception("Expected:\n".var_export($expected, true)."\nActual:\n".var_export($actual, true));
            }
        }
    }
}

// Stand-ins for the vendor code used by the tested classes
namespace Symfony\Contracts\Service {
    if (!interface_exists(ResetInterface::class)) {
        interface ResetInterface { public function reset(); }
    }
}

namespace Contao\CoreBundle\Framework {
    if (!class_exists(ContaoFramework::class)) {
        class ContaoFramework {}
    }
}

namespace {
    require __DIR__.'/bootstrap.php';

    fn_register_bundle_autoloader();

    $fail = 0;

    foreach (glob(FN_BUNDLE_DIR.'/tests/Footnote/*Test.php') as $file) {
        $class = 'KlausMedia\\ContaoFootnotesBundle\\Tests\\Footnote\\'.basename($file, '.php');

        foreach (get_class_methods($class) as $method) {
            if (!str_starts_with($method, 'test')) {
                continue;
            }

            try {
                (new $class())->$method();
                echo 'OK   '.basename($file, '.php')."::$method\n";
            } catch (\Throwable $e) {
                ++$fail;
                echo 'FAIL '.basename($file, '.php')."::$method\n".$e->getMessage()."\n";
            }
        }
    }

    exit($fail ? 1 : 0);
}
