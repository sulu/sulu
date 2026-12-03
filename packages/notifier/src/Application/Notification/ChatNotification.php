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

namespace Sulu\Notifier\Application\Notification;

use Symfony\Component\Notifier\Message\ChatMessage;
use Symfony\Component\Notifier\Notification\ChatNotificationInterface;
use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Component\Notifier\Recipient\RecipientInterface;

/**
 * Carries a finished chat message, e.g. Slack blocks built by a renderer, to the chat transports.
 *
 * @experimental
 */
final class ChatNotification extends Notification implements ChatNotificationInterface
{
    /**
     * @param list<string> $channels
     */
    public function __construct(
        private readonly ChatMessage $message,
        array $channels,
    ) {
        parent::__construct($message->getSubject(), $channels);
    }

    public function asChatMessage(RecipientInterface $recipient, ?string $transport = null): ?ChatMessage
    {
        return $this->message;
    }
}
