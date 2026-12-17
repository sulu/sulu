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

namespace Sulu\Notifier\Tests\Unit\Application\Notifier;

use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Psr\Log\LoggerInterface;
use Sulu\Notifier\Application\Factory\EventNotificationFactoryInterface;
use Sulu\Notifier\Application\Factory\NotificationDataFactoryInterface;
use Sulu\Notifier\Application\Notification\NotificationData;
use Sulu\Notifier\Application\Notifier\EventNotifier;
use Sulu\Notifier\Application\Renderer\NotificationRendererInterface;
use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Component\Notifier\NotifierInterface;
use Symfony\Component\Notifier\Recipient\NoRecipient;
use Symfony\Component\Notifier\Recipient\Recipient;
use Symfony\Component\Notifier\Recipient\RecipientInterface;

class EventNotifierTest extends TestCase
{
    use ProphecyTrait;

    /**
     * @var ObjectProphecy<NotifierInterface>
     */
    private $symfonyNotifier;

    /**
     * @var ObjectProphecy<LoggerInterface>
     */
    private $logger;

    protected function setUp(): void
    {
        $this->symfonyNotifier = $this->prophesize(NotifierInterface::class);
        $this->logger = $this->prophesize(LoggerInterface::class);
    }

    public function testNotifyDoesNothingForUnmappedEvent(): void
    {
        $event = new \stdClass();

        $factory = $this->prophesize(EventNotificationFactoryInterface::class);
        $factory->supports(Argument::any())->shouldNotBeCalled();

        $notifier = $this->createNotifier([$factory->reveal()], []);

        $this->symfonyNotifier->send(Argument::any(), Argument::any())->shouldNotBeCalled();

        $notifier->notify($event);
    }

    public function testNotifySendsFactoryNotificationsToEmailRecipientsSeparately(): void
    {
        $event = new \stdClass();
        $notification = new Notification('subject', ['chat/slack', 'email']);

        $factory = $this->prophesize(EventNotificationFactoryInterface::class);
        $factory->supports($event)->willReturn(true);
        $factory->create($event, ['chat/slack', 'email'])->willReturn($notification);

        $this->symfonyNotifier->send(
            Argument::that(fn (Notification $sent): bool => ['chat/slack'] === $sent->getChannels(new NoRecipient())),
            Argument::type(NoRecipient::class),
        )->shouldBeCalledOnce();
        $this->symfonyNotifier->send(
            Argument::that(fn (Notification $sent): bool => ['email'] === $sent->getChannels(new NoRecipient())),
            Argument::that(fn (RecipientInterface $recipient): bool => $recipient instanceof Recipient && 'a@example.org' === $recipient->getEmail()),
        )->shouldBeCalledOnce();

        $notifier = $this->createNotifier(
            [$factory->reveal()],
            [\stdClass::class => ['chat/slack', 'email']],
            [],
            [],
            ['a@example.org'],
        );

        $notifier->notify($event);
    }

    public function testNotifyUsesFirstSupportingFactory(): void
    {
        $event = new \stdClass();
        $notification = new Notification('subject', ['chat/slack']);

        $first = $this->prophesize(EventNotificationFactoryInterface::class);
        $first->supports($event)->willReturn(false);
        $first->create(Argument::any(), Argument::any())->shouldNotBeCalled();

        $second = $this->prophesize(EventNotificationFactoryInterface::class);
        $second->supports($event)->willReturn(true);
        $second->create($event, ['chat/slack'])->willReturn($notification);

        $third = $this->prophesize(EventNotificationFactoryInterface::class);
        $third->supports(Argument::any())->shouldNotBeCalled();

        $this->symfonyNotifier->send($notification, Argument::type(NoRecipient::class))->shouldBeCalled();

        $notifier = $this->createNotifier(
            [$first->reveal(), $second->reveal(), $third->reveal()],
            [\stdClass::class => ['chat/slack']],
        );

        $notifier->notify($event);
    }

    public function testNotifyLogsAndSwallowsTransportException(): void
    {
        $event = new \stdClass();
        $notification = new Notification('subject', ['chat/slack']);

        $factory = $this->prophesize(EventNotificationFactoryInterface::class);
        $factory->supports($event)->willReturn(true);
        $factory->create($event, ['chat/slack'])->willReturn($notification);

        $this->symfonyNotifier->send($notification, Argument::type(NoRecipient::class))
            ->willThrow(new \RuntimeException('Slack down'));

        $this->logger->error(
            Argument::containingString('sulu_notifier dispatch failed'),
            Argument::that(function(array $context) {
                return ($context['event'] ?? null) === \stdClass::class
                    && ($context['exception'] ?? null) instanceof \RuntimeException;
            }),
        )->shouldBeCalled();

        $notifier = $this->createNotifier(
            [$factory->reveal()],
            [\stdClass::class => ['chat/slack']],
        );

        $notifier->notify($event); // must not throw
    }

