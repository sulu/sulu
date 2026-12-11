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

namespace Sulu\Bundle\AdminBundle\Metadata\FormMetadata;

use Sulu\Bundle\AdminBundle\Metadata\MetadataProviderRegistry;
use Sulu\Bundle\AdminBundle\Metadata\SchemaMetadata\SchemaMetadataInterface;

/**
 * @internal this class is not part of the public API and may be changed or removed without further notice
 */
class GlobalBlocksTypedFormMetadataVisitor implements TypedFormMetadataVisitorInterface, FormMetadataVisitorInterface
{
    public function __construct(
        private MetadataProviderRegistry $metadataProviderRegistry,
    ) {
    }

    /**
     * @var array<string, TypedFormMetadata>
     */
    private array $globalBlocksMetadata = [];

    /**
     * Definitions each global block contributes (itself and the global blocks reachable through it), by locale and
     * name. A null value marks a block that is currently being expanded, which stops circular references.
     *
     * @var array<string, array<string, array<string, SchemaMetadataInterface>|null>>
     */
    private array $globalBlockDefinitions = [];

    public function visitTypedFormMetadata(
        TypedFormMetadata $formMetadata,
        string $key,
        string $locale,
        array $metadataOptions = [],
    ): void {
        if ($metadataOptions['ignore_global_blocks'] ?? false) {
            return;
        }

        foreach ($formMetadata->getForms() as $form) {
            $this->enhanceForm($form, $locale);
        }
    }

    private function enhanceForm(FormMetadata $form, string $locale): void
    {
        $definitions = [];
        $this->enhanceGlobalBlockTypes($form->getItems(), $locale, $definitions);

        $schema = $form->getSchema();
        foreach ($definitions as $name => $definition) {
            $schema->addDefinition($name, $definition);
        }
    }

    /**
     * @param ItemMetadata[] $items
     * @param array<string, SchemaMetadataInterface> $definitions
     */
    private function enhanceGlobalBlockTypes(array $items, string $locale, array &$definitions): void
    {
        foreach ($items as $item) {
            if ($item instanceof SectionMetadata) {
                $this->enhanceGlobalBlockTypes($item->getItems(), $locale, $definitions);

                continue;
            }

            if (!$item instanceof FieldMetadata) {
                continue;
            }

            foreach ($item->getTypes() as $type) {
                $globalBlockTag = $type->getTagsByName('sulu.global_block')[0] ?? null;
                if (!$globalBlockTag) {
                    $this->enhanceGlobalBlockTypes($type->getItems(), $locale, $definitions);

                    continue;
                }

                $globalBlockType = $globalBlockTag->getAttribute('global_block');
                \assert(\is_string($globalBlockType), 'The "global_block" attribute of the "sulu.global_block" tag must be a string' . \get_debug_type($globalBlockType) . ' given.');
                $blockMetadata = $this->getGlobalBlockMetadata($globalBlockType, $locale);
                if (!$blockMetadata) {
                    continue;
                }

                $type->setTitles($blockMetadata->getTitles());

                foreach ($this->getGlobalBlockDefinitions($globalBlockType, $blockMetadata, $locale) as $name => $definition) {
                    $definitions[$name] = $definition;
                }
            }
        }
    }

    /**
     * @return array<string, SchemaMetadataInterface>
     */
    private function getGlobalBlockDefinitions(string $name, FormMetadata $blockMetadata, string $locale): array
    {
        if (\array_key_exists($name, $this->globalBlockDefinitions[$locale] ?? [])) {
            return $this->globalBlockDefinitions[$locale][$name] ?? [];
        }

        $this->globalBlockDefinitions[$locale][$name] = null;

        $definitions = [$blockMetadata->getKey() => $blockMetadata->getSchema()];
        $this->enhanceGlobalBlockTypes($blockMetadata->getItems(), $locale, $definitions);

        return $this->globalBlockDefinitions[$locale][$name] = $definitions;
    }

    private function getGlobalBlockMetadata(string $name, string $locale): ?FormMetadata
    {
        if (!isset($this->globalBlocksMetadata[$locale])) {
            /** @var TypedFormMetadata $globalBlocksMetadata */
            $globalBlocksMetadata = $this->metadataProviderRegistry->getMetadataProvider('form')
                ->getMetadata('block', $locale, ['ignore_global_blocks' => true]);

            $this->globalBlocksMetadata[$locale] = $globalBlocksMetadata;
        }

        return $this->globalBlocksMetadata[$locale]->getForms()[$name] ?? null;
    }

    public function visitFormMetadata(FormMetadata $formMetadata, string $locale, array $metadataOptions = []): void
    {
        if ($metadataOptions['ignore_global_blocks'] ?? false) {
            return;
        }

        $this->enhanceForm($formMetadata, $locale);
    }
}
