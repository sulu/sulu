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

use Sulu\Bundle\AdminBundle\SmartContent\SmartContentProviderInterface;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Sulu\Snippet\Tests\Traits\CreateSnippetTrait;

class SnippetSmartContentPaginationTest extends SuluTestCase
{
    use CreateSnippetTrait;

    private const SNIPPET_COUNT = 25;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::purgeDatabase();
        self::bootKernel();

        for ($i = 0; $i < self::SNIPPET_COUNT; ++$i) {
            self::createSnippet(['en' => ['live' => ['template' => 'snippet', 'title' => 'Equal Title']]]);
        }
    }

    public function testFindFlatByPaginatesEqualSortValuesWithoutGapsOrDuplicates(): void
    {
        /** @var SmartContentProviderInterface $smartContentProvider */
        $smartContentProvider = $this->getContainer()->get('sulu_snippet.snippet_smart_content_provider');

        $filters = [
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
        $sortBys = ['title' => 'asc'];

        $allIds = \array_column($smartContentProvider->findFlatBy($filters, $sortBys), 'id');

        $ids = [];
        for ($offset = 0; $offset < \count($allIds); $offset += 4) {
            $result = $smartContentProvider->findFlatBy([...$filters, 'limit' => 4, 'offset' => $offset], $sortBys);
            $ids = [...$ids, ...\array_column($result, 'id')];
        }

        $this->assertCount(self::SNIPPET_COUNT, $allIds);
        $this->assertSame($allIds, $ids);
    }
}
