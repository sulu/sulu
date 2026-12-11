<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\AudienceTargetingBundle\Rule\Type;

class Input implements RuleTypeInterface
{
    public function __construct(
        private string $name,
    ) {
    }

    public function getName(): string
    {
        return 'input';
    }

    public function getOptions(): array
    {
        return [
            'name' => $this->name,
        ];
    }
}
