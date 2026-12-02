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
use Sulu\Content\Domain\Model\DimensionContentInterface;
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

        $this->contentWorkflow->apply(
            $webspaceSettings,
            ['locale' => $message->getLocale()],
            $message->getTransitionName(),
            $message->getWorkflowTransitionRequestData(),
        );

        $this->domainEventCollector->collect(new WebspaceSettingsWorkflowTransitionAppliedEvent(
            $webspaceSettings,
            $message->getTransitionName(),
            $message->getLocale(),
        ));

        return $webspaceSettings;
    }
}
