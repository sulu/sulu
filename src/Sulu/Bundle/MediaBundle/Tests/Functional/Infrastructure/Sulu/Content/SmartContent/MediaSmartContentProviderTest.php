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

namespace Sulu\Bundle\MediaBundle\Tests\Functional\Infrastructure\Sulu\Content\SmartContent;

use PHPUnit\Framework\Attributes\DataProvider;
use Sulu\Bundle\AdminBundle\SmartContent\SmartContentProviderInterface;
use Sulu\Bundle\CategoryBundle\Entity\CategoryInterface;
use Sulu\Bundle\MediaBundle\Entity\Collection;
use Sulu\Bundle\MediaBundle\Entity\CollectionInterface;
use Sulu\Bundle\MediaBundle\Entity\MediaInterface;
use Sulu\Bundle\MediaBundle\Infrastructure\Sulu\Content\SmartContent\MediaSmartContentProvider;
use Sulu\Bundle\TagBundle\Entity\Tag;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Sulu\Content\Application\DeduplicationStore\DeduplicationStore;
use Sulu\Content\Tests\Functional\Traits\CreateMediaTrait;
use Sulu\Content\Tests\Traits\CreateCategoryTrait;
use Sulu\Content\Tests\Traits\CreateTagTrait;

/**
 * Tests for the MediaSmartContentProvider.
 *
 * @phpstan-type MediaData array{
 *     title?: string,
 *     description?: string,
 *     locale?: string,
 *     tags?: string[],
 *     type?: string,
 *     categories?: int[],
 * }
 *
 * @phpstan-import-type SmartContentBaseFilters from SmartContentProviderInterface
 */
class MediaSmartContentProviderTest extends SuluTestCase
{
    use CreateCategoryTrait;
    use CreateTagTrait;
    use CreateMediaTrait;

    private readonly SmartContentProviderInterface $smartContentProvider;

    /**
     * @var array<string, MediaInterface>
     */
    private static array $media = [];

    /**
     * @var array<string, CategoryInterface>
     */
    private static array $categories = [];

    /**
     * @var array<string, int>
     */
    private static array $tags = [];

