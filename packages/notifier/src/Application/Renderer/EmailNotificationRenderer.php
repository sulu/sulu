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

use Sulu\Notifier\Application\Notification\EmailNotification;
use Sulu\Notifier\Application\Notification\NotificationData;
use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Renders a plain email: a heading, the description and a button that opens the link.
 * The html part comes from the Twig template "@SuluNotifier/email/notification.html.twig", which a project can override.
 *
 * @experimental
 */
final class EmailNotificationRenderer implements NotificationRendererInterface
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly string $locale,
        private readonly Environment $twig,
    ) {
    }

    public function supports(NotificationData $data, string $channel): bool
    {
        return 'email' === $channel;
    }

    public function render(NotificationData $data, string $channel): Notification
    {
        $link = null !== $data->link && \preg_match('#^https?://#i', $data->link) ? $data->link : null;

        $text = $data->description;
        if (null !== $link) {
            $text .= "\n\n" . $link;
        }

        return new EmailNotification($data->subject, $text, $this->html($data, $link), [$channel]);
    }

    private function html(NotificationData $data, ?string $link): string
    {
        return $this->twig->render('@SuluNotifier/email/notification.html.twig', [
            'subject' => $data->subject,
            'description' => $data->description,
            'link' => $link,
            'buttonLabel' => null !== $link ? $this->translator->trans('sulu_notifier.action.open', [], 'admin', $this->locale) : null,
            'data' => $data,
        ]);
    }
}
