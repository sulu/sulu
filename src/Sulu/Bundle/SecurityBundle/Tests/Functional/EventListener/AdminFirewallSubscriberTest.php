<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\SecurityBundle\Tests\Functional\EventListener;

use PHPUnit\Framework\Attributes\DataProvider;
use Sulu\Bundle\AdminBundle\EventListener\WebsiteEditCookieSubscriber;
use Sulu\Bundle\SecurityBundle\EventListener\LogoutEventSubscriber;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;

class AdminFirewallSubscriberTest extends SuluTestCase
{
    /**
     * @return iterable<array{string, class-string}>
     */
    public static function provideSubscribers(): iterable
    {
        yield 'logout' => [LogoutEvent::class, LogoutEventSubscriber::class];
        yield 'website edit cookie on login' => [LoginSuccessEvent::class, WebsiteEditCookieSubscriber::class];
        yield 'website edit cookie on logout' => [LogoutEvent::class, WebsiteEditCookieSubscriber::class];
    }

    /**
     * @param class-string $subscriberClass
     */
    #[DataProvider('provideSubscribers')]
    public function testSubscriberOnlyListensOnAdminFirewall(string $event, string $subscriberClass): void
    {
        self::bootKernel();

        /** @var EventDispatcherInterface $adminDispatcher */
        $adminDispatcher = self::getContainer()->get('security.event_dispatcher.admin');
        /** @var EventDispatcherInterface $globalDispatcher */
        $globalDispatcher = self::getContainer()->get('event_dispatcher');

        $this->assertContains($subscriberClass, $this->getListenerClasses($adminDispatcher, $event));
        $this->assertNotContains($subscriberClass, $this->getListenerClasses($globalDispatcher, $event));
    }

    /**
     * @return string[]
     */
    private function getListenerClasses(EventDispatcherInterface $dispatcher, string $event): array
    {
        $classes = [];
        foreach ($dispatcher->getListeners($event) as $listener) {
            if (\is_array($listener) && \is_object($listener[0])) {
                $classes[] = $listener[0]::class;
            }
        }

        return $classes;
    }
}
