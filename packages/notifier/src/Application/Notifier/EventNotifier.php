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

namespace Sulu\Notifier\Application\Notifier;

use Psr\Log\LoggerInterface;
use Sulu\Notifier\Application\Factory\EventNotificationFactoryInterface;
use Sulu\Notifier\Application\Factory\NotificationDataFactoryInterface;
use Sulu\Notifier\Application\Notification\NotificationData;
use Sulu\Notifier\Application\Renderer\NotificationRendererInterface;
use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Component\Notifier\NotifierInterface;
use Symfony\Component\Notifier\Recipient\NoRecipient;
use Symfony\Component\Notifier\Recipient\Recipient;
use Symfony\Component\Notifier\Recipient\RecipientInterface;

class EventNotifier
{
    /**
     * @param iterable<EventNotificationFactoryInterface> $factories sorted by tag priority desc
     * @param iterable<NotificationDataFactoryInterface> $dataFactories sorted by tag priority desc
     * @param iterable<NotificationRendererInterface> $renderers sorted by tag priority desc
     * @param array<class-string, list<string>> $eventChannelMap
     * @param list<string> $emailRecipients addresses that receive the notifications of the "email" channel
     */
    public function __construct(
        private readonly iterable $factories,
        private readonly iterable $dataFactories,
        private readonly iterable $renderers,
        private readonly NotifierInterface $symfonyNotifier,
        private readonly array $eventChannelMap,
        private readonly LoggerInterface $logger,
        private readonly array $emailRecipients = [],
    ) {
    }

    public function notify(object $event): void
    {
        $channels = $this->eventChannelMap[$event::class] ?? null;
        if (null === $channels) {
            return;
        }

        foreach ($this->factories as $factory) {
            if (!$factory->supports($event)) {
                continue;
            }

            try {
                $notification = $factory->create($event, $channels);
                $this->sendFactoryNotification($notification, $channels);
            } catch (\Throwable $exception) {
                $this->logDispatchFailure($event, $exception);
            }

            return;
        }

        foreach ($this->dataFactories as $dataFactory) {
            if (!$dataFactory->supports($event)) {
                continue;
            }

            try {
                $data = $dataFactory->create($event);
            } catch (\Throwable $exception) {
                $this->logDispatchFailure($event, $exception);

                return;
            }

            // A failing channel must not keep the other channels from their message.
            foreach ($channels as $channel) {
                try {
                    $recipients = $this->recipients($channel);
                    $notification = $this->renderer($data, $channel)->render($data, $channel);
                    $this->symfonyNotifier->send($notification->channels([$channel]), ...$recipients);
                } catch (\Throwable $exception) {
                    $this->logDispatchFailure($event, $exception, $channel);
                }
            }

            return;
        }
    }

    /**
     * @param list<string> $channels
     */
    private function sendFactoryNotification(Notification $notification, array $channels): void
    {
        if (!\in_array('email', $channels, true)) {
            $this->symfonyNotifier->send($notification, new NoRecipient());

            return;
        }

        // The email channel needs recipients with an address. Sending the others with them would repeat their message.
        $otherChannels = \array_values(\array_filter($channels, static fn (string $channel): bool => 'email' !== $channel));
        if ([] !== $otherChannels) {
            $this->symfonyNotifier->send($notification->channels($otherChannels), new NoRecipient());
        }

        $this->symfonyNotifier->send($notification->channels(['email']), ...$this->recipients('email'));
    }

    /**
     * @return non-empty-list<RecipientInterface>
     */
    private function recipients(string $channel): array
    {
        // Symfony's email channel skips a recipient without an address, so it needs real ones.
        if ('email' !== $channel) {
            return [new NoRecipient()];
        }

        if ([] === $this->emailRecipients) {
            throw new \LogicException('The "email" channel needs at least one address in "sulu_notifier.mailer.envelope.recipients".');
        }

        return \array_map(static fn (string $address): Recipient => new Recipient($address), $this->emailRecipients);
    }

    private function renderer(NotificationData $data, string $channel): NotificationRendererInterface
    {
        foreach ($this->renderers as $renderer) {
            if ($renderer->supports($data, $channel)) {
                return $renderer;
            }
        }

        throw new \LogicException(\sprintf('No notification renderer supports channel "%s" and no default notification renderer is registered.', $channel));
    }

    private function logDispatchFailure(object $event, \Throwable $exception, ?string $channel = null): void
    {
        $context = ['event' => $event::class, 'exception' => $exception];
        if (null !== $channel) {
            $context['channel'] = $channel;
        }

        $this->logger->error('sulu_notifier dispatch failed: ' . $exception->getMessage(), $context);
    }
}
