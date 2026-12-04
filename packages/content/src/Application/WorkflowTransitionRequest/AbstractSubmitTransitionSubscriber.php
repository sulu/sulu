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
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestSubmittingEvent;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestNotCreatedException;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestPreValidationFailedException;
use Sulu\Content\Domain\Model\ContentRichEntityInterface;
use Sulu\Content\Domain\Model\DimensionContentCollection;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\ShadowInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Moves the content into review when its created request is submitted. The place of the content did
 * not change when the request was created, so a publish, an unpublish or a removed draft in between
 * can have left it where no transition to review exists.
 *
 * The transition runs the pre-validators again, because the content can have changed since the click.
 * It runs ahead of the other listeners of the event, so a red check leaves the request created and
 * the place unchanged.
 *
 * The content package does not know how a resource is loaded, so each package extends this class.
 *
 * @template T of DimensionContentInterface
 *
 * @internal this class is internal and should not be extended from or used in another context
 */
abstract class AbstractSubmitTransitionSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ContentWorkflowInterface $contentWorkflow,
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
     * @throws WorkflowTransitionRequestNotCreatedException when the content is gone or has no place to enter review from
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
            throw $this->createGoneException($event);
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
            throw $this->createGoneException($event);
        }

        $transitionName = match ($draft instanceof WorkflowInterface ? $draft->getWorkflowPlace() : null) {
            WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED => WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW,
            WorkflowInterface::WORKFLOW_PLACE_DRAFT => WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT,
            default => null,
        };
        if (null === $transitionName) {
            // The request stays created, the next click replaces it.
            throw new WorkflowTransitionRequestNotCreatedException(
                $event->getWorkflowTransitionRequest(),
                'The content changed its place since the request was created, so it cannot enter review.',
            );
        }

        $this->contentWorkflow->apply($entity, ['locale' => $locale], $transitionName);
    }

    /**
     * A request that opens for content that cannot enter review would lock nothing and review nothing.
     */
    private function createGoneException(WorkflowTransitionRequestSubmittingEvent $event): WorkflowTransitionRequestNotCreatedException
    {
        return new WorkflowTransitionRequestNotCreatedException(
            $event->getWorkflowTransitionRequest(),
            'The content of the request is gone, so it cannot enter review.',
        );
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
