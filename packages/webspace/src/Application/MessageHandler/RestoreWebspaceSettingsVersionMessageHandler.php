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
use Sulu\Content\Application\ContentCopier\ContentCopierInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Infrastructure\Doctrine\DimensionContentQueryEnhancer;
use Sulu\Webspace\Application\Message\RestoreWebspaceSettingsVersionMessage;
use Sulu\Webspace\Domain\Event\WebspaceSettingsVersionRestoredEvent;
use Sulu\Webspace\Domain\Model\WebspaceSettingsInterface;
use Sulu\Webspace\Domain\Repository\WebspaceSettingsRepositoryInterface;

/**
 * @internal This class should not be instantiated by a project.
 *           Create your own Message and Handler instead.
 */
final class RestoreWebspaceSettingsVersionMessageHandler
{
    public function __construct(
        private WebspaceSettingsRepositoryInterface $webspaceSettingsRepository,
        private ContentCopierInterface $contentCopier,
        private DomainEventCollectorInterface $domainEventCollector,
    ) {
    }

    public function __invoke(RestoreWebspaceSettingsVersionMessage $message): WebspaceSettingsInterface
    {
        $stage = $message->getStage();

        $webspaceSettings = $this->webspaceSettingsRepository->getOneBy(
            $message->getIdentifier(),
            [
                WebspaceSettingsRepositoryInterface::SELECT_WEBSPACE_SETTINGS_CONTENT => [
                    'selects' => [DimensionContentQueryEnhancer::GROUP_SELECT_CONTENT_WEBSITE => true],
                    'dimensionAttributes' => [
                        'locale' => $message->getLocale(),
                        'stage' => $stage,
                        'version' => [$message->getVersion(), DimensionContentInterface::CURRENT_VERSION],
                    ],
                ],
            ],
        );

        $this->contentCopier->copy(
            $webspaceSettings,
            [
                'stage' => $stage,
                'locale' => $message->getLocale(),
                'version' => $message->getVersion(),
            ],
            $webspaceSettings,
            [
                'stage' => $stage,
                'locale' => $message->getLocale(),
                'version' => DimensionContentInterface::CURRENT_VERSION,
            ],
        );

        $this->domainEventCollector->collect(new WebspaceSettingsVersionRestoredEvent(
            $webspaceSettings,
            $message->getLocale(),
            $message->getVersion(),
        ));

        return $webspaceSettings;
    }
}
