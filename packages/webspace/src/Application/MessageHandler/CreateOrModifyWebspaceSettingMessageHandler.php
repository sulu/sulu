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
use Sulu\Webspace\Application\Mapper\WebspaceSettingMapperInterface;
use Sulu\Webspace\Application\Message\CreateOrModifyWebspaceSettingMessage;
use Sulu\Webspace\Domain\Event\WebspaceSettingCreatedEvent;
use Sulu\Webspace\Domain\Event\WebspaceSettingModifiedEvent;
use Sulu\Webspace\Domain\Exception\WebspaceSettingFormNotFoundException;
use Sulu\Webspace\Domain\Model\WebspaceSettingInterface;
use Sulu\Webspace\Domain\Repository\WebspaceSettingRepositoryInterface;

/**
 * Modifies the settings of a webspace, the settings are created with the first modification.
 *
 * @internal This class should not be instantiated by a project.
 *           Create a WebspaceSettingMapper to extend this Handler.
 */
final class CreateOrModifyWebspaceSettingMessageHandler
{
    /**
     * @param iterable<WebspaceSettingMapperInterface> $webspaceSettingMappers
     */
    public function __construct(
        private WebspaceSettingRepositoryInterface $webspaceSettingRepository,
        private WebspaceManagerInterface $webspaceManager,
        private iterable $webspaceSettingMappers,
        private DomainEventCollectorInterface $domainEventCollector,
        private ContentHashChecker $contentHashChecker,
    ) {
    }

    /**
     * @throws WebspaceSettingFormNotFoundException when the webspace does not define a settings form
     */
    public function __invoke(CreateOrModifyWebspaceSettingMessage $message): WebspaceSettingInterface
    {
        $data = $message->getData();
        /** @var string $locale */
        $locale = $data['locale'];
        $identifier = $message->getIdentifier();
        $webspaceKey = $identifier['webspaceKey'];

        $webspaceSettingsForm = $this->webspaceManager->findWebspaceByKey($webspaceKey)?->getWebspaceSettingsForm();
        if (null === $webspaceSettingsForm) {
            throw new WebspaceSettingFormNotFoundException($webspaceKey);
        }

        $data['template'] = $webspaceSettingsForm;

        $webspaceSetting = $this->webspaceSettingRepository->findOneBy(
            $identifier,
            [
                WebspaceSettingRepositoryInterface::SELECT_WEBSPACE_SETTING_CONTENT => [
                    'selects' => [DimensionContentQueryEnhancer::GROUP_SELECT_CONTENT_ADMIN => true],
                    'dimensionAttributes' => [
                        'locale' => $locale,
                        'stage' => [DimensionContentInterface::STAGE_DRAFT, DimensionContentInterface::STAGE_LIVE],
                    ],
                ],
            ],
        );

        $created = null === $webspaceSetting;
        if (null === $webspaceSetting) {
            $webspaceSetting = $this->webspaceSettingRepository->createNew($webspaceKey);
            $this->webspaceSettingRepository->add($webspaceSetting);
        } else {
            $this->contentHashChecker->checkHash(
                $data,
                $webspaceSetting,
                ['locale' => $locale, 'stage' => DimensionContentInterface::STAGE_DRAFT],
                $webspaceSetting->getId(),
            );
        }

        foreach ($this->webspaceSettingMappers as $webspaceSettingMapper) {
            $webspaceSettingMapper->mapWebspaceSettingData($webspaceSetting, $data);
        }

        $this->domainEventCollector->collect($created
            ? new WebspaceSettingCreatedEvent($webspaceSetting, $locale, $data)
            : new WebspaceSettingModifiedEvent($webspaceSetting, $locale, $data));

        return $webspaceSetting;
    }
}
