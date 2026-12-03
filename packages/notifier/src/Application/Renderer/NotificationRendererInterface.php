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
 * Turns the data of an event into the notification of one channel. Implementations are
 * autoconfigured, the one with the highest priority that supports data and channel wins.
 *
 * @experimental
 */
interface NotificationRendererInterface
{
    public function supports(NotificationData $data, string $channel): bool;

    /**
     * The returned notification must list the given channel as its only channel.
     */
    public function render(NotificationData $data, string $channel): Notification;
}
