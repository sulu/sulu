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

namespace Sulu\Notifier\Application\Factory;

use Sulu\Notifier\Application\Notification\NotificationData;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @internal no backwards compatibility promise is given for this class, create your own service
 *           implementing NotificationDataFactoryInterface instead
 */
final class DefaultNotificationDataFactory implements NotificationDataFactoryInterface
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly string $locale,
    ) {
    }

    public function supports(object $event): bool
    {
        return true;
    }

    public function create(object $event): NotificationData
    {
        $shortClass = (new \ReflectionClass($event))->getShortName();

        $subject = $this->translator->trans(
            'sulu_notifier.fallback.subject',
            ['%class%' => $shortClass],
            'admin',
            $this->locale,
        );

        $content = $this->translator->trans(
            'sulu_notifier.fallback.content',
            ['%class%' => $shortClass],
            'admin',
            $this->locale,
        );

        return new NotificationData($event, $subject, $content);
    }
}
