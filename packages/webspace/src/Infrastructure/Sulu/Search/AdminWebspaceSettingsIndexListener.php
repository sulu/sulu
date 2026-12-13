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

namespace Sulu\Webspace\Infrastructure\Sulu\Search;

use CmsIg\Seal\Reindex\ReindexConfig;
use Sulu\Webspace\Domain\Event\WebspaceSettingsCreatedEvent;
use Sulu\Webspace\Domain\Event\WebspaceSettingsModifiedEvent;
use Sulu\Webspace\Domain\Event\WebspaceSettingsTranslationCopiedEvent;
use Sulu\Webspace\Domain\Model\WebspaceSettingsInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * @internal this class is internal no backwards compatibility promise is given for this class
 *           use Symfony Dependency Injection to override or create your own Listener instead
 */
final class AdminWebspaceSettingsIndexListener
{
    public function __construct(
        private readonly MessageBusInterface $messageBus,
    ) {
    }

    public function onWebspaceSettingsChanged(
        WebspaceSettingsCreatedEvent|WebspaceSettingsModifiedEvent|WebspaceSettingsTranslationCopiedEvent $event,
    ): void {
        $locale = $event->getResourceLocale();

        if (null === $locale) {
            return;
        }

        $this->messageBus->dispatch(
            ReindexConfig::create()
                ->withIndex('admin')
                ->withIdentifiers([WebspaceSettingsInterface::RESOURCE_KEY . '__' . $event->getResourceId() . '__' . $locale]),
        );
    }
}
