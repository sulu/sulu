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

namespace Sulu\Content\Tests\Unit\Application\SmartResolver\Resolver;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Bundle\AdminBundle\SmartContent\Configuration\ProviderConfiguration;
use Sulu\Bundle\AdminBundle\SmartContent\SmartContentProviderInterface;
use Sulu\Content\Application\ContentResolver\Value\ResolvableResource;
use Sulu\Content\Application\ContentResolver\Value\SmartResolvable;
use Sulu\Content\Application\SmartResolver\Resolver\SmartContentSmartResolver;
use Symfony\Component\DependencyInjection\ServiceLocator;

class SmartContentSmartResolverTest extends TestCase
{
    use ProphecyTrait;

    private SmartContentSmartResolver $smartResolver;
    /** @var ObjectProphecy<ServiceLocator<SmartContentProviderInterface>> */
    private ObjectProphecy $serviceLocator;

    protected function setUp(): void
    {
        /** @var ObjectProphecy<ServiceLocator<SmartContentProviderInterface>> $serviceLocator */
        $serviceLocator = $this->prophesize(ServiceLocator::class);
        $this->serviceLocator = $serviceLocator;

        $this->smartResolver = new SmartContentSmartResolver(
            $this->serviceLocator->reveal(),
        );
    }

    public function testGetType(): void
    {
        $this->assertSame('smart_content', SmartContentSmartResolver::getType());
    }

    public function testResolveBasic(): void
    {
        $smartResolvable = $this->prophesize(SmartResolvable::class);
        $smartContentProvider = $this->prophesize(SmartContentProviderInterface::class);

        $data = [
            'value' => ['tags' => ['tag1'], 'presentAs' => 'grid'],
            'filters' => [
                'dataSource' => 'root',
                'includeSubFolders' => true,
                'categories' => [1, 2],
                'categoryOperator' => 'AND',
                'tagOperator' => 'OR',
                'types' => [],
                'typesOperator' => 'OR',
                'websiteCategories' => [],
                'websiteCategoryOperator' => 'OR',
                'websiteTags' => [],
                'websiteTagOperator' => 'OR',
                'limit' => 5,
                'page' => 1,
                'excludeDuplicates' => false,
            ],
            'sortBys' => ['title' => 'asc'],
            'parameters' => ['provider' => 'pages', 'categoryRoot' => null],
        ];

        $smartResolvable->getData()->willReturn($data);
        $smartResolvable->getMetadata()->willReturn(null);
        $smartResolvable->getContext()->willReturn([]);

        $this->serviceLocator->has('pages')->willReturn(true);
        $this->serviceLocator->get('pages')->willReturn($smartContentProvider->reveal());
        $this->serviceLocator->getProvidedServices()->willReturn(['pages' => true]);

        // Prepare expected filters - the resolver modifies them before passing to provider
        $expectedFilters = $data['filters'];
        unset($expectedFilters['page']);
        unset($expectedFilters['limit']);
        $expectedFilters['offset'] = 0; // page 1 with offset 0
        $expectedFilters['limit'] = 5; // from original limit

        $countByFilters = $expectedFilters;
        unset($countByFilters['offset']);

        $smartContentProvider->findFlatBy($expectedFilters, $data['sortBys'], ['value' => $data['value'], ...$data['parameters']])
            ->willReturn([['id' => 1], ['id' => 2]]);
        $smartContentProvider->countBy($countByFilters, ['value' => $data['value'], ...$data['parameters']])
            ->willReturn(10);
        $smartContentProvider->getResourceLoaderKey()->willReturn('pages');
        $smartContentProvider->getType()->willReturn('pages');
        $smartContentProvider->getConfiguration()->willReturn(new ProviderConfiguration());

        $result = $this->smartResolver->resolve($smartResolvable->reveal(), 'en');

        /** @var array<int, ResolvableResource> $content */
        $content = $result->getContent();
        $this->assertCount(2, $content);
        $this->assertSame(1, $content[0]->getId());
        $this->assertSame(2, $content[1]->getId());
        $this->assertSame('pages', $content[0]->getResourceLoaderKey());

        $this->assertSame('pages', $content[0]->getResourceKey());

        $view = $result->getView();
        $this->assertArrayHasKey('total', $view);
        $this->assertSame(5, $view['total']); // min(limit (5), fullTotal (10)) = 5
    }

