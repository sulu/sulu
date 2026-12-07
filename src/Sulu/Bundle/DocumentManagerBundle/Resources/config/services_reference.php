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

use Sulu\Bundle\DocumentManagerBundle\Reference\Subscriber\DocumentReferenceSubscriber;
use Symfony\Component\DependencyInjection\Reference;

return static function(ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('sulu_document_manager.reference_subscriber', DocumentReferenceSubscriber::class)
        ->args([
            tagged_iterator('sulu_document_manager.reference_provider', defaultIndexMethod: 'getResourceKey'),
            new Reference('sulu_reference.reference_repository'),
        ])
        ->tag('sulu_document_manager.event_subscriber')
        ->tag('kernel.reset', ['method' => 'reset']);
};
