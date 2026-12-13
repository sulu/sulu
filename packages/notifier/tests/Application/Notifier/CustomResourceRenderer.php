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

namespace Sulu\Notifier\Tests\Application\Notifier;

use Sulu\Notifier\Application\Notification\ChatNotification;
use Sulu\Notifier\Application\Notification\NotificationData;
use Sulu\Notifier\Application\Renderer\NotificationRendererInterface;
use Symfony\Component\Notifier\Message\ChatMessage;
use Symfony\Component\Notifier\Notification\Notification;

final class CustomResourceRenderer implements NotificationRendererInterface
{
    public function supports(NotificationData $data, string $channel): bool
    {
        return 'custom_resource' === $data->resourceKey;
    }

    public function render(NotificationData $data, string $channel): Notification
    {
        return new ChatNotification(new ChatMessage('Custom: ' . $data->subject), [$channel]);
    }
}
