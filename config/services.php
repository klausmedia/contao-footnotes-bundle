<?php

declare(strict_types=1);

use KlausMedia\ContaoFootnotesBundle\Controller\Backend\OrphanCleanupController;
use KlausMedia\ContaoFootnotesBundle\EventListener\DataContainer\CacheTagCallback;
use KlausMedia\ContaoFootnotesBundle\EventListener\FootnoteRenderListener;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteMaintenance;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteOverview;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteRepository;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services
        ->defaults()
        ->autowire()
        ->autoconfigure()
    ;

    $services
        ->load('KlausMedia\\ContaoFootnotesBundle\\', '../src/')
        ->exclude([
            '../src/ContaoManager/',
            // Instantiated by Contao with the table name
            '../src/DataContainer/',
            '../src/Footnote/{CacheTags,FootnoteGroup,FootnoteParser,FootnoteNumberer,Scope,ScopeElement}.php',
            '../src/Model/',
            '../src/KlausMediaContaoFootnotesBundle.php',
        ])
    ;

    $services
        ->load('KlausMedia\\ContaoFootnotesBundle\\Controller\\', '../src/Controller/')
        ->tag('controller.service_arguments')
    ;

    // Called as backend module key via System::importStatic()
    $services->get(OrphanCleanupController::class)->public();

    // Used by the data container FootnoteTable
    $services->get(FootnoteOverview::class)->public();

    $services->get(FootnoteRepository::class)
        ->arg('$cacheInvalidator', service('fos_http_cache.cache_manager')->nullOnInvalid())
    ;

    $services->get(FootnoteMaintenance::class)
        ->arg('$cacheInvalidator', service('fos_http_cache.cache_manager')->nullOnInvalid())
    ;

    $services->get(CacheTagCallback::class)
        ->arg('$cacheInvalidator', service('fos_http_cache.cache_manager')->nullOnInvalid())
    ;

    $services->get(FootnoteRenderListener::class)
        ->arg('$responseTagger', service('fos_http_cache.http.symfony_response_tagger')->nullOnInvalid())
    ;
};
