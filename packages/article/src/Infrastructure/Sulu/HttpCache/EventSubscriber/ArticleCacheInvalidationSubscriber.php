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

namespace Sulu\Article\Infrastructure\Sulu\HttpCache\EventSubscriber;

use Sulu\Article\Domain\Event\ArticleRemovedEvent;
use Sulu\Article\Domain\Event\ArticleWorkflowTransitionAppliedEvent;
use Sulu\Article\Domain\Model\ArticleDimensionContentInterface;
use Sulu\Article\Domain\Model\ArticleInterface;
use Sulu\Bundle\CategoryBundle\Entity\CategoryInterface;
use Sulu\Bundle\HttpCacheBundle\Cache\CacheManagerInterface;
use Sulu\Bundle\TagBundle\Tag\TagInterface;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Sulu\Component\Webspace\Webspace;
use Sulu\Content\Application\ContentAggregator\ContentAggregatorInterface;
use Sulu\Content\Domain\Exception\ContentNotFoundException;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Route\Application\Routing\Generator\RouteGeneratorInterface;
use Sulu\Route\Domain\Repository\RouteRepositoryInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * @internal No BC promise is given for this class. Create your own event subscriber or use the
 * Symfony DependencyInjection container to override this service.
 */
class ArticleCacheInvalidationSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ?CacheManagerInterface $cacheManager,
        private readonly RouteRepositoryInterface $routeRepository,
        private readonly ContentAggregatorInterface $contentAggregator,
        private readonly RouteGeneratorInterface $routeGenerator,
        private readonly WebspaceManagerInterface $webspaceManager
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ArticleWorkflowTransitionAppliedEvent::class => 'onWorkflowTransition',
            ArticleRemovedEvent::class => 'onArticleRemoved',
        ];
    }

    public function onWorkflowTransition(ArticleWorkflowTransitionAppliedEvent $event): void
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

        $article = $event->getArticle();

        $this->cacheManager->invalidateTag($article->getUuid());

        if (!$this->cacheManager->supportsTags()) {
            $this->invalidateArticlePaths($article, $event->getResourceLocale());
        }

        $this->invalidateArticleExcerpt($article, $event->getResourceLocale());
    }

    public function onArticleRemoved(ArticleRemovedEvent $event): void
    {
        if (!$this->cacheManager) {
            return;
        }

        $this->cacheManager->invalidateTag($event->getResourceId());
    }

    private function invalidateArticlePaths(ArticleInterface $article, ?string $locale): void
    {
        if (!$locale || !$this->cacheManager) {
            return;
        }

        $routes = $this->routeRepository->findBy([
            'resourceKey' => ArticleInterface::RESOURCE_KEY,
            'resourceId' => $article->getUuid(),
            'locale' => $locale,
        ]);

        /** @var Webspace $webspace */
        foreach ($this->webspaceManager->getWebspaceCollection() as $webspace) {
            if (null === $webspace->getLocalization($locale)) {
                continue;
            }

            $webspaceKey = $webspace->getKey();

            foreach ($routes as $route) {
                $url = $this->routeGenerator->generate(
                    $route->getSlug(),
                    $route->getLocale(),
                    $webspaceKey,
                    UrlGeneratorInterface::ABSOLUTE_URL
                );

                $this->cacheManager->invalidatePath($url);
            }
        }
    }

    private function invalidateArticleExcerpt(ArticleInterface $article, ?string $locale): void
    {
        if (!$locale || !$this->cacheManager) {
            return;
        }

        try {
            /** @var ArticleDimensionContentInterface $dimensionContent */
            $dimensionContent = $this->contentAggregator->aggregate($article, [
                'locale' => $locale,
                'stage' => DimensionContentInterface::STAGE_LIVE,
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
}
