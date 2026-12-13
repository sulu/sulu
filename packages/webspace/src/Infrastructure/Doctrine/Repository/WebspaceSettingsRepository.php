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

namespace Sulu\Webspace\Infrastructure\Doctrine\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\QueryBuilder;
use Sulu\Content\Infrastructure\Doctrine\DimensionContentQueryEnhancer;
use Sulu\Webspace\Domain\Exception\WebspaceSettingsNotFoundException;
use Sulu\Webspace\Domain\Model\WebspaceSettingsDimensionContentInterface;
use Sulu\Webspace\Domain\Model\WebspaceSettingsInterface;
use Sulu\Webspace\Domain\Repository\WebspaceSettingsRepositoryInterface;

/**
 * @phpstan-import-type WebspaceSettingsFilters from WebspaceSettingsRepositoryInterface
 * @phpstan-import-type WebspaceSettingsSelects from WebspaceSettingsRepositoryInterface
 */
final class WebspaceSettingsRepository implements WebspaceSettingsRepositoryInterface
{
    /**
     * @var EntityRepository<WebspaceSettingsInterface>
     */
    private EntityRepository $entityRepository;

    /**
     * @var class-string<WebspaceSettingsInterface>
     */
    private string $webspaceSettingsClassName;

    /**
     * @var class-string<WebspaceSettingsDimensionContentInterface>
     */
    private string $dimensionContentClassName;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private DimensionContentQueryEnhancer $dimensionContentQueryEnhancer,
    ) {
        $this->entityRepository = $entityManager->getRepository(WebspaceSettingsInterface::class);
        $this->webspaceSettingsClassName = $this->entityRepository->getClassName();
        $this->dimensionContentClassName = $entityManager->getRepository(WebspaceSettingsDimensionContentInterface::class)->getClassName();
    }

    public function createNew(string $webspaceKey): WebspaceSettingsInterface
    {
        $className = $this->webspaceSettingsClassName;

        return new $className($webspaceKey);
    }

    public function getOneBy(array $filters, array $selects = []): WebspaceSettingsInterface
    {
        $webspaceSettings = $this->findOneBy($filters, $selects);

        if (null === $webspaceSettings) {
            throw new WebspaceSettingsNotFoundException($filters['webspaceKey'] ?? '');
        }

        return $webspaceSettings;
    }

    public function findOneBy(array $filters, array $selects = []): ?WebspaceSettingsInterface
    {
        try {
            /** @var WebspaceSettingsInterface */
            return $this->createQueryBuilder($filters, $selects)->getQuery()->getSingleResult();
        } catch (NoResultException) {
            return null;
        }
    }

    public function add(WebspaceSettingsInterface $webspaceSettings): void
    {
        $this->entityManager->persist($webspaceSettings);
    }

    /**
     * @param WebspaceSettingsFilters $filters
     * @param WebspaceSettingsSelects $selects
     */
    private function createQueryBuilder(array $filters, array $selects = []): QueryBuilder
    {
        $queryBuilder = $this->entityRepository->createQueryBuilder('webspaceSettings');

        if (isset($filters['webspaceKey'])) {
            $queryBuilder->andWhere('webspaceSettings.webspaceKey = :webspaceKey')
                ->setParameter('webspaceKey', $filters['webspaceKey']);
        }

        if (\array_key_exists('locale', $filters) && \array_key_exists('stage', $filters)) {
            $this->dimensionContentQueryEnhancer->addFilters(
                $queryBuilder,
                'webspaceSettings',
                $this->dimensionContentClassName,
                $filters,
                [],
            );
        }

        if ($selects[self::SELECT_WEBSPACE_SETTINGS_CONTENT] ?? null) {
            /** @var array{dimensionAttributes?: array<string, mixed>, selects?: array<string, bool>} $contentConfig */
            $contentConfig = $selects[self::SELECT_WEBSPACE_SETTINGS_CONTENT];
            $queryBuilder->leftJoin('webspaceSettings.dimensionContents', 'dimensionContent');

            if (isset($contentConfig['dimensionAttributes'])) {
                $contentSelects = $contentConfig['selects'] ?? [];
                $dimensionAttributes = $contentConfig['dimensionAttributes'];
            } else {
                /** @var array<string, bool> $contentSelects */
                $contentSelects = $contentConfig;
                $dimensionAttributes = $filters;
            }

            $this->dimensionContentQueryEnhancer->addSelects(
                $queryBuilder,
                $this->dimensionContentClassName,
                $dimensionAttributes,
                $contentSelects,
            );
        }

        return $queryBuilder;
    }
}
