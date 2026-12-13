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

namespace Sulu\Webspace\Infrastructure\Sulu\Security;

use Sulu\Component\Security\Authorization\SecurityCondition;
use Sulu\Content\Application\Security\SecurityConditionProviderInterface;
use Sulu\Webspace\Infrastructure\Sulu\Admin\WebspaceSettingsAdmin;

/**
 * The id of the settings is the key of their webspace, so the context is known without loading them.
 *
 * @internal
 */
final class WebspaceSettingsSecurityConditionProvider implements SecurityConditionProviderInterface
{
    public function resolve(string $resourceId, string $locale): SecurityCondition
    {
        return new SecurityCondition(WebspaceSettingsAdmin::getSecurityContext($resourceId), $locale);
    }
}
