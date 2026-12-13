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

namespace Sulu\Webspace\Application\MessageHandler;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\WorkflowTransitionRequestCreator;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Infrastructure\Doctrine\DimensionContentQueryEnhancer;
use Sulu\Webspace\Application\Message\ApplyWorkflowTransitionWebspaceSettingsMessage;
use Sulu\Webspace\Domain\Event\WebspaceSettingsWorkflowTransitionAppliedEvent;
use Sulu\Webspace\Domain\Model\WebspaceSettingsInterface;
use Sulu\Webspace\Domain\Repository\WebspaceSettingsRepositoryInterface;

/**
 * @internal This class should not be instantiated by a project.
 *           Create your own Message and Handler instead.
 */
final class ApplyWorkflowTransitionWebspaceSettingsMessageHandler
{
    public function __construct(
        private WebspaceSettingsRepositoryInterface $webspaceSettingsRepository,
        private ContentWorkflowInterface $contentWorkflow,
        private DomainEventCollectorInterface $domainEventCollector,
        private ?WorkflowTransitionRequestCreator $workflowTransitionRequestCreator,
    ) {
    }

    public function __invoke(ApplyWorkflowTransitionWebspaceSettingsMessage $message): WebspaceSettingsInterface
    {
        $webspaceSettings = $this->webspaceSettingsRepository->getOneBy(
            $message->getIdentifier(),
            [
                WebspaceSettingsRepositoryInterface::SELECT_WEBSPACE_SETTINGS_CONTENT => [
                    'selects' => [DimensionContentQueryEnhancer::GROUP_SELECT_CONTENT_ADMIN => true],
                    'dimensionAttributes' => [
                        'locale' => $message->getLocale(),
                        'stage' => [DimensionContentInterface::STAGE_DRAFT, DimensionContentInterface::STAGE_LIVE],
                    ],
                ],
            ],
        );

        $transitionName = $message->getTransitionName();
        $locale = $message->getLocale();
        $isRequestForReview = \in_array($transitionName, [
            WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW,
            WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT,
        ], true);

        // The content enters review when the request is submitted, which also logs the activity. The click
        // only creates the request. Without the admin context there is no request, so the transition applies.
        if ($isRequestForReview && null !== $this->workflowTransitionRequestCreator) {
            $this->workflowTransitionRequestCreator->create($webspaceSettings, $locale);

            return $webspaceSettings;
        }

        $this->contentWorkflow->apply($webspaceSettings, ['locale' => $locale], $transitionName);

        if (!$isRequestForReview) {
            $this->domainEventCollector->collect(new WebspaceSettingsWorkflowTransitionAppliedEvent(
                $webspaceSettings,
                $transitionName,
                $locale,
            ));
        }

        return $webspaceSettings;
    }
}
