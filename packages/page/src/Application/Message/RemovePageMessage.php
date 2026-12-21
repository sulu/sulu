<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Page\Application\Message;

class RemovePageMessage
{
    public function __construct(
        /** @var array{ uuid?: string } $identifier */
        private readonly array $identifier,
        private readonly string $locale,
        private readonly bool $forceRemoveChildren = false
    ) {
    }

    /**
     * @return array{
     *     uuid?: string
     * }
     */
    public function getIdentifier(): array
    {
        return $this->identifier;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function getForceRemoveChildren(): bool
    {
        return $this->forceRemoveChildren;
    }
}
