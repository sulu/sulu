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

namespace Sulu\Webspace\Infrastructure\Sulu\Activity;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Bundle\ActivityBundle\Application\Dispatcher\DomainEventDispatcherInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestActionEvent;
use Sulu\Webspace\Domain\Event\WebspaceSettingsWorkflowTransitionRequestEvent;
use Sulu\Webspace\Domain\Model\WebspaceSettingsInterface;
use Sulu\Webspace\Domain\Repository\WebspaceSettingsRepositoryInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * @internal No BC promise is given for this class. Create your own event subscriber or use the
 * Symfony DependencyInjection container to override this service.
 */
final class WebspaceSettingsWorkflowTransitionRequestSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private WebspaceSettingsRepositoryInterface $webspaceSettingsRepository,
        private DomainEventCollectorInterface $domainEventCollector,
        private DomainEventDispatcherInterface $domainEventDispatcher,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            WorkflowTransitionRequestActionEvent::class => 'onWorkflowTransitionRequestAction',
        ];
    }

    public function onWorkflowTransitionRequestAction(WorkflowTransitionRequestActionEvent $event): void
    {
        if (WebspaceSettingsInterface::RESOURCE_KEY !== $event->getResourceKey()) {
            return;
        }

        $webspaceSettings = $this->webspaceSettingsRepository->findOneBy(['webspaceKey' => $event->getResourceId()]);

        if (null === $webspaceSettings) {
            return;
        }

        $domainEvent = new WebspaceSettingsWorkflowTransitionRequestEvent(
            $webspaceSettings,
            $event->getAction(),
            $event->getLocale(),
            $event->getContext(),
        );

        // The verdicts were written outside the unit of work, so no flush follows that would store a
        // collected activity.
        if ($event->isWrittenWithoutFlush()) {
            $this->domainEventDispatcher->dispatch($domainEvent);

            return;
        }

        $this->domainEventCollector->collect($domainEvent);
    }
}
