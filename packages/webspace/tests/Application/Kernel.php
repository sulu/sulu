<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Webspace\Tests\Application;

use Sulu\Bundle\TestBundle\Kernel\SuluTestKernel;
use Sulu\Content\Tests\Application\ExampleTestBundle\ExampleTestBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * AppKernel for functional tests.
 */
class Kernel extends SuluTestKernel
{
    public function registerBundles(): iterable
    {
        $bundles = [...parent::registerBundles()];

        $bundles[] = new ExampleTestBundle(); // TODO currently required for test content bundle, everybody should setup database by its own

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

    /**
     * @return array<string, mixed>
     */
    protected function getKernelParameters(): array
    {
        $parameters = parent::getKernelParameters();

        return $parameters;
    }

    protected function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // A second kernel in the same PHP process would crash with `Cannot redeclare class
        // adminWebspaceCollectionCache`, because each kernel requires that class from its own cache directory.
        // The bundle sets the parameter itself, so only a pass can change it.
        $config = $this->config;
        $container->addCompilerPass(new class($config) implements CompilerPassInterface {
            public function __construct(private readonly string $config)
            {
            }

            public function process(ContainerBuilder $container): void
            {
                if ('default' !== $this->config) {
                    $container->setParameter('sulu_core.webspace.cache_class', '%sulu.context%' . \ucfirst($this->config) . 'WebspaceCollectionCache');
                }
            }
        });
    }
}
