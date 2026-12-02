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

use Sulu\Component\Persistence\Model\AuditableTrait;
use Sulu\Content\Domain\Model\ContentRichEntityTrait;
use Sulu\Content\Domain\Model\DimensionContentInterface;

class WebspaceSettings implements WebspaceSettingsInterface
{
    /**
     * @phpstan-use ContentRichEntityTrait<WebspaceSettingsDimensionContentInterface>
     */
    use ContentRichEntityTrait;
    use AuditableTrait;

    public function __construct(protected string $webspaceKey)
    {
        $this->initializeDimensionContents();
    }

    public function getId(): string
    {
        return $this->webspaceKey;
    }

    public function getWebspaceKey(): string
    {
        return $this->webspaceKey;
    }

    /**
     * @return WebspaceSettingsDimensionContentInterface
     */
    public function createDimensionContent(): DimensionContentInterface
    {
        return new WebspaceSettingsDimensionContent($this);
    }
}
