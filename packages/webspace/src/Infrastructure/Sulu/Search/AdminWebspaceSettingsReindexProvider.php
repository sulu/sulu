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

namespace Sulu\Webspace\Infrastructure\Sulu\Search;

use CmsIg\Seal\Reindex\ReindexConfig;
use CmsIg\Seal\Reindex\ReindexProviderInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Webspace\Domain\Model\WebspaceSettingsDimensionContentInterface;
use Sulu\Webspace\Domain\Model\WebspaceSettingsInterface;
use Sulu\Webspace\Infrastructure\Sulu\Admin\WebspaceSettingsAdmin;

/**
 * @phpstan-type WebspaceSettings array{
 *     webspaceKey: string,
 *     changed: \DateTimeImmutable,
 *     created: \DateTimeImmutable,
 *     locale: string,
 * }
 *
 * @internal this class is internal no backwards compatibility promise is given for this class
 *            use Symfony Dependency Injection to override or create your own ReindexProvider instead
 */
final class AdminWebspaceSettingsReindexProvider implements ReindexProviderInterface
{
    /**
     * @var EntityRepository<WebspaceSettingsDimensionContentInterface>
     */
    private EntityRepository $dimensionContentRepository;

    public function __construct(
        EntityManagerInterface $entityManager,
        private WebspaceManagerInterface $webspaceManager,
    ) {
        $this->dimensionContentRepository = $entityManager->getRepository(WebspaceSettingsDimensionContentInterface::class);
    }

    public function total(): ?int
    {
        return null;
    }

    public function provide(ReindexConfig $reindexConfig): \Generator
    {
        foreach ($this->loadWebspaceSettings($reindexConfig->getIdentifiers()) as $webspaceSettings) {
            yield [
                'id' => WebspaceSettingsInterface::RESOURCE_KEY . '__' . $webspaceSettings['webspaceKey'] . '__' . $webspaceSettings['locale'],
                'resourceKey' => WebspaceSettingsInterface::RESOURCE_KEY,
                'resourceId' => $webspaceSettings['webspaceKey'],
                'changedAt' => $webspaceSettings['changed']->format('c'),
                'createdAt' => $webspaceSettings['created']->format('c'),
                'title' => $this->webspaceManager->findWebspaceByKey($webspaceSettings['webspaceKey'])?->getName() ?? $webspaceSettings['webspaceKey'],
                'locale' => $webspaceSettings['locale'],
                'metadata' => [
                    'webspaceKey' => $webspaceSettings['webspaceKey'],
                ],
                'securityContext' => WebspaceSettingsAdmin::getSecurityContext($webspaceSettings['webspaceKey']),
            ];
        }
    }

    /**
     * @param string[] $identifiers
     *
     * @return iterable<WebspaceSettings>
     */
    private function loadWebspaceSettings(array $identifiers = []): iterable
    {
        $queryBuilder = $this->dimensionContentRepository->createQueryBuilder('dimensionContent')
            ->select('webspaceSettings.webspaceKey')
            ->addSelect('dimensionContent.created')
            ->addSelect('dimensionContent.changed')
            ->addSelect('dimensionContent.locale')
            ->innerJoin('dimensionContent.webspaceSettings', 'webspaceSettings')
            ->where('dimensionContent.stage = :stage')
            ->andWhere('dimensionContent.locale IS NOT NULL')
            ->andWhere('dimensionContent.version = :version')
            ->setParameter('stage', DimensionContentInterface::STAGE_DRAFT)
            ->setParameter('version', DimensionContentInterface::CURRENT_VERSION);

        if ([] !== $identifiers) {
            $conditions = [];
            foreach ($identifiers as $index => $identifier) {
                [$resourceKey, $id, $locale] = \explode('__', $identifier, 3) + ['', '', ''];

                if (WebspaceSettingsInterface::RESOURCE_KEY !== $resourceKey) {
                    continue;
                }

                $conditions[] = "(webspaceSettings.webspaceKey = :id{$index} AND dimensionContent.locale = :locale{$index})";
                $queryBuilder->setParameter("id{$index}", $id);
                $queryBuilder->setParameter("locale{$index}", $locale);
            }

            if ([] === $conditions) {
                return [];
            }

            $queryBuilder->andWhere(\implode(' OR ', $conditions));
        }

        /** @var iterable<WebspaceSettings> */
        return $queryBuilder->getQuery()->toIterable();
    }

    public static function getIndex(): string
    {
        return 'admin';
    }
}
