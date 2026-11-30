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

namespace Sulu\Snippet\Tests\Functional\Infrastructure\Sulu\Content;

use Doctrine\ORM\EntityManagerInterface;
use Sulu\Bundle\AdminBundle\SmartContent\Configuration\ProviderConfiguration;
use Sulu\Bundle\AdminBundle\SmartContent\SmartContentProviderInterface;
use Sulu\Bundle\CategoryBundle\Entity\CategoryInterface;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Sulu\Content\Application\DeduplicationStore\DeduplicationStore;
use Sulu\Content\Tests\Traits\CreateCategoryTrait;
use Sulu\Content\Tests\Traits\CreateTagTrait;
use Sulu\Snippet\Domain\Model\SnippetInterface;
use Sulu\Snippet\Infrastructure\Sulu\Content\SnippetSmartContentProvider;
use Sulu\Snippet\Tests\Traits\CreateSnippetTrait;

/**
 * @phpstan-import-type SmartContentBaseFilters from SmartContentProviderInterface
 */
class SnippetSmartContentProviderTest extends SuluTestCase
{
    use CreateCategoryTrait;
    use CreateSnippetTrait;
    use CreateTagTrait;

    private readonly SmartContentProviderInterface $smartContentProvider;

    /**
     * @var array<string, SnippetInterface>
     */
    private static array $snippets = [];

    /**
     * @var array<string, CategoryInterface>
     */
    private static array $categories = [];

