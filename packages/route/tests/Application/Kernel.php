<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Route\Tests\Application;

use Sulu\Bundle\TestBundle\Kernel\SuluTestKernel;
use Sulu\Route\Domain\Value\RequestAttributeEnum;
use Symfony\Cmf\Bundle\RoutingBundle\CmfRoutingBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * AppKernel for functional tests.
 */
class Kernel extends SuluTestKernel implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        $container->getDefinition('sulu_route.route_admin')
            ->setPublic(true);
    }

    public function registerBundles(): iterable
    {
        $bundles = [...parent::registerBundles()];

        $hasDynamicRouting = false;
        foreach ($bundles as $bundle) {
            // remove old route bundle to avoid conflicts
            if (CmfRoutingBundle::class === $bundle::class) {
                $hasDynamicRouting = true;
            }
        }

        if (!$hasDynamicRouting) {
            $bundles[] = new CmfRoutingBundle();
        }

        return $bundles;
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        parent::registerContainerConfiguration($loader);

        $loader->load(__DIR__ . '/config/config.yml');

        if (\file_exists(__DIR__ . '/config/config_' . $this->config . '.yml')) {
            $loader->load(__DIR__ . '/config/config_' . $this->config . '.yml');
        }
    }

    public function handle(Request $request, int $type = HttpKernelInterface::MAIN_REQUEST, bool $catch = true): Response
    {
        if (\str_starts_with($request->getPathInfo(), '/en/')) { // use for the CmfRouteProviderTest
            $request->attributes->set(RequestAttributeEnum::WEBSPACE->value, 'sulu-io');
            $request->attributes->set(RequestAttributeEnum::SLUG->value, \substr($request->getPathInfo(), 3));
        }

        return parent::handle($request, $type, $catch);
    }
}