    /**
     * @var array<string, CollectionInterface>
     */
    private static array $collections = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->smartContentProvider = $this->getContainer()->get('sulu_media.media_smart_content_provider');
    }

    public static function setUpBeforeClass(): void
    {
        self::purgeDatabase();
        self::bootKernel();

        $container = self::getContainer();
        $entityManager = $container->get('doctrine.orm.entity_manager');

        self::$categories['tech'] = self::createCategory(['en' => ['title' => 'Technology']]);
        self::$categories['sports'] = self::createCategory(['en' => ['title' => 'Sports']]);
        self::$categories['health'] = self::createCategory(['en' => ['title' => 'Health']]);
        self::$categories['business'] = self::createCategory(['en' => ['title' => 'Business']]);
        self::$categories['entertainment'] = self::createCategory(['en' => ['title' => 'Entertainment']]);

        $tagEntities = [];
        foreach (['mobile', 'web', 'cloud', 'football', 'tennis', 'fitness', 'diet', 'startup', 'finance', 'movies', 'music'] as $tagName) {
            $tagEntities[$tagName] = self::createTag(['name' => $tagName]);
        }

        self::$collections['all'] = self::createCollection(['title' => 'All Collection', 'locale' => 'en', 'key' => 'all']);
        self::$collections['main'] = self::createCollection(['title' => 'Main Collection', 'locale' => 'en', 'key' => 'main']);
        self::$collections['tech'] = self::createCollection(['title' => 'Tech Collection', 'locale' => 'en', 'key' => 'tech']);
        self::$collections['sports'] = self::createCollection(['title' => 'Sports Collection', 'locale' => 'en', 'key' => 'sports']);
        foreach (['main', 'tech', 'sports'] as $key) {
            self::$collections[$key]->setParent(self::$collections['all']);
        }

        $entityManager->flush();

        foreach ($tagEntities as $tagName => $tagEntity) {
            self::$tags[$tagName] = $tagEntity->getId();
        }

        // Technology media
        self::$media['tech1'] = self::createAndEnhanceMedia(
            self::$collections['tech'],
            [
                'title' => 'Latest in Tech',
                'description' => 'Technology image',
                'locale' => 'en',
                'type' => MediaInterface::TYPE_IMAGE,
                'mimetype' => 'image/png',
            ],
            [self::$categories['tech']->getId()],
            [self::$tags['mobile'], self::$tags['web']],
            new \DateTime('2023-01-01 10:00:00'),
        );

        self::$media['tech2'] = self::createAndEnhanceMedia(
            self::$collections['tech'],
            [
                'title' => 'Cloud Computing',
                'description' => 'Cloud video',
                'locale' => 'en',
                'type' => MediaInterface::TYPE_VIDEO,
                'mimetype' => 'video/mp4',
            ],
            [self::$categories['tech']->getId(), self::$categories['business']->getId()],
            [self::$tags['cloud']],
            new \DateTime('2023-01-01 11:00:00'),
        );

        // Sports media
        self::$media['sports1'] = self::createAndEnhanceMedia(
            self::$collections['sports'],
            [
                'title' => 'Football Season',
                'description' => 'Football image',
                'locale' => 'en',
                'type' => MediaInterface::TYPE_IMAGE,
                'mimetype' => 'image/jpeg',
            ],
            [self::$categories['sports']->getId()],
            [self::$tags['football']],
            new \DateTime('2023-01-01 12:00:00'),
        );

        self::$media['sports2'] = self::createAndEnhanceMedia(
            self::$collections['sports'],
            [
                'title' => 'Tennis Championship',
                'description' => 'Tennis video',
                'locale' => 'en',
                'type' => MediaInterface::TYPE_VIDEO,
                'mimetype' => 'video/x-matroska',
            ],
            [self::$categories['sports']->getId()],
            [self::$tags['tennis']],
            new \DateTime('2023-01-01 13:00:00'),
        );

        // Health media
        self::$media['health1'] = self::createAndEnhanceMedia(
            self::$collections['main'],
            [
                'title' => 'Fitness Tips',
                'description' => 'Fitness document',
                'locale' => 'en',
                'type' => MediaInterface::TYPE_DOCUMENT,
                'mimetype' => 'application/pdf',
            ],
            [self::$categories['health']->getId()],
            [self::$tags['fitness']],
            new \DateTime('2023-01-01 14:00:00'),
        );

        self::$media['health2'] = self::createAndEnhanceMedia(
            self::$collections['main'],
            [
                'title' => 'Healthy Diet',
                'description' => 'Diet image',
                'locale' => 'en',
                'type' => MediaInterface::TYPE_IMAGE,
                'mimetype' => 'image/svg+xml',
            ],
            [self::$categories['health']->getId()],
            [self::$tags['diet'], self::$tags['fitness']],
            new \DateTime('2023-01-01 15:00:00'),
        );

        // Business media
        self::$media['business1'] = self::createAndEnhanceMedia(
            self::$collections['main'],
            [
                'title' => 'Startup News',
                'description' => 'Startup document',
                'locale' => 'en',
                'type' => MediaInterface::TYPE_DOCUMENT,
                'mimetype' => 'application/pdf',
            ],
            [self::$categories['business']->getId()],
            [self::$tags['startup']],
            new \DateTime('2023-01-01 16:00:00'),
        );

        self::$media['business2'] = self::createAndEnhanceMedia(
            self::$collections['main'],
            [
                'title' => 'Finance Report',
                'description' => 'Finance image',
                'locale' => 'en',
                'type' => MediaInterface::TYPE_IMAGE,
                'mimetype' => 'image/png',
            ],
            [self::$categories['business']->getId()],
            [self::$tags['finance']],
            new \DateTime('2023-01-01 17:00:00'),
        );

        // Entertainment media
        self::$media['entertainment1'] = self::createAndEnhanceMedia(
            self::$collections['main'],
            [
                'title' => 'Movie Reviews',
                'description' => 'Movie video',
                'locale' => 'en',
                'type' => MediaInterface::TYPE_VIDEO,
                'mimetype' => 'video/mp4',
            ],
            [self::$categories['entertainment']->getId()],
            [self::$tags['movies']],
            new \DateTime('2023-01-01 18:00:00'),
        );

        self::$media['entertainment2'] = self::createAndEnhanceMedia(
            self::$collections['main'],
            [
                'title' => 'Music Festival',
                'description' => 'Music video',
                'locale' => 'en',
                'type' => MediaInterface::TYPE_VIDEO,
                'mimetype' => 'video/mp4',
            ],
            [self::$categories['entertainment']->getId()],
            [self::$tags['music']],
            new \DateTime('2023-01-01 19:00:00'),
        );

        // Cross-category media
        self::$media['tech_health'] = self::createAndEnhanceMedia(
            self::$collections['main'],
            [
                'title' => 'Tech in Healthcare',
                'description' => 'Tech health image',
                'locale' => 'en',
                'type' => MediaInterface::TYPE_IMAGE,
                'mimetype' => 'image/svg+xml',
            ],
            [self::$categories['tech']->getId(), self::$categories['health']->getId()],
            [self::$tags['mobile'], self::$tags['fitness']],
            new \DateTime('2023-01-01 20:00:00'),
        );

        self::$media['sports_health'] = self::createAndEnhanceMedia(
            self::$collections['sports'],
            [
                'title' => 'Sports Nutrition',
                'description' => 'Sports nutrition document',
                'locale' => 'en',
                'type' => MediaInterface::TYPE_DOCUMENT,
                'mimetype' => 'application/richtext',
            ],
            [self::$categories['sports']->getId(), self::$categories['health']->getId()],
            [self::$tags['fitness'], self::$tags['diet']],
            new \DateTime('2023-01-01 21:00:00'),
        );

        self::$media['business_tech'] = self::createAndEnhanceMedia(
            self::$collections['tech'],
            [
                'title' => 'Zero Tech Investments',
                'description' => 'Tech investment document',
                'locale' => 'en',
                'type' => MediaInterface::TYPE_DOCUMENT,
                'mimetype' => 'application/pdf',
            ],
            [self::$categories['business']->getId(), self::$categories['tech']->getId()],
            [self::$tags['startup'], self::$tags['cloud']],
            new \DateTime('2023-01-01 22:00:00'),
        );

        self::$media['entertainment_business'] = self::createAndEnhanceMedia(
            self::$collections['main'],
            [
                'title' => 'Entertainment Industry',
                'description' => 'Entertainment business video',
                'locale' => 'en',
                'type' => MediaInterface::TYPE_VIDEO,
                'mimetype' => 'video/x-matroska',
            ],
            [self::$categories['entertainment']->getId(), self::$categories['business']->getId()],
            [self::$tags['movies'], self::$tags['finance']],
            new \DateTime('2023-01-01 23:00:00'),
        );

        self::$media['multi_category_multi_tag'] = self::createAndEnhanceMedia(
            self::$collections['main'],
            [
                'title' => 'Digital Lifestyle',
                'description' => 'Digital lifestyle image',
                'locale' => 'en',
                'type' => MediaInterface::TYPE_IMAGE,
                'mimetype' => 'image/svg+xml',
            ],
            [
                self::$categories['tech']->getId(),
                self::$categories['health']->getId(),
                self::$categories['entertainment']->getId(),
            ],
            [self::$tags['mobile'], self::$tags['fitness'], self::$tags['music']],
            new \DateTime('2023-01-02 00:00:00'),
        );

        $entityManager->flush();
    }

    public function testFindFlatByNoParameters(): void
    {
        $result = $this->smartContentProvider->findFlatBy([...$this->getDefaultFilters(), ...['locale' => 'en']], []);

        $this->assertCount(15, $result);
        $count = $this->smartContentProvider->countBy([...$this->getDefaultFilters(), ...['locale' => 'en']]);
        $this->assertSame(15, $count);

        $resultIds = \array_map(
            fn ($media) => $media['id'],
            $result,
        );

        foreach (self::$media as $media) {
            $this->assertContains($media->getId(), $resultIds);
        }
    }

    public function testFindFlatByFallsBackToTheDefaultMetaWithoutMetaInTheLocale(): void
    {
        $expected = $this->smartContentProvider->findFlatBy([...$this->getDefaultFilters(), 'locale' => 'en'], []);

        $result = $this->smartContentProvider->findFlatBy([...$this->getDefaultFilters(), 'locale' => 'de'], []);

        $this->assertCount(15, $result);
        $this->assertSame(15, $this->smartContentProvider->countBy([...$this->getDefaultFilters(), 'locale' => 'de']));
        $this->assertEqualsCanonicalizing($expected, $result);
    }

    public function testFindFlatBySortsByTheDefaultMetaTitleWithoutMetaInTheLocale(): void
    {
        $sortBys = ['fileVersionMeta.title' => 'asc'];
        $expected = $this->smartContentProvider->findFlatBy([...$this->getDefaultFilters(), 'locale' => 'en'], $sortBys);

        $result = $this->smartContentProvider->findFlatBy([...$this->getDefaultFilters(), 'locale' => 'de'], $sortBys);

        $this->assertSame($expected, $result);
    }

    /**
     * @return array<string, array{0: string|null}>
     */
    public static function emptyDataSourceProvider(): array
    {
        return [
            'null' => [null],
            'empty_string' => [''],
        ];
    }

    #[DataProvider('emptyDataSourceProvider')]
    public function testFindFlatByWithoutDataSource(?string $dataSource): void
    {
        $filters = [...$this->getDefaultFilters(), ...['locale' => 'en', 'dataSource' => $dataSource]];

        $this->assertSame([], $this->smartContentProvider->findFlatBy($filters, []));
        $this->assertSame(0, $this->smartContentProvider->countBy($filters));
    }

    /**
     * @return array<string, array{
     *     categoryKeys: string[],
     *     operator: 'OR'|'AND',
     *     expectedKeys: string[],
     *     expectedCount: int
     * }>
     */
    public static function categoryFilterProvider(): array
    {
        return [
            'single_category_OR' => [
                'categoryKeys' => ['tech'],
                'operator' => 'OR',
                'expectedKeys' => ['tech1', 'tech2', 'tech_health', 'business_tech', 'multi_category_multi_tag'],
                'expectedCount' => 5,
            ],
            'multiple_categories_OR' => [
                'categoryKeys' => ['tech', 'health'],
                'operator' => 'OR',
                'expectedKeys' => [
                    'tech1', 'tech2', 'health1', 'health2', 'tech_health',
                    'sports_health', 'business_tech', 'multi_category_multi_tag',
                ],
                'expectedCount' => 8,
            ],
            'single_category_AND' => [
                'categoryKeys' => ['health'],
                'operator' => 'AND',
                'expectedKeys' => ['health1', 'health2', 'tech_health', 'sports_health', 'multi_category_multi_tag'],
                'expectedCount' => 5,
            ],
            'multiple_categories_AND' => [
                'categoryKeys' => ['tech', 'health'],
                'operator' => 'AND',
                'expectedKeys' => ['tech_health', 'multi_category_multi_tag'],
                'expectedCount' => 2,
            ],
        ];
    }

    /**
     * @param string[] $categoryKeys
     * @param 'AND'|'OR' $operator
     * @param string[] $expectedKeys
     */
    #[DataProvider('categoryFilterProvider')]
    public function testCategoryFiltering(array $categoryKeys, string $operator, array $expectedKeys, int $expectedCount): void
    {
        $categoryIds = \array_map(fn ($key) => self::$categories[$key]->getId(), $categoryKeys);

        /** @var 'AND'|'OR' $categoryOperator */
        $categoryOperator = $operator;

        $result = $this->smartContentProvider->findFlatBy([
            ...$this->getDefaultFilters(),
            ...[
                'locale' => 'en',
                'categories' => $categoryIds,
                'categoryOperator' => $categoryOperator,
            ],
        ], []);

        $this->assertCount($expectedCount, $result);
        $this->assertSame(
            $expectedCount,
            $this->smartContentProvider->countBy([
                ...$this->getDefaultFilters(),
                ...[
                    'locale' => 'en',
                    'categories' => $categoryIds,
                    'categoryOperator' => $categoryOperator,
                ],
            ]),
        );

        $resultIds = \array_map(fn ($media) => $media['id'], $result);

        foreach ($expectedKeys as $key) {
            $this->assertContains(self::$media[$key]->getId(), $resultIds, "Media '" . $key . "' should be in the result");
        }
    }

    /**
     * @return array<string, array{
     *     tagKeys: string[],
     *     operator: 'OR'|'AND',
     *     expectedKeys: string[],
     *     expectedCount: int
     * }>
     */
    public static function tagFilterProvider(): array
    {
        return [
            'single_tag_OR' => [
                'tagKeys' => ['mobile'],
                'operator' => 'OR',
                'expectedKeys' => ['tech1', 'tech_health', 'multi_category_multi_tag'],
                'expectedCount' => 3,
            ],
            'multiple_tags_OR' => [
                'tagKeys' => ['mobile', 'cloud'],
                'operator' => 'OR',
                'expectedKeys' => ['tech1', 'tech2', 'tech_health', 'business_tech', 'multi_category_multi_tag'],
                'expectedCount' => 5,
            ],
            'single_tag_AND' => [
                'tagKeys' => ['fitness'],
                'operator' => 'AND',
                'expectedKeys' => ['health1', 'health2', 'tech_health', 'sports_health', 'multi_category_multi_tag'],
                'expectedCount' => 5,
            ],
            'multiple_tags_AND' => [
                'tagKeys' => ['mobile', 'fitness'],
                'operator' => 'AND',
                'expectedKeys' => ['tech_health', 'multi_category_multi_tag'],
                'expectedCount' => 2,
            ],
        ];
    }

    /**
     * @param string[] $tagKeys
     * @param 'AND'|'OR' $operator
     * @param string[] $expectedKeys
     */
    #[DataProvider('tagFilterProvider')]
    public function testTagFiltering(array $tagKeys, string $operator, array $expectedKeys, int $expectedCount): void
    {
        $tags = \array_map(fn ($key) => self::$tags[$key], $tagKeys);

        /** @var 'AND'|'OR' $tagOperator */
        $tagOperator = $operator;

        $result = $this->smartContentProvider->findFlatBy([
            ...$this->getDefaultFilters(),
            ...[
                'locale' => 'en',
                'tags' => $tags,
                'tagOperator' => $tagOperator,
            ],
        ], []);

        $this->assertCount($expectedCount, $result);
        $this->assertSame(
            $expectedCount,
            $this->smartContentProvider->countBy([
                ...$this->getDefaultFilters(),
                ...[
                    'locale' => 'en',
                    'tags' => $tags,
                    'tagOperator' => $tagOperator,
                ],
            ]),
        );

        $resultIds = \array_map(fn ($media) => $media['id'], $result);

        foreach ($expectedKeys as $key) {
            $this->assertContains(self::$media[$key]->getId(), $resultIds, "Media '" . $key . "' should be in the result");
        }
    }

    /**
     * @param string[] $categoryKeys
     * @param 'AND'|'OR' $operator
     * @param string[] $expectedKeys
     */
    #[DataProvider('categoryFilterProvider')]
    public function testWebsiteCategoryFiltering(array $categoryKeys, string $operator, array $expectedKeys, int $expectedCount): void
    {
        $filters = [
            ...$this->getDefaultFilters(),
            'websiteCategories' => \array_map(fn ($key) => (string) self::$categories[$key]->getId(), $categoryKeys),
            'websiteCategoryOperator' => $operator,
        ];

        $this->assertFilterResult($filters, $expectedKeys, $expectedCount);
    }

    /**
     * @param string[] $tagKeys
     * @param 'AND'|'OR' $operator
     * @param string[] $expectedKeys
     */
    #[DataProvider('tagFilterProvider')]
    public function testWebsiteTagFiltering(array $tagKeys, string $operator, array $expectedKeys, int $expectedCount): void
    {
        $filters = [
            ...$this->getDefaultFilters(),
            'websiteTags' => $tagKeys,
            'websiteTagOperator' => $operator,
        ];

        $this->assertFilterResult($filters, $expectedKeys, $expectedCount);
    }

    public function testCategoryAndWebsiteCategoryFilters(): void
    {
        $filters = [
            ...$this->getDefaultFilters(),
            'categories' => [self::$categories['tech']->getId()],
            'websiteCategories' => [(string) self::$categories['health']->getId()],
        ];

        $this->assertFilterResult($filters, ['tech_health', 'multi_category_multi_tag'], 2);
    }

    public function testFindFlatByCategoryAndTagFilters(): void
    {
        $result = $this->smartContentProvider->findFlatBy([
            ...$this->getDefaultFilters(),
            ...[
                'locale' => 'en',
                'categories' => [self::$categories['health']->getId()],
                'tags' => [self::$tags['fitness']],
            ],
        ], []);

        $this->assertCount(5, $result);
        $this->assertSame(
            5,
            $this->smartContentProvider->countBy([
                ...$this->getDefaultFilters(),
                ...[
                    'locale' => 'en',
                    'categories' => [self::$categories['health']->getId()],
                    'tags' => [self::$tags['fitness']],
                ],
            ]),
        );

        $resultIds = \array_map(
            fn ($media) => $media['id'],
            $result,
        );

        $expectedKeys = ['health1', 'health2', 'tech_health', 'sports_health', 'multi_category_multi_tag'];
        foreach ($expectedKeys as $key) {
            $this->assertContains(self::$media[$key]->getId(), $resultIds, "Media '" . $key . "' should be in the result");
        }
    }

    public function testFindFlatByLimitAndPageFirst(): void
    {
        $result = $this->smartContentProvider->findFlatBy([
            ...$this->getDefaultFilters(),
            ...[
                'locale' => 'en',
                'limit' => 5,
                'page' => 1,
            ],
        ], [
            'fileVersionMeta.title' => 'asc',
        ]);

        $this->assertCount(5, $result);
        $this->assertSame(
            15,
            $this->smartContentProvider->countBy([
                ...$this->getDefaultFilters(),
                ...[
                    'locale' => 'en',
                    'limit' => 5,
                    'page' => 1,
                ],
            ]),
        );

        $this->assertSame('Cloud Computing', $result[0]['title']);
    }

    public function testFindFlatByMaxPerPageAndPageSecond(): void
    {
        $page = 2;
        $maxPerPage = 5;

        $result = $this->smartContentProvider->findFlatBy([
            ...$this->getDefaultFilters(),
            ...['locale' => 'en', 'limit' => $maxPerPage, 'offset' => ($page - 1) * $maxPerPage],
        ], [
            'fileVersionMeta.title' => 'asc',
        ]);

        $this->assertCount(5, $result);
        $this->assertSame(
            15,
            $this->smartContentProvider->countBy([
                ...$this->getDefaultFilters(),
                ...['locale' => 'en'],
            ]),
        );
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string[]}>
     */
    public static function sortingProvider(): array
    {
        return [
            'title_asc' => [
                ['fileVersionMeta.title' => 'asc'],
                ['tech2', 'multi_category_multi_tag', 'entertainment_business', 'business2', 'health1', 'sports1', 'health2', 'tech1', 'entertainment1', 'entertainment2', 'sports_health', 'business1', 'tech_health', 'sports2', 'business_tech'],
            ],
            'title_desc' => [
                ['fileVersionMeta.title' => 'desc'],
                ['business_tech', 'sports2', 'tech_health', 'business1', 'sports_health', 'entertainment2', 'entertainment1', 'tech1', 'health2', 'sports1', 'health1', 'business2', 'entertainment_business', 'multi_category_multi_tag', 'tech2'],
            ],
            'created_asc' => [
                ['media.created' => 'asc'],
                ['tech1', 'tech2', 'sports1', 'sports2', 'health1', 'health2', 'business1', 'business2', 'entertainment1', 'entertainment2', 'tech_health', 'sports_health', 'business_tech', 'entertainment_business', 'multi_category_multi_tag'],
            ],
        ];
    }

    /**
     * @param array<string, string> $sortBy
     * @param string[] $expectedOrder
     */
    #[DataProvider('sortingProvider')]
    public function testSorting(array $sortBy, array $expectedOrder, ?int $limit = null): void
    {
        $filters = [...$this->getDefaultFilters(), ...['locale' => 'en']];
        if (null !== $limit) {
            $filters['limitResult'] = $limit;
        }

        $result = $this->smartContentProvider->findFlatBy($filters, $sortBy);

        $actualKeys = $this->getMediaKeysFromResults($result);
        $this->assertSame($expectedOrder, $actualKeys);
    }

    public function testFindFlatByPaginatesEqualSortValuesWithoutGapsOrDuplicates(): void
    {
        $filters = [...$this->getDefaultFilters(), 'locale' => 'en'];
        // the fixtures are saved within a second or two, so several share their "changed" value
        $sortBys = ['media.changed' => 'asc'];

        $allIds = \array_column($this->smartContentProvider->findFlatBy($filters, $sortBys), 'id');

        $ids = [];
        for ($offset = 0; $offset < \count($allIds); $offset += 4) {
            $result = $this->smartContentProvider->findFlatBy([...$filters, 'limit' => 4, 'offset' => $offset], $sortBys);
            $ids = [...$ids, ...\array_column($result, 'id')];
        }

        $this->assertCount(15, $allIds);
        $this->assertSame($allIds, $ids);
    }

    /**
     * @return array<string, array{0: string, 1: string[], 2: int}>
     */
    public static function dataSourceProvider(): array
    {
        return [
            'tech_collection' => [
                'tech',
                ['tech1', 'tech2', 'business_tech'],
                3,
            ],
            'sports_collection' => [
                'sports',
                ['sports1', 'sports2', 'sports_health'],
                3,
            ],
            'main_collection' => [
                'main',
                [
                    'health1', 'health2', 'business1', 'business2',
                    'entertainment1', 'entertainment2', 'tech_health',
                    'entertainment_business', 'multi_category_multi_tag',
                ],
                9,
            ],
        ];
    }

    /**
     * @param string[] $expectedKeys
     */
    #[DataProvider('dataSourceProvider')]
    public function testDataSourceFiltering(string $dataSource, array $expectedKeys, int $expectedCount): void
    {
        $dataSourceId = (string) self::$collections[$dataSource]->getId();

        $result = $this->smartContentProvider->findFlatBy([
            ...$this->getDefaultFilters(),
            ...[
                'locale' => 'en',
                'dataSource' => $dataSourceId,
                'includeSubFolders' => false,
            ],
        ], []);

        $this->assertCount($expectedCount, $result);
        $actualKeys = $this->getMediaKeysFromResults($result);
        $this->assertSame($expectedKeys, $actualKeys);

        $this->assertSame(
            $expectedCount,
            $this->smartContentProvider->countBy([
                ...$this->getDefaultFilters(),
                ...[
                    'locale' => 'en',
                    'dataSource' => $dataSourceId,
                    'includeSubFolders' => false,
                ],
            ]),
        );
    }

    /**
     * @return array<string, array{0: string, 1: string[], 2: int}>
     */
    public static function typeFilterProvider(): array
    {
        return [
            'image_type' => [
                MediaInterface::TYPE_IMAGE,
                ['tech1', 'sports1', 'health2', 'business2', 'tech_health', 'multi_category_multi_tag'],
                6,
            ],
            'video_type' => [
                MediaInterface::TYPE_VIDEO,
                ['tech2', 'sports2', 'entertainment1', 'entertainment2', 'entertainment_business'],
                5,
            ],
            'document_type' => [
                MediaInterface::TYPE_DOCUMENT,
                ['health1', 'business1', 'sports_health', 'business_tech'],
                4,
            ],
        ];
    }

    /**
     * @param string[] $expectedKeys
     */
    #[DataProvider('typeFilterProvider')]
    public function testTypeFiltering(string $mediaType, array $expectedKeys, int $expectedCount): void
    {
        $result = $this->smartContentProvider->findFlatBy([
            ...$this->getDefaultFilters(),
            ...[
                'locale' => 'en',
                'types' => [$mediaType],
            ],
        ], []);

        $this->assertCount($expectedCount, $result);
        $actualKeys = $this->getMediaKeysFromResults($result);

        foreach ($expectedKeys as $key) {
            $this->assertContains($key, $actualKeys, "Media '$key' should be in {$mediaType} type results");
        }

        $this->assertSame(
            $expectedCount,
            $this->smartContentProvider->countBy([
                ...$this->getDefaultFilters(),
                ...[
                    'locale' => 'en',
                    'types' => [$mediaType],
                ],
            ]),
        );
    }

    /**
     * @return array<string, array{0: string, 1: string[], 2: int}>
     */
    public static function mimetypeFilterProvider(): array
    {
        return [
            'svg' => [
                'image/svg+xml',
                ['health2', 'tech_health', 'multi_category_multi_tag'],
                3,
            ],
            'jpeg' => [
                'image/jpeg',
                ['sports1'],
                1,
            ],
            'png' => [
                'image/png',
                ['tech1', 'business2'],
                2,
            ],
            'mp4' => [
                'video/mp4',
                ['tech2', 'entertainment1', 'entertainment2'],
                3,
            ],
            'mkv' => [
                'video/x-matroska',
                ['sports2', 'entertainment_business'],
                2,
            ],
            'pdf' => [
                'application/pdf',
                ['health1', 'business1', 'business_tech'],
                3,
            ],
            'richtext' => [
                'application/richtext',
                ['sports_health'],
                1,
            ],
        ];
    }

    /**
     * @param string[] $expectedKeys
     */
    #[DataProvider('mimetypeFilterProvider')]
    public function testMimeTypeFiltering(string $mimeType, array $expectedKeys, int $expectedCount): void
    {
        $result = $this->smartContentProvider->findFlatBy([
            ...$this->getDefaultFilters(),
            ...[
                'locale' => 'en',
                'mimetype' => $mimeType,
            ],
        ], []);

        $this->assertCount($expectedCount, $result);
        $actualKeys = $this->getMediaKeysFromResults($result);

        foreach ($expectedKeys as $key) {
            $this->assertContains($key, $actualKeys, "Media '$key' should be in {$mimeType} mimetype results");
        }

        $this->assertSame(
            $expectedCount,
            $this->smartContentProvider->countBy([
                ...$this->getDefaultFilters(),
                ...[
                    'locale' => 'en',
                    'mimetype' => $mimeType,
                ],
            ]),
        );
    }

    public function testFindFlatByPartialCombinedFilters(): void
    {
        $result = $this->smartContentProvider->findFlatBy([
            ...$this->getDefaultFilters(),
            ...[
                'locale' => 'en',
                'dataSource' => (string) self::$collections['main']->getId(),
                'mimetype' => 'video/mp4',
                'includeSubFolders' => true,
            ],
        ], []);

        $this->assertCount(2, $result); // entertainment1, entertainment2 (all media with video/mp4 mimetype in main collection)
        $this->assertSame(
            2,
            $this->smartContentProvider->countBy([
                ...$this->getDefaultFilters(),
                ...[
                    'locale' => 'en',
                    'dataSource' => (string) self::$collections['main']->getId(),
                    'mimetype' => 'video/mp4',
                    'includeSubFolders' => true,
                ],
            ]),
        );

        $resultIds = \array_map(
            fn ($media) => $media['id'],
            $result,
        );

        $expectedKeys = ['entertainment1', 'entertainment2'];
        foreach ($expectedKeys as $key) {
            $this->assertContains(self::$media[$key]->getId(), $resultIds, "Media '$key' should be in the partial combined filter result");
        }
        $this->assertCount(\count($expectedKeys), $resultIds);
    }

    public function testFindFlatByCombinedFilters(): void
    {
        $result = $this->smartContentProvider->findFlatBy([
            ...$this->getDefaultFilters(),
            ...[
                'locale' => 'en',
                'dataSource' => (string) self::$collections['main']->getId(),
                'types' => [MediaInterface::TYPE_IMAGE],
                'categories' => [self::$categories['health']->getId()],
                'categoryOperator' => 'OR',
            ],
        ], []);

        $this->assertCount(3, $result); // health2, tech_health, multi_category_multi_tag (all images in main collection with health category)
        $this->assertSame(
            3,
            $this->smartContentProvider->countBy([
                ...$this->getDefaultFilters(),
                ...[
                    'locale' => 'en',
                    'dataSource' => (string) self::$collections['main']->getId(),
                    'types' => [MediaInterface::TYPE_IMAGE],
                    'categories' => [self::$categories['health']->getId()],
                    'categoryOperator' => 'OR',
                ],
            ]),
        );

        $resultIds = \array_map(
            fn ($media) => $media['id'],
            $result,
        );

        $expectedKeys = ['health2', 'tech_health', 'multi_category_multi_tag'];
        foreach ($expectedKeys as $key) {
            $this->assertContains(self::$media[$key]->getId(), $resultIds, "Media '$key' should be in the combined filter result");
        }
        $this->assertCount(\count($expectedKeys), $resultIds);
    }

    /**
     * @param MediaData $data
     * @param int[] $categoryIds
     * @param int[] $tagIds
     */
    private static function createAndEnhanceMedia(
        CollectionInterface $collection,
        array $data = [],
        array $categoryIds = [],
        array $tagIds = [],
        ?\DateTimeInterface $createdAt = null,
    ): MediaInterface {
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');

        $media = self::createMedia($collection, $data);

        if (null !== $createdAt) {
            $immutableCreatedAt = $createdAt instanceof \DateTimeImmutable
                ? $createdAt
                : \DateTimeImmutable::createFromInterface($createdAt);
            $media->setCreated($immutableCreatedAt);
        }

        $file = $media->getFiles()->first();
        if ($file) {
            $fileVersion = $file->getFileVersions()->first();
            if ($fileVersion) {
                foreach ($categoryIds as $categoryId) {
                    /** @var CategoryInterface $category */
                    $category = $entityManager->getReference(CategoryInterface::class, $categoryId);
                    $fileVersion->addCategory($category);
                }

                foreach ($tagIds as $tagId) {
                    /** @var Tag $tag */
                    $tag = $entityManager->getReference(Tag::class, $tagId);
                    $fileVersion->addTag($tag);
                }

                $entityManager->persist($fileVersion);
            }
        }

        $entityManager->flush();

        return $media;
    }

    /**
     * @return SmartContentBaseFilters
     */
    private function getDefaultFilters(): array
    {
        return [
            'categories' => [],
            'categoryOperator' => 'OR',
            'websiteCategories' => [],
            'websiteCategoryOperator' => 'OR',
            'tags' => [],
            'tagOperator' => 'OR',
            'websiteTags' => [],
            'websiteTagOperator' => 'OR',
            'types' => [],
            'typesOperator' => 'OR',
            'locale' => 'en',
            'webspaceKey' => null,
            'dataSource' => (string) self::$collections['all']->getId(),
            'limit' => null,
            'offset' => 0,
            'includeSubFolders' => true,
            'excludeDuplicates' => false,
        ];
    }

    /**
     * @param array<array{id: string}> $results
     *
     * @return string[]
     */
    private function getMediaKeysFromResults(array $results): array
    {
        $idToKeyMap = [];
        foreach (self::$media as $key => $media) {
            $idToKeyMap[(string) $media->getId()] = $key;
        }

        return \array_map(fn ($item) => $idToKeyMap[$item['id']], $results);
    }

    /**
     * @param SmartContentBaseFilters $filters
     * @param string[] $expectedKeys
     */
    private function assertFilterResult(array $filters, array $expectedKeys, int $expectedCount): void
    {
        $result = $this->smartContentProvider->findFlatBy($filters, []);

        $this->assertCount($expectedCount, $result);
        $this->assertSame($expectedCount, $this->smartContentProvider->countBy($filters));

        $resultIds = \array_map(fn ($item) => $item['id'], $result);
        foreach ($expectedKeys as $key) {
            $this->assertContains(self::$media[$key]->getId(), $resultIds, "Media '" . $key . "' should be in the result");
        }
    }

    public function testFindFlatByExcludesTheStoredIdsWithExcludeDuplicates(): void
    {
        $store = $this->createDeduplicationStore();
        $filters = [...$this->getDefaultFilters(), 'locale' => 'en'];

        $allIds = \array_map(fn (array $item) => (string) $item['id'], $this->smartContentProvider->findFlatBy($filters, []));
        $this->assertNotEmpty($allIds);

        $store->reset();
        $store->add(MediaInterface::RESOURCE_KEY, $allIds[0]);

        $filters['excludeDuplicates'] = true;
        $this->assertSame(\count($allIds) - 1, $this->smartContentProvider->countBy($filters));
        $ids = \array_map(fn (array $item) => (string) $item['id'], $this->smartContentProvider->findFlatBy($filters, []));

        $this->assertNotContains($allIds[0], $ids);
        $this->assertCount(\count($allIds) - 1, $ids);
    }

    public function testFindFlatByKeepsTheStoredIdsWithoutExcludeDuplicates(): void
    {
        $store = $this->createDeduplicationStore();
        $filters = [...$this->getDefaultFilters(), 'locale' => 'en', 'excludeDuplicates' => false];

        $allIds = \array_map(fn (array $item) => (string) $item['id'], $this->smartContentProvider->findFlatBy($filters, []));

        $store->reset();
        $store->add(MediaInterface::RESOURCE_KEY, $allIds[0]);

        $ids = \array_map(fn (array $item) => (string) $item['id'], $this->smartContentProvider->findFlatBy($filters, []));

        $this->assertContains($allIds[0], $ids);
        $this->assertCount(\count($allIds), $ids);
        $this->assertSame(\count($allIds), $this->smartContentProvider->countBy($filters));
    }

    public function testFindFlatByExcludesTheNumericExcludedIds(): void
    {
        $filters = [...$this->getDefaultFilters(), 'locale' => 'en'];

        $allIds = \array_map(fn (array $item) => (string) $item['id'], $this->smartContentProvider->findFlatBy($filters, []));
        $this->assertNotEmpty($allIds);

        $filters['excluded'] = [$allIds[0]];
        $ids = \array_map(fn (array $item) => (string) $item['id'], $this->smartContentProvider->findFlatBy($filters, []));

        $this->assertNotContains($allIds[0], $ids);
        $this->assertCount(\count($allIds) - 1, $ids);
        $this->assertSame(\count($allIds) - 1, $this->smartContentProvider->countBy($filters));
    }

    public function testFindFlatByAddsTheResultsToTheDeduplicationStore(): void
    {
        $store = $this->createDeduplicationStore();

        $result = $this->smartContentProvider->findFlatBy([...$this->getDefaultFilters(), 'locale' => 'en'], []);

        $ids = \array_map(fn (array $item) => (string) $item['id'], $result);
        $this->assertNotEmpty($ids);
        $this->assertEqualsCanonicalizing($ids, $store->getIds(MediaInterface::RESOURCE_KEY));
    }

    private function createDeduplicationStore(): DeduplicationStore
    {
        $store = self::getContainer()->get('sulu_content.deduplication_store');
        $store->reset();

        return $store;
    }

    public function testInstantiatingWithoutDeduplicationStoreIsDeprecated(): void
    {
        $container = self::getContainer();
        $deprecations = [];
        \set_error_handler(static function(int $errorNumber, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED);

        try {
            new MediaSmartContentProvider(
                $container->get('doctrine.orm.entity_manager'),
                $container->get('sulu_admin.smart_content_query_enhancer'),
                $container->get('translator'),
                $container->get('sulu_core.webspace.webspace_manager'),
                $container->get('sulu_security.access_control_query_enhancer'),
                $container->get('security.helper'),
            );
        } finally {
            \restore_error_handler();
        }

        $this->assertSame(['Since sulu/sulu 3.0.12: Instantiating ' . MediaSmartContentProvider::class . ' without the $deduplicationStore argument is deprecated.'], $deprecations);
    }
}