    /**
     * @var array<string, int>
     */
    private static array $tags = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->smartContentProvider = $this->getContainer()->get('sulu_snippet.snippet_smart_content_provider');
    }

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::purgeDatabase();
        self::bootKernel();

        $entityManager = self::getEntityManager();

        self::$categories['tech'] = self::createCategory(['en' => ['title' => 'Technology']]);
        self::$categories['sports'] = self::createCategory(['en' => ['title' => 'Sports']]);
        $entityManager->flush();

        $tagEntities = [];
        foreach (['mobile', 'football'] as $tagName) {
            $tagEntities[$tagName] = self::createTag(['name' => $tagName]);
        }
        $entityManager->flush();

        foreach ($tagEntities as $tagName => $tagEntity) {
            self::$tags[$tagName] = $tagEntity->getId();
        }

        self::$snippets['default'] = self::createSnippet([
            'en' => [
                'live' => [
                    'template' => 'snippet',
                    'title' => 'Default Snippet',
                    'excerptCategories' => [self::$categories['tech']->getId()],
                    'excerptTags' => [self::$tags['mobile']],
                ],
            ],
        ]);

        self::$snippets['alternate'] = self::createSnippet([
            'en' => [
                'live' => [
                    'template' => 'snippet-alternate',
                    'title' => 'Alternate Snippet',
                    'excerptCategories' => [self::$categories['sports']->getId()],
                    'excerptTags' => [self::$tags['football']],
                ],
            ],
        ]);
    }

    public function testFindFlatByXmlTemplateKeysIntersectsWithUiGroups(): void
    {
        $result = $this->smartContentProvider->findFlatBy(
            [
                ...$this->getDefaultFilters(),
                ...['locale' => 'en', 'types' => ['default']],
            ],
            [],
            ['templateKeys' => 'snippet,snippet-alternate'],
        );

        $this->assertCount(1, $result);
        $this->assertSame(
            1,
            $this->smartContentProvider->countBy(
                [
                    ...$this->getDefaultFilters(),
                    ...['locale' => 'en', 'types' => ['default']],
                ],
                ['templateKeys' => 'snippet,snippet-alternate'],
            ),
        );

        $resultIds = \array_map(fn ($snippet) => $snippet['id'], $result);
        $this->assertContains(self::$snippets['default']->getUuid(), $resultIds);
    }

    public function testFindFlatByUiGroupOutsideXmlTemplateKeysReturnsZero(): void
    {
        $result = $this->smartContentProvider->findFlatBy(
            [
                ...$this->getDefaultFilters(),
                ...['locale' => 'en', 'types' => ['alternate-group']],
            ],
            [],
            ['templateKeys' => 'snippet'],
        );

        $this->assertCount(0, $result);
        $this->assertSame(
            0,
            $this->smartContentProvider->countBy(
                [
                    ...$this->getDefaultFilters(),
                    ...['locale' => 'en', 'types' => ['alternate-group']],
                ],
                ['templateKeys' => 'snippet'],
            ),
        );
    }

    public function testFindFlatByXmlGroupsRestrictsTheResult(): void
    {
        $result = $this->smartContentProvider->findFlatBy(
            [
                ...$this->getDefaultFilters(),
                ...['locale' => 'en'],
            ],
            [],
            ['groups' => 'alternate-group'],
        );

        $this->assertCount(1, $result);

        $resultIds = \array_map(fn ($snippet) => $snippet['id'], $result);
        $this->assertContains(self::$snippets['alternate']->getUuid(), $resultIds);
    }

    public function testFindFlatByUiGroupOutsideXmlGroupsReturnsZero(): void
    {
        $result = $this->smartContentProvider->findFlatBy(
            [
                ...$this->getDefaultFilters(),
                ...['locale' => 'en', 'types' => ['default']],
            ],
            [],
            ['groups' => 'alternate-group'],
        );

        $this->assertCount(0, $result);
        $this->assertSame(
            0,
            $this->smartContentProvider->countBy(
                [
                    ...$this->getDefaultFilters(),
                    ...['locale' => 'en', 'types' => ['default']],
                ],
                ['groups' => 'alternate-group'],
            ),
        );
    }

    public function testFindFlatByCategoryFiltersByExcerptCategory(): void
    {
        $filters = [
            ...$this->getDefaultFilters(),
            ...['categories' => [self::$categories['tech']->getId()]],
        ];

        $result = $this->smartContentProvider->findFlatBy($filters, []);

        $this->assertCount(1, $result);
        $this->assertSame(self::$snippets['default']->getUuid(), $result[0]['id']);
        $this->assertSame(1, $this->smartContentProvider->countBy($filters));
    }

    public function testFindFlatByTagFiltersByExcerptTag(): void
    {
        $filters = [
            ...$this->getDefaultFilters(),
            ...['tags' => [self::$tags['football']]],
        ];

        $result = $this->smartContentProvider->findFlatBy($filters, []);

        $this->assertCount(1, $result);
        $this->assertSame(self::$snippets['alternate']->getUuid(), $result[0]['id']);
        $this->assertSame(1, $this->smartContentProvider->countBy($filters));
    }

    public function testFindFlatByIncludesGroupAndLocaleForDeepLinking(): void
    {
        /** @var array<array{id: string, title: string, group: string, locale: string}> $result */
        $result = $this->smartContentProvider->findFlatBy([...$this->getDefaultFilters(), ...['locale' => 'en']], []);

        $itemsByUuid = [];
        foreach ($result as $item) {
            $itemsByUuid[$item['id']] = $item;
        }

        // "default" uses the "snippet" template, which is not part of a configured group
        $defaultItem = $itemsByUuid[self::$snippets['default']->getUuid()];
        $this->assertSame('default', $defaultItem['group']);
        $this->assertSame('en', $defaultItem['locale']);

        // "alternate" uses the "snippet-alternate" template, which belongs to the "alternate-group"
        $alternateItem = $itemsByUuid[self::$snippets['alternate']->getUuid()];
        $this->assertSame('alternate-group', $alternateItem['group']);
        $this->assertSame('en', $alternateItem['locale']);
    }

    public function testFindFlatByReturnsRequestedLocaleNotAHardcodedOne(): void
    {
        $germanSnippet = self::createSnippet([
            'de' => [
                'live' => [
                    'template' => 'snippet',
                    'title' => 'Deutsches Snippet',
                ],
            ],
        ]);

        /** @var array<array{id: string, title: string, group: string, locale: string}> $result */
        $result = $this->smartContentProvider->findFlatBy([...$this->getDefaultFilters(), ...['locale' => 'de']], []);

        $itemsByUuid = [];
        foreach ($result as $item) {
            $itemsByUuid[$item['id']] = $item;
        }

        $this->assertArrayHasKey($germanSnippet->getUuid(), $itemsByUuid);
        $this->assertSame('de', $itemsByUuid[$germanSnippet->getUuid()]['locale']);
    }

    public function testGetConfigurationHasGroupAwareView(): void
    {
        /** @var ProviderConfiguration $configuration */
        $configuration = $this->smartContentProvider->getConfiguration();

        $this->assertSame('sulu_snippet.snippet.edit_tabs_{group}', $configuration->getView());
        $this->assertSame(['id' => 'id', 'locale' => 'locale'], $configuration->getResultToView());
        $this->assertSame(['group' => 'group'], $configuration->getResultToViewName());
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
            'dataSource' => null,
            'limit' => null,
            'offset' => 0,
            'includeSubFolders' => false,
            'excludeDuplicates' => false,
        ];
    }

    protected static function getEntityManager(): EntityManagerInterface
    {
        return self::getContainer()->get('doctrine.orm.entity_manager');
    }

    public function testFindFlatByExcludesTheExcludedIds(): void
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

    public function testFindFlatByExcludesTheStoredIdsWithExcludeDuplicates(): void
    {
        $store = $this->createDeduplicationStore();
        $filters = [...$this->getDefaultFilters(), 'locale' => 'en'];

        $allIds = \array_map(fn (array $item) => (string) $item['id'], $this->smartContentProvider->findFlatBy($filters, []));
        $this->assertNotEmpty($allIds);

        $store->reset();
        $store->add(SnippetInterface::RESOURCE_KEY, $allIds[0]);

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
        $store->add(SnippetInterface::RESOURCE_KEY, $allIds[0]);

        $ids = \array_map(fn (array $item) => (string) $item['id'], $this->smartContentProvider->findFlatBy($filters, []));

        $this->assertContains($allIds[0], $ids);
        $this->assertCount(\count($allIds), $ids);
        $this->assertSame(\count($allIds), $this->smartContentProvider->countBy($filters));
    }

    public function testFindFlatByAddsTheResultsToTheDeduplicationStore(): void
    {
        $store = $this->createDeduplicationStore();

        $result = $this->smartContentProvider->findFlatBy([...$this->getDefaultFilters(), 'locale' => 'en'], []);

        $ids = \array_map(fn (array $item) => (string) $item['id'], $result);
        $this->assertNotEmpty($ids);
        $this->assertEqualsCanonicalizing($ids, $store->getIds(SnippetInterface::RESOURCE_KEY));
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
            new SnippetSmartContentProvider(
                $container->get('sulu_content.dimension_content_query_enhancer'),
                $container->get('sulu_admin.smart_content_query_enhancer'),
                $container->get('doctrine.orm.entity_manager'),
                $container->get('sulu_admin.metadata_group_provider'),
            );
        } finally {
            \restore_error_handler();
        }

        $this->assertSame(['Since sulu/sulu 3.0.12: Instantiating ' . SnippetSmartContentProvider::class . ' without the $deduplicationStore argument is deprecated.'], $deprecations);
    }
}
