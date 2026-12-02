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

use Sulu\Webspace\Domain\Model\WebspaceSettingsInterface;

class WebspaceSettingsModifiedEvent extends AbstractWebspaceSettingsEvent
{
    /**
     * @param mixed[] $payload
     */
    public function __construct(
        WebspaceSettingsInterface $webspaceSettings,
        string $locale,
        private array $payload,
    ) {
        parent::__construct($webspaceSettings, $locale);
    }

    public function getEventType(): string
    {
        return 'modified';
    }

    public function getEventPayload(): ?array
    {
        return $this->payload;
    }
}
