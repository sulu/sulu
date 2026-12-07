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

    public function testGlobalBlockMetadataIsCachedPerLocale(): void
    {
        $createRoot = function(string $globalBlockName, ?FormMetadata &$type): TypedFormMetadata {
            $typedFormMetadata = new TypedFormMetadata();
            $form = new FormMetadata();
            $form->setSchema(new SchemaMetadata());
            $typedFormMetadata->addForm('test', $form);

            $field = new FieldMetadata('field');
            $form->addItem($field);

            $tag = new TagMetadata();
            $tag->setName('sulu.global_block');
            $tag->setAttributes(['global_block' => $globalBlockName]);

            $type = new FormMetadata();
            $type->setKey('type');
            $type->addTag($tag);
            $field->addType($type);

            return $typedFormMetadata;
        };

        foreach (['en' => 'English title', 'de' => 'Deutscher Titel'] as $locale => $title) {
            $globalBlocks = new TypedFormMetadata();
            $globalBlock = new FormMetadata();
            $globalBlock->setKey('test_block');
            $globalBlock->setSchema(new SchemaMetadata());
            $globalBlock->setTitles([$locale => $title]);
            $globalBlocks->addForm('test_block', $globalBlock);

            $this->metadataProviderProphecy->getMetadata('block', $locale, [
                'ignore_global_blocks' => true,
            ])->shouldBeCalledTimes(1)->willReturn($globalBlocks);
        }

        $enType = null;
        $this->globalBlocksTypedFormMetadataVisitor->visitTypedFormMetadata($createRoot('test_block', $enType), 'key', 'en');
        $deType = null;
        $this->globalBlocksTypedFormMetadataVisitor->visitTypedFormMetadata($createRoot('test_block', $deType), 'key', 'de');

        $this->assertSame('English title', $enType->getTitle('en'));
        $this->assertSame('Deutscher Titel', $deType->getTitle('de'));
    }

    public function testNestedGlobalBlockIsOnlyExpandedOnce(): void
    {
        $createReference = function(string $name): FormMetadata {
            $tag = new TagMetadata();
            $tag->setName('sulu.global_block');
            $tag->setAttributes(['global_block' => $name]);

            $type = new FormMetadata();
            $type->setKey('ref_' . $name);
            $type->addTag($tag);

            return $type;
        };

        $nestedBlock = new class() extends FormMetadata {
            public int $getItemsCalls = 0;

            public function getItems(): array
            {
                ++$this->getItemsCalls;

                return parent::getItems();
            }
        };
        $nestedBlock->setKey('nested_block');
        $nestedBlock->setSchema(new SchemaMetadata());
        $nestedBlock->setTitles(['en' => 'Nested']);

        $outerBlock = new FormMetadata();
        $outerBlock->setKey('outer_block');
        $outerBlock->setSchema(new SchemaMetadata());
        $outerBlock->setTitles(['en' => 'Outer']);
        $outerField = new FieldMetadata('blocks');
        $outerField->addType($createReference('nested_block'));
        $outerBlock->addItem($outerField);

        $globalBlocks = new TypedFormMetadata();
        $globalBlocks->addForm('outer_block', $outerBlock);
        $globalBlocks->addForm('nested_block', $nestedBlock);

        $this->metadataProviderProphecy->getMetadata('block', 'en', [
            'ignore_global_blocks' => true,
        ])->shouldBeCalledTimes(1)->willReturn($globalBlocks);

        $forms = [];
        $typedFormMetadata = new TypedFormMetadata();
        foreach (['page_1', 'page_2', 'page_3'] as $key) {
            $form = new FormMetadata();
            $form->setSchema(new SchemaMetadata());
            $field = new FieldMetadata('content');
            $field->addType($createReference('outer_block'));
            $field->addType($createReference('nested_block'));
            $form->addItem($field);
            $typedFormMetadata->addForm($key, $form);
            $forms[] = $form;
        }

        $this->globalBlocksTypedFormMetadataVisitor->visitTypedFormMetadata($typedFormMetadata, 'key', 'en');

        $this->assertSame(1, $nestedBlock->getItemsCalls);
        foreach ($forms as $form) {
            $this->assertSame(
                ['outer_block', 'nested_block'],
                \array_keys($form->getSchema()->toJsonSchema()['definitions'] ?? [])
            );
        }
        $this->assertSame('Nested', $field->getTypes()['ref_nested_block']->getTitle('en'));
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
}
