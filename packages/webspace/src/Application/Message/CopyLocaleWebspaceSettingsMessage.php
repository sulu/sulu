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

namespace Sulu\Webspace\Application\Message;

class CopyLocaleWebspaceSettingsMessage
{
    /**
     * @param array{webspaceKey?: string} $identifier
     */
    public function __construct(
        private array $identifier,
        private string $sourceLocale,
        private string $targetLocale,
    ) {
    }

    /**
     * @return array{webspaceKey?: string}
     */
    public function getIdentifier(): array
    {
        return $this->identifier;
    }

    public function getSourceLocale(): string
    {
        return $this->sourceLocale;
    }

    public function getTargetLocale(): string
    {
        return $this->targetLocale;
    }
}
