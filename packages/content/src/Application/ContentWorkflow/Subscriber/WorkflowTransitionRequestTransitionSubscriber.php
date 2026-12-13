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
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;

/**
 * The content only enters review when its request is submitted, so the transition needs a request in
 * created. The request itself is made by `WorkflowTransitionRequestCreator`. Without this guard a
 * caller of the workflow would put content in review that has no request.
 *
 * @final
 *
 * @internal this class is internal and should not be extended from or used in another context
 */
class WorkflowTransitionRequestTransitionSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ActiveWorkflowTransitionRequestProviderInterface $activeWorkflowTransitionRequestProvider,
    ) {
    }

    /**
     * @template T of object
     *
     * @param GuardEvent<T> $guardEvent
     */
    public function onRequestForReview(GuardEvent $guardEvent): void
    {
        $dimensionContent = $guardEvent->getSubject();

        if (!$dimensionContent instanceof DimensionContentInterface) {
            return;
        }

        $workflowTransitionRequest = $this->activeWorkflowTransitionRequestProvider->findForContent($dimensionContent);
        if (WorkflowTransitionRequestPlaceEnum::CREATED === $workflowTransitionRequest?->getPlace()) {
            return;
        }

        $guardEvent->addTransitionBlocker(new TransitionBlocker(
            \sprintf(
                'No request in the place "created" exists for the content "%s" "%s" in locale "%s", so it cannot enter review.',
                $dimensionContent::getResourceKey(),
                (string) $dimensionContent->getResource()->getId(),
                (string) $dimensionContent->getLocale(),
            ),
            'sulu_content.request_not_created',
        ));
    }

    public static function getSubscribedEvents(): array
    {
        $prefix = 'workflow.content_workflow.guard.';

        return [
            $prefix . WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW => 'onRequestForReview',
            $prefix . WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT => 'onRequestForReview',
        ];
    }
}
