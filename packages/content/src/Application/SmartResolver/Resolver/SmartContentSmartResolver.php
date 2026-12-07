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

namespace Sulu\Content\Application\SmartResolver\Resolver;

use Sulu\Bundle\AdminBundle\SmartContent\SmartContentProviderInterface;
use Sulu\Bundle\CategoryBundle\Entity\CategoryInterface;
use Sulu\Bundle\TagBundle\Tag\TagInterface;
use Sulu\Content\Application\ContentResolver\Value\ContentView;
use Sulu\Content\Application\ContentResolver\Value\ResolvableResource;
use Sulu\Content\Application\ContentResolver\Value\SmartResolvable;
use Sulu\Content\Application\ResourceLoader\Loader\RawResourceLoader;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * @phpstan-type SmartContentFilters array{
 *       categories: int[],
 *       categoryOperator: 'AND'|'OR',
 *       websiteCategories: string[],
 *       websiteCategoryOperator: 'AND'|'OR',
 *       tags: int[],
 *       tagOperator: 'AND'|'OR',
 *       websiteTags: string[],
 *       websiteTagOperator: 'AND'|'OR',
 *       types: string[],
 *       typesOperator: 'OR',
 *       templateKeys?: string[],
 *       locale: string,
 *       dataSource: string|null,
 *       limit: int|null,
 *       page: int,
 *       maxPerPage: int|null,
 *       includeSubFolders: bool,
 *       excludeDuplicates: bool,
 *       excluded?: (int|string)[],
 *       audienceTargeting?: bool,
 *       targetGroupId?: string,
 *       offset?: int,
 *   }
 */
class SmartContentSmartResolver implements SmartResolverInterface
{
    /**
     * @param ServiceLocator<SmartContentProviderInterface> $smartContentProviders
     */
    public function __construct(
        private readonly ServiceLocator $smartContentProviders,
    ) {
    }

