<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Component\Rest\ListBuilder\Doctrine\FieldDescriptor;

use JMS\Serializer\Annotation\ExclusionPolicy;
use Sulu\Component\Rest\ListBuilder\FieldDescriptorInterface;

/**
 * This class defines the necessary information for a field to resolve it within a Doctrine Query for the ListBuilder.
 */
#[ExclusionPolicy('all')]
class DoctrineCaseFieldDescriptor extends AbstractDoctrineFieldDescriptor
{
    public function __construct(
        string $name,
        private readonly DoctrineDescriptor $case1,
        private readonly DoctrineDescriptor $case2,
        ?string $translation = null,
        string $visibility = FieldDescriptorInterface::VISIBILITY_YES,
        string $searchability = FieldDescriptorInterface::SEARCHABILITY_NEVER,
        string $type = '',
        bool $sortable = true,
        string $width = FieldDescriptorInterface::WIDTH_AUTO
    ) {
        parent::__construct(
            $name,
            $translation,
            $visibility,
            $searchability,
            $type,
            $sortable,
            $width
        );
    }

    public function getSelect()
    {
        return \sprintf(
            '(CASE WHEN %s IS NOT NULL THEN %s ELSE %s END)',
            $this->case1->getSelect(),
            $this->case1->getSelect(),
            $this->case2->getSelect()
        );
    }

    public function getSearch()
    {
        return \sprintf(
            'LOWER(%s) LIKE LOWER(:search) OR (%s IS NULL AND LOWER(%s) LIKE LOWER(:search))',
            $this->case1->getSelect(),
            $this->case1->getSelect(),
            $this->case2->getSelect()
        );
    }

    public function getJoins()
    {
        return \array_merge($this->case1->getJoins(), $this->case2->getJoins());
    }

    public function getCase1FieldDescriptor(): DoctrineFieldDescriptor
    {
        return $this->createFieldDescriptorFromCase($this->case1);
    }

    public function getCase2FieldDescriptor(): DoctrineFieldDescriptor
    {
        return $this->createFieldDescriptorFromCase($this->case2);
    }

    private function createFieldDescriptorFromCase(DoctrineDescriptor $case): DoctrineFieldDescriptor
    {
        return new DoctrineFieldDescriptor(
            $case->fieldName,
            $this->getName(),
            $case->entityName,
            $this->getTranslation(),
            $case->joins,
            $this->getVisibility(),
            $this->getSearchability(),
            $this->getType(),
            $this->getSortable(),
            $this->getWidth(),
        );
    }
}
