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

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormGroup;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilder;
use Sulu\Component\Rest\ListBuilder\Doctrine\FieldDescriptor\DoctrineFieldDescriptorInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Component\Security\Authorization\SecurityCondition;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The permission checks of the admin API of a resource whose templates belong to groups. Its controller
 * declares no security context, so every action has to check here.
 *
 * @internal
 */
final class TemplateGroupPermissionChecker
{
    /**
     * Permissions the request method based check of the SuluSecurityListener does not cover:
     * the live actions change the live content, copying creates an object.
     */
    private const ACTION_PERMISSIONS = [
        WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH => PermissionTypes::LIVE,
        WorkflowInterface::WORKFLOW_TRANSITION_UNPUBLISH => PermissionTypes::LIVE,
        WorkflowInterface::WORKFLOW_TRANSITION_REMOVE_DRAFT => PermissionTypes::LIVE,
        'copy' => PermissionTypes::ADD,
    ];

    public function __construct(
        private readonly SecurityCheckerInterface $securityChecker,
        private readonly TemplateGroupSecurityContextResolver $securityContextResolver,
    ) {
    }

    public function checkView(string $resourceId, string $locale): void
    {
        $this->check(PermissionTypes::VIEW, $this->getContexts($resourceId, [$locale]), $locale);
    }

    public function checkViewOfTemplate(?string $templateKey, string $locale): void
    {
        $this->check(PermissionTypes::VIEW, [$this->securityContextResolver->resolveByTemplateKey($templateKey)], $locale);
    }

    public function checkCreate(Request $request, string $locale, ?string $templateKey): void
    {
        // without a template the mapper falls back to the default type, which can belong to a group
        $contexts = [null !== $templateKey
            ? $this->securityContextResolver->resolveByTemplateKey($templateKey)
            : $this->securityContextResolver->resolveByDefaultType($locale)];

        $this->check(PermissionTypes::ADD, $contexts, $locale);
        $this->checkAction($request, $contexts, $locale);
    }

    public function checkModify(Request $request, string $resourceId, string $locale, ?string $templateKey, bool $isShadow): void
    {
        $storedContexts = $this->securityContextResolver->resolveByContent($resourceId, [$locale]);
        if (null !== $templateKey) {
            $targetContexts = [$this->securityContextResolver->resolveByTemplateKey($templateKey)];
        } elseif ([] === $storedContexts && !$isShadow) {
            // a new locale without a template gets the default type
            $targetContexts = [$this->securityContextResolver->resolveByDefaultType($locale)];
        } else {
            $targetContexts = [];
        }

        // a new locale belongs to the groups of the other locales, a new template can move the object to another group
        $resourceContexts = [] === $storedContexts ? $this->securityContextResolver->resolveByContent($resourceId) : $storedContexts;
        $contexts = $this->withDefault(\array_values(\array_unique(\array_merge($resourceContexts, $targetContexts))));

        $this->check(PermissionTypes::EDIT, $contexts, $locale);
        $this->checkAction($request, $contexts, $locale);

        // publishing replaces the live content of the group the object leaves
        if (WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH === $request->query->getString('action') && [] !== $targetContexts) {
            $this->check(PermissionTypes::LIVE, \array_values(\array_diff($storedContexts, $targetContexts)), $locale);
        }

        $this->checkSource($request, $resourceId, $locale);
    }

    public function checkTrigger(Request $request, string $resourceId, string $locale): void
    {
        // the copy actions are checked on the locales they read, the request locale may have no content yet
        if (!\in_array($request->query->getString('action'), ['copy', 'copy_locale'], true)) {
            $contexts = $this->getContexts($resourceId, [$locale]);
            $this->check(PermissionTypes::EDIT, $contexts, $locale);
            $this->checkAction($request, $contexts, $locale);
        }

        $this->checkSource($request, $resourceId, $locale);
    }

    public function checkDelete(string $resourceId, string $locale, bool $onlyLocale): void
    {
        $this->check(PermissionTypes::DELETE, $this->getContexts($resourceId, $onlyLocale ? [$locale] : []), $locale);
    }

