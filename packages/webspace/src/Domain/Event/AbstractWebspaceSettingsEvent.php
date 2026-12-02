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

namespace Sulu\Webspace\Domain\Event;

use Sulu\Bundle\ActivityBundle\Domain\Event\DomainEvent;
use Sulu\Webspace\Domain\Model\WebspaceSettingsInterface;
use Sulu\Webspace\Infrastructure\Sulu\Admin\WebspaceSettingsAdmin;

abstract class AbstractWebspaceSettingsEvent extends DomainEvent
{
    public function __construct(
        private WebspaceSettingsInterface $webspaceSettings,
        private string $locale,
    ) {
        parent::__construct();
    }

    public function getResourceKey(): string
    {
        return WebspaceSettingsInterface::RESOURCE_KEY;
    }

    public function getResourceId(): string
    {
        return $this->webspaceSettings->getId();
    }

    public function getResourceLocale(): ?string
    {
        return $this->locale;
    }

    public function getResourceWebspaceKey(): string
    {
        return $this->webspaceSettings->getWebspaceKey();
    }

    public function getResourceTitle(): ?string
    {
        return $this->webspaceSettings->getWebspaceKey();
    }

    public function getResourceTitleLocale(): ?string
    {
        return $this->locale;
    }

    public function getResourceSecurityContext(): ?string
    {
        return WebspaceSettingsAdmin::getSecurityContext($this->webspaceSettings->getWebspaceKey());
    }
}
