<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\AdminBundle\Metadata\SchemaMetadata;

class PropertyMetadata
{
    public function __construct(
        private string $name,
        private bool $mandatory,
        private ?SchemaMetadataInterface $schemaMetadata = null,
    ) {
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function isMandatory(): bool
    {
        return $this->mandatory;
    }

    public function getSchemaMetadata(): ?SchemaMetadataInterface
    {
        return $this->schemaMetadata;
    }

    public function toJsonSchema(): ?array
    {
        if (null !== $this->schemaMetadata) {
            return $this->schemaMetadata->toJsonSchema();
        }

        return null;
    }
}
