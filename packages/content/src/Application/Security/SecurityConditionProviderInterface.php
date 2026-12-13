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

namespace Sulu\Content\Application\Security;

use Sulu\Component\Security\Authorization\SecurityCondition;

/**
 * Resolves the security condition of a resource whose context depends on the single object, which
 * `sulu_admin.resources` cannot declare. Register it with the tag `sulu_content.security_condition_provider`
 * and its `resource_key`.
 *
 * @experimental
 */
interface SecurityConditionProviderInterface
{
    public function resolve(string $resourceId, string $locale): SecurityCondition;
}
