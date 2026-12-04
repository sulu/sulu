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

namespace Sulu\Bundle\AdminBundle\Tests\Unit\Metadata\FormMetadata;

use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\GlobalBlocksTypedFormMetadataVisitor;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SectionMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\TagMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\TypedFormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\MetadataProviderInterface;
use Sulu\Bundle\AdminBundle\Metadata\MetadataProviderRegistry;
use Sulu\Bundle\AdminBundle\Metadata\SchemaMetadata\SchemaMetadata;
use Symfony\Component\DependencyInjection\Container;

class GlobalBlocksTypedFormMetadataVisitorTest extends TestCase
{
    use ProphecyTrait;

    /**
     * @var ObjectProphecy<MetadataProviderInterface>
     */
    private ObjectProphecy $metadataProviderProphecy;
    private GlobalBlocksTypedFormMetadataVisitor $globalBlocksTypedFormMetadataVisitor;

    protected function setUp(): void
    {
        $this->metadataProviderProphecy = $this->prophesize(MetadataProviderInterface::class);

        $container = new Container();
        $container->set('form', $this->metadataProviderProphecy->reveal());
        $metadataProviderRegistry = new MetadataProviderRegistry($container);

        $this->globalBlocksTypedFormMetadataVisitor = new GlobalBlocksTypedFormMetadataVisitor(
            $metadataProviderRegistry
        );
    }

    public function testDefinitionIsAddedForGlobalBlock(): void
    {
        $locale = 'en';
        $globalBlockName = 'test_block';

        $formMetadata = new TypedFormMetadata();

        $formTypeMetadata = new FormMetadata();
        $formTypeMetadata->setSchema(new SchemaMetadata());
        $formMetadata->addForm('test', $formTypeMetadata);

        $sectionMetadata = new SectionMetadata('test1');
        $formTypeMetadata->addItem($sectionMetadata);

        $fieldMetadata = new FieldMetadata('test2');
        $formTypeMetadata->addItem($fieldMetadata);

        $fieldTag = new TagMetadata();
        $fieldTag->setName('sulu.global_block');
        $fieldTag->setAttributes(['global_block' => $globalBlockName]);

        $fieldType1 = new FormMetadata();
        $fieldType1->setKey('test3');
        $fieldType1->addTag($fieldTag);
        $fieldMetadata->addType($fieldType1);

        $fieldType2 = new FormMetadata();
        $fieldType2->setKey('test4');
        $fieldMetadata->addType($fieldType2);

        $globalBlockFormMetadata = new TypedFormMetadata();
        $globalBlockFormTypeMetadata = new FormMetadata();
        $globalBlockFormMetadata->addForm($globalBlockName, $globalBlockFormTypeMetadata);

        $globalBlockFormTypeMetadata->setSchema(new SchemaMetadata());
        $globalBlockFormTypeMetadata->setKey($globalBlockName);
        $globalBlockFormTypeMetadata->setTitles(['en' => 'Test Block Title']);

        $this->metadataProviderProphecy->getMetadata('block', $locale, [
            'ignore_global_blocks' => true,
        ])->shouldBeCalledTimes(1)->willReturn($globalBlockFormMetadata);

        // Simulate visiting the TypedFormMetadata with a FieldMetadata that has a global block tag
        $this->globalBlocksTypedFormMetadataVisitor->visitTypedFormMetadata(
            $formMetadata,
            'key',
            $locale,
        );

        $definitions = $formTypeMetadata->getSchema()->toJsonSchema()['definitions'] ?? [];
        $this->assertSame(
            [
                $globalBlockName => [
                    'type' => ['number', 'string', 'boolean', 'object', 'array', 'null'],
                ],
            ],
            $definitions
        );

        $this->assertSame('Test Block Title', $fieldType1->getTitle($locale));
    }