    public function resolve(SmartResolvable $resolvable, ?string $locale = null): ContentView
    {
        /** @var array{
         *     value: array<string, mixed>,
         *     filters: SmartContentFilters,
         *     sortBys: array<string, string>|null,
         *     parameters: array<string, mixed>,
         * } $data
         */
        $data = $resolvable->getData();

        $value = $data['value'];
        $filters = $data['filters'];
        $sortBys = $data['sortBys'] ?? [];
        $parameters = $data['parameters'];

        /** @var int|null $limit Total max items across all pages (null = no limit) */
        $limit = $filters['limit'] ?? null;
        /** @var int|null $maxPerPage Items per page for pagination (null = no pagination) */
        $maxPerPage = $filters['maxPerPage'] ?? null;
        /** @var int $page */
        $page = $filters['page'];

        $provider = $parameters['provider'] ?? null;

        if (!\is_string($provider)) {
            throw new \InvalidArgumentException(\sprintf('The "provider" must be a string, %s given.', \gettype($provider)));
        }

        if (!$this->smartContentProviders->has($provider)) {
            throw new \InvalidArgumentException(
                \sprintf(
                    'No smart content provider found for key "%s". Existing keys: %s',
                    $provider,
                    \implode(', ', \array_keys($this->smartContentProviders->getProvidedServices())),
                ),
            );
        }

        if (null !== $maxPerPage && $maxPerPage <= 0) {
            throw new \InvalidArgumentException('The "maxPerPage" parameter must be a positive integer.');
        }

        $smartContentProvider = $this->smartContentProviders->get($provider);

        // Pagination filters
        unset($filters['maxPerPage']);
        unset($filters['page']);

        $filters['offset'] = $maxPerPage ? (($page - 1) * $maxPerPage) : 0;
        // a page never reaches past the total limit
        $filters['limit'] = $maxPerPage && $limit
            ? \max(0, \min($maxPerPage, $limit - $filters['offset']))
            : $maxPerPage ?? $limit;

        $resource = $resolvable->getContext()['_resource'] ?? null;
        // TODO compare with the resource key of the provider once it has one: until then match the type or a
        //      "<resourceKey>_" prefix, e.g. "articles_page_tree" for articles.
        $id = \is_array($resource) ? $resource['id'] ?? null : null;
        if ((\is_int($id) || \is_string($id)) && \is_string($resource['resourceKey'] ?? null)
            && ($resource['resourceKey'] === $smartContentProvider->getType()
                || \str_starts_with($smartContentProvider->getType(), $resource['resourceKey'] . '_'))
        ) {
            $filters['excluded'] = [...($filters['excluded'] ?? []), $id];
        }

        $countByFilters = $filters;
        unset($countByFilters['offset']);

        $params = ['value' => $value, ...$parameters];

        // count first: with "exclude_duplicates" the provider excludes the ids of the deduplication store,
        // and findFlatBy adds its own results to it
        $fullTotal = $smartContentProvider->countBy($countByFilters, $params);
        $result = 0 !== $filters['limit'] ? $smartContentProvider->findFlatBy($filters, $sortBys, $params) : [];
        $total = $limit ? \min($limit, $fullTotal) : $fullTotal;

        /** @var array<int|string> $valueTags */
        $valueTags = $value['tags'] ?? [];

        $view = [
            'dataSource' => $filters['dataSource'],
            'includeSubFolders' => $filters['includeSubFolders'],
            'categories' => $this->buildCategoryResolvables($filters['categories'], $parameters['categoryResourceLoader'] ?? null),
            'categoryOperator' => $filters['categoryOperator'],
            'tags' => $this->buildTagResolvables($valueTags, $parameters['tagResourceLoader'] ?? null),
            'tagOperator' => $filters['tagOperator'],
            'types' => $filters['types'],
            'templateKeys' => $filters['templateKeys'] ?? [],
            'typesOperator' => $filters['typesOperator'],
            'websiteCategories' => $filters['websiteCategories'],
            'websiteCategoryOperator' => $filters['websiteCategoryOperator'],
            'categoryRoot' => $parameters['categoryRoot'] ?? null,
            'websiteTags' => $filters['websiteTags'],
            'websiteTagOperator' => $filters['websiteTagOperator'],
            'sortBys' => $sortBys,
            'presentAs' => $value['presentAs'] ?? null,
            'limitResult' => $filters['limit'],

            'page' => $page,
            'hasNextPage' => null !== $maxPerPage && ($total > ($maxPerPage * $page)),
            'paginated' => null !== $maxPerPage,
            'total' => $total,
            'maxPage' => null !== $maxPerPage ? (int) \ceil($total / $maxPerPage) : null,
            'limit' => $limit,
            'maxPerPage' => $maxPerPage,

            'excluded' => $filters['excluded'] ?? [],
        ];

        $configuration = $smartContentProvider->getConfiguration();
        $defaultProperties = $configuration->getDefaultProperties();
        /** @var array<string, string> $passedProperties */
        $passedProperties = $params['properties'] ?? [];
        $properties = null !== $defaultProperties
            ? \array_replace($defaultProperties, $passedProperties)
            : ($passedProperties ?: null);

        $resolvableResources = \array_map(
            static fn (array $item): ResolvableResource => new ResolvableResource(
                id: $item['id'],
                resourceLoaderKey: $smartContentProvider->getResourceLoaderKey(),
                priority: 0,
                metadata: ['properties' => $properties],
                resourceKey: $smartContentProvider->getType(),
            ),
            $result,
        );

        return ContentView::create($resolvableResources, $view);
    }

    public static function getType(): string
    {
        return 'smart_content';
    }

    /**
     * @param array<int|string> $tagIds
     *
     * @return ResolvableResource[]
     */
    private function buildTagResolvables(array $tagIds, mixed $resourceLoaderKey): array
    {
        $resourceLoaderKey = \is_string($resourceLoaderKey) ? $resourceLoaderKey : RawResourceLoader::RESOURCE_LOADER_KEY;

        return \array_map(
            static fn (int|string $id): ResolvableResource => new ResolvableResource(
                id: $id,
                resourceLoaderKey: $resourceLoaderKey,
                priority: 0,
                resourceKey: TagInterface::RESOURCE_KEY,
            ),
            $tagIds,
        );
    }

    /**
     * @param int[] $categoryIds
     *
     * @return ResolvableResource[]
     */
    private function buildCategoryResolvables(array $categoryIds, mixed $resourceLoaderKey): array
    {
        $resourceLoaderKey = \is_string($resourceLoaderKey) ? $resourceLoaderKey : RawResourceLoader::RESOURCE_LOADER_KEY;

        return \array_map(
            static fn (int $id): ResolvableResource => new ResolvableResource(
                id: $id,
                resourceLoaderKey: $resourceLoaderKey,
                priority: 0,
                resourceKey: CategoryInterface::RESOURCE_KEY,
            ),
            $categoryIds,
        );
    }
}
