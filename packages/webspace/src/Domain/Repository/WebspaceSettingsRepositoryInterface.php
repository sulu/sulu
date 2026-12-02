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

namespace Sulu\Webspace\Domain\Repository;

use Sulu\Webspace\Domain\Exception\WebspaceSettingsNotFoundException;
use Sulu\Webspace\Domain\Model\WebspaceSettingsInterface;

/**
 * @phpstan-type WebspaceSettingsFilters array{
 *     webspaceKey?: string,
 *     locale?: string|null,
 *     stage?: string|null,
 *     version?: int,
 *     loadGhost?: bool,
 * }
 * @phpstan-type WebspaceSettingsSelects array{
 *     with-webspace-settings-content?: bool|array<string, mixed>,
 * }|array<string, mixed>
 *
 * @see \Sulu\Webspace\Infrastructure\Doctrine\Repository\WebspaceSettingsRepository
 */
interface WebspaceSettingsRepositoryInterface
{
    public const SELECT_WEBSPACE_SETTINGS_CONTENT = 'with-webspace-settings-content';

    public function createNew(string $webspaceKey): WebspaceSettingsInterface;

    /**
     * @param WebspaceSettingsFilters $filters
     * @param WebspaceSettingsSelects $selects
     *
     * @throws WebspaceSettingsNotFoundException
     */
    public function getOneBy(array $filters, array $selects = []): WebspaceSettingsInterface;

    /**
     * @param WebspaceSettingsFilters $filters
     * @param WebspaceSettingsSelects $selects
     */
    public function findOneBy(array $filters, array $selects = []): ?WebspaceSettingsInterface;

    public function add(WebspaceSettingsInterface $webspaceSettings): void;
}