    public function testDefinitionIsAddedInFormDataForGlobalBlock(): void
    {
        $locale = 'en';
        $globalBlockName = 'test_block';

        $formMetadata = new FormMetadata();
        $formMetadata->setKey('test');

        $sectionMetadata = new SectionMetadata('test1');
        $formMetadata->addItem($sectionMetadata);

        $fieldMetadata = new FieldMetadata('test2');
        $formMetadata->addItem($fieldMetadata);

        $fieldTag = new TagMetadata();
        $fieldTag->setName('sulu.global_block');
        $fieldTag->setAttributes(['global_block' => $globalBlockName]);

        $fieldType1 = new FormMetadata();
        $fieldType1->setKey('test3');
        $fieldType1->addTag($fieldTag);
        $fieldMetadata->addType($fieldType1);

        $fieldType2 = new FormMetadata();
        $fieldType2->setKey('test4');
        $fieldMetadata->addType($fieldType2);

        $globalBlockFormMetadata = new TypedFormMetadata();
        $globalBlockFormTypeMetadata = new FormMetadata();
        $globalBlockFormMetadata->addForm($globalBlockName, $globalBlockFormTypeMetadata);

        $globalBlockFormTypeMetadata->setKey($globalBlockName);
        $globalBlockFormTypeMetadata->setTitles(['en' => 'Test Block Title']);

        $this->metadataProviderProphecy->getMetadata('block', $locale, [
            'ignore_global_blocks' => true,
        ])->shouldBeCalledTimes(1)->willReturn($globalBlockFormMetadata);

        // Simulate visiting the TypedFormMetadata with a FieldMetadata that has a global block tag
        $this->globalBlocksTypedFormMetadataVisitor->visitFormMetadata(
            $formMetadata,
            $locale,
        );

        $definitions = $formMetadata->getSchema()->toJsonSchema()['definitions'] ?? [];
        $this->assertSame(
            [
                $globalBlockName => [
                    'type' => ['number', 'string', 'boolean', 'object', 'array', 'null'],
                ],
            ],
            $definitions
        );

        $this->assertSame('Test Block Title', $fieldType1->getTitle($locale));
    }

    public function testDefinitionIgnore(): void
    {
        $locale = 'en';
        $globalBlockName = 'test_block';

        $formMetadata = new TypedFormMetadata();

        $formTypeMetadata = new FormMetadata();
        $formMetadata->addForm('test', $formTypeMetadata);

        $sectionMetadata = new SectionMetadata('test1');
        $formTypeMetadata->addItem($sectionMetadata);

        $fieldMetadata = new FieldMetadata('test2');
        $formTypeMetadata->addItem($fieldMetadata);

        $fieldTag = new TagMetadata();
        $fieldTag->setName('sulu.global_block');
        $fieldTag->setAttributes(['global_block' => $globalBlockName]);

        $fieldType1 = new FormMetadata();
        $fieldType1->setKey('test3');
        $fieldType1->addTag($fieldTag);
        $fieldMetadata->addType($fieldType1);

        $fieldType2 = new FormMetadata();
        $fieldType2->setKey('test4');
        $fieldMetadata->addType($fieldType2);

        $globalBlockFormMetadata = new TypedFormMetadata();
        $globalBlockFormTypeMetadata = new FormMetadata();
        $globalBlockFormMetadata->addForm($globalBlockName, $globalBlockFormTypeMetadata);

        $globalBlockFormTypeMetadata->setKey($globalBlockName);
        $globalBlockFormTypeMetadata->setTitles(['en' => 'Test Block Title']);

        $this->metadataProviderProphecy->getMetadata('block', $locale, [
            'ignore_global_blocks' => true,
        ])->shouldNotBeCalled();

        // Simulate visiting the TypedFormMetadata with a FieldMetadata that has a global block tag
        $this->globalBlocksTypedFormMetadataVisitor->visitTypedFormMetadata(
            $formMetadata,
            'key',
            $locale,
            ['ignore_global_blocks' => true],
        );
    }

    public function testReset(): void
    {
        $fieldTag = new TagMetadata();
        $fieldTag->setName('sulu.global_block');
        $fieldTag->setAttributes(['global_block' => 'test_block']);

        $fieldType = new FormMetadata();
        $fieldType->setKey('test');
        $fieldType->addTag($fieldTag);

        $fieldMetadata = new FieldMetadata('blocks');
        $fieldMetadata->addType($fieldType);

        $formMetadata = new FormMetadata();
        $formMetadata->setKey('test');
        $formMetadata->setSchema(new SchemaMetadata());
        $formMetadata->addItem($fieldMetadata);

        $globalBlockFormTypeMetadata = new FormMetadata();
        $globalBlockFormTypeMetadata->setKey('test_block');
        $globalBlockFormTypeMetadata->setSchema(new SchemaMetadata());
        $globalBlockFormMetadata = new TypedFormMetadata();
        $globalBlockFormMetadata->addForm('test_block', $globalBlockFormTypeMetadata);

        $this->metadataProviderProphecy->getMetadata('block', 'en', ['ignore_global_blocks' => true])
            ->shouldBeCalledTimes(2)
            ->willReturn($globalBlockFormMetadata);

        $this->globalBlocksTypedFormMetadataVisitor->visitFormMetadata($formMetadata, 'en');
        $this->globalBlocksTypedFormMetadataVisitor->reset();
        $this->globalBlocksTypedFormMetadataVisitor->visitFormMetadata($formMetadata, 'en');
    }
}
