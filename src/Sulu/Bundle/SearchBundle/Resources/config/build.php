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

use Sulu\Bundle\SearchBundle\Build\IndexBuilder;
use Sulu\Bundle\SearchBundle\Build\InitBuilder;

return static function(ContainerConfigurator $container): void {
    $services = $container->services();
    $parameters = $container->parameters();
    $parameters->set('sulu_search.build.index.class', IndexBuilder::class);
    $parameters->set('sulu_search.build.init.class', InitBuilder::class);

    $services->set('sulu_search.build.index', '%sulu_search.build.index.class%')
        ->tag('massive_build.builder');

    $services->set('sulu_search.build.init', '%sulu_search.build.init.class%')
        ->tag('massive_build.builder');
};
