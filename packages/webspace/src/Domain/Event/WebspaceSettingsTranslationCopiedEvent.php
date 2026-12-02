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

class WebspaceSettingsTranslationCopiedEvent extends AbstractWebspaceSettingsEvent
{
    public function __construct(
        WebspaceSettingsInterface $webspaceSettings,
        string $locale,
        private string $sourceLocale,
    ) {
        parent::__construct($webspaceSettings, $locale);
    }

    public function getEventType(): string
    {
        return 'translation_copied';
    }

    public function getEventContext(): array
    {
        return [
            'sourceLocale' => $this->sourceLocale,
        ];
    }
}
