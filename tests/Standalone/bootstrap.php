<?php

declare(strict_types=1);

/*
 * Shared setup of the standalone tests (no Composer, no Contao installation needed).
 *
 * Optional third-party code is taken from the bundle's vendor/ directory if it exists,
 * otherwise from the paths in the environment variables FN_POLYFILL_MBSTRING and FN_TWIG_SRC.
 */

const FN_BUNDLE_DIR = __DIR__.'/../..';

/**
 * Directory for files exchanged between the tests (overview data and HTML).
 */
function fn_test_tmp(string $name): string
{
    return sys_get_temp_dir().'/klausmedia-footnotes-'.$name;
}

/**
 * Contao requires ext-mbstring; the polyfill helps if the local PHP lacks it.
 */
function fn_require_mbstring(): void
{
    if (function_exists('mb_strlen')) {
        return;
    }

    foreach ([FN_BUNDLE_DIR.'/vendor/symfony/polyfill-mbstring', getenv('FN_POLYFILL_MBSTRING') ?: null] as $dir) {
        if ($dir && is_file($dir.'/bootstrap.php')) {
            require_once $dir.'/Mbstring.php';
            require_once $dir.'/bootstrap.php';

            return;
        }
    }

    fwrite(STDERR, "ext-mbstring is missing: install it or set FN_POLYFILL_MBSTRING to a copy of symfony/polyfill-mbstring.\n");
    exit(1);
}

/**
 * Registers an autoloader for Twig. Returns false if Twig is not available.
 */
function fn_require_twig(): bool
{
    foreach ([FN_BUNDLE_DIR.'/vendor/twig/twig/src', getenv('FN_TWIG_SRC') ?: null] as $dir) {
        if ($dir && is_file($dir.'/Environment.php')) {
            spl_autoload_register(static function (string $class) use ($dir): void {
                if (str_starts_with($class, 'Twig\\')) {
                    $file = $dir.'/'.str_replace('\\', '/', substr($class, 5)).'.php';

                    if (is_file($file)) {
                        require $file;
                    }
                }
            });

            if (!function_exists('trigger_deprecation')) {
                function trigger_deprecation(string $package, string $version, string $message, mixed ...$args): void
                {
                }
            }

            return true;
        }
    }

    return false;
}

/**
 * Autoloader for the bundle classes and the PHPUnit tests.
 */
function fn_register_bundle_autoloader(): void
{
    spl_autoload_register(static function (string $class): void {
        foreach (['KlausMedia\\ContaoFootnotesBundle\\Tests\\' => '/tests/', 'KlausMedia\\ContaoFootnotesBundle\\' => '/src/'] as $prefix => $dir) {
            if (str_starts_with($class, $prefix)) {
                $file = FN_BUNDLE_DIR.$dir.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';

                if (is_file($file)) {
                    require $file;
                }

                return;
            }
        }
    });
}