    public function testNotifyRendersOnePerChannelWithTheFirstSupportingRenderer(): void
    {
        $event = new \stdClass();
        $data = new NotificationData($event, 'subject', 'description');
        $slack = new Notification('slack', ['chat/slack']);
        $discord = new Notification('chat/discord', ['chat/discord']);

        $dataFactory = $this->prophesize(NotificationDataFactoryInterface::class);
        $dataFactory->supports($event)->willReturn(true);
        $dataFactory->create($event)->willReturn($data);

        $slackRenderer = $this->prophesize(NotificationRendererInterface::class);
        $slackRenderer->supports($data, 'chat/slack')->willReturn(true);
        $slackRenderer->supports($data, 'chat/discord')->willReturn(false);
        $slackRenderer->render($data, 'chat/slack')->willReturn($slack);

        $fallback = $this->prophesize(NotificationRendererInterface::class);
        $fallback->supports($data, 'chat/discord')->willReturn(true);
        $fallback->supports($data, 'chat/slack')->shouldNotBeCalled();
        $fallback->render($data, 'chat/discord')->willReturn($discord);

        $this->symfonyNotifier->send($slack, Argument::type(NoRecipient::class))->shouldBeCalledOnce();
        $this->symfonyNotifier->send($discord, Argument::type(NoRecipient::class))->shouldBeCalledOnce();

        $notifier = $this->createNotifier(
            [],
            [\stdClass::class => ['chat/slack', 'chat/discord']],
            [$dataFactory->reveal()],
            [$slackRenderer->reveal(), $fallback->reveal()],
        );

        $notifier->notify($event);
    }

    public function testNotifySendsTheEmailChannelToEveryConfiguredRecipient(): void
    {
        $event = new \stdClass();
        $data = new NotificationData($event, 'subject', 'description');
        $notification = new Notification('subject', ['email']);

        $dataFactory = $this->prophesize(NotificationDataFactoryInterface::class);
        $dataFactory->supports($event)->willReturn(true);
        $dataFactory->create($event)->willReturn($data);

        $renderer = $this->prophesize(NotificationRendererInterface::class);
        $renderer->supports($data, 'email')->willReturn(true);
        $renderer->render($data, 'email')->willReturn($notification);

        $this->symfonyNotifier->send(
            $notification,
            Argument::that(fn (Recipient $recipient): bool => 'a@example.org' === $recipient->getEmail()),
            Argument::that(fn (Recipient $recipient): bool => 'b@example.org' === $recipient->getEmail()),
        )->shouldBeCalledOnce();

        $notifier = $this->createNotifier(
            [],
            [\stdClass::class => ['email']],
            [$dataFactory->reveal()],
            [$renderer->reveal()],
            ['a@example.org', 'b@example.org'],
        );

        $notifier->notify($event);
    }

    public function testNotifyLogsAnEmailChannelWithoutRecipients(): void
    {
        $event = new \stdClass();
        $data = new NotificationData($event, 'subject', 'description');

        $dataFactory = $this->prophesize(NotificationDataFactoryInterface::class);
        $dataFactory->supports($event)->willReturn(true);
        $dataFactory->create($event)->willReturn($data);

        $this->symfonyNotifier->send(Argument::cetera())->shouldNotBeCalled();
        $this->logger->error(Argument::containingString('sulu_notifier.mailer.envelope.recipients'), Argument::type('array'))->shouldBeCalledOnce();

        $notifier = $this->createNotifier([], [\stdClass::class => ['email']], [$dataFactory->reveal()], []);

        $notifier->notify($event);
    }

