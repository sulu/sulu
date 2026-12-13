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

/**
 * Collects the raw content of an event. How it looks per channel is decided by the renderers.
 * Use EventNotificationFactoryInterface instead to take over the whole notification of an event.
 *
 * @experimental
 */
interface NotificationDataFactoryInterface
{
    public function supports(object $event): bool;

    public function create(object $event): NotificationData;
}
