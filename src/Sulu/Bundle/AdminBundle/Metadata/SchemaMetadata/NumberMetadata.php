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

class NumberMetadata implements SchemaMetadataInterface
{
    public function __construct(
        private ?float $minimum = null,
        private ?float $maximum = null,
        private ?float $multipleOf = null,
    ) {
    }

    public function toJsonSchema(): array
    {
        $jsonSchema = [
            'type' => $this->multipleOf && $this->isInteger($this->multipleOf)
                ? 'integer'
                : 'number',
        ];

        if (null !== $this->minimum) {
            $jsonSchema['minimum'] = $this->minimum;
        }

        if (null !== $this->maximum) {
            $jsonSchema['maximum'] = $this->maximum;
        }

        if (null !== $this->multipleOf) {
            $jsonSchema['multipleOf'] = $this->multipleOf;
        }

        return $jsonSchema;
    }

    private function isInteger(float $number): bool
    {
        return 0.0 === \fmod($number, 1);
    }
}
