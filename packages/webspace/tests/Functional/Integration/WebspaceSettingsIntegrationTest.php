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

namespace Sulu\Webspace\Tests\Functional\Integration;

use CmsIg\Seal\Reindex\ReindexConfig;
use PHPUnit\Framework\Attributes\CoversNothing;
use Sulu\Bundle\ReferenceBundle\Domain\Repository\ReferenceRepositoryInterface;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Sulu\Webspace\Domain\Model\WebspaceSettingsInterface;
use Sulu\Webspace\Infrastructure\Sulu\Reference\WebspaceSettingsReferenceRefresher;
use Sulu\Webspace\Infrastructure\Sulu\Search\AdminWebspaceSettingsReindexProvider;
use Sulu\Webspace\Tests\Traits\CreateWebspaceSettingsTrait;

/**
 * The integration test should have no impact on the coverage so we set it to coversNothing.
 */
#[CoversNothing]
class WebspaceSettingsIntegrationTest extends SuluTestCase
{
    use CreateWebspaceSettingsTrait;

    private const PRIVACY_PAGE_UUID = '0199e4c8-4b3a-7c1d-9f2e-5a6b7c8d9e0f';

    protected function setUp(): void
    {
        self::purgeDatabase();
    }

    public function testReferencesAreWritten(): void
    {
        self::createWebspaceSettings('sulu-io', [
            'en' => ['live' => ['companyName' => 'Sulu GmbH', 'privacyPage' => self::PRIVACY_PAGE_UUID]],
        ]);

        /** @var WebspaceSettingsReferenceRefresher $referenceRefresher */
        $referenceRefresher = self::getContainer()->get('sulu_webspace.webspace_settings_reference_refresher');
        \iterator_to_array($referenceRefresher->refresh());
        self::getEntityManager()->flush();

        /** @var ReferenceRepositoryInterface $referenceRepository */
        $referenceRepository = self::getContainer()->get('sulu_reference.reference_repository');
        $references = \iterator_to_array($referenceRepository->findFlatBy(
            [
                'referenceResourceKey' => WebspaceSettingsInterface::RESOURCE_KEY,
                'referenceResourceId' => 'sulu-io',
                'resourceKey' => 'pages',
                'resourceId' => self::PRIVACY_PAGE_UUID,
            ],
            ['referenceContext' => 'asc'],
            ['referenceTitle', 'referenceContext', 'referenceRouterAttributes'],
        ));

        $this->assertSame(
            [
                ['referenceTitle' => 'sulu-io', 'referenceContext' => 'draft', 'referenceRouterAttributes' => ['locale' => 'en', 'webspace' => 'sulu-io']],
                ['referenceTitle' => 'sulu-io', 'referenceContext' => 'live', 'referenceRouterAttributes' => ['locale' => 'en', 'webspace' => 'sulu-io']],
            ],
            $references,
        );
    }

    public function testReindexProviderUsesTheSecurityContextOfTheWebspace(): void
    {
        self::createWebspaceSettings('sulu-io', [
            'en' => ['draft' => ['companyName' => 'Sulu GmbH']],
        ]);

        /** @var AdminWebspaceSettingsReindexProvider $reindexProvider */
        $reindexProvider = self::getContainer()->get('sulu_webspace.admin_webspace_settings_reindex_provider');
        $documents = \iterator_to_array($reindexProvider->provide(ReindexConfig::create()), false);

        $this->assertCount(1, $documents);
        $this->assertSame('webspace_settings__sulu-io__en', $documents[0]['id']);
        $this->assertSame('Sulu CMF', $documents[0]['title'], 'the name of the webspace is searchable, not only its key');
        $this->assertSame(['webspaceKey' => 'sulu-io'], $documents[0]['metadata']);
        $this->assertSame('sulu.webspaces.sulu-io.webspace-settings', $documents[0]['securityContext']);

        $documents = \iterator_to_array($reindexProvider->provide(
            ReindexConfig::create()->withIdentifiers(['snippets__sulu-io__en']),
        ), false);

        $this->assertSame([], $documents);
    }
}
