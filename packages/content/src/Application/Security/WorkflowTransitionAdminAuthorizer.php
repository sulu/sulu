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

namespace Sulu\Content\Application\Security;

use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Component\HttpKernel\SuluKernel;
use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Component\Security\Authorization\AccessControl\AccessControlManagerInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Component\Security\Authorization\SecurityCondition;
use Sulu\Content\Application\RequestWorkflow\WorkflowTransitionRequestStatusResolverInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\Action\WorkflowTransitionRequestActionInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\Action\WorkflowTransitionRequestActionRegistryInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\ActiveWorkflowTransitionRequestProviderInterface;
use Sulu\Content\Domain\Exception\UnresolvableSecurityContextException;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestCancelNotAllowedException;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestStatusEnum;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Answers the workflow guards for a person working in the admin. The security contexts it resolves
 * against are registered in the admin context only, so it authorizes nothing outside it.
 *
 * @internal
 */
final class WorkflowTransitionAdminAuthorizer implements WorkflowTransitionAdminAuthorizerInterface
{
    public function __construct(
        private readonly WorkflowTransitionRequestSecurityContextResolverInterface $securityContextResolver,
        private readonly SecurityCheckerInterface $securityChecker,
        private readonly ActiveWorkflowTransitionRequestProviderInterface $activeWorkflowTransitionRequestProvider,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly WorkflowTransitionRequestStatusResolverInterface $statusResolver,
        private readonly WorkflowTransitionRequestActionRegistryInterface $actionRegistry,
        private readonly string $suluContext,
        private readonly AccessControlManagerInterface $accessControlManager,
    ) {
    }

    public function getPermissions(string $resourceKey, string $resourceId, string $locale): array
    {
        // Outside the admin this class authorizes nothing, so it refuses nothing either.
        if (!$this->isAuthorizedAdminCall()) {
            return ['cancel' => true, 'publish' => true, 'retry' => true, 'review' => true];
        }

        try {
            $condition = $this->securityContextResolver->resolve($resourceKey, $resourceId, $locale);
        } catch (UnresolvableSecurityContextException) {
            // The buttons are only a view of the rules, so a broken setup hides them instead of
            // failing the form load; the transitions themselves still report it.
            return ['cancel' => false, 'publish' => false, 'retry' => false, 'review' => false];
        }

        $edit = $this->securityChecker->hasPermission($condition, PermissionTypes::EDIT);

        return [
            // Withdrawing a request frees the content for editing again, so it takes EDIT.
            'cancel' => $edit,
            'publish' => $this->isPublishGranted($condition, $resourceKey, $resourceId, $locale),
            // Re-running a check is part of fixing the content, not a verdict on it.
            'retry' => $edit,
            'review' => $this->securityChecker->hasPermission($condition, PermissionTypes::REVIEW),
        ];
    }

    public function assertCanPublish(string $resourceKey, string $resourceId, string $locale, ?UserInterface $user = null): void
    {
        if (!$this->isAuthorizedAdminCall($user)) {
            return;
        }

        // The token path refuses these users when it loads them, so a named user gets no more.
        if (null !== $user && (!$user->getEnabled() || $user->getLocked())) {
            throw new AccessDeniedException('A disabled or locked user cannot publish.');
        }

        $condition = $this->securityContextResolver->resolve($resourceKey, $resourceId, $locale);

        if ($this->isPublishGranted($condition, $resourceKey, $resourceId, $locale, $user)) {
            return;
        }

        $replacement = $this->findPublishReplacement($resourceKey, $resourceId, $locale);
        if (null !== $replacement) {
            throw new AccessDeniedException(\sprintf(
                'The request has taken over the publish. Use its action "%s" to publish.',
                $replacement::getKey(),
            ));
        }

        throw new AccessDeniedException(\sprintf(
            'Publishing "%s" requires the "%s" permission, or the "%s" permission with an approved request.',
            $condition->getSecurityContext(),
            PermissionTypes::LIVE,
            PermissionTypes::EDIT,
        ));
    }

    public function assertCanReview(string $resourceKey, string $resourceId, string $locale): void
    {
        if (!$this->isAuthorizedAdminCall()) {
            return;
        }

        $condition = $this->securityContextResolver->resolve($resourceKey, $resourceId, $locale);

        // The content API takes `?action=reject` as an ordinary transition, which the security
        // listener maps to EDIT; without this an editor could reject a request they may not review.
        if (!$this->securityChecker->hasPermission($condition, PermissionTypes::REVIEW)) {
            throw new AccessDeniedException(\sprintf(
                'Deciding on a workflow transition request requires the "%s" permission on "%s".',
                PermissionTypes::REVIEW,
                $condition->getSecurityContext(),
            ));
        }
    }