    public function testResolveExcludesTheRenderedResource(): void
    {
        $excludedIds = ['other-page', 'self-page'];
        $smartContentProvider = $this->prophesizeProvider();
        $smartContentProvider->countBy(
            Argument::that(static fn (array $filters): bool => $excludedIds === $filters['excluded']),
            Argument::cetera(),
        )->willReturn(0)->shouldBeCalled();
        $smartContentProvider->findFlatBy(
            Argument::that(static fn (array $filters): bool => $excludedIds === $filters['excluded']),
            Argument::cetera(),
        )->willReturn([])->shouldBeCalled();

        $resolvable = $this->createResolvable(['other-page'])
            ->withContext(['_resource' => ['resourceKey' => 'pages', 'id' => 'self-page']]);
        $result = $this->smartResolver->resolve($resolvable, 'en');

        $this->assertSame($excludedIds, $result->getView()['excluded']);
    }

    public function testResolveExcludesTheRenderedIntegerIdOfItsOwnResourceKey(): void
    {
        $smartContentProvider = $this->prophesizeProvider();
        $smartContentProvider->countBy(
            Argument::that(static fn (array $filters): bool => [5] === $filters['excluded']),
            Argument::cetera(),
        )->willReturn(0)->shouldBeCalled();
        $smartContentProvider->findFlatBy(
            Argument::that(static fn (array $filters): bool => [5] === $filters['excluded']),
            Argument::cetera(),
        )->willReturn([])->shouldBeCalled();

        $resolvable = $this->createResolvable()->withContext(['_resource' => ['resourceKey' => 'pages', 'id' => 5]]);
        $this->smartResolver->resolve($resolvable, 'en');
    }

    public function testResolveKeepsTheRenderedIntegerIdOfAnotherResourceKey(): void
    {
        $smartContentProvider = $this->prophesizeProvider();
        $smartContentProvider->countBy(
            Argument::that(static fn (array $filters): bool => [] === $filters['excluded']),
            Argument::cetera(),
        )->willReturn(0)->shouldBeCalled();
        $smartContentProvider->findFlatBy(
            Argument::that(static fn (array $filters): bool => [] === $filters['excluded']),
            Argument::cetera(),
        )->willReturn([])->shouldBeCalled();

        $resolvable = $this->createResolvable()->withContext(['_resource' => ['resourceKey' => 'examples', 'id' => '5']]);
        $this->smartResolver->resolve($resolvable, 'en');
    }

    public function testResolveExcludesTheRenderedArticleFromThePageTreeArticleProvider(): void
    {
        $smartContentProvider = $this->prophesizeProvider();
        $smartContentProvider->getType()->willReturn('articles_page_tree');
        $smartContentProvider->countBy(
            Argument::that(static fn (array $filters): bool => ['article-uuid'] === $filters['excluded']),
            Argument::cetera(),
        )->willReturn(0)->shouldBeCalled();
        $smartContentProvider->findFlatBy(
            Argument::that(static fn (array $filters): bool => ['article-uuid'] === $filters['excluded']),
            Argument::cetera(),
        )->willReturn([])->shouldBeCalled();

        $resolvable = $this->createResolvable()
            ->withContext(['_resource' => ['resourceKey' => 'articles', 'id' => 'article-uuid']]);
        $result = $this->smartResolver->resolve($resolvable, 'en');

        $this->assertSame(['article-uuid'], $result->getView()['excluded']);
    }

