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

namespace Sulu\Page\Infrastructure\Sulu\Trash;

/**
 * @internal
 */
final class PageRestoreResult
{
    public function __construct(
        private string $id,
        private string $webspace,
        private string $locale,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getWebspace(): string
    {
        return $this->webspace;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }
}
