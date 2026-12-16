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
    public function testGetToken(): void
    {
        $cacheItem = new PreviewCacheItem('123-123-123', 1, 'pages', new \stdClass(), 'test-secret');

        $this->assertSame(\hash_hmac('sha256', 'pages.123-123-123.1', 'test-secret'), $cacheItem->getToken());
    }

    public function testGetTokenWithoutSecret(): void
    {
        $deprecations = [];
        \set_error_handler(static function(int $type, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED);

        try {
            $cacheItem = new PreviewCacheItem('123-123-123', 1, 'pages', new \stdClass());
        } finally {
            \restore_error_handler();
        }

        $this->assertSame(['Since sulu/sulu 2.6.30: Instantiating PreviewCacheItem without the $secret argument is deprecated.'], $deprecations);
        $this->assertSame(\md5('pages.123-123-123.1'), $cacheItem->getToken());
    }
}
