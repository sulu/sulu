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
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Sulu\Content\Application\ContentHash\ContentHashChecker;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Infrastructure\Doctrine\DimensionContentQueryEnhancer;
use Sulu\Webspace\Application\Mapper\WebspaceSettingsMapperInterface;
use Sulu\Webspace\Application\Message\CreateOrModifyWebspaceSettingsMessage;
use Sulu\Webspace\Domain\Event\WebspaceSettingsCreatedEvent;
use Sulu\Webspace\Domain\Event\WebspaceSettingsModifiedEvent;
use Sulu\Webspace\Domain\Exception\WebspaceSettingsFormNotFoundException;
use Sulu\Webspace\Domain\Model\WebspaceSettingsInterface;
use Sulu\Webspace\Domain\Repository\WebspaceSettingsRepositoryInterface;

/**
 * Modifies the settings of a webspace, the settings are created with the first modification.
 *
 * @internal This class should not be instantiated by a project.
 *           Create a WebspaceSettingsMapper to extend this Handler.
 */
final class CreateOrModifyWebspaceSettingsMessageHandler
{
    /**
     * @param iterable<WebspaceSettingsMapperInterface> $webspaceSettingsMappers
     */
    public function __construct(
        private WebspaceSettingsRepositoryInterface $webspaceSettingsRepository,
        private WebspaceManagerInterface $webspaceManager,
        private iterable $webspaceSettingsMappers,
        private DomainEventCollectorInterface $domainEventCollector,
        private ContentHashChecker $contentHashChecker,
    ) {
    }

    /**
     * @throws WebspaceSettingsFormNotFoundException when the webspace does not define a settings form
     */
    public function __invoke(CreateOrModifyWebspaceSettingsMessage $message): WebspaceSettingsInterface
    {
        $data = $message->getData();
        /** @var string $locale */
        $locale = $data['locale'];
        $identifier = $message->getIdentifier();
        $webspaceKey = $identifier['webspaceKey'];

        $settingsForm = $this->webspaceManager->findWebspaceByKey($webspaceKey)?->getSettingsForm();
        if (null === $settingsForm) {
            throw new WebspaceSettingsFormNotFoundException($webspaceKey);
        }

        $data['template'] = $settingsForm;

        $webspaceSettings = $this->webspaceSettingsRepository->findOneBy(
            $identifier,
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

        $created = null === $webspaceSettings;
        if (null === $webspaceSettings) {
            $webspaceSettings = $this->webspaceSettingsRepository->createNew($webspaceKey);
            $this->webspaceSettingsRepository->add($webspaceSettings);
        } else {
            $this->contentHashChecker->checkHash(
                $data,
                $webspaceSettings,
                ['locale' => $locale, 'stage' => DimensionContentInterface::STAGE_DRAFT],
                $webspaceSettings->getId(),
            );
        }

        foreach ($this->webspaceSettingsMappers as $webspaceSettingsMapper) {
            $webspaceSettingsMapper->mapWebspaceSettingsData($webspaceSettings, $data);
        }

        $this->domainEventCollector->collect($created
            ? new WebspaceSettingsCreatedEvent($webspaceSettings, $locale, $data)
            : new WebspaceSettingsModifiedEvent($webspaceSettings, $locale, $data));

        return $webspaceSettings;
    }
}
