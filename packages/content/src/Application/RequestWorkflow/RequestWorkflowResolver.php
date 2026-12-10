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

namespace Sulu\Content\Application\RequestWorkflow;

use Sulu\Bundle\AdminBundle\Exception\MetadataNotFoundException;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\TypedFormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\MetadataProviderRegistry;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\TemplateInterface;

/**
 * The template tag `sulu_content.request_workflow` wins and `workflow="none"` opts out; untagged
 * content falls back to the `default` workflow when its `resources` cover the resource key.
 *
 * @internal
 */
final class RequestWorkflowResolver implements RequestWorkflowResolverInterface
{
    public const TEMPLATE_TAG = 'sulu_content.request_workflow';
    public const TEMPLATE_TAG_ATTRIBUTE = 'workflow';

    // The tag is structural, not translated, so the locale is irrelevant; 'en' is a fixed sentinel.
    private const METADATA_LOCALE_FALLBACK = 'en';

    public function __construct(
        private readonly RequestWorkflowRegistryInterface $registry,
        private readonly MetadataProviderRegistry $metadataProviderRegistry,
    ) {
    }

    /**
     * @template T of \Sulu\Content\Domain\Model\ContentRichEntityInterface
     *
     * @param DimensionContentInterface<T> $dimensionContent
     */
    public function resolveForContent(DimensionContentInterface $dimensionContent): ?RequestWorkflow
    {
        $resourceKey = $dimensionContent::getResourceKey();

        if (!$dimensionContent instanceof TemplateInterface) {
            return $this->fallback($resourceKey);
        }

        $templateKey = $dimensionContent->getTemplateKey();
        if (null === $templateKey || '' === $templateKey) {
            return $this->fallback($resourceKey);
        }

        return $this->resolveForTemplate($resourceKey, $dimensionContent::getTemplateType(), $templateKey);
    }

    public function resolveTemplateKeysWithWorkflow(string $resourceKey, string $templateType): array
    {
        $typed = $this->getTypedFormMetadata($templateType);
        if (null === $typed) {
            return [];
        }

        $templateKeys = [];
        foreach (\array_keys($typed->getForms()) as $templateKey) {
            if (null !== $this->resolveForTemplate($resourceKey, $templateType, $templateKey)) {
                $templateKeys[] = $templateKey;
            }
        }

        return $templateKeys;
    }

    public function resolveDefaultTemplateWithWorkflow(string $resourceKey, string $templateType): ?string
    {
        $defaultTemplateKey = $this->getTypedFormMetadata($templateType)?->getDefaultType();
        if (null === $defaultTemplateKey || null === $this->resolveForTemplate($resourceKey, $templateType, $defaultTemplateKey)) {
            return null;
        }

        return $defaultTemplateKey;
    }

    private function resolveForTemplate(string $resourceKey, string $templateType, string $templateKey): ?RequestWorkflow
    {
        $name = $this->readWorkflowNameFromTemplate($templateType, $templateKey);
        if (null === $name) {
            return $this->fallback($resourceKey);
        }

        if (RequestWorkflow::NONE_NAME === $name) {
            return null;
        }

        // Explicit assignment must resolve. A typo in a template tag should fail loudly
        // rather than silently fall back to the default workflow.
        return $this->registry->get($name);
    }

    private function fallback(string $resourceKey): ?RequestWorkflow
    {
        if (!$this->registry->has(RequestWorkflow::DEFAULT_NAME)) {
            return null;
        }

        $workflow = $this->registry->get(RequestWorkflow::DEFAULT_NAME);

        return $workflow->appliesToResource($resourceKey) ? $workflow : null;
    }

    private function getTypedFormMetadata(string $templateType): ?TypedFormMetadata
    {
        try {
            $typed = $this->metadataProviderRegistry
                ->getMetadataProvider('form')
                ->getMetadata($templateType, self::METADATA_LOCALE_FALLBACK, []);
        } catch (MetadataNotFoundException) {
            // No form metadata for this template type, so there is no tag to read. A wrong assignment
            // is still loud, because the registry throws on an unknown workflow name.
            return null;
        }

        return $typed instanceof TypedFormMetadata ? $typed : null;
    }

    private function readWorkflowNameFromTemplate(string $templateType, string $templateKey): ?string
    {
        $typed = $this->getTypedFormMetadata($templateType);
        if (null === $typed) {
            return null;
        }

        $form = $typed->getForms()[$templateKey] ?? null;
        if (!$form instanceof FormMetadata) {
            return null;
        }

        $tag = $form->getTagsByName(self::TEMPLATE_TAG)[0] ?? null;
        if (null === $tag) {
            return null;
        }

        $value = $tag->getAttribute(self::TEMPLATE_TAG_ATTRIBUTE);

        return \is_string($value) && '' !== $value ? $value : null;
    }
}
