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

class FieldMetadata extends ItemMetadata
{
    /**
     * @var OptionMetadata[]
     */
    protected $options = [];

    /**
     * @var array<string, FormMetadata>
     */
    protected $types = [];

    /**
     * @var string|null
     */
    protected $defaultType;

    /**
     * @var bool
     */
    protected $required = false;

    /**
     * @var bool
     */
    protected $multilingual;

    /**
     * @var null|int
     */
    protected $spaceAfter;

    /**
     * @var null|int
     */
    protected $minOccurs;

    /**
     * @var null|int
     */
    protected $maxOccurs;

    /**
     * @var string
     */
    protected $onInvalid;

    /**
     * @var TagMetadata[]
     */
    protected $tags = [];

    public function setType(string $type): void
    {
        $this->type = $type;
    }

    /**
     * @return array<OptionMetadata>
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    public function addOption(OptionMetadata $option): void
    {
        $name = $option->getName();
        $this->options[\is_int($name) ? $name : ((string) $name)] = $option;
    }

    public function findOption(string $name): ?OptionMetadata
    {
        return $this->options[$name] ?? null;
    }

    public function getDefaultType(): ?string
    {
        return $this->defaultType;
    }

    public function setDefaultType(?string $defaultType): void
    {
        $this->defaultType = $defaultType;
    }

    /**
     * @return array<string, FormMetadata>
     */
    public function getTypes(): array
    {
        return $this->types;
    }

    public function addType(FormMetadata $type): void
    {
        $this->types[$type->getKey()] = $type;
    }

    public function removeType(string $type): void
    {
        unset($this->types[$type]);
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    public function setRequired(bool $required): void
    {
        $this->required = $required;
    }

    public function isMultilingual(): bool
    {
        return $this->multilingual;
    }

    public function setMultilingual(bool $multilingual): void
    {
        $this->multilingual = $multilingual;
    }

    public function getSpaceAfter(): ?int
    {
        return $this->spaceAfter;
    }

    public function setSpaceAfter(?int $spaceAfter = null): void
    {
        if (0 === \func_num_args()) {
            @trigger_deprecation('sulu/sulu', '3.1', \sprintf('Calling %s() without an argument is deprecated, pass null explicitly instead.', __METHOD__));
        }

        $this->spaceAfter = $spaceAfter;
    }

    public function setMinOccurs(?int $minOccurs = null): void
    {
        if (0 === \func_num_args()) {
            @trigger_deprecation('sulu/sulu', '3.1', \sprintf('Calling %s() without an argument is deprecated, pass null explicitly instead.', __METHOD__));
        }

        $this->minOccurs = $minOccurs;
    }

    public function getMinOccurs(): ?int
    {
        return $this->minOccurs;
    }

    public function setMaxOccurs(?int $maxOccurs = null): void
    {
        if (0 === \func_num_args()) {
            @trigger_deprecation('sulu/sulu', '3.1', \sprintf('Calling %s() without an argument is deprecated, pass null explicitly instead.', __METHOD__));
        }

        $this->maxOccurs = $maxOccurs;
    }

    public function getMaxOccurs(): ?int
    {
        return $this->maxOccurs;
    }

    public function setOnInvalid(?string $onInvalid = null): void
    {
        if (0 === \func_num_args()) {
            @trigger_deprecation('sulu/sulu', '3.1', \sprintf('Calling %s() without an argument is deprecated, pass null explicitly instead.', __METHOD__));
        }

        $this->onInvalid = $onInvalid;
    }

    public function getOnInvalid(): ?string
    {
        return $this->onInvalid;
    }

    /**
     * @return array<TagMetadata>
     */
    public function getTags(): array
    {
        return $this->tags;
    }

    public function hasTag(string $name): bool
    {
        foreach ($this->tags as $tag) {
            if ($tag->getName() === $name) {
                return true;
            }
        }

        return false;
    }

    public function addTag(TagMetadata $tag): void
    {
        $this->tags[] = $tag;
    }

    /**
     * @param TagMetadata[] $tags
     */
    public function setTags(array $tags): void
    {
        $this->tags = $tags;
    }
}
