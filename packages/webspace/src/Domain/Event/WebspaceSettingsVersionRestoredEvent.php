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

class WebspaceSettingsVersionRestoredEvent extends AbstractWebspaceSettingsEvent
{
    public function __construct(
        WebspaceSettingsInterface $webspaceSettings,
        string $locale,
        private int $version,
    ) {
        parent::__construct($webspaceSettings, $locale);
    }

    public function getEventType(): string
    {
        return 'version_restored';
    }

    public function getEventContext(): array
    {
        return [
            'version' => $this->version,
        ];
    }
}
