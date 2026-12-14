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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Bundle\SecurityBundle\EventListener\LogoutEventSubscriber;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Bundle\SecurityBundle\Security\FirewallConfig;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Http\Event\LogoutEvent;

class LogoutEventSubscriberTest extends TestCase
{
    use ProphecyTrait;

    /**
     * @var ObjectProphecy<UrlGeneratorInterface>
     */
    private ObjectProphecy $urlGenerator;

    /**
     * @var ObjectProphecy<Security>
     */
    private ObjectProphecy $security;

    private LogoutEventSubscriber $subscriber;

    protected function setUp(): void
    {
        $this->urlGenerator = $this->prophesize(UrlGeneratorInterface::class);
        $this->urlGenerator->generate('sulu_admin')
            ->willReturn('/admin/');

        $this->security = $this->prophesize(Security::class);
        $this->security->getFirewallConfig(Argument::type(Request::class))
            ->willReturn(new FirewallConfig('admin', 'security.user_checker'));

        $this->subscriber = new LogoutEventSubscriber($this->urlGenerator->reveal(), $this->security->reveal());
    }

    #[DataProvider('provideOtherFirewalls')]
    public function testLogoutEventOutsideOfAdminFirewall(?FirewallConfig $firewallConfig): void
    {
        $this->security->getFirewallConfig(Argument::type(Request::class))->willReturn($firewallConfig);
        $this->urlGenerator->generate('sulu_admin')->shouldNotBeCalled();

        $event = new LogoutEvent(Request::create('/admin/logout'), new NullToken());

        $this->subscriber->onLogout($event);

        $this->assertNull($event->getResponse());
    }

    /**
     * @return iterable<string, array{FirewallConfig|null}>
     */
    public static function provideOtherFirewalls(): iterable
    {
        yield 'website firewall' => [new FirewallConfig('website', 'security.user_checker')];
        yield 'no firewall' => [null];
    }

    public function testLogoutEventUrlGenerator(): void
    {
        $request = Request::create('/admin/logout');
        $event = new LogoutEvent($request, new NullToken());

        $this->subscriber->onLogout($event);

        $response = $event->getResponse();
        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/admin/', $response->getTargetUrl());
    }

    public function testLogoutEventAjax(): void
    {
        $request = Request::create('/admin/logout');
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        $event = new LogoutEvent($request, new NullToken());

        $this->subscriber->onLogout($event);

        $response = $event->getResponse();
        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame('{}', $response->getContent());
    }
}
