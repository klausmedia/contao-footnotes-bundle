<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\ContaoManager;

use Contao\CoreBundle\ContaoCoreBundle;
use Contao\ManagerPlugin\Bundle\BundlePluginInterface;
use Contao\ManagerPlugin\Bundle\Config\BundleConfig;
use Contao\ManagerPlugin\Bundle\Parser\ParserInterface;
use Contao\ManagerPlugin\Routing\RoutingPluginInterface;
use KlausMedia\ContaoFootnotesBundle\KlausMediaContaoFootnotesBundle;
use Symfony\Component\Config\Loader\LoaderResolverInterface;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Contao Manager plugin for the KlausMediaContaoFootnotesBundle.
 */
class Plugin implements BundlePluginInterface, RoutingPluginInterface
{
    /**
     * @param ParserInterface $parser The parser instance.
     * @return array<BundleConfig>
     */
    public function getBundles(ParserInterface $parser): array
    {
        return [
            BundleConfig::create(KlausMediaContaoFootnotesBundle::class)
                ->setLoadAfter([
                    ContaoCoreBundle::class,
                ]),
        ];
    } 
    
    /**
     * @param LoaderResolverInterface $resolver The loader resolver.
     * @param KernelInterface         $kernel   The kernel instance.
     * @return mixed
     */
    public function getRouteCollection(LoaderResolverInterface $resolver, KernelInterface $kernel)
    {               
         return $resolver
            ->resolve(__DIR__.'/../../config/routes.php')
            ->load(__DIR__.'/../../config/routes.php')
        ;
    }
}
