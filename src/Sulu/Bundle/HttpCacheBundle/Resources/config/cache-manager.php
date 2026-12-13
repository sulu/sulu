<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Sulu\Bundle\HttpCacheBundle\Cache\CacheManager;
use Symfony\Component\DependencyInjection\Reference;

return static function(ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('sulu_http_cache.cache_manager', CacheManager::class)
        ->args([new Reference('fos_http_cache.cache_manager')]);
};
