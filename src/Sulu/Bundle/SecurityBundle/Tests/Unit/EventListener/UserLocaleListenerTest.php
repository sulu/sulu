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
use Sulu\Bundle\SecurityBundle\EventListener\UserLocaleListener;
use Sulu\Component\Security\Authentication\UserInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Bundle\SecurityBundle\Security\FirewallConfig;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Translation\Translator;

class UserLocaleListenerTest extends TestCase
{
    use ProphecyTrait;

    /**
     * @var ObjectProphecy<TokenInterface>
     */
    private $token;

    /**
     * @var ObjectProphecy<TokenStorageInterface>
     */
    private $tokenStorage;

    /**
     * @var ObjectProphecy<Translator>
     */
    private $translator;

    /**
     * @var ObjectProphecy<Request>
     */
    private $request;

    /**
     * @var RequestEvent
     */
    private $event;

    /**
     * @var UserLocaleListener
     */
    private $userLocaleListener;

    /**
     * @var ObjectProphecy<HttpKernelInterface>
     */
    private $kernel;

    /**
     * @var ObjectProphecy<Security>
     */
    private ObjectProphecy $security;

    public function setUp(): void
    {
        $this->kernel = $this->prophesize(HttpKernelInterface::class);
        $this->request = $this->prophesize(Request::class);

        $this->event = new RequestEvent(
            $this->kernel->reveal(),
            $this->request->reveal(),
            HttpKernelInterface::MAIN_REQUEST
        );

        $this->token = $this->prophesize(TokenInterface::class);

        $this->tokenStorage = $this->prophesize(TokenStorageInterface::class);
        $this->tokenStorage->getToken()->willReturn($this->token->reveal());

        $this->translator = $this->prophesize(Translator::class);

        $this->security = $this->prophesize(Security::class);
        $this->security->getFirewallConfig($this->request->reveal())
            ->willReturn(new FirewallConfig('admin', 'security.user_checker'));

        $this->userLocaleListener = new UserLocaleListener(
            $this->tokenStorage->reveal(),
            $this->translator->reveal(),
            $this->security->reveal(),
        );
    }

    public function testCopyUserLocaleToRequestWithoutUser(): void
    {
        $this->request->setLocale(Argument::any())->shouldNotBeCalled();
        $this->userLocaleListener->copyUserLocaleToRequest($this->event);
        $this->translator->setLocale(Argument::any())->shouldNotBeCalled();
    }

    public function testCopyUserLocaleToRequest(): void
    {
        $user = $this->prophesize(UserInterface::class);
        $user->getLocale()->willReturn('de');
        $this->token->getUser()->willReturn($user);

        $this->request->setLocale('de')->shouldBeCalled();
        $this->translator->setLocale('de')->shouldBeCalled();
        $this->userLocaleListener->copyUserLocaleToRequest($this->event);
    }

    #[DataProvider('provideOtherFirewalls')]
    public function testDoesNotCopyUserLocaleOutsideOfAdminFirewall(?FirewallConfig $firewallConfig): void
    {
        $user = $this->prophesize(UserInterface::class);
        $user->getLocale()->willReturn('de');
        $this->token->getUser()->willReturn($user);
        $this->security->getFirewallConfig($this->request->reveal())->willReturn($firewallConfig);

        $this->request->setLocale(Argument::any())->shouldNotBeCalled();
        $this->translator->setLocale(Argument::any())->shouldNotBeCalled();

        $this->userLocaleListener->copyUserLocaleToRequest($this->event);
    }

    /**
     * @return iterable<string, array{FirewallConfig|null}>
     */
    public static function provideOtherFirewalls(): iterable
    {
        yield 'website firewall' => [new FirewallConfig('website', 'security.user_checker')];
        yield 'no firewall' => [null];
    }

    public function testMissingSecurityArgumentIsDeprecated(): void
    {
        $deprecations = [];

        // Collected by hand rather than with expectUserDeprecationMessageMatches(), which only exists from PHPUnit 11.
        \set_error_handler(
            static function(int $level, string $message) use (&$deprecations): bool {
                $deprecations[] = $message;

                return true;
            },
            \E_USER_DEPRECATED,
        );

        try {
            new UserLocaleListener($this->tokenStorage->reveal(), $this->translator->reveal());
        } finally {
            \restore_error_handler();
        }

        $this->assertSame(
            [\sprintf('Since sulu/sulu 3.1: Instantiating "%s" without the $security argument is deprecated.', UserLocaleListener::class)],
            $deprecations,
        );
    }
}
