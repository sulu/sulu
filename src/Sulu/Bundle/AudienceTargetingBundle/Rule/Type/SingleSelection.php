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

class SingleSelection implements RuleTypeInterface
{
    /**
     * @param string[] $displayProperties
     */
    public function __construct(
        private string $name,
        private string $resourceKey,
        private string $adapter,
        private string $icon,
        private array $displayProperties,
        private string $emptyText,
        private string $overlayTitle,
    ) {
    }

    public function getName(): string
    {
        return 'single_selection';
    }

    public function getOptions(): array
    {
        return [
            'adapter' => $this->adapter,
            'displayProperties' => $this->displayProperties,
            'emptyText' => $this->emptyText,
            'icon' => $this->icon,
            'name' => $this->name,
            'overlayTitle' => $this->overlayTitle,
            'resourceKey' => $this->resourceKey,
        ];
    }
}
