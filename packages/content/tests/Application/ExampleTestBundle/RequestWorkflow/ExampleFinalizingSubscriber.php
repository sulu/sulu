<?php

declare(strict_types=1);

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Content\Tests\Application\ExampleTestBundle\RequestWorkflow;

use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestFinalizingEvent;
use Sulu\Content\Domain\Exception\InvalidWorkflowTransitionRequestDataException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * A listener of a bundle for the tests: it refuses the data of the request form when it asks for it.
 */
class ExampleFinalizingSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [WorkflowTransitionRequestFinalizingEvent::class => 'onFinalizing'];
    }

    public function onFinalizing(WorkflowTransitionRequestFinalizingEvent $event): void
    {
        if (true === ($event->getData()['reject'] ?? false)) {
            throw new InvalidWorkflowTransitionRequestDataException([['key' => 'example.finalize_refused', 'parameters' => []]]);
        }
    }
}
