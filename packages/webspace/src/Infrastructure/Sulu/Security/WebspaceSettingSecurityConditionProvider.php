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
use Sulu\Webspace\Infrastructure\Sulu\Admin\WebspaceSettingAdmin;

/**
 * The id of a setting is the key of its webspace, so its context is known without loading it.
 *
 * @internal
 */
final class WebspaceSettingSecurityConditionProvider implements SecurityConditionProviderInterface
{
    public function resolve(string $resourceId, string $locale): SecurityCondition
    {
        return new SecurityCondition(WebspaceSettingAdmin::getSecurityContext($resourceId), $locale);
    }
}
