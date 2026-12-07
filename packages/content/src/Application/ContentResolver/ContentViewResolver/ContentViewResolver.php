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

namespace Sulu\Content\Application\ContentResolver\ContentViewResolver;

use Sulu\Content\Application\ContentResolver\ResolvableResourceQueue\ResolvableResourceQueueProcessorInterface;
use Sulu\Content\Application\ContentResolver\Resolver\ResolverInterface;
use Sulu\Content\Application\ContentResolver\Value\ContentView;
use Sulu\Content\Application\ContentResolver\Value\ResolvableInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;

/**
 * @internal This service is intended for internal use only within the package/library.
 * Modifying or depending on this service may result in unexpected behavior and is not supported.
 */
class ContentViewResolver implements ContentViewResolverInterface
{
    /**
     * @param iterable<string, ResolverInterface> $contentResolvers
     */
    public function __construct(
        private readonly ResolvableResourceQueueProcessorInterface $resolvableResourceQueueProcessor,
        private readonly iterable $contentResolvers
    ) {
    }

    /**
     * @param array<string, string>|null $properties
     */
    public function getContentViews(DimensionContentInterface $dimensionContent, ?array $properties = null): array
    {
        $contentViews = [];

        /**
         * @var string $resolverKey
         * @var ResolverInterface $contentResolver
         */
        foreach ($this->contentResolvers as $resolverKey => $contentResolver) {
            $contentView = $contentResolver->resolve($dimensionContent, $properties);

            if (!$contentView instanceof ContentView) {
                continue;
            }

            $contentViews[$resolverKey] = $contentView;
        }

        return $contentViews;
    }

    /**
     * @param ContentView[] $contentViews
     * @param array<int, array<string, array<int, array<string|int, array<string, ResolvableInterface>>>>> &$priorityQueue Reference to the priority queue
     *
     * @return array{
     *     content: array<string, mixed>,
     *     view: array<string, mixed>,
     *     resolvableResources: array<int, array<string, array<int, array<string|int, array<string, ResolvableInterface>>>>>,
     * }
     */
    public function resolveContentViews(array $contentViews, int $depth, array &$priorityQueue = []): array
    {
        $content = [];
        $view = [];

        $resolvableResources = [];
        foreach ($contentViews as $name => $contentView) {
            $result = $this->resolveContentView($contentView, (string) $name, $depth, $priorityQueue);
            $content = \array_merge($content, $result['content']);
            $view = \array_merge($view, $result['view']);
            // the accumulated resources go first, so the queue keeps the declaration order
            $resolvableResources = $this->resolvableResourceQueueProcessor->mergeResolvableResources(
                $result['resolvableResources'],
                $resolvableResources
            );
        }

        return [
            'content' => $content,
            'view' => $view,
            'resolvableResources' => $resolvableResources,
            'depth' => $depth,
        ];
    }

    /**
     * @param array<int, array<string, array<int, array<string|int, array<string, ResolvableInterface>>>>> &$priorityQueue Reference to the priority queue
     *
     * @return array{
     *     content: array<string, mixed>,
     *     view: array<string, mixed>,
     *     resolvableResources: array<int, array<string, array<int, array<string|int, array<string, ResolvableInterface>>>>>
     * }
     */
    public function resolveContentView(ContentView $contentView, string $name, int $depth, array &$priorityQueue = []): array
    {
        $content = $contentView->getContent();
        $view = $contentView->getView();

        $result = [
            'content' => [],
            'view' => [],
            'resolvableResources' => [],
            'depth' => $depth,
        ];

        if (\is_array($content)) {
            if (\count(\array_filter($content, fn ($entry) => $entry instanceof ContentView)) === \count($content)) {
                /** @var ContentView[] $content */
                // resolve array of content views
                $resolvedContentViews = $this->resolveContentViews($content, $depth, $priorityQueue);
                $result['content'][$name] = $resolvedContentViews['content'];

                // when content is empty (e.g. smart content with zero matches) keep the outer
                // view so filter metadata such as tags/categories/total stays exposed; otherwise
                // the per-item resolved views take over (selection lists)
                if ([] === $content) {
                    $result['view'][$name] = $view;
                    $resolvableResources = $resolvedContentViews['resolvableResources'];
                    $this->collectViewResolvables($result['view'][$name], $depth, $resolvableResources);
                    $result['resolvableResources'] = $resolvableResources;

                    return $result;
                }

                $result['view'][$name] = $resolvedContentViews['view'];
                $result['resolvableResources'] = $this->resolvableResourceQueueProcessor->mergeResolvableResources(
                    $result['resolvableResources'],
                    $resolvedContentViews['resolvableResources']
                );

                return $result;
            }

            $resolvableResources = [];
            foreach ($content as $key => $entry) {
                // resolve array of mixed content
                if ($entry instanceof ContentView) {
                    $resolvedContentView = $this->resolveContentView($entry, $key, $depth, $priorityQueue);
                    $result['content'][$name] = \array_merge($result['content'][$name] ?? [], $resolvedContentView['content']);
                    $result['view'][$name] = \array_merge($result['view'][$name] ?? [], $resolvedContentView['view']);
                    $resolvableResources = $this->resolvableResourceQueueProcessor->mergeResolvableResources(
                        $resolvedContentView['resolvableResources'],
                        $resolvableResources
                    );

                    continue;
                }

                if ($entry instanceof ResolvableInterface) {
                    $resolvableResources[$entry->getPriority()][$entry->getResourceLoaderKey()][$depth][$entry->getId()][$entry->getMetadataIdentifier()] = $entry;
                }

                $result['content'][$name][$key] = $entry;
                if (isset($view[$key])) {
                    $result['view'][$name][$key] = $view[$key];
                }
            }

            // Root view provides the base; per-key sub-item views take precedence on collision
            $result['view'][$name] = \array_merge($view, $result['view'][$name] ?? []);

            $this->collectViewResolvables($result['view'][$name], $depth, $resolvableResources);

            $result['resolvableResources'] = $resolvableResources;

            return $result;
        }

        if ($content instanceof ResolvableInterface) {
            // @phpstan-ignore-next-line
            $result['resolvableResources'][$content->getPriority()][$content->getResourceLoaderKey()][$depth][$content->getId()][$content->getMetadataIdentifier()] = $content;
        }

        $result['content'][$name] = $content;
        $result['view'][$name] = $view;

        $this->collectViewResolvables($result['view'][$name], $depth, $result['resolvableResources']);

        return $result;
    }

    /**
     * @param array<int, array<string, array<int, array<string|int, array<string, ResolvableInterface>>>>> &$resolvableResources
     */
    private function collectViewResolvables(mixed $view, int $depth, array &$resolvableResources): void
    {
        if (!\is_array($view)) {
            return;
        }

        foreach ($view as $entry) {
            if ($entry instanceof ResolvableInterface) {
                $resolvableResources[$entry->getPriority()][$entry->getResourceLoaderKey()][$depth][$entry->getId()][$entry->getMetadataIdentifier()] = $entry;
                continue;
            }

            if (\is_array($entry)) {
                $this->collectViewResolvables($entry, $depth, $resolvableResources);
            }
        }
    }
}
