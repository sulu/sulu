<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\CategoryBundle\Entity;

use Doctrine\Common\Collections\Collection;
use Sulu\Component\Persistence\Model\AuditableInterface;

/**
 * Interface for the extensible Category entity.
 */
interface CategoryInterface extends AuditableInterface
{
    public const RESOURCE_KEY = 'categories';

    public function setId(int $id): static;

    public function setLft(int $lft): static;

    public function getLft(): int;

    public function setRgt(int $rgt): static;

    public function getRgt(): int;

    public function setDepth(int $depth): static;

    public function getDepth(): int;

    public function getKey(): ?string;

    public function setKey(?string $key): static;

    public function setDefaultLocale(string $defaultLocale): static;

    public function getDefaultLocale(): string;

    public function getId(): int;

    /**
     * Check if entity is new (has not been persisted yet).
     */
    public function isNew(): bool;

    /**
     * Add translations.
     */
    public function addTranslation(CategoryTranslationInterface $translations): static;

    /**
     * Remove translations.
     */
    public function removeTranslation(CategoryTranslationInterface $translations): static;

    /**
     * @return Collection<int, CategoryTranslationInterface>
     */
    public function getTranslations(): Collection;

    /**
     * Get single translation by locale or null if does not exist.
     */
    public function findTranslationByLocale(?string $locale): ?CategoryTranslationInterface;

    /**
     * Add children.
     */
    public function addChild(self $child): static;

    /**
     * Remove children.
     */
    public function removeChild(self $child): static;

    /**
     * @return Collection<int, CategoryInterface>
     */
    public function getChildren(): Collection;

    public function setParent(?self $parent = null): static;

    public function getParent(): ?CategoryInterface;
}
