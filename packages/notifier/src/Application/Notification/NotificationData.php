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

/**
 * The raw content of a notification before a renderer turns it into a message for one channel.
 * Nothing is escaped here: a renderer escapes for the markup of its channel.
 *
 * @experimental
 */
final class NotificationData
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        public readonly object $event,
        public readonly string $subject,
        public readonly string $description,
        public readonly ?string $eventType = null,
        public readonly ?string $resourceKey = null,
        public readonly ?string $resourceId = null,
        public readonly ?string $resourceTitle = null,
        public readonly ?string $resourceLocale = null,
        public readonly ?string $user = null,
        public readonly ?string $link = null,
        public readonly array $context = [],
    ) {
    }
}
