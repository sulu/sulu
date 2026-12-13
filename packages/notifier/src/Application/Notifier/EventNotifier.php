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
use Symfony\Component\Notifier\NotifierInterface;
use Symfony\Component\Notifier\Recipient\NoRecipient;

class EventNotifier
{
    /**
     * @param iterable<EventNotificationFactoryInterface> $factories sorted by tag priority desc
     * @param iterable<NotificationDataFactoryInterface> $dataFactories sorted by tag priority desc
     * @param iterable<NotificationRendererInterface> $renderers sorted by tag priority desc
     * @param array<class-string, list<string>> $eventChannelMap
     */
    public function __construct(
        private readonly iterable $factories,
        private readonly iterable $dataFactories,
        private readonly iterable $renderers,
        private readonly NotifierInterface $symfonyNotifier,
        private readonly array $eventChannelMap,
        private readonly LoggerInterface $logger,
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
                $this->symfonyNotifier->send($notification, new NoRecipient());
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
                    $notification = $this->renderer($data, $channel)->render($data, $channel);
                    $this->symfonyNotifier->send($notification->channels([$channel]), new NoRecipient());
                } catch (\Throwable $exception) {
                    $this->logDispatchFailure($event, $exception, $channel);
                }
            }

            return;
        }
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
