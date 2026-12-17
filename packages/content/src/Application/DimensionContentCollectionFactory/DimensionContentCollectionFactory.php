<?php

declare(strict_types=1);

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Content\Application\DimensionContentCollectionFactory;

use Doctrine\Common\Collections\ArrayCollection;
use Sulu\Content\Application\ContentDataMapper\ContentDataMapperInterface;
use Sulu\Content\Application\ContentMetadataInspector\ContentMetadataInspectorInterface;
use Sulu\Content\Domain\Factory\DimensionContentCollectionFactoryInterface;
use Sulu\Content\Domain\Model\ContentRichEntityInterface;
use Sulu\Content\Domain\Model\DimensionContentCollection;
use Sulu\Content\Domain\Model\DimensionContentCollectionInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Symfony\Component\PropertyAccess\PropertyAccessor;

class DimensionContentCollectionFactory implements DimensionContentCollectionFactoryInterface
{
    public function __construct(
        private readonly ContentMetadataInspectorInterface $contentMetadataInspector,
        private readonly ContentDataMapperInterface $contentDataMapper,
        private readonly PropertyAccessor $propertyAccessor,
    ) {
    }

    /**
     * @template T of DimensionContentInterface
     *
     * @param ContentRichEntityInterface<T> $contentRichEntity
     *
     * @return DimensionContentCollectionInterface<T>
     */
    public function create(
        ContentRichEntityInterface $contentRichEntity,
        array $dimensionAttributes,
        array $data
    ): DimensionContentCollectionInterface {
        /** @var class-string<T> $dimensionContentClass */
        $dimensionContentClass = $this->contentMetadataInspector->getDimensionContentClass($contentRichEntity::class);
        $dimensionAttributes = $dimensionContentClass::getEffectiveDimensionAttributes($dimensionAttributes);

        $dimensionContentCollection = new DimensionContentCollection(
            $contentRichEntity->getDimensionContents(),
            $dimensionAttributes,
            $dimensionContentClass
        );

        $unlocalizedAttributes = $dimensionAttributes;
        $unlocalizedAttributes['locale'] = null;

        $unlocalizedDimensionContent = $dimensionContentCollection->getDimensionContent($unlocalizedAttributes);
        if (!$unlocalizedDimensionContent) {
            $unlocalizedDimensionContent = $this->createContentDimension(
                $contentRichEntity,
                $unlocalizedAttributes
            );
        }

        $localizedDimensionContent = null;
        /** @var string|null $locale */
        $locale = $dimensionAttributes['locale'] ?? null;
        if ($locale) {
            $localizedDimensionContent = $dimensionContentCollection->getDimensionContent($dimensionAttributes);

            if (!$localizedDimensionContent) {
                $localizedDimensionContent = $this->createContentDimension(
                    $contentRichEntity,
                    $dimensionAttributes
                );

                $unlocalizedDimensionContent->addAvailableLocale($locale);

                if (!$unlocalizedDimensionContent->getGhostLocale()) {
                    $unlocalizedDimensionContent->setGhostLocale($locale);
                }
            }
        }

        $dimensionContentCollection = new DimensionContentCollection(
            new ArrayCollection(\array_filter([
                $unlocalizedDimensionContent,
                $localizedDimensionContent,
            ])),
            $dimensionAttributes,
            $dimensionContentCollection->getDimensionContentClass()
        );

        $this->contentDataMapper->map($dimensionContentCollection, $dimensionAttributes, $data);

        return $dimensionContentCollection;
    }

    /**
     * @template T of DimensionContentInterface
     *
     * @param ContentRichEntityInterface<T> $contentRichEntity
     * @param mixed[] $attributes
     *
     * @return T
     */
    private function createContentDimension(
        ContentRichEntityInterface $contentRichEntity,
        array $attributes
    ): DimensionContentInterface {
        $dimensionContent = $contentRichEntity->createDimensionContent();

        foreach ($attributes as $attributeName => $attributeValue) {
            $this->propertyAccessor->setValue($dimensionContent, $attributeName, $attributeValue);
        }

        $contentRichEntity->addDimensionContent($dimensionContent);

        return $dimensionContent;
    }
}
