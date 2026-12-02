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

namespace Sulu\Content\Application\ContentWorkflow\Subscriber;

use Sulu\Content\Application\WorkflowTransitionRequest\ActiveWorkflowTransitionRequestProviderInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestSettledEvent;
use Sulu\Content\Application\WorkflowTransitionRequest\WorkflowTransitionRequestReviewBypassCheckerInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Domain\Repository\WorkflowTransitionRequestRepositoryInterface;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\TransitionEvent;

/**
 * @final
 *
 * @internal this class is internal and should not be extended from or used in another context
 */
class WorkflowTransitionRequestPublishTransitionSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ActiveWorkflowTransitionRequestProviderInterface $activeWorkflowTransitionRequestProvider,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly WorkflowTransitionRequestReviewBypassCheckerInterface $workflowTransitionRequestReviewBypassChecker,
        private readonly WorkflowTransitionRequestRepositoryInterface $workflowTransitionRequestRepository,
    ) {
    }

    /**
     * @template T of object
     *
     * @param TransitionEvent<T> $transitionEvent
     */
    public function onPublish(TransitionEvent $transitionEvent): void
    {
        $dimensionContent = $transitionEvent->getSubject();

        if (!$dimensionContent instanceof DimensionContentInterface) {
            return;
        }

        $workflowTransitionRequest = $this->activeWorkflowTransitionRequestProvider->findForContent($dimensionContent);

        if (null === $workflowTransitionRequest) {
            return;
        }

        // A request that was never submitted has nothing to settle and is no review that a publish skips.
        // Publishing takes it out of the way, so it cannot be submitted for content that is live already.
        // The flush of the publish deletes it, a flush here would write the content before the transition
        // has set its place.
        if (WorkflowTransitionRequestPlaceEnum::CREATED === $workflowTransitionRequest->getPlace()) {
            $this->workflowTransitionRequestRepository->remove($workflowTransitionRequest, false);

            return;
        }

        if ($this->workflowTransitionRequestReviewBypassChecker->isBypassingReview($workflowTransitionRequest)) {
            $workflowTransitionRequest->bypass();
        } else {
            $workflowTransitionRequest->publish();
        }

        $this->eventDispatcher->dispatch(new WorkflowTransitionRequestSettledEvent($workflowTransitionRequest));
    }

    public static function getSubscribedEvents(): array
    {
        $prefix = 'workflow.content_workflow.transition.';

        return [
            $prefix . WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH => ['onPublish', -100],
        ];
    }
}