    public function assertHasPermission(string $resourceKey, string $resourceId, string $locale, string $permission): void
    {
        if (!$this->isAuthorizedAdminCall()) {
            return;
        }

        $condition = $this->securityContextResolver->resolve($resourceKey, $resourceId, $locale);

        if (!$this->securityChecker->hasPermission($condition, $permission)) {
            throw new AccessDeniedException(\sprintf(
                'This action requires the "%s" permission on "%s".',
                $permission,
                $condition->getSecurityContext(),
            ));
        }
    }

    public function assertCanCancelReview(string $resourceKey, string $resourceId, string $locale): void
    {
        if (!$this->isAuthorizedAdminCall()) {
            return;
        }

        $request = $this->activeWorkflowTransitionRequestProvider->find($resourceKey, $resourceId, $locale);
        if (null === $request) {
            return;
        }

        // Withdrawing a request frees the content for editing again, so it takes the same permission
        // as editing it: the author withdraws their own, a colleague unblocks content left behind.
        if (!$this->securityChecker->hasPermission(
            $this->securityContextResolver->resolve($resourceKey, $resourceId, $locale),
            PermissionTypes::EDIT,
        )) {
            throw new WorkflowTransitionRequestCancelNotAllowedException($request);
        }
    }

    /**
     * An approval delegates the publish right for that one request, so EDIT carries it out while the
     * approved request is the active one.
     *
     * An action of a bundle may take the publish over while its request is open, for example because the
     * request names a date. Then nobody publishes by hand, not even with the live permission. A call
     * without a token still can, because the action itself publishes that way, like a scheduled task.
     */
    private function isPublishGranted(
        SecurityCondition $condition,
        string $resourceKey,
        string $resourceId,
        string $locale,
        ?UserInterface $user = null,
    ): bool {
        if (null !== $this->findPublishReplacement($resourceKey, $resourceId, $locale)) {
            return false;
        }

        // Asked first and alone, so the live permission answers without looking up the request.
        if ($this->hasPermission($condition, PermissionTypes::LIVE, $user)) {
            return true;
        }

        return $this->hasPermission($condition, PermissionTypes::EDIT, $user)
            && $this->hasApprovedRequest($resourceKey, $resourceId, $locale);
    }

    private function findPublishReplacement(string $resourceKey, string $resourceId, string $locale): ?WorkflowTransitionRequestActionInterface
    {
        $request = $this->activeWorkflowTransitionRequestProvider->find($resourceKey, $resourceId, $locale);
        // A created request has no data yet, which the actions of a bundle may need to answer.
        if (null === $request || !$request->isReviewable()) {
            return null;
        }

        foreach ($this->actionRegistry->all() as $action) {
            if ($action->replacesPublish($request)) {
                return $action;
            }
        }

        return null;
    }

    /**
     * Without a user the current token decides. With one, its roles decide, because a console run has
     * no token, and the access control manager grants everything while no system is set.
     */
    private function hasPermission(SecurityCondition $condition, string $permission, ?UserInterface $user = null): bool
    {
        if (null === $user) {
            return $this->securityChecker->hasPermission($condition, $permission);
        }

        $permissions = $this->accessControlManager->getUserPermissions(
            new SecurityCondition(
                $condition->getSecurityContext(),
                $condition->getLocale(),
                $condition->getObjectType(),
                $condition->getObjectId(),
                $condition->getSystem() ?: Admin::SULU_ADMIN_SECURITY_SYSTEM,
            ),
            $user,
        );

        return true === ($permissions[$permission] ?? false);
    }

    /**
     * A call without a token or a user, such as a command or a consumer, has nobody to check and is
     * let through.
     *
     * The context is asked as well, so the class refuses to authorize anywhere its security contexts
     * are not registered rather than answering from half a container.
     */
    private function isAuthorizedAdminCall(?UserInterface $user = null): bool
    {
        return SuluKernel::CONTEXT_ADMIN === $this->suluContext
            && (null !== $user || null !== $this->tokenStorage->getToken());
    }

    private function hasApprovedRequest(string $resourceKey, string $resourceId, string $locale): bool
    {
        $request = $this->activeWorkflowTransitionRequestProvider->find($resourceKey, $resourceId, $locale);

        return null !== $request && WorkflowTransitionRequestStatusEnum::APPROVED === $this->statusResolver->resolve($request);
    }
}
