<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\HttpCacheBundle\Tests\Unit\Cache;

use FOS\HttpCache\SymfonyCache\Events;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Bundle\HttpCacheBundle\Cache\SuluHttpCache;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;

class SuluHttpCacheTest extends TestCase
{
    use ProphecyTrait;

    /**
     * @var ObjectProphecy<KernelInterface>
     */
    private ObjectProphecy $kernel;

    private string $cacheDir;

    private SuluHttpCache $httpCache;

    protected function setUp(): void
    {
        $this->cacheDir = \sys_get_temp_dir() . '/' . \uniqid('sulu_http_cache_');
        $this->kernel = $this->prophesize(KernelInterface::class);
        $this->kernel->isDebug()->willReturn(false);
        $this->kernel->boot()->will(function(): void {});
        $this->kernel->getContainer()->willReturn(new Container());

        $this->httpCache = new SuluHttpCache($this->kernel->reveal(), $this->cacheDir, false);

        Request::setTrustedHosts(['^sulu\.localhost$']);
    }

    protected function tearDown(): void
    {
        Request::setTrustedHosts([]);
        (new Filesystem())->remove($this->cacheDir);
    }

    public function testHandleUntrustedHost(): void
    {
        $this->kernel->handle(Argument::cetera())->shouldNotBeCalled();

        $response = $this->httpCache->handle(Request::create('http://nope.example/'));

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame('Untrusted Host "nope.example".', $response->getContent());
        $this->assertSame('text/plain; charset=UTF-8', $response->headers->get('Content-Type'));
    }

    public function testHandleTrustedHost(): void
    {
        $events = [];
        foreach ([Events::PRE_HANDLE, Events::POST_HANDLE] as $eventName) {
            $this->httpCache->addListener($eventName, function() use (&$events, $eventName): void {
                $events[] = $eventName;
            });
        }

        $this->kernel->handle(Argument::cetera())
            ->shouldBeCalledOnce()
            ->willReturn(new Response('Homepage'));

        $response = $this->httpCache->handle(Request::create('http://sulu.localhost/'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Homepage', $response->getContent());
        $this->assertSame([Events::PRE_HANDLE, Events::POST_HANDLE], $events);
    }
}
