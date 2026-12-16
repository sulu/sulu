<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\SecurityBundle\Tests\Unit\EventListener;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\SecurityBundle\EventListener\TrustedHostRequestListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

class TrustedHostRequestListenerTest extends TestCase
{
    protected function tearDown(): void
    {
        Request::setTrustedHosts([]);
    }

    public function testBlockRouteWithoutTrustedHosts(): void
    {
        Request::setTrustedHosts([]);

        try {
            $this->dispatch('sulu_security.reset_password.email', HttpKernelInterface::MAIN_REQUEST);
            $this->fail('Expected an HttpException.');
        } catch (HttpException $exception) {
            $this->assertSame(Response::HTTP_NOT_IMPLEMENTED, $exception->getStatusCode());
        }
    }

    public function testPassRouteWithTrustedHosts(): void
    {
        Request::setTrustedHosts(['^example\.org$']);

        $this->dispatch('sulu_security.reset_password.email', HttpKernelInterface::MAIN_REQUEST);

        $this->addToAssertionCount(1);
    }

    public function testPassOtherRoute(): void
    {
        Request::setTrustedHosts([]);

        $this->dispatch('sulu_security.reset_password.reset', HttpKernelInterface::MAIN_REQUEST);

        $this->addToAssertionCount(1);
    }

    public function testPassSubRequest(): void
    {
        Request::setTrustedHosts([]);

        $this->dispatch('sulu_security.reset_password.email', HttpKernelInterface::SUB_REQUEST);

        $this->addToAssertionCount(1);
    }

    private function dispatch(string $route, int $type): void
    {
        $request = new Request();
        $request->attributes->set('_route', $route);

        (new TrustedHostRequestListener(['sulu_security.reset_password.email']))->onKernelRequest(
            new RequestEvent($this->createStub(HttpKernelInterface::class), $request, $type)
        );
    }
}
