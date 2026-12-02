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

namespace Sulu\Webspace\Domain\Model;

use Sulu\Component\Persistence\Model\AuditableInterface;
use Sulu\Content\Domain\Model\ContentRichEntityInterface;

/**
 * @extends ContentRichEntityInterface<WebspaceSettingsDimensionContentInterface>
 */
interface WebspaceSettingsInterface extends AuditableInterface, ContentRichEntityInterface
{
    public const TEMPLATE_TYPE = 'webspace_settings';
    public const RESOURCE_KEY = 'webspace_settings';

    /**
     * The identifier of the webspace settings is the key of their webspace, every webspace has them exactly once.
     */
    public function getId(): string;

    public function getWebspaceKey(): string;
}
