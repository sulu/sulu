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

use Symfony\Component\Mime\Email;
use Symfony\Component\Notifier\Message\EmailMessage;
use Symfony\Component\Notifier\Notification\EmailNotificationInterface;
use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Component\Notifier\Recipient\EmailRecipientInterface;

/**
 * Carries a finished email with a text and an html part, built by a renderer.
 *
 * @experimental
 */
final class EmailNotification extends Notification implements EmailNotificationInterface
{
    /**
     * @param list<string> $channels
     */
    public function __construct(
        string $subject,
        private readonly string $text,
        private readonly string $html,
        array $channels,
    ) {
        parent::__construct($subject, $channels);
    }

    public function asEmailMessage(EmailRecipientInterface $recipient, ?string $transport = null): EmailMessage
    {
        $email = (new Email())
            ->subject($this->getSubject())
            ->text($this->text)
            ->html($this->html);

        return new EmailMessage($email);
    }
}
