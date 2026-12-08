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
use Sulu\Bundle\MediaBundle\Entity\MediaInterface;
use Sulu\Component\Persistence\Model\AuditableInterface;

/**
 * Interface for the extensible CategoryTranslation entity.
 */
interface CategoryTranslationInterface extends AuditableInterface
{
    public function setTranslation(string $translation): static;

    public function getTranslation(): string;

    public function getDescription(): ?string;

    public function setDescription(?string $description): static;

    /**
     * @return MediaInterface[]
     */
    public function getMedias(): array;

    /**
     * @param MediaInterface[] $medias
     */
    public function setMedias(array $medias): static;

    public function setLocale(string $locale): static;

    public function getLocale(): string;

    public function getId(): int;

    public function setCategory(CategoryInterface $category): static;

    public function getCategory(): CategoryInterface;

    public function addKeyword(KeywordInterface $keyword): static;

    public function removeKeyword(KeywordInterface $keyword): static;

    /**
     * @return Collection<int, KeywordInterface>
     */
    public function getKeywords(): Collection;

    /**
     * Returns true if given keyword already linked with the category.
     */
    public function hasKeyword(KeywordInterface $keyword): bool;
}