    /**
     * Objects of a template in no group are only listed to a user who may view everything.
     *
     * @param array<string, FormGroup> $groups
     */
    public function restrictToViewableGroups(
        DoctrineListBuilder $listBuilder,
        DoctrineFieldDescriptorInterface $templateKeyFieldDescriptor,
        array $groups,
        string $locale,
    ): void {
        $defaultCondition = new SecurityCondition($this->securityContextResolver->resolveByTemplateKey(null), $locale);
        $isRestricted = !$this->securityChecker->hasPermission($defaultCondition, PermissionTypes::VIEW);

        $viewableTemplateKeys = [];
        foreach ($groups as $group) {
            $condition = new SecurityCondition($this->securityContextResolver->resolveByGroup($group, $groups), $locale);

            if ($this->securityChecker->hasPermission($condition, PermissionTypes::VIEW)) {
                $viewableTemplateKeys = \array_merge($viewableTemplateKeys, $group->templates);
            } else {
                $isRestricted = true;
            }
        }

        if (!$isRestricted) {
            return;
        }

        if ([] === $viewableTemplateKeys) {
            throw new AccessDeniedException(\sprintf(
                'Permission "%s" for context "%s" not granted',
                PermissionTypes::VIEW,
                $defaultCondition->getSecurityContext(),
            ));
        }

        $listBuilder->in($templateKeyFieldDescriptor, $viewableTemplateKeys);
    }

    /**
     * The copy and restore actions take content from other locales or versions than the request locale, and with it
     * their groups.
     */
    private function checkSource(Request $request, string $resourceId, string $locale): void
    {
        switch ($request->query->getString('action')) {
            case 'copy':
                $contexts = $this->getContexts($resourceId, []); // copies every locale
                $this->check(PermissionTypes::EDIT, $contexts, $locale);
                $this->checkAction($request, $contexts, $locale);

                break;
            case 'copy_locale':
                $destLocales = \array_values(\array_filter(\array_map('trim', \explode(',', $request->query->getString('dest')))));
                $srcLocale = (string) ($request->query->get('src') ?: $locale);
                $contexts = $this->getContexts($resourceId, [$srcLocale, ...$destLocales]);
                $this->check(PermissionTypes::EDIT, $contexts, $locale);
                // a role can be limited to other locales than the one of the request
                $this->check(PermissionTypes::EDIT, $contexts, $srcLocale);
                // the copy creates content in the destination locales, which have their own permissions
                foreach ($destLocales as $destLocale) {
                    $this->check(PermissionTypes::EDIT, $contexts, $destLocale);
                }
                // the response shows the request locale, which the copy may neither read nor write
                $this->check(PermissionTypes::VIEW, $this->securityContextResolver->resolveByContent($resourceId, [$locale]), $locale);

                break;
            case 'restore':
                $this->check(PermissionTypes::EDIT, $this->securityContextResolver->resolveByVersion(
                    $resourceId,
                    $locale,
                    (int) $request->query->get('version'),
                    $request->query->getString('stage') ?: DimensionContentInterface::STAGE_DRAFT,
                ), $locale);

                break;
        }
    }

    /**
     * @param list<string> $contexts
     */
    private function checkAction(Request $request, array $contexts, string $locale): void
    {
        $permission = self::ACTION_PERMISSIONS[$request->query->getString('action')] ?? null;

        if (null !== $permission) {
            $this->check($permission, $contexts, $locale);
        }
    }

    /**
     * @param list<string> $contexts
     */
    private function check(string $permission, array $contexts, string $locale): void
    {
        foreach ($contexts as $context) {
            $this->securityChecker->checkPermission(new SecurityCondition($context, $locale), $permission);
        }
    }

    /**
     * @param list<string> $locales all locales if empty
     *
     * @return non-empty-list<string>
     */
    private function getContexts(string $resourceId, array $locales): array
    {
        return $this->withDefault($this->securityContextResolver->resolveByContent($resourceId, $locales));
    }

    /**
     * An object without a draft in the locale has no group, so the default one applies.
     *
     * @param list<string> $contexts
     *
     * @return non-empty-list<string>
     */
    private function withDefault(array $contexts): array
    {
        return [] === $contexts ? [$this->securityContextResolver->resolveByTemplateKey(null)] : $contexts;
    }
}
