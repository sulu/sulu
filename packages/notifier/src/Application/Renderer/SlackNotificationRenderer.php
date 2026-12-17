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

use Sulu\Notifier\Application\Notification\ChatNotification;
use Sulu\Notifier\Application\Notification\NotificationData;
use Symfony\Component\Notifier\Bridge\Slack\Block\SlackActionsBlock;
use Symfony\Component\Notifier\Bridge\Slack\Block\SlackHeaderBlock;
use Symfony\Component\Notifier\Bridge\Slack\Block\SlackSectionBlock;
use Symfony\Component\Notifier\Bridge\Slack\SlackOptions;
use Symfony\Component\Notifier\Message\ChatMessage;
use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Renders a header, the description and a button that opens the link.
 *
 * @experimental
 */
final class SlackNotificationRenderer implements NotificationRendererInterface
{
    // Slack rejects longer texts: 150 for a header, 3000 for a section, 75 for a button.
    private const HEADER_LIMIT = 150;
    private const SECTION_LIMIT = 3000;

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly string $locale,
    ) {
    }

    public function supports(NotificationData $data, string $channel): bool
    {
        return \str_starts_with($channel, 'chat/slack');
    }

    public function render(NotificationData $data, string $channel): Notification
    {
        $options = (new SlackOptions())
            ->block(new SlackHeaderBlock($this->truncate($data->subject, self::HEADER_LIMIT)));

        if ('' !== $data->description) {
            $options->block((new SlackSectionBlock())->text($this->truncate($this->escape($data->description), self::SECTION_LIMIT)));
        }

        if (null !== $data->link && \preg_match('#^https?://#i', $data->link)) {
            $options->block((new SlackActionsBlock())->button(
                $this->translator->trans('sulu_notifier.action.open', [], 'admin', $this->locale),
                $data->link,
                'primary',
            ));
        }

        // The subject doubles as the plain text of push notifications and is parsed as mrkdwn.
        $message = new ChatMessage($this->escape($data->subject), $options);

        return new ChatNotification($message, [$channel]);
    }

    private function escape(string $value): string
    {
        return \str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $value);
    }

    private function truncate(string $value, int $limit): string
    {
        // Symfony measures the limit in bytes, so cut by bytes without splitting a multibyte character.
        return \strlen($value) > $limit ? \mb_strcut($value, 0, $limit - 3) . '...' : $value;
    }
}
