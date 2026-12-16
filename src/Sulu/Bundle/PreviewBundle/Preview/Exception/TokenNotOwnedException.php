<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\PreviewBundle\Preview\Exception;

class TokenNotOwnedException extends PreviewException
{
    public function __construct(
        private string $token,
        private int $ownerUserId,
        private ?int $userId,
    ) {
        parent::__construct(\sprintf('Token "%s" belongs to user "%d", not to user "%s".', $token, $ownerUserId, $userId ?? 'anonymous'));
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function getOwnerUserId(): int
    {
        return $this->ownerUserId;
    }

    public function getUserId(): ?int
    {
        return $this->userId;
    }
}
