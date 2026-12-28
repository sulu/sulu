<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\CategoryBundle\Content\Types;

use Sulu\Bundle\CategoryBundle\Category\CategoryManagerInterface;
use Sulu\Bundle\CategoryBundle\Entity\CategoryInterface;
use Sulu\Bundle\ReferenceBundle\Application\Collector\ReferenceCollectorInterface;
use Sulu\Bundle\ReferenceBundle\Infrastructure\Sulu\ContentType\ReferenceContentTypeInterface;
use Sulu\Component\Content\Compat\PropertyInterface;
use Sulu\Component\Content\ContentTypeExportInterface;
use Sulu\Component\Content\SimpleContentType;

class SingleCategorySelection extends SimpleContentType implements ContentTypeExportInterface, ReferenceContentTypeInterface
{
    public function __construct(private CategoryManagerInterface $categoryManager)
    {
        parent::__construct('single_category_selection');
    }

    public function getContentData(PropertyInterface $property)
    {
        $id = $property->getValue();
        if (!$id) {
            return null;
        }

        $entity = $this->categoryManager->findById($id);
        $category = $this->categoryManager->getApiObject($entity, $property->getStructure()->getLanguageCode());

        return $category->toArray();
    }

    public function getReferences(PropertyInterface $property, ReferenceCollectorInterface $referenceCollector, string $propertyPrefix = ''): void
    {
        $id = $property->getValue();
        if ((!\is_int($id) && !\is_string($id)) || '' === (string) $id) {
            return;
        }

        $referenceCollector->addReference(
            CategoryInterface::RESOURCE_KEY,
            (string) $id,
            $propertyPrefix . $property->getName()
        );
    }
}
