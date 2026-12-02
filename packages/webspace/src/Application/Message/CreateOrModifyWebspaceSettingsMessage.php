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

use Webmozart\Assert\Assert;

class CreateOrModifyWebspaceSettingsMessage
{
    /**
     * @param array{webspaceKey: string} $identifier
     * @param array<string, mixed> $data
     */
    public function __construct(
        private array $identifier,
        private array $data,
    ) {
        Assert::string($data['locale'] ?? null, 'Expected a "locale" string given.');
    }

    /**
     * @return array{webspaceKey: string}
     */
    public function getIdentifier(): array
    {
        return $this->identifier;
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return $this->data;
    }
}
