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

namespace Sulu\Snippet\Infrastructure\Sulu\HttpCache\EventSubscriber;

use Sulu\Bundle\CategoryBundle\Entity\CategoryInterface;
use Sulu\Bundle\HttpCacheBundle\Cache\CacheManagerInterface;
use Sulu\Bundle\TagBundle\Tag\TagInterface;
use Sulu\Content\Application\ContentAggregator\ContentAggregatorInterface;
use Sulu\Content\Domain\Exception\ContentNotFoundException;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Snippet\Domain\Event\SnippetRemovedEvent;
use Sulu\Snippet\Domain\Event\SnippetTranslationRemovedEvent;
use Sulu\Snippet\Domain\Event\SnippetWorkflowTransitionAppliedEvent;
use Sulu\Snippet\Domain\Model\SnippetAreaInterface;
use Sulu\Snippet\Domain\Model\SnippetDimensionContentInterface;
use Sulu\Snippet\Domain\Model\SnippetInterface;
use Sulu\Snippet\Domain\Repository\SnippetAreaRepositoryInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * @internal No BC promise is given for this class. Create your own event subscriber or use the
 * Symfony DependencyInjection container to override this service.
 */
class SnippetCacheInvalidationSubscriber implements EventSubscriberInterface
{
    /**
     * @param array<string, array{
     *     areaKey: string,
     *     template: string,
     *     cache-invalidation: bool
     * }> $areas
     */
    public function __construct(
        private ?CacheManagerInterface $cacheManager,
        private ContentAggregatorInterface $contentAggregator,
        private SnippetAreaRepositoryInterface $snippetAreaRepository,
        private array $areas
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            SnippetWorkflowTransitionAppliedEvent::class => 'onWorkflowTransition',
            SnippetRemovedEvent::class => 'onSnippetRemoved',
            SnippetTranslationRemovedEvent::class => 'onSnippetTranslationRemoved',
        ];
    }

    public function onWorkflowTransition(SnippetWorkflowTransitionAppliedEvent $event): void
    {
        if (!$this->cacheManager) {
            return;
        }

        if (!\in_array($event->getWorkflowTransitionName(), [
            WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH,
            WorkflowInterface::WORKFLOW_TRANSITION_UNPUBLISH,
        ])) {
            return;
        }

        $snippet = $event->getSnippet();
        $uuid = $snippet->getUuid();

        $this->cacheManager->invalidateTag($uuid);
        $this->invalidateSnippetExcerpt($snippet, $event->getResourceLocale());

        if (WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH === $event->getWorkflowTransitionName()) {
            $this->invalidateSnippetAreas($uuid);
        }
    }

    private function invalidateSnippetExcerpt(SnippetInterface $snippet, ?string $locale): void
    {
        if (!$locale || !$this->cacheManager) {
            return;
        }

        try {
            /** @var SnippetDimensionContentInterface $dimensionContent */
            $dimensionContent = $this->contentAggregator->aggregate($snippet, [
                'locale' => $locale,
                'stage' => 'live',
            ]);
        } catch (ContentNotFoundException) {
            return;
        }

        foreach ($dimensionContent->getExcerptTags() as $tag) {
            $this->cacheManager->invalidateReference(TagInterface::RESOURCE_KEY, (string) $tag->getId());
        }

        foreach ($dimensionContent->getExcerptCategoryIds() as $categoryId) {
            $this->cacheManager->invalidateReference(CategoryInterface::RESOURCE_KEY, (string) $categoryId);
        }
    }

    private function invalidateSnippetAreas(string $snippetUuid): void
    {
        if (!$this->cacheManager) {
            return;
        }

        $areaKeys = [];
        foreach ($this->snippetAreaRepository->findBy() as $snippetArea) {
            if ($snippetArea->getSnippet()?->getUuid() === $snippetUuid) {
                $areaKeys[$snippetArea->getAreaKey()] = $snippetArea->getAreaKey();
            }
        }

        foreach ($areaKeys as $areaKey) {
            $area = $this->areas[$areaKey] ?? null;

            if (null === $area || false === $area['cache-invalidation']) {
                continue;
            }

            $this->cacheManager->invalidateReference(SnippetAreaInterface::RESOURCE_KEY, $areaKey);
        }
    }

    public function onSnippetRemoved(SnippetRemovedEvent $event): void
    {
        if (!$this->cacheManager) {
            return;
        }

        $this->cacheManager->invalidateTag($event->getResourceId());
    }

    public function onSnippetTranslationRemoved(SnippetTranslationRemovedEvent $event): void
    {
        if (!$this->cacheManager) {
            return;
        }

        $this->cacheManager->invalidateTag($event->getResourceId());
    }
}