    public function testResolveKeepsTheRenderedPageUuidAwayFromAnArticleProvider(): void
    {
        $smartContentProvider = $this->prophesizeProvider();
        $smartContentProvider->getType()->willReturn('articles');
        $smartContentProvider->countBy(
            Argument::that(static fn (array $filters): bool => [] === $filters['excluded']),
            Argument::cetera(),
        )->willReturn(0)->shouldBeCalled();
        $smartContentProvider->findFlatBy(
            Argument::that(static fn (array $filters): bool => [] === $filters['excluded']),
            Argument::cetera(),
        )->willReturn([])->shouldBeCalled();

        $resolvable = $this->createResolvable()
            ->withContext(['_resource' => ['resourceKey' => 'pages', 'id' => 'page-uuid']]);
        $result = $this->smartResolver->resolve($resolvable, 'en');

        $this->assertSame([], $result->getView()['excluded']);
    }

    public function testResolveWithoutResourceKeepsTheExcludedFilter(): void
    {
        $smartContentProvider = $this->prophesizeProvider();
        $smartContentProvider->countBy(
            Argument::that(static fn (array $filters): bool => ['other-page'] === $filters['excluded']),
            Argument::cetera(),
        )->willReturn(0)->shouldBeCalled();
        $smartContentProvider->findFlatBy(
            Argument::that(static fn (array $filters): bool => ['other-page'] === $filters['excluded']),
            Argument::cetera(),
        )->willReturn([])->shouldBeCalled();

        $result = $this->smartResolver->resolve($this->createResolvable(['other-page']), 'en');

        $this->assertSame(['other-page'], $result->getView()['excluded']);
    }

    public function testResolveCountsBeforeItFindsTheItems(): void
    {
        $calls = [];
        $smartContentProvider = $this->prophesizeProvider();
        $smartContentProvider->countBy(Argument::cetera())->will(function() use (&$calls): int {
            $calls[] = 'countBy';

            return 0;
        });
        $smartContentProvider->findFlatBy(Argument::cetera())->will(function() use (&$calls): array {
            $calls[] = 'findFlatBy';

            return [];
        });

        $this->smartResolver->resolve($this->createResolvable(), 'en');

        $this->assertSame(['countBy', 'findFlatBy'], $calls);
    }

    /**
     * @return ObjectProphecy<SmartContentProviderInterface>
     */
    private function prophesizeProvider(): ObjectProphecy
    {
        $smartContentProvider = $this->prophesize(SmartContentProviderInterface::class);
        $smartContentProvider->getResourceLoaderKey()->willReturn('pages');
        $smartContentProvider->getType()->willReturn('pages');
        $smartContentProvider->getConfiguration()->willReturn(new ProviderConfiguration());

        $this->serviceLocator->has('pages')->willReturn(true);
        $this->serviceLocator->get('pages')->willReturn($smartContentProvider->reveal());

        return $smartContentProvider;
    }

    /**
     * @param string[] $excluded
     */
    private function createResolvable(array $excluded = []): SmartResolvable
    {
        return new SmartResolvable(
            [
                'value' => [],
                'filters' => [
                    'dataSource' => 'root',
                    'includeSubFolders' => true,
                    'categories' => [],
                    'categoryOperator' => 'OR',
                    'tagOperator' => 'OR',
                    'types' => [],
                    'typesOperator' => 'OR',
                    'websiteCategories' => [],
                    'websiteCategoryOperator' => 'OR',
                    'websiteTags' => [],
                    'websiteTagOperator' => 'OR',
                    'limit' => null,
                    'page' => 1,
                    'excludeDuplicates' => true,
                    'excluded' => $excluded,
                ],
                'sortBys' => [],
                'parameters' => ['provider' => 'pages'],
            ],
            'smart_content',
            100,
        );
    }

    public function testResolveWithInvalidProvider(): void
    {
        $smartResolvable = $this->prophesize(SmartResolvable::class);

        $data = [
            'value' => [],
            'filters' => ['page' => 1],
            'sortBys' => [],
            'parameters' => ['provider' => 123], // Invalid provider type
        ];

        $smartResolvable->getData()->willReturn($data);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The "provider" must be a string, integer given.');

        $this->smartResolver->resolve($smartResolvable->reveal(), 'en');
    }

