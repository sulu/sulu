<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\AdminBundle\Metadata\FormMetadata;

class CacheLifetimeMetadata
{
    public function __construct(
        private string $type,
        private string $value,
    ) {
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): void
    {
        $this->type = $type;
    }

    public function getValue(): string
    {
        return $this->value;
    }

    public function setValue(string $value): void
    {
        $this->value = $value;
    }

    public function merge(self $other): self
    {
        return new self(
            '' !== $other->type ? $other->type : $this->type,
            '' !== $other->value ? $other->value : $this->value
        );
    }
}
