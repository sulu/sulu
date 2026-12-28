<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\ContactBundle\Content\Types;

use Sulu\Bundle\ContactBundle\Entity\ContactInterface;
use Sulu\Bundle\ContactBundle\Entity\ContactRepositoryInterface;
use Sulu\Bundle\ReferenceBundle\Application\Collector\ReferenceCollectorInterface;
use Sulu\Bundle\ReferenceBundle\Infrastructure\Sulu\ContentType\ReferenceContentTypeInterface;
use Sulu\Bundle\WebsiteBundle\ReferenceStore\ReferenceStoreInterface;
use Sulu\Component\Content\Compat\PropertyInterface;
use Sulu\Component\Content\PreResolvableContentTypeInterface;
use Sulu\Component\Content\SimpleContentType;

class SingleContactSelection extends SimpleContentType implements PreResolvableContentTypeInterface, ReferenceContentTypeInterface
{
    /**
     * @var ContactRepositoryInterface
     */
    protected $contactRepository;

    public function __construct(
        ContactRepositoryInterface $contactRepository,
        private ReferenceStoreInterface $contactReferenceStore
    ) {
        $this->contactRepository = $contactRepository;

        parent::__construct('SingleContact');
    }

    public function getContentData(PropertyInterface $property): ?ContactInterface
    {
        $id = $property->getValue();

        if (!$id) {
            return null;
        }

        return $this->contactRepository->findById($id);
    }

    public function preResolve(PropertyInterface $property)
    {
        $id = $property->getValue();
        if (!$id) {
            return;
        }

        $this->contactReferenceStore->add($id);
    }

    public function getReferences(PropertyInterface $property, ReferenceCollectorInterface $referenceCollector, string $propertyPrefix = ''): void
    {
        $id = $property->getValue();
        if ((!\is_int($id) && !\is_string($id)) || '' === (string) $id) {
            return;
        }

        $referenceCollector->addReference(
            ContactInterface::RESOURCE_KEY,
            (string) $id,
            $propertyPrefix . $property->getName()
        );
    }
}
