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
use Sulu\Component\HttpKernel\SuluKernel;
use Sulu\Content\Tests\Application\ExampleTestBundle\ExampleTestBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * AppKernel for functional tests.
 */
class Kernel extends SuluTestKernel
{
    /**
     * @var string|null
     */
    private $config = 'default';

    public function __construct(string $environment, bool $debug, string $suluContext = SuluKernel::CONTEXT_ADMIN)
    {
        $environmentParts = \explode('_', $environment, 2);
        $environment = $environmentParts[0];
        $this->config = $environmentParts[1] ?? $this->config;

        parent::__construct($environment, $debug, $suluContext);
    }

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

        // The bundle sets the parameter itself, so only a pass can change it. The default class name is shared by
        // every kernel and a second kernel in the same PHP process would reuse the webspaces of the first.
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

    protected function getContainerClass(): string
    {
        $class = parent::getContainerClass();

        return 'default' === $this->config ? $class : \substr($class, 0, -9) . \ucfirst($this->config) . 'Container';
    }

    public function getCacheDir(): string
    {
        return parent::getCacheDir() . '/' . $this->config;
    }

    public function getShareDir(): string
    {
        return parent::getShareDir() . '/' . $this->config;
    }
}
