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

namespace Sulu\Snippet\Tests\Functional\Infrastructure\Symfony\Twig;

use Sulu\Bundle\HttpCacheBundle\ReferenceStore\ReferenceStoreInterface;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Sulu\Content\Tests\Functional\Traits\CreateMediaTrait;
use Sulu\Snippet\Domain\Model\SnippetAreaInterface;
use Sulu\Snippet\Infrastructure\Symfony\Twig\SnippetAreaTwigExtension;
use Sulu\Snippet\Tests\Traits\CreateSnippetTrait;

class SnippetAreaTwigExtensionTest extends SuluTestCase
{
    use CreateMediaTrait;
    use CreateSnippetTrait;

    private SnippetAreaTwigExtension $snippetAreaTwigExtension;

    protected function setUp(): void
    {
        self::purgeDatabase();

        $this->snippetAreaTwigExtension = self::getContainer()->get('sulu_snippet.snippet_area_twig_extension');
    }

    public function testLoadSnippetByAreaWithoutProperties(): void
    {
        $collection = self::createCollection(['title' => 'Test Collection', 'locale' => 'en']);
        $media = self::createMedia($collection, ['title' => 'Test Image', 'locale' => 'en']);

        self::getEntityManager()->flush();

        $snippet = static::createSnippet([
            'en' => [
                'live' => [
                    'template' => 'snippet',
                    'title' => 'Test Snippet',
                    'description' => 'This is a test snippet description',
                    'image' => [
                        'id' => $media->getId(),
                    ],
                ],
            ],
        ]);
        static::createSnippetArea('hotel', 'sulu-io', $snippet);

        self::getEntityManager()->flush();

        $result = $this->snippetAreaTwigExtension->loadSnippetByArea('hotel', [], 'sulu-io', 'en');

        $this->assertIsArray($result);
        $this->assertArrayHasKey('content', $result);

        /** @var array<string, mixed> $content */
        $content = $result['content'];
        $this->assertEmpty($content);
    }

    public function testLoadSnippetByAreaWithProperties(): void
    {
        $collection = self::createCollection(['title' => 'Test Collection', 'locale' => 'en']);
        $media = self::createMedia($collection, ['title' => 'Test Image', 'locale' => 'en']);

        self::getEntityManager()->flush();

        $snippet = static::createSnippet([
            'en' => [
                'live' => [
                    'template' => 'snippet',
                    'title' => 'Test Snippet with Properties',
                    'description' => 'Description for properties test',
                    'image' => [
                        'id' => $media->getId(),
                    ],
                ],
            ],
        ]);
        static::createSnippetArea('hotel', 'sulu-io', $snippet);

        self::getEntityManager()->flush();

        $properties = [
            'title' => 'title',
            'description' => 'description',
        ];

        $result = $this->snippetAreaTwigExtension->loadSnippetByArea('hotel', $properties, 'sulu-io', 'en');

        $this->assertIsArray($result);
        $this->assertArrayHasKey('title', $result);
        $this->assertSame('Test Snippet with Properties', $result['title']);
        $this->assertArrayHasKey('description', $result);
        $this->assertSame('Description for properties test', $result['description']);

        if (isset($result['content'])) {
            $this->assertEmpty($result['content']);
        }
        $this->assertArrayNotHasKey('image', $result);
    }

    public function testLoadSnippetByAreaAddsTagsToTheHttpCacheReferenceStore(): void
    {
        $snippet = static::createSnippet([
            'en' => ['live' => ['template' => 'snippet', 'title' => 'Tagged Snippet']],
        ]);
        static::createSnippetArea('hotel', 'sulu-io', $snippet);
        self::getEntityManager()->flush();
        self::getEntityManager()->clear();

        /** @var ReferenceStoreInterface $referenceStore */
        $referenceStore = self::getContainer()->get('sulu_http_cache.reference_store');

        $this->snippetAreaTwigExtension->loadSnippetByArea('hotel', ['title' => 'title'], 'sulu-io', 'en');

        $tags = $referenceStore->getAll();
        $this->assertContains($snippet->getUuid(), $tags);
        $this->assertContains('snippet_areas-hotel', $tags);

        // The store has to be empty for the next request of a long running process.
        self::getContainer()->get('services_resetter')->reset();
        $this->assertSame([], $referenceStore->getAll());
    }

