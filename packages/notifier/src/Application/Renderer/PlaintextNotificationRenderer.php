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

namespace Sulu\Notifier\Application\Renderer;

use Sulu\Notifier\Application\Notification\NotificationData;
use Symfony\Component\Notifier\Notification\Notification;

/**
 * @internal no backwards compatibility promise is given for this class, create your own service
 *           implementing NotificationRendererInterface instead
 */
final class PlaintextNotificationRenderer implements NotificationRendererInterface
{
    public function supports(NotificationData $data, string $channel): bool
    {
        return true;
    }

    public function render(NotificationData $data, string $channel): Notification
    {
        $escape = \str_starts_with($channel, 'chat');

        $subject = $escape ? $this->escapeForChat($data->subject) : $data->subject;
        $content = $escape ? $this->escapeForChat($data->description) : $data->description;
        if (null !== $data->link) {
            $content .= "\n\n" . $data->link;
        }

        return (new Notification($subject, [$channel]))->content($content);
    }

    /**
     * Only chat channels are escaped: an email or browser channel would show the entities as text.
     * Escapes characters with special meaning in chat markup (e.g. Slack mrkdwn),
     * so user-controlled content (resource titles, user names, event context)
     * cannot inject links, mentions or channel pings.
     *
     * @see https://api.slack.com/reference/surfaces/formatting#escaping
     */
    private function escapeForChat(string $value): string
    {
        return \str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $value);
    }
}
