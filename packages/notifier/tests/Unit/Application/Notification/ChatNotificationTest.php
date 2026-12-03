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

namespace Sulu\Notifier\Tests\Unit\Application\Notification;

use PHPUnit\Framework\TestCase;
use Sulu\Notifier\Application\Notification\ChatNotification;
use Symfony\Component\Notifier\Message\ChatMessage;
use Symfony\Component\Notifier\Recipient\NoRecipient;

class ChatNotificationTest extends TestCase
{
    public function testReturnsTheGivenChatMessageForEveryTransport(): void
    {
        $message = new ChatMessage('Subject');
        $notification = new ChatNotification($message, ['chat/slack']);

        self::assertSame($message, $notification->asChatMessage(new NoRecipient()));
        self::assertSame($message, $notification->asChatMessage(new NoRecipient(), 'slack'));
        self::assertSame('Subject', $notification->getSubject());
        self::assertSame(['chat/slack'], $notification->getChannels(new NoRecipient()));
    }
}
