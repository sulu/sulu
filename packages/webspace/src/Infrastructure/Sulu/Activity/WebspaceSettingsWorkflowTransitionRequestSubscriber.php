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
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Infrastructure\Doctrine\DimensionContentQueryEnhancer;
use Sulu\Webspace\Domain\Event\WebspaceSettingsWorkflowTransitionAppliedEvent;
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

        $locale = $event->getLocale();

        // The content of the request's locale is loaded, so the place of the draft can be read.
        $webspaceSettings = $this->webspaceSettingsRepository->findOneBy(
            ['webspaceKey' => $event->getResourceId()],
            [
                WebspaceSettingsRepositoryInterface::SELECT_WEBSPACE_SETTINGS_CONTENT => [
                    'selects' => [DimensionContentQueryEnhancer::GROUP_SELECT_CONTENT_ADMIN => true],
                    'dimensionAttributes' => [
                        'locale' => $locale,
                        'stage' => [DimensionContentInterface::STAGE_DRAFT, DimensionContentInterface::STAGE_LIVE],
                    ],
                ],
            ],
        );

        if (null === $webspaceSettings) {
            return;
        }

        if (WorkflowTransitionRequestActionEvent::SUBMITTED === $event->getAction()) {
            // The apply handler holds back the activity of the transition that created the request, so
            // it is logged when the review is asked for. Search and cache listeners see it then as well.
            $this->domainEventCollector->collect(
                new WebspaceSettingsWorkflowTransitionAppliedEvent($webspaceSettings, $this->resolveRequestTransition($webspaceSettings, $locale), $locale),
            );

            return;
        }

        $domainEvent = new WebspaceSettingsWorkflowTransitionRequestEvent(
            $webspaceSettings,
            $event->getAction(),
            $locale,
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

    /**
     * The request does not store which transition created it. The place of the content tells: it is
     * still in review, because a reject or a cancel would have cancelled a created request.
     */
    private function resolveRequestTransition(WebspaceSettingsInterface $webspaceSettings, string $locale): string
    {
        foreach ($webspaceSettings->getDimensionContents() as $dimensionContent) {
            if (DimensionContentInterface::STAGE_DRAFT === $dimensionContent->getStage()
                && $locale === $dimensionContent->getLocale()
                && WorkflowInterface::WORKFLOW_PLACE_REVIEW_DRAFT === $dimensionContent->getWorkflowPlace()
            ) {
                return WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT;
            }
        }

        return WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW;
    }
}
