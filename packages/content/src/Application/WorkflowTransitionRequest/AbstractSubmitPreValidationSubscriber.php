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

namespace Sulu\Content\Application\WorkflowTransitionRequest;

use Sulu\Content\Application\ContentMetadataInspector\ContentMetadataInspectorInterface;
use Sulu\Content\Application\RequestWorkflow\PreValidator\PreValidationCheckerInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestSubmittingEvent;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestPreValidationFailedException;
use Sulu\Content\Domain\Model\ContentRichEntityInterface;
use Sulu\Content\Domain\Model\DimensionContentCollection;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\ShadowInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Runs the pre-validators again when a created request is submitted, because the content can have
 * changed since the click that created it. The check runs ahead of the other listeners of the
 * event, so a red check leaves the request created and nothing stored.
 *
 * The content package does not know how a resource is loaded, so each package extends this class.
 *
 * @template T of DimensionContentInterface
 *
 * @internal this class is internal and should not be extended from or used in another context
 */
abstract class AbstractSubmitPreValidationSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly PreValidationCheckerInterface $preValidationChecker,
        private readonly ContentMetadataInspectorInterface $contentMetadataInspector,
    ) {
    }

    abstract protected function getResourceKey(): string;

    /**
     * Loads the entity with the draft and live dimensions of the locales, as the apply handlers do.
     *
     * @param string[] $locales
     *
     * @return ContentRichEntityInterface<T>|null
     */
    abstract protected function load(string $resourceId, array $locales): ?ContentRichEntityInterface;

    /**
     * @throws WorkflowTransitionRequestPreValidationFailedException
     */
    public function onSubmitting(WorkflowTransitionRequestSubmittingEvent $event): void
    {
        if ($this->getResourceKey() !== $event->getResourceKey()) {
            return;
        }

        $locale = $event->getLocale();

        $entity = $this->load($event->getResourceId(), [$locale]);
        if (null === $entity) {
            return;
        }

        // The shadow source and dependent locales are only known once this locale is loaded.
        $relatedLocales = $this->resolveRelatedLocales($entity, $locale);
        if ([] !== $relatedLocales) {
            $entity = $this->load($event->getResourceId(), [$locale, ...$relatedLocales]) ?? $entity;
        }

        $collection = new DimensionContentCollection(
            $entity->getDimensionContents(),
            ['locale' => $locale],
            $this->contentMetadataInspector->getDimensionContentClass($entity::class),
        );

        $draft = $collection->getDimensionContent($collection->getDimensionAttributes());
        if (null === $draft) {
            return;
        }

        $this->preValidationChecker->check($draft, $collection);
    }

    /**
     * @param ContentRichEntityInterface<T> $entity
     *
     * @return string[]
     */
    private function resolveRelatedLocales(ContentRichEntityInterface $entity, string $locale): array
    {
        foreach ($entity->getDimensionContents() as $dimensionContent) {
            if (DimensionContentInterface::STAGE_DRAFT !== $dimensionContent->getStage()
                || null !== $dimensionContent->getLocale()
                || !$dimensionContent instanceof ShadowInterface
            ) {
                continue;
            }

            $relatedLocales = $dimensionContent->getShadowLocalesForLocale($locale);
            $sourceLocale = ($dimensionContent->getShadowLocales() ?? [])[$locale] ?? null;
            if (null !== $sourceLocale) {
                $relatedLocales[] = $sourceLocale;
            }

            return \array_values(\array_unique($relatedLocales));
        }

        return [];
    }

    public static function getSubscribedEvents(): array
    {
        // Ahead of the listeners of bundles, which check the data of the form and may store their own.
        return [
            WorkflowTransitionRequestSubmittingEvent::class => ['onSubmitting', 100],
        ];
    }
}