    public function testNotifySetsTheChannelOnTheRenderedNotification(): void
    {
        $event = new \stdClass();
        $data = new NotificationData($event, 'subject', 'description');
        $notification = new Notification('subject', ['chat/slack', 'chat/discord']);

        $dataFactory = $this->prophesize(NotificationDataFactoryInterface::class);
        $dataFactory->supports($event)->willReturn(true);
        $dataFactory->create($event)->willReturn($data);

        $renderer = $this->prophesize(NotificationRendererInterface::class);
        $renderer->supports($data, 'chat/discord')->willReturn(true);
        $renderer->render($data, 'chat/discord')->willReturn($notification);

        $this->symfonyNotifier->send(
            Argument::that(fn (Notification $sent): bool => ['chat/discord'] === $sent->getChannels(new NoRecipient())),
            Argument::type(NoRecipient::class),
        )->shouldBeCalledOnce();

        $notifier = $this->createNotifier(
            [],
            [\stdClass::class => ['chat/discord']],
            [$dataFactory->reveal()],
            [$renderer->reveal()],
        );

        $notifier->notify($event);
    }

    public function testNotifyPrefersEventFactoryOverDataFactory(): void
    {
        $event = new \stdClass();
        $notification = new Notification('subject', ['chat/slack']);

        $factory = $this->prophesize(EventNotificationFactoryInterface::class);
        $factory->supports($event)->willReturn(true);
        $factory->create($event, ['chat/slack'])->willReturn($notification);

        $dataFactory = $this->prophesize(NotificationDataFactoryInterface::class);
        $dataFactory->supports(Argument::any())->shouldNotBeCalled();

        $this->symfonyNotifier->send($notification, Argument::type(NoRecipient::class))->shouldBeCalledOnce();

        $notifier = $this->createNotifier(
            [$factory->reveal()],
            [\stdClass::class => ['chat/slack']],
            [$dataFactory->reveal()],
        );

        $notifier->notify($event);
    }

    public function testNotifyKeepsOtherChannelsWhenOneChannelFails(): void
    {
        $event = new \stdClass();
        $data = new NotificationData($event, 'subject', 'description');
        $slack = new Notification('slack', ['chat/slack']);
        $discord = new Notification('chat/discord', ['chat/discord']);

        $dataFactory = $this->prophesize(NotificationDataFactoryInterface::class);
        $dataFactory->supports($event)->willReturn(true);
        $dataFactory->create($event)->willReturn($data);

        $renderer = $this->prophesize(NotificationRendererInterface::class);
        $renderer->supports($data, Argument::any())->willReturn(true);
        $renderer->render($data, 'chat/slack')->willReturn($slack);
        $renderer->render($data, 'chat/discord')->willReturn($discord);

        $this->symfonyNotifier->send($slack, Argument::type(NoRecipient::class))->willThrow(new \RuntimeException('Slack down'));
        $this->symfonyNotifier->send($discord, Argument::type(NoRecipient::class))->shouldBeCalledOnce();

        $this->logger->error(
            Argument::containingString('sulu_notifier dispatch failed'),
            Argument::that(fn (array $context): bool => 'chat/slack' === ($context['channel'] ?? null)),
        )->shouldBeCalledOnce();

        $notifier = $this->createNotifier(
            [],
            [\stdClass::class => ['chat/slack', 'chat/discord']],
            [$dataFactory->reveal()],
            [$renderer->reveal()],
        );

        $notifier->notify($event);
    }

    public function testNotifyLogsWhenNoRendererSupportsAChannel(): void
    {
        $event = new \stdClass();
        $data = new NotificationData($event, 'subject', 'description');

        $dataFactory = $this->prophesize(NotificationDataFactoryInterface::class);
        $dataFactory->supports($event)->willReturn(true);
        $dataFactory->create($event)->willReturn($data);

        $this->symfonyNotifier->send(Argument::any(), Argument::any())->shouldNotBeCalled();
        $this->logger->error(Argument::containingString('no default notification renderer'), Argument::type('array'))->shouldBeCalledOnce();

        $notifier = $this->createNotifier(
            [],
            [\stdClass::class => ['chat/slack']],
            [$dataFactory->reveal()],
        );

        $notifier->notify($event);
    }

    /**
     * @param list<EventNotificationFactoryInterface> $factories
     * @param array<class-string, list<string>> $eventChannelMap
     * @param list<NotificationDataFactoryInterface> $dataFactories
     * @param list<NotificationRendererInterface> $renderers
     * @param list<string> $emailRecipients
     */
    private function createNotifier(array $factories, array $eventChannelMap, array $dataFactories = [], array $renderers = [], array $emailRecipients = []): EventNotifier
    {
        return new EventNotifier(
            $factories,
            $dataFactories,
            $renderers,
            $this->symfonyNotifier->reveal(),
            $eventChannelMap,
            $this->logger->reveal(),
            $emailRecipients,
        );
    }
}
