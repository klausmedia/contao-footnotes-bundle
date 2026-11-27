<?php

declare(strict_types=1);

use KlausMedia\ContaoFootnotesBundle\Controller\FootnoteApiController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->add('klausmedia_footnotes_api', '/contao/footnotes/api')
        ->controller(FootnoteApiController::class)
        ->methods(['GET', 'POST'])
        ->defaults(['_scope' => 'backend'])
    ;

    $routes->add('klausmedia_footnotes_numbers', '/contao/footnotes/numbers')
        ->controller([FootnoteApiController::class, 'numbers'])
        ->methods(['GET'])
        ->defaults(['_scope' => 'backend'])
    ;
};
