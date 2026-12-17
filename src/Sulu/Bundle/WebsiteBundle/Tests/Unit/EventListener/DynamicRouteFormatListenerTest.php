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

namespace Sulu\Bundle\WebsiteBundle\Tests\Unit\EventListener;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\WebsiteBundle\EventListener\DynamicRouteFormatListener;
use Symfony\Cmf\Component\Routing\Event\Events;
use Symfony\Cmf\Component\Routing\Event\RouterMatchEvent;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;

class DynamicRouteFormatListenerTest extends TestCase
{
    public function testSubscribedEvents(): void
    {
        $this->assertArrayHasKey(Events::PRE_DYNAMIC_MATCH_REQUEST, DynamicRouteFormatListener::getSubscribedEvents());
    }

    #[DataProvider('provideRejectedPaths')]
    public function testRejectUnknownFormat(string $uri): void
    {
        $request = Request::create($uri);

        try {
            (new DynamicRouteFormatListener())->onPreDynamicMatchRequest(new RouterMatchEvent($request));
            $this->fail('Expected a ResourceNotFoundException.');
        } catch (ResourceNotFoundException) {
            $this->assertTrue($request->attributes->get(DynamicRouteFormatListener::REJECTED_FORMAT_ATTRIBUTE));
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRejectedPaths(): iterable
    {
        yield 'encoded character' => ['/en/page.%C3%A4'];
        yield 'encoded slash in the format' => ['/en.json%2Fhtml'];
        yield 'subpage' => ['/en/page.abc'];
        yield 'dash in the format' => ['/en/page.a-b'];
        yield 'space in the format' => ['/en/page.json%20html'];
        yield 'format at the end' => ['/en.abc.html'];
        yield 'no mime type' => ['/en/page.env'];
        yield 'known and unknown part' => ['/en/page.json.env'];
        yield 'two dots' => ['/en/page.v2.json'];
    }

    #[DataProvider('providePassedPaths')]
    public function testPassKnownFormat(string $uri): void
    {
        $request = Request::create($uri);

        (new DynamicRouteFormatListener())->onPreDynamicMatchRequest(new RouterMatchEvent($request));

        $this->assertFalse($request->attributes->has(DynamicRouteFormatListener::REJECTED_FORMAT_ATTRIBUTE));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function providePassedPaths(): iterable
    {
        yield 'plain' => ['/en/page'];
        yield 'root' => ['/'];
        yield 'html' => ['/en/page.html'];
        yield 'json' => ['/en/page.json'];
        yield 'xml' => ['/en/page.xml'];
        yield 'upper case' => ['/en/page.JSON'];
        yield 'known parts' => ['/en/page.json.html'];
        yield 'rss' => ['/en/page.rss'];
        yield 'query string' => ['/en/page?foo=bar.env'];
        yield 'dot in a directory' => ['/en/v1.2/page'];
    }

    public function testPassEventWithoutRequest(): void
    {
        (new DynamicRouteFormatListener())->onPreDynamicMatchRequest(new RouterMatchEvent());

        $this->addToAssertionCount(1);
    }
}
