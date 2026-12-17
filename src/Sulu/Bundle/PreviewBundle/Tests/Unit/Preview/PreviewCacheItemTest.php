<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\PreviewBundle\Tests\Unit\Preview;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\PreviewBundle\Preview\PreviewCacheItem;

class PreviewCacheItemTest extends TestCase
{
    public function testGetters(): void
    {
        $cacheItem = new PreviewCacheItem('123-123-123', 'en', 1, 'pages', ['title' => 'Test'], 'test-secret');

        $this->assertSame('123-123-123', $cacheItem->getId());
        $this->assertSame('en', $cacheItem->getLocale());
        $this->assertSame(1, $cacheItem->getUserId());
        $this->assertSame('pages', $cacheItem->getProviderKey());
        $this->assertSame(['title' => 'Test'], $cacheItem->getObject());
    }

    public function testSetObject(): void
    {
        $cacheItem = new PreviewCacheItem('123-123-123', 'en', 1, 'pages', [], 'test-secret');
        $cacheItem->setObject(['title' => 'Changed']);

        $this->assertSame(['title' => 'Changed'], $cacheItem->getObject());
    }

    public function testSetHtml(): void
    {
        $cacheItem = new PreviewCacheItem('123-123-123', 'en', 1, 'pages', [], 'test-secret');
        $cacheItem->setHtml('<html></html>');

        $this->assertSame('<html></html>', $cacheItem->getHtml());
    }

    public function testGetToken(): void
    {
        $cacheItem = new PreviewCacheItem('123-123-123', 'en', 1, 'pages', [], 'test-secret');

        $this->assertSame(\hash_hmac('sha256', 'pages.123-123-123.1', 'test-secret'), $cacheItem->getToken());
    }

    public function testGetTokenIgnoresLocaleAndObject(): void
    {
        $cacheItem = new PreviewCacheItem('123-123-123', 'en', 1, 'pages', [], 'test-secret');
        $otherCacheItem = new PreviewCacheItem('123-123-123', 'de', 1, 'pages', ['title' => 'Test'], 'test-secret');

        $this->assertSame($cacheItem->getToken(), $otherCacheItem->getToken());
    }

    /**
     * @return iterable<string, array{string, int, string, string}>
     */
    public static function provideTokenChangingArguments(): iterable
    {
        yield 'other id' => ['456-456-456', 1, 'pages', 'test-secret'];
        yield 'other user' => ['123-123-123', 2, 'pages', 'test-secret'];
        yield 'other provider' => ['123-123-123', 1, 'articles', 'test-secret'];
        yield 'other secret' => ['123-123-123', 1, 'pages', 'other-secret'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideTokenChangingArguments')]
    public function testGetTokenDiffers(string $id, int $userId, string $providerKey, string $secret): void
    {
        $cacheItem = new PreviewCacheItem('123-123-123', 'en', 1, 'pages', [], 'test-secret');
        $otherCacheItem = new PreviewCacheItem($id, 'en', $userId, $providerKey, [], $secret);

        $this->assertNotSame($cacheItem->getToken(), $otherCacheItem->getToken());
    }
}
