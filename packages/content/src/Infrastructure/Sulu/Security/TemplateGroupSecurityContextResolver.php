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

namespace Sulu\Content\Infrastructure\Sulu\Security;

use Doctrine\ORM\EntityManagerInterface;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormGroup;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\TypedFormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\GroupProviderInterface;
use Sulu\Bundle\AdminBundle\Metadata\MetadataProviderRegistry;
use Sulu\Component\Security\Authorization\SecurityCondition;
use Sulu\Content\Application\Security\SecurityConditionProviderInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;

/**
 * The security contexts of a resource whose templates belong to groups. A single group or the default
 * group falls back to the base context, like the admin.
 *
 * @internal
 */
final class TemplateGroupSecurityContextResolver implements SecurityConditionProviderInterface
{
    /**
     * @param class-string $dimensionContentClass
     * @param string $resourceAssociation the association of the dimension content to its resource
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly GroupProviderInterface $groupProvider,
        private readonly MetadataProviderRegistry $metadataProviderRegistry,
        private readonly string $dimensionContentClass,
        private readonly string $resourceAssociation,
        private readonly string $templateType,
        private readonly string $securityContext,
    ) {
    }

    public function resolve(string $resourceId, string $locale): SecurityCondition
    {
        // one locale has one draft, and with it one template
        return new SecurityCondition($this->resolveByContent($resourceId, [$locale])[0] ?? $this->securityContext, $locale);
    }

    public function resolveByTemplateKey(?string $templateKey): string
    {
        return $this->resolveInGroups($this->groupProvider->getGroups($this->templateType), $templateKey);
    }

    /**
     * The template an object gets without a submitted one, which depends on the configured default type.
     */
    public function resolveByDefaultType(string $locale): string
    {
        $metadata = $this->metadataProviderRegistry->getMetadataProvider('form')
            ->getMetadata($this->templateType, $locale, []);

        return $this->resolveByTemplateKey($metadata instanceof TypedFormMetadata ? $metadata->getDefaultType() : null);
    }

    /**
     * @param array<string, FormGroup> $groups
     */
    public function resolveByGroup(FormGroup $group, array $groups): string
    {
        if (1 === \count($groups) || GroupProviderInterface::DEFAULT_GROUP === $group->identifier) {
            return $this->securityContext;
        }

        return \sprintf('%s_%s', $this->securityContext, $group->identifier);
    }

    /**
     * The template is stored per locale, so an object can sit in more than one group.
     *
     * @param list<string> $locales all locales if empty
     *
     * @return list<string> no context if there is no draft in these locales, the base one for a single group
     */
    public function resolveByContent(string $resourceId, array $locales = []): array
    {
        return $this->resolveByDimensionContents($resourceId, $locales, DimensionContentInterface::STAGE_DRAFT, DimensionContentInterface::CURRENT_VERSION);
    }

    /**
     * A version keeps the template it had when it was published, so restoring it can move the object to another group.
     *
     * @return list<string> no context if there is no such version, the base one for a single group
     */
    public function resolveByVersion(string $resourceId, string $locale, int $version, string $stage = DimensionContentInterface::STAGE_DRAFT): array
    {
        return $this->resolveByDimensionContents($resourceId, [$locale], $stage, $version);
    }

    /**
     * @param list<string> $locales all locales if empty
     *
     * @return list<string>
     */
    private function resolveByDimensionContents(string $resourceId, array $locales, string $stage, int $version): array
    {
        $groups = $this->groupProvider->getGroups($this->templateType);
        if (\count($groups) <= 1) {
            return [$this->securityContext];
        }

        $queryBuilder = $this->entityManager->getRepository($this->dimensionContentClass)
            ->createQueryBuilder('dimensionContent')
            ->select('DISTINCT dimensionContent.templateKey')
            ->where('dimensionContent.' . $this->resourceAssociation . ' = :id')
            ->andWhere('dimensionContent.stage = :stage')
            ->andWhere('dimensionContent.version = :version')
            ->setParameter('id', $resourceId)
            ->setParameter('stage', $stage)
            ->setParameter('version', $version);

        if ([] !== $locales) {
            $queryBuilder->andWhere('dimensionContent.locale IN (:locales)')->setParameter('locales', $locales);
        } else {
            // the unlocalized dimension holds no template
            $queryBuilder->andWhere('dimensionContent.locale IS NOT NULL');
        }

        $contexts = [];
        foreach ($queryBuilder->getQuery()->getSingleColumnResult() as $templateKey) {
            $contexts[] = $this->resolveInGroups($groups, \is_string($templateKey) ? $templateKey : null);
        }

        return \array_values(\array_unique($contexts));
    }

    /**
     * @param array<string, FormGroup> $groups
     */
    private function resolveInGroups(array $groups, ?string $templateKey): string
    {
        if (null !== $templateKey) {
            foreach ($groups as $group) {
                if (\in_array($templateKey, $group->templates, true)) {
                    return $this->resolveByGroup($group, $groups);
                }
            }
        }

        return $this->securityContext;
    }
}