    public function testLoadSnippetByAreaInTwoLocales(): void
    {
        $snippet = static::createSnippet([
            'en' => ['live' => ['template' => 'snippet', 'title' => 'English Snippet']],
            'de' => ['live' => ['template' => 'snippet', 'title' => 'Deutsches Snippet']],
        ]);
        static::createSnippetArea('hotel', 'sulu-io', $snippet);
        self::getEntityManager()->flush();
        self::getEntityManager()->clear();

        $english = $this->snippetAreaTwigExtension->loadSnippetByArea('hotel', ['title' => 'title'], 'sulu-io', 'en');
        $german = $this->snippetAreaTwigExtension->loadSnippetByArea('hotel', ['title' => 'title'], 'sulu-io', 'de');

        $this->assertSame('English Snippet', $english['title'] ?? null);
        $this->assertSame('Deutsches Snippet', $german['title'] ?? null);
    }

    public function testLoadSnippetByAreaAddsHttpCacheReferences(): void
    {
        $snippet = static::createSnippet([
            'en' => ['live' => ['template' => 'snippet', 'title' => 'English Snippet']],
        ]);
        static::createSnippetArea('hotel', 'sulu-io', $snippet);
        self::getEntityManager()->flush();

        $this->snippetAreaTwigExtension->loadSnippetByArea('hotel', [], 'sulu-io', 'en');

        /** @var ReferenceStoreInterface $referenceStore */
        $referenceStore = self::getContainer()->get('sulu_http_cache.reference_store');

        $this->assertContains($snippet->getUuid(), $referenceStore->getAll());
        $this->assertContains(SnippetAreaInterface::RESOURCE_KEY . '-hotel', $referenceStore->getAll());
    }

    public function testLoadSnippetByAreaReturnsNullWhenAreaNotFound(): void
    {
        $result = $this->snippetAreaTwigExtension->loadSnippetByArea('nonexistent', [], 'sulu-io', 'en');

        $this->assertNull($result);
    }

    public function testLoadSnippetByAreaReturnsNullWhenNoSnippetAssigned(): void
    {
        $snippet = static::createSnippet([
            'en' => [
                'live' => [
                    'template' => 'snippet',
                    'title' => 'Test Snippet',
                ],
            ],
        ]);

        self::getEntityManager()->flush();

        $result = $this->snippetAreaTwigExtension->loadSnippetByArea('hotel', [], 'sulu-io', 'en');

        $this->assertNull($result);
    }

    public function testLoadSnippetByAreaReturnsNullWhenSnippetNotTranslatedInLocale(): void
    {
        $snippet = static::createSnippet([
            'en' => [
                'live' => [
                    'template' => 'snippet',
                    'title' => 'English Only Snippet',
                ],
            ],
        ]);
        static::createSnippetArea('hotel', 'sulu-io', $snippet);
        self::getEntityManager()->flush();
        self::getEntityManager()->clear();

        $result = $this->snippetAreaTwigExtension->loadSnippetByArea('hotel', [], 'sulu-io', 'de');
        $this->assertNull($result);
    }

    public function testLoadSnippetByAreaWithShadowLocale(): void
    {
        // Publishing a shadow copies the source content into the shadow's own live row (see
        // SnippetShadowPublishTest); the extension resolves that row directly.
        $snippet = static::createSnippet([
            'en' => [
                'live' => [
                    'template' => 'snippet',
                    'title' => 'English Snippet',
                ],
            ],
            'de' => [
                'live' => [
                    'template' => 'snippet',
                    'title' => 'English Snippet',
                    'shadowOn' => true,
                    'shadowLocale' => 'en',
                ],
            ],
        ]);
        static::createSnippetArea('hotel', 'sulu-io', $snippet);
        self::getEntityManager()->flush();
        self::getEntityManager()->clear();

        $result = $this->snippetAreaTwigExtension->loadSnippetByArea('hotel', ['title' => 'title'], 'sulu-io', 'de');

        $this->assertIsArray($result);
        $this->assertArrayHasKey('title', $result);
        $this->assertSame('English Snippet', $result['title']);
    }
}
