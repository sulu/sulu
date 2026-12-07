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

class IfThenElseMetadata implements SchemaMetadataInterface
{
    public function __construct(
        private SchemaMetadata $if,
        private ?SchemaMetadataInterface $then = null,
        private ?SchemaMetadataInterface $else = null,
    ) {
    }

    public function toJsonSchema(): array
    {
        $jsonSchema = [
            'if' => $this->if->toJsonSchema(),
        ];

        if ($this->then) {
            $jsonSchema['then'] = $this->then->toJsonSchema();
        }

        if ($this->else) {
            $jsonSchema['else'] = $this->else->toJsonSchema();
        }

        return $jsonSchema;
    }
}
