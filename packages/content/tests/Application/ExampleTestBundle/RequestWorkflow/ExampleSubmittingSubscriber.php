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

use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestSubmittingEvent;
use Sulu\Content\Domain\Exception\InvalidWorkflowTransitionRequestDataException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class ExampleSubmittingSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [WorkflowTransitionRequestSubmittingEvent::class => 'onSubmitting'];
    }

    public function onSubmitting(WorkflowTransitionRequestSubmittingEvent $event): void
    {
        if (true === ($event->getData()['reject'] ?? false)) {
            throw new InvalidWorkflowTransitionRequestDataException([['key' => 'example.submit_refused', 'parameters' => []]]);
        }
    }
}
