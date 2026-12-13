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

use Sulu\Content\Domain\Model\DimensionContentInterface;

class RestoreWebspaceSettingsVersionMessage
{
    /**
     * @param array{webspaceKey?: string} $identifier
     */
    public function __construct(
        private array $identifier,
        private int $version,
        private string $locale,
        private string $stage = DimensionContentInterface::STAGE_DRAFT,
    ) {
    }

    /**
     * @return array{webspaceKey?: string}
     */
    public function getIdentifier(): array
    {
        return $this->identifier;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function getStage(): string
    {
        return $this->stage;
    }
}
