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

namespace Sulu\Content\Tests\Unit\Mocks;

use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Content\Domain\Model\DimensionContentInterface;

/**
 * Trait for wrapping a DimensionContentInterface mock which is filtered by criteria.
 *
 * Since doctrine/collections 3.0 criteria read the properties of an object instead of calling its getters.
 *
 * @property DimensionContentInterface $instance
 */
trait DimensionAttributesMockWrapperTrait
{
    protected ?string $locale;

    protected string $stage;

    protected int $version;

    public function __construct(ObjectProphecy $configuredMock)
    {
        parent::__construct($configuredMock);

        $this->locale = $this->instance->getLocale();
        $this->stage = $this->instance->getStage();
        $this->version = $this->instance->getVersion();
    }
}
