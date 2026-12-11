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

namespace Sulu\CustomUrl\Application\Messages;

class ModifyCustomUrlMessage
{
    /**
     * @param array<mixed> $data
     */
    public function __construct(
        private readonly string $uuid,
        private readonly string $webspaceKey,
        private readonly array $data
    ) {
    }

    public function getUuid(): string
    {
        return $this->uuid;
    }

    public function getWebspaceKey(): string
    {
        return $this->webspaceKey;
    }

    /**
     * @return array<mixed>
     */
    public function getData(): array
    {
        return $this->data;
    }
}