    public function testResolveWithNonExistentProvider(): void
    {
        $smartResolvable = $this->prophesize(SmartResolvable::class);

        $data = [
            'value' => [],
            'filters' => ['page' => 1],
            'sortBys' => [],
            'parameters' => ['provider' => 'nonexistent'],
        ];

        $smartResolvable->getData()->willReturn($data);

        $this->serviceLocator->has('nonexistent')->willReturn(false);
        $this->serviceLocator->getProvidedServices()->willReturn(['pages' => true, 'articles' => true]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('No smart content provider found for key "nonexistent". Existing keys: pages, articles');

        $this->smartResolver->resolve($smartResolvable->reveal(), 'en');
    }

    public function testResolveWithLimitCalculation(): void
    {
        $smartResolvable = $this->prophesize(SmartResolvable::class);
        $smartContentProvider = $this->prophesize(SmartContentProviderInterface::class);

        $data = [
            'value' => [],
            'filters' => [
                'limit' => 3,
                'page' => 1,
                'dataSource' => 'root',
                'includeSubFolders' => true,
                'categories' => [],
                'categoryOperator' => 'OR',
                'tagOperator' => 'OR',
                'types' => [],
                'typesOperator' => 'OR',
                'websiteCategories' => [],
                'websiteCategoryOperator' => 'OR',
                'websiteTags' => [],
                'websiteTagOperator' => 'OR',
                'excludeDuplicates' => false,
            ],
            'sortBys' => [],
            'parameters' => ['provider' => 'pages'],
        ];

        $smartResolvable->getData()->willReturn($data);
        $smartResolvable->getMetadata()->willReturn(null);
        $smartResolvable->getContext()->willReturn([]);

        $this->serviceLocator->has('pages')->willReturn(true);
        $this->serviceLocator->get('pages')->willReturn($smartContentProvider->reveal());

        // Prepare expected filters
        $expectedFilters = $data['filters'];
        unset($expectedFilters['page']);
        unset($expectedFilters['limit']);
        $expectedFilters['offset'] = 0;
        $expectedFilters['limit'] = 3; // from original limit

        $countByFilters = $expectedFilters;
        unset($countByFilters['offset']);

        // Return exactly the limit amount to test the count calculation
        $smartContentProvider->findFlatBy($expectedFilters, $data['sortBys'], ['value' => $data['value'], ...$data['parameters']])
            ->willReturn([['id' => 1], ['id' => 2], ['id' => 3]]); // Exactly the limit

        // countBy is always called in the current implementation
        $smartContentProvider->countBy($countByFilters, ['value' => $data['value'], ...$data['parameters']])
            ->willReturn(3);
        $smartContentProvider->getResourceLoaderKey()->willReturn('pages');
        $smartContentProvider->getType()->willReturn('pages');
        $smartContentProvider->getConfiguration()->willReturn(new ProviderConfiguration());

        $result = $this->smartResolver->resolve($smartResolvable->reveal(), 'en');

        /** @var array<int, ResolvableResource> $content */
        $content = $result->getContent();
        $this->assertCount(3, $content);
        $this->assertSame(1, $content[0]->getId());
        $this->assertSame(2, $content[1]->getId());
        $this->assertSame(3, $content[2]->getId());

        $view = $result->getView();
        $this->assertArrayHasKey('total', $view);
        $this->assertSame(3, $view['total']); // Since result count equals limit, total equals count
    }

    #[DataProvider('providePaginatedLimits')]
    public function testResolvePaginatedKeepsThePageWithinTheLimit(?int $limit, int $page, int $expectedOffset, int $expectedLimit): void
    {
        $smartContentProvider = $this->prophesize(SmartContentProviderInterface::class);
        $smartResolvable = $this->createPaginatedResolvable($smartContentProvider, $limit, $page);

        $smartContentProvider->findFlatBy(
            Argument::that(fn (array $filters) => $expectedOffset === $filters['offset'] && $expectedLimit === $filters['limit']),
            [],
            Argument::any(),
        )->shouldBeCalledOnce()->willReturn([['id' => 1]]);

        $view = $this->smartResolver->resolve($smartResolvable->reveal(), 'en')->getView();

        $this->assertSame($limit ? \min($limit, 30) : 30, $view['total']);
    }

    /**
     * @return iterable<string, array{int|null, int, int, int}>
     */
    public static function providePaginatedLimits(): iterable
    {
        yield 'limit below the page size' => [6, 1, 0, 6];
        yield 'limit ends within the second page' => [15, 2, 12, 3];
        yield 'limit above the loaded pages' => [24, 2, 12, 12];
        yield 'no limit' => [null, 2, 12, 12];
    }

    public function testResolvePaginatedPageAfterTheLimitIsEmpty(): void
    {
        $smartContentProvider = $this->prophesize(SmartContentProviderInterface::class);
        $smartResolvable = $this->createPaginatedResolvable($smartContentProvider, 6, 2);

        $smartContentProvider->findFlatBy(Argument::cetera())->shouldNotBeCalled();

        $result = $this->smartResolver->resolve($smartResolvable->reveal(), 'en');

        $this->assertSame([], $result->getContent());
        $this->assertSame(6, $result->getView()['total']);
        $this->assertFalse($result->getView()['hasNextPage']);
    }

    /**
     * @param ObjectProphecy<SmartContentProviderInterface> $smartContentProvider
     *
     * @return ObjectProphecy<SmartResolvable>
     */
    private function createPaginatedResolvable(ObjectProphecy $smartContentProvider, ?int $limit, int $page): ObjectProphecy
    {
        $smartResolvable = $this->prophesize(SmartResolvable::class);
        $smartResolvable->getData()->willReturn([
            'value' => [],
            'filters' => [
                'limit' => $limit,
                'maxPerPage' => 12,
                'page' => $page,
                'dataSource' => null,
                'includeSubFolders' => false,
                'categories' => [],
                'categoryOperator' => 'OR',
                'tagOperator' => 'OR',
                'types' => [],
                'typesOperator' => 'OR',
                'websiteCategories' => [],
                'websiteCategoryOperator' => 'OR',
                'websiteTags' => [],
                'websiteTagOperator' => 'OR',
                'excludeDuplicates' => false,
            ],
            'sortBys' => [],
            'parameters' => ['provider' => 'pages'],
        ]);
        $smartResolvable->getMetadata()->willReturn(null);
        $smartResolvable->getContext()->willReturn([]);

        $this->serviceLocator->has('pages')->willReturn(true);
        $this->serviceLocator->get('pages')->willReturn($smartContentProvider->reveal());

        $smartContentProvider->countBy(Argument::cetera())->willReturn(30);
        $smartContentProvider->getResourceLoaderKey()->willReturn('pages');
        $smartContentProvider->getType()->willReturn('pages');
        $smartContentProvider->getConfiguration()->willReturn(new ProviderConfiguration());

        return $smartResolvable;
    }

    public function testResolveExposesTagsAndCategoriesAsResolvablesInView(): void
    {
        $smartResolvable = $this->prophesize(SmartResolvable::class);
        $smartContentProvider = $this->prophesize(SmartContentProviderInterface::class);

        $data = [
            'value' => ['tags' => [3, 4]],
            'filters' => [
                'dataSource' => null,
                'includeSubFolders' => false,
                'categories' => [10, 11],
                'categoryOperator' => 'OR',
                'tagOperator' => 'OR',
                'types' => [],
                'typesOperator' => 'OR',
                'websiteCategories' => [],
                'websiteCategoryOperator' => 'OR',
                'websiteTags' => [],
                'websiteTagOperator' => 'OR',
                'limit' => null,
                'page' => 1,
                'excludeDuplicates' => false,
            ],
            'sortBys' => [],
            'parameters' => ['provider' => 'articles'],
        ];

        $smartResolvable->getData()->willReturn($data);
        $smartResolvable->getMetadata()->willReturn(null);
        $smartResolvable->getContext()->willReturn([]);

        $this->serviceLocator->has('articles')->willReturn(true);
        $this->serviceLocator->get('articles')->willReturn($smartContentProvider->reveal());

        $smartContentProvider->findFlatBy(Argument::cetera())->willReturn([]);
        $smartContentProvider->countBy(Argument::cetera())->willReturn(0);
        $smartContentProvider->getResourceLoaderKey()->willReturn('articles');
        $smartContentProvider->getType()->willReturn('articles');
        $smartContentProvider->getConfiguration()->willReturn(new ProviderConfiguration());

        $result = $this->smartResolver->resolve($smartResolvable->reveal(), 'en');

        /** @var array{tags: list<ResolvableResource>, categories: list<ResolvableResource>} $view */
        $view = $result->getView();

        $this->assertCount(2, $view['tags']);
        $this->assertSame(3, $view['tags'][0]->getId());
        $this->assertSame('raw', $view['tags'][0]->getResourceLoaderKey());
        // default raw loader returns ids unchanged; resourceKey stays set for cache invalidation
        $this->assertSame('tags', $view['tags'][0]->getResourceKey());
        $this->assertSame(4, $view['tags'][1]->getId());

        $this->assertCount(2, $view['categories']);
        $this->assertSame(10, $view['categories'][0]->getId());
        $this->assertSame('raw', $view['categories'][0]->getResourceLoaderKey());
        $this->assertSame('categories', $view['categories'][0]->getResourceKey());
        $this->assertSame(11, $view['categories'][1]->getId());
    }

    public function testResolveUsesExplicitTagAndCategoryResourceLoadersFromParameters(): void
    {
        $smartResolvable = $this->prophesize(SmartResolvable::class);
        $smartContentProvider = $this->prophesize(SmartContentProviderInterface::class);

        $data = [
            'value' => ['tags' => [3, 4]],
            'filters' => [
                'dataSource' => null,
                'includeSubFolders' => false,
                'categories' => [10, 11],
                'categoryOperator' => 'OR',
                'tagOperator' => 'OR',
                'types' => [],
                'typesOperator' => 'OR',
                'websiteCategories' => [],
                'websiteCategoryOperator' => 'OR',
                'websiteTags' => [],
                'websiteTagOperator' => 'OR',
                'limit' => null,
                'page' => 1,
                'excludeDuplicates' => false,
            ],
            'sortBys' => [],
            'parameters' => [
                'provider' => 'articles',
                'tagResourceLoader' => 'tag',
                'categoryResourceLoader' => 'category',
            ],
        ];

        $smartResolvable->getData()->willReturn($data);
        $smartResolvable->getMetadata()->willReturn(null);
        $smartResolvable->getContext()->willReturn([]);

        $this->serviceLocator->has('articles')->willReturn(true);
        $this->serviceLocator->get('articles')->willReturn($smartContentProvider->reveal());

        $smartContentProvider->findFlatBy(Argument::cetera())->willReturn([]);
        $smartContentProvider->countBy(Argument::cetera())->willReturn(0);
        $smartContentProvider->getResourceLoaderKey()->willReturn('articles');
        $smartContentProvider->getType()->willReturn('articles');
        $smartContentProvider->getConfiguration()->willReturn(new ProviderConfiguration());

        $result = $this->smartResolver->resolve($smartResolvable->reveal(), 'en');

        /** @var array{tags: list<ResolvableResource>, categories: list<ResolvableResource>} $view */
        $view = $result->getView();

        $this->assertCount(2, $view['tags']);
        $this->assertSame('tag', $view['tags'][0]->getResourceLoaderKey());
        $this->assertSame('tag', $view['tags'][1]->getResourceLoaderKey());

        $this->assertCount(2, $view['categories']);
        $this->assertSame('category', $view['categories'][0]->getResourceLoaderKey());
        $this->assertSame('category', $view['categories'][1]->getResourceLoaderKey());
    }
}
