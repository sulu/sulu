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

namespace Sulu\Content\Tests\Unit\Content\Application\Security;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Sulu\Bundle\SecurityBundle\System\SystemStoreInterface;
use Sulu\Component\HttpKernel\SuluKernel;
use Sulu\Component\Security\Authentication\RoleRepositoryInterface;
use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Component\Security\Authorization\AccessControl\AccessControlManager;
use Sulu\Component\Security\Authorization\AccessControl\AccessControlManagerInterface;
use Sulu\Component\Security\Authorization\AccessControl\AccessControlRepositoryInterface;
use Sulu\Component\Security\Authorization\MaskConverter;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Component\Security\Authorization\SecurityCondition;
use Sulu\Content\Application\RequestWorkflow\WorkflowTransitionRequestStatusResolverInterface;
use Sulu\Content\Application\Security\WorkflowTransitionAdminAuthorizer;
use Sulu\Content\Application\Security\WorkflowTransitionRequestSecurityContextResolverInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\Action\WorkflowTransitionRequestActionRegistryInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\ActiveWorkflowTransitionRequestProviderInterface;
use Sulu\Content\Domain\Exception\UnresolvableSecurityContextException;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestCancelNotAllowedException;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequestDecisionMessage;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestStatusEnum;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\Example;
use Sulu\Content\Tests\Unit\Content\Application\WorkflowTransitionRequest\Action\DataDependentWorkflowTransitionRequestAction;
use Sulu\Content\Tests\Unit\Content\Application\WorkflowTransitionRequest\Action\StubWorkflowTransitionRequestAction;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface as SymfonyUserInterface;

#[CoversClass(WorkflowTransitionAdminAuthorizer::class)]
class WorkflowTransitionAdminAuthorizerTest extends TestCase
{
    use ProphecyTrait;

    public function testCanPublishWithTheLivePermission(): void
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);
        $securityChecker->hasPermission(Argument::any(), PermissionTypes::LIVE)->willReturn(true);

        $this->createAuthorizer($securityChecker, $this->activeRequest(null))
            ->assertCanPublish(Example::RESOURCE_KEY, '1', 'en');

        $this->expectNotToPerformAssertions();
    }

    public function testCanPublishWithTheEditPermissionAndAnApprovedRequest(): void
    {
        $this->createAuthorizer(
            $this->securityChecker(live: false, edit: true),
            $this->activeRequest($this->approvedRequest()),
        )->assertCanPublish(Example::RESOURCE_KEY, '1', 'en');

        $this->expectNotToPerformAssertions();
    }

    public function testCannotPublishWithTheEditPermissionWhileTheRequestIsPending(): void
    {
        $authorizer = $this->createAuthorizer(
            $this->securityChecker(live: false, edit: true),
            $this->activeRequest(new WorkflowTransitionRequest(Example::RESOURCE_KEY, '1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::OPEN)),
        );

        $this->expectException(AccessDeniedException::class);

        $authorizer->assertCanPublish(Example::RESOURCE_KEY, '1', 'en');
    }

    /**
     * Without a request workflow there is nothing to approve, so the edit permission alone never
     * reaches live.
     */
    public function testCannotPublishWithTheEditPermissionAndNoRequest(): void
    {
        $authorizer = $this->createAuthorizer(
            $this->securityChecker(live: false, edit: true),
            $this->activeRequest(null),
        );

        $this->expectException(AccessDeniedException::class);

        $authorizer->assertCanPublish(Example::RESOURCE_KEY, '1', 'en');
    }

    public function testCannotPublishWithoutTheEditPermission(): void
    {
        $securityChecker = $this->securityChecker(live: false, edit: false);

        $authorizer = $this->createAuthorizer($securityChecker, $this->activeRequest(null));

        $this->expectException(AccessDeniedException::class);

        $authorizer->assertCanPublish(Example::RESOURCE_KEY, '1', 'en');
    }

    /**
     * The admin renders its buttons from this, so it has to answer with the same rules the
     * assertions enforce.
     */
    public function testPermissionsFollowTheSameRulesAsTheAssertions(): void
    {
        $securityChecker = $this->securityChecker(live: false, edit: true);
        $securityChecker->hasPermission(Argument::any(), PermissionTypes::REVIEW)->willReturn(false);

        $permissions = $this->createAuthorizer($securityChecker, $this->activeRequest($this->approvedRequest()))
            ->getPermissions(Example::RESOURCE_KEY, '1', 'en');

        $this->assertSame(
            ['cancel' => true, 'publish' => true, 'retry' => true, 'review' => false],
            $permissions,
            'The edit permission carries out an approved request, but decides nothing.',
        );
    }

    public function testPermissionsRefusePublishingPastAnOpenRequestWithoutLive(): void
    {
        $securityChecker = $this->securityChecker(live: false, edit: true);
        $securityChecker->hasPermission(Argument::any(), PermissionTypes::REVIEW)->willReturn(true);

        $permissions = $this->createAuthorizer($securityChecker, $this->activeRequest($this->openRequest()))
            ->getPermissions(Example::RESOURCE_KEY, '1', 'en');

        $this->assertFalse($permissions['publish'], 'Bypassing an unfinished review takes the live permission.');
    }

    public function testPermissionsDenyEverythingWhenTheSecurityContextCannotBeResolved(): void
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);
        $securityChecker->hasPermission(Argument::cetera())->shouldNotBeCalled();

        $securityContextResolver = $this->prophesize(WorkflowTransitionRequestSecurityContextResolverInterface::class);
        $securityContextResolver->resolve(Argument::cetera())
            ->willThrow(new UnresolvableSecurityContextException('No security context.'));

        $authorizer = new WorkflowTransitionAdminAuthorizer(
            $securityContextResolver->reveal(),
            $securityChecker->reveal(),
            $this->prophesize(ActiveWorkflowTransitionRequestProviderInterface::class)->reveal(),
            $this->authenticatedTokenStorage(),
            $this->statusResolver(),
            $this->actionRegistry([]),
            SuluKernel::CONTEXT_ADMIN,
            $this->prophesize(AccessControlManagerInterface::class)->reveal(),
        );

        $this->assertSame(
            ['cancel' => false, 'publish' => false, 'retry' => false, 'review' => false],
            $authorizer->getPermissions(Example::RESOURCE_KEY, '1', 'en'),
            'A broken setup hides the buttons instead of failing the form load.',
        );
    }

    public function testCannotPublishWithTheLivePermissionWhileAnActionHasTakenThePublishOver(): void
    {
        $authorizer = $this->createAuthorizer(
            $this->securityChecker(live: true, edit: true),
            $this->activeRequest($this->openRequest()),
            [new StubWorkflowTransitionRequestAction(replacesPublish: true)],
        );

        try {
            $authorizer->assertCanPublish(Example::RESOURCE_KEY, '1', 'en');
            $this->fail('A publish by hand must be refused.');
        } catch (AccessDeniedException $exception) {
            $this->assertStringContainsString('"stub"', $exception->getMessage());
        }
    }

    public function testPermissionsHidePublishWhileAnActionHasTakenTheOpenRequestsPublishOver(): void
    {
        $securityChecker = $this->securityChecker(live: true, edit: true);
        $securityChecker->hasPermission(Argument::any(), PermissionTypes::REVIEW)->willReturn(true);

        $permissions = $this->createAuthorizer(
            $securityChecker,
            $this->activeRequest($this->openRequest()),
            [new StubWorkflowTransitionRequestAction(replacesPublish: true)],
        )->getPermissions(Example::RESOURCE_KEY, '1', 'en');

        $this->assertSame(['cancel' => true, 'publish' => false, 'retry' => true, 'review' => true], $permissions);
    }

    public function testAnActionIsNotAskedToReplacePublishForACreatedRequest(): void
    {
        $created = new WorkflowTransitionRequest(Example::RESOURCE_KEY, '1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED);
        $securityChecker = $this->securityChecker(live: true, edit: true);
        $securityChecker->hasPermission(Argument::any(), PermissionTypes::REVIEW)->willReturn(true);
        $authorizer = $this->createAuthorizer(
            $securityChecker,
            $this->activeRequest($created),
            [new DataDependentWorkflowTransitionRequestAction()],
        );

        $authorizer->assertCanPublish(Example::RESOURCE_KEY, '1', 'en');
        $this->assertTrue($authorizer->getPermissions(Example::RESOURCE_KEY, '1', 'en')['publish']);
    }

    public function testCanPublishWithTheLivePermissionWhenNoActionTakesTheRequestOver(): void
    {
        $this->createAuthorizer(
            $this->securityChecker(live: true, edit: true),
            $this->activeRequest($this->openRequest()),
            [new StubWorkflowTransitionRequestAction()],
        )->assertCanPublish(Example::RESOURCE_KEY, '1', 'en');

        $this->expectNotToPerformAssertions();
    }

    public function testCanPublishWithTheLivePermissionWithoutAnOpenRequest(): void
    {
        $this->createAuthorizer(
            $this->securityChecker(live: true, edit: true),
            $this->activeRequest(null),
            [new StubWorkflowTransitionRequestAction(replacesPublish: true)],
        )->assertCanPublish(Example::RESOURCE_KEY, '1', 'en');

        $this->expectNotToPerformAssertions();
    }

    public function testAssertHasPermissionPassesWithThePermission(): void
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);
        $securityChecker->hasPermission(Argument::any(), PermissionTypes::VIEW)->willReturn(true);

        $this->createAuthorizer($securityChecker, $this->activeRequest(null))
            ->assertHasPermission(Example::RESOURCE_KEY, '1', 'en', PermissionTypes::VIEW);

        $this->expectNotToPerformAssertions();
    }

    public function testAssertHasPermissionRefusesWithoutThePermission(): void
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);
        $securityChecker->hasPermission(Argument::any(), PermissionTypes::VIEW)->willReturn(false);

        $authorizer = $this->createAuthorizer($securityChecker, $this->activeRequest(null));

        $this->expectException(AccessDeniedException::class);

        $authorizer->assertHasPermission(Example::RESOURCE_KEY, '1', 'en', PermissionTypes::VIEW);
    }

    public function testCanRejectWithTheReviewPermission(): void
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);
        $securityChecker->hasPermission(Argument::any(), PermissionTypes::REVIEW)->willReturn(true);

        $this->createAuthorizer($securityChecker, $this->prophesize(ActiveWorkflowTransitionRequestProviderInterface::class))
            ->assertCanReview(Example::RESOURCE_KEY, '1', 'en');

        $this->expectNotToPerformAssertions();
    }

    /**
     * The content API takes `?action=reject` as an ordinary transition, which the security listener
     * maps to EDIT. Without this an editor could reject a request they may not review.
     */
    public function testCannotRejectWithTheEditPermissionAlone(): void
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);
        $securityChecker->hasPermission(Argument::any(), PermissionTypes::REVIEW)->willReturn(false);
        $securityChecker->hasPermission(Argument::any(), PermissionTypes::EDIT)->willReturn(true);

        $authorizer = $this->createAuthorizer(
            $securityChecker,
            $this->prophesize(ActiveWorkflowTransitionRequestProviderInterface::class),
        );

        $this->expectException(AccessDeniedException::class);

        $authorizer->assertCanReview(Example::RESOURCE_KEY, '1', 'en');
    }

    public function testCanCancelReviewWithTheEditPermission(): void
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);
        $securityChecker->hasPermission(Argument::any(), PermissionTypes::EDIT)->willReturn(true);

        $this->createAuthorizer($securityChecker, $this->activeRequest($this->openRequest()))
            ->assertCanCancelReview(Example::RESOURCE_KEY, '1', 'en');

        $this->expectNotToPerformAssertions();
    }

    public function testCannotCancelReviewWithoutTheEditPermission(): void
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);
        $securityChecker->hasPermission(Argument::any(), PermissionTypes::EDIT)->willReturn(false);

        $authorizer = $this->createAuthorizer($securityChecker, $this->activeRequest($this->openRequest()));

        $this->expectException(WorkflowTransitionRequestCancelNotAllowedException::class);

        $authorizer->assertCanCancelReview(Example::RESOURCE_KEY, '1', 'en');
    }

    /**
     * Without a request there is nothing to withdraw, so `cancel_review` is an ordinary workflow
     * move and asks for no permission of its own.
     */
    public function testCancelReviewWithoutAnActiveRequestAsksForNothing(): void
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);
        $securityChecker->hasPermission(Argument::cetera())->shouldNotBeCalled();

        $this->createAuthorizer($securityChecker, $this->activeRequest(null))
            ->assertCanCancelReview(Example::RESOURCE_KEY, '1', 'en');
    }

    /**
     * A command or a message consumer publishes on the system's behalf: there is no user whose
     * permissions could be checked, so the authorizer steps aside instead of refusing.
     */
    public function testASystemCallWithoutAnAuthenticatedUserIsLetThrough(): void
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);
        $securityChecker->hasPermission(Argument::cetera())->shouldNotBeCalled();

        $securityContextResolver = $this->prophesize(WorkflowTransitionRequestSecurityContextResolverInterface::class);
        $securityContextResolver->resolve(Argument::cetera())->shouldNotBeCalled();

        $tokenStorage = $this->prophesize(TokenStorageInterface::class);
        $tokenStorage->getToken()->willReturn(null);

        $authorizer = new WorkflowTransitionAdminAuthorizer(
            $securityContextResolver->reveal(),
            $securityChecker->reveal(),
            $this->prophesize(ActiveWorkflowTransitionRequestProviderInterface::class)->reveal(),
            $tokenStorage->reveal(),
            $this->statusResolver(),
            $this->actionRegistry([]),
            SuluKernel::CONTEXT_ADMIN,
            $this->prophesize(AccessControlManagerInterface::class)->reveal(),
        );

        $authorizer->assertCanPublish(Example::RESOURCE_KEY, '1', 'en');
    }

    /**
     * A token whose user is not Sulu's, an API token or an SSO login, is still somebody acting in
     * the admin, so the voters answer instead of the authorizer stepping aside.
     */
    public function testATokenWithAForeignUserIsChecked(): void
    {
        $securityChecker = $this->securityChecker(live: false, edit: false);

        $token = $this->prophesize(TokenInterface::class);
        $token->getUser()->willReturn($this->prophesize(SymfonyUserInterface::class)->reveal());
        $tokenStorage = $this->prophesize(TokenStorageInterface::class);
        $tokenStorage->getToken()->willReturn($token->reveal());

        $securityContextResolver = $this->prophesize(WorkflowTransitionRequestSecurityContextResolverInterface::class);
        $securityContextResolver->resolve(Example::RESOURCE_KEY, '1', 'en')
            ->willReturn(new SecurityCondition('sulu.example', 'en', Example::RESOURCE_KEY, '1'));

        $authorizer = new WorkflowTransitionAdminAuthorizer(
            $securityContextResolver->reveal(),
            $securityChecker->reveal(),
            $this->activeRequest(null)->reveal(),
            $tokenStorage->reveal(),
            $this->statusResolver(),
            $this->actionRegistry([]),
            SuluKernel::CONTEXT_ADMIN,
            $this->prophesize(AccessControlManagerInterface::class)->reveal(),
        );

        $this->expectException(AccessDeniedException::class);

        $authorizer->assertCanPublish(Example::RESOURCE_KEY, '1', 'en');
    }

    /**
     * The security contexts this resolves against are registered in the admin context only, so
     * outside it there is nothing to authorize against and it steps aside rather than answering
     * from half a container. Code running there brings its own check.
     */
    public function testOutsideTheAdminContextNothingIsAuthorized(): void
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);
        $securityChecker->hasPermission(Argument::cetera())->shouldNotBeCalled();

        $securityContextResolver = $this->prophesize(WorkflowTransitionRequestSecurityContextResolverInterface::class);
        $securityContextResolver->resolve(Argument::cetera())->shouldNotBeCalled();

        $authorizer = new WorkflowTransitionAdminAuthorizer(
            $securityContextResolver->reveal(),
            $securityChecker->reveal(),
            $this->prophesize(ActiveWorkflowTransitionRequestProviderInterface::class)->reveal(),
            $this->authenticatedTokenStorage(),
            $this->statusResolver(),
            $this->actionRegistry([]),
            SuluKernel::CONTEXT_WEBSITE,
            $this->prophesize(AccessControlManagerInterface::class)->reveal(),
        );

        $authorizer->assertCanPublish(Example::RESOURCE_KEY, '1', 'en');
    }

    /**
     * Mirrors what the real resolver would answer for these fixtures: the one with an approval on it
     * counts as approved, an untouched request stays pending.
     */
    private function statusResolver(): WorkflowTransitionRequestStatusResolverInterface
    {
        $resolver = $this->prophesize(WorkflowTransitionRequestStatusResolverInterface::class);
        $resolver->resolve(Argument::type(WorkflowTransitionRequest::class))->will(
            static function(array $arguments): WorkflowTransitionRequestStatusEnum {
                $request = $arguments[0];

                return $request instanceof WorkflowTransitionRequest && $request->countUserApprovals() > 0
                    ? WorkflowTransitionRequestStatusEnum::APPROVED
                    : WorkflowTransitionRequestStatusEnum::PENDING;
            },
        );

        return $resolver->reveal();
    }

    private function approvedRequest(): WorkflowTransitionRequest
    {
        $request = new WorkflowTransitionRequest(Example::RESOURCE_KEY, '1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::OPEN);
        $reviewer = $this->prophesize(UserInterface::class);
        $reviewer->getId()->willReturn(2);
        $request->addApproval($reviewer->reveal(), WorkflowTransitionRequestDecisionMessage::text('looks good'));

        return $request;
    }

    /**
     * @return \Prophecy\Prophecy\ObjectProphecy<SecurityCheckerInterface>
     */
    private function securityChecker(bool $live, bool $edit)
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);
        $securityChecker->hasPermission(Argument::any(), PermissionTypes::LIVE)->willReturn($live);
        $securityChecker->hasPermission(Argument::any(), PermissionTypes::EDIT)->willReturn($edit);

        return $securityChecker;
    }

    private function openRequest(): WorkflowTransitionRequest
    {
        $request = new WorkflowTransitionRequest(Example::RESOURCE_KEY, '1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::OPEN);
        $request->setCreator($this->prophesize(UserInterface::class)->reveal());

        return $request;
    }

    /**
     * @return \Prophecy\Prophecy\ObjectProphecy<ActiveWorkflowTransitionRequestProviderInterface>
     */
    private function activeRequest(?WorkflowTransitionRequest $request)
    {
        $provider = $this->prophesize(ActiveWorkflowTransitionRequestProviderInterface::class);
        $provider->find(Example::RESOURCE_KEY, '1', 'en')->willReturn($request);

        return $provider;
    }

    private function activeUser(bool $enabled = true, bool $locked = false): UserInterface
    {
        $user = $this->prophesize(UserInterface::class);
        $user->getEnabled()->willReturn($enabled);
        $user->getLocked()->willReturn($locked);

        return $user->reveal();
    }

    /**
     * A console run has no token, so the permissions come from the roles of the user it acts for.
     */
    public function testChecksTheGivenUserWithoutAToken(): void
    {
        $user = $this->activeUser();
        $accessControlManager = $this->prophesize(AccessControlManagerInterface::class);
        $accessControlManager->getUserPermissions(Argument::that(
            static fn (SecurityCondition $condition): bool => 'Sulu' === $condition->getSystem()
                && 'sulu.example' === $condition->getSecurityContext()
                && 'en' === $condition->getLocale()
                && Example::RESOURCE_KEY === $condition->getObjectType()
                && '1' === $condition->getObjectId(),
        ), $user)->willReturn([PermissionTypes::LIVE => true, PermissionTypes::EDIT => true]);

        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);
        $securityChecker->hasPermission(Argument::cetera())->shouldNotBeCalled();

        $this->createAuthorizerForUser($securityChecker, $accessControlManager)
            ->assertCanPublish(Example::RESOURCE_KEY, '1', 'en', $user);
    }

    public function testCannotPublishAsAGivenUserWithoutTheLivePermission(): void
    {
        $user = $this->activeUser();
        $accessControlManager = $this->prophesize(AccessControlManagerInterface::class);
        $accessControlManager->getUserPermissions(Argument::cetera())
            ->willReturn([PermissionTypes::LIVE => false, PermissionTypes::EDIT => false]);

        $authorizer = $this->createAuthorizerForUser(
            $this->prophesize(SecurityCheckerInterface::class),
            $accessControlManager,
        );

        $this->expectException(AccessDeniedException::class);

        $authorizer->assertCanPublish(Example::RESOURCE_KEY, '1', 'en', $user);
    }

    public function testCanPublishAsAGivenUserWithEditAndAnApprovedRequest(): void
    {
        $user = $this->activeUser();
        $accessControlManager = $this->prophesize(AccessControlManagerInterface::class);
        $accessControlManager->getUserPermissions(Argument::cetera())
            ->willReturn([PermissionTypes::LIVE => false, PermissionTypes::EDIT => true]);

        $this->createAuthorizerForUser(
            $this->prophesize(SecurityCheckerInterface::class),
            $accessControlManager,
            $this->approvedRequest(),
        )->assertCanPublish(Example::RESOURCE_KEY, '1', 'en', $user);

        $this->expectNotToPerformAssertions();
    }

    /**
     * Even with a token the named user wins: the run acts for the person who scheduled it.
     */
    public function testTheGivenUserWinsOverTheToken(): void
    {
        $user = $this->activeUser();
        $accessControlManager = $this->prophesize(AccessControlManagerInterface::class);
        $accessControlManager->getUserPermissions(Argument::cetera(), $user)
            ->willReturn([PermissionTypes::LIVE => false, PermissionTypes::EDIT => false]);

        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);
        $securityChecker->hasPermission(Argument::cetera())->shouldNotBeCalled();

        $authorizer = $this->createAuthorizerForUser($securityChecker, $accessControlManager, withToken: true);

        $this->expectException(AccessDeniedException::class);

        $authorizer->assertCanPublish(Example::RESOURCE_KEY, '1', 'en', $user);
    }

    public function testCannotPublishAsADisabledUser(): void
    {
        $accessControlManager = $this->prophesize(AccessControlManagerInterface::class);
        $accessControlManager->getUserPermissions(Argument::cetera())->shouldNotBeCalled();

        $authorizer = $this->createAuthorizerForUser(
            $this->prophesize(SecurityCheckerInterface::class),
            $accessControlManager,
        );

        $this->expectException(AccessDeniedException::class);

        $authorizer->assertCanPublish(Example::RESOURCE_KEY, '1', 'en', $this->activeUser(enabled: false));
    }

    public function testCannotPublishAsALockedUser(): void
    {
        $accessControlManager = $this->prophesize(AccessControlManagerInterface::class);
        $accessControlManager->getUserPermissions(Argument::cetera())->shouldNotBeCalled();

        $authorizer = $this->createAuthorizerForUser(
            $this->prophesize(SecurityCheckerInterface::class),
            $accessControlManager,
        );

        $this->expectException(AccessDeniedException::class);

        $authorizer->assertCanPublish(Example::RESOURCE_KEY, '1', 'en', $this->activeUser(locked: true));
    }

    /**
     * The manager returns no permissions for a user whose roles sit in another system, so only the
     * fallback denies.
     */
    public function testCannotPublishAsAUserWhoseRolesSitInAnotherSystem(): void
    {
        $user = $this->activeUser();
        $accessControlManager = $this->prophesize(AccessControlManagerInterface::class);
        $accessControlManager->getUserPermissions(Argument::cetera())->willReturn([]);

        $authorizer = $this->createAuthorizerForUser(
            $this->prophesize(SecurityCheckerInterface::class),
            $accessControlManager,
            $this->approvedRequest(),
        );

        $this->expectException(AccessDeniedException::class);

        $authorizer->assertCanPublish(Example::RESOURCE_KEY, '1', 'en', $user);
    }

    /**
     * With no token and no request nothing sets a system, and the real manager then grants every
     * permission. A mocked manager hides this, so this one runs the real class.
     */
    public function testAUserWithoutRolesCannotPublishWithoutAToken(): void
    {
        $user = new User();

        $systemStore = $this->prophesize(SystemStoreInterface::class);
        $systemStore->getSystem()->willReturn(null);

        $accessControlManager = new AccessControlManager(
            new MaskConverter(['view' => 64, 'add' => 32, 'edit' => 16, 'delete' => 8, 'archive' => 4, 'live' => 2, 'security' => 1, 'review' => 128]),
            $this->prophesize(EventDispatcherInterface::class)->reveal(),
            $systemStore->reveal(),
            [],
            $this->prophesize(RoleRepositoryInterface::class)->reveal(),
            $this->prophesize(AccessControlRepositoryInterface::class)->reveal(),
            null,
            ['view' => 64, 'add' => 32, 'edit' => 16, 'delete' => 8, 'archive' => 4, 'live' => 2, 'security' => 1, 'review' => 128],
        );

        $securityContextResolver = $this->prophesize(WorkflowTransitionRequestSecurityContextResolverInterface::class);
        $securityContextResolver->resolve(Example::RESOURCE_KEY, '1', 'en')
            ->willReturn(new SecurityCondition('sulu.example', 'en', Example::RESOURCE_KEY, '1'));

        $tokenStorage = $this->prophesize(TokenStorageInterface::class);
        $tokenStorage->getToken()->willReturn(null);

        $authorizer = new WorkflowTransitionAdminAuthorizer(
            $securityContextResolver->reveal(),
            $this->prophesize(SecurityCheckerInterface::class)->reveal(),
            $this->activeRequest(null)->reveal(),
            $tokenStorage->reveal(),
            $this->statusResolver(),
            $this->actionRegistry([]),
            SuluKernel::CONTEXT_ADMIN,
            $accessControlManager,
        );

        $this->expectException(AccessDeniedException::class);

        $authorizer->assertCanPublish(Example::RESOURCE_KEY, '1', 'en', $user);
    }

    /**
     * @param \Prophecy\Prophecy\ObjectProphecy<SecurityCheckerInterface> $securityChecker
     * @param \Prophecy\Prophecy\ObjectProphecy<AccessControlManagerInterface> $accessControlManager
     */
    private function createAuthorizerForUser(
        \Prophecy\Prophecy\ObjectProphecy $securityChecker,
        \Prophecy\Prophecy\ObjectProphecy $accessControlManager,
        ?WorkflowTransitionRequest $activeRequest = null,
        bool $withToken = false,
    ): WorkflowTransitionAdminAuthorizer {
        $securityContextResolver = $this->prophesize(WorkflowTransitionRequestSecurityContextResolverInterface::class);
        $securityContextResolver->resolve(Example::RESOURCE_KEY, '1', 'en')
            ->willReturn(new SecurityCondition('sulu.example', 'en', Example::RESOURCE_KEY, '1'));

        $tokenStorage = $this->prophesize(TokenStorageInterface::class);
        $tokenStorage->getToken()->willReturn($withToken ? $this->prophesize(TokenInterface::class)->reveal() : null);

        return new WorkflowTransitionAdminAuthorizer(
            $securityContextResolver->reveal(),
            $securityChecker->reveal(),
            $this->activeRequest($activeRequest)->reveal(),
            $tokenStorage->reveal(),
            $this->statusResolver(),
            $this->actionRegistry([]),
            SuluKernel::CONTEXT_ADMIN,
            $accessControlManager->reveal(),
        );
    }

    /**
     * @param \Prophecy\Prophecy\ObjectProphecy<SecurityCheckerInterface> $securityChecker
     * @param \Prophecy\Prophecy\ObjectProphecy<ActiveWorkflowTransitionRequestProviderInterface> $provider
     * @param list<StubWorkflowTransitionRequestAction> $actions
     */
    private function createAuthorizer($securityChecker, $provider, array $actions = []): WorkflowTransitionAdminAuthorizer
    {
        $securityContextResolver = $this->prophesize(WorkflowTransitionRequestSecurityContextResolverInterface::class);
        $securityContextResolver->resolve(Example::RESOURCE_KEY, '1', 'en')
            ->willReturn(new SecurityCondition('sulu.example', 'en', Example::RESOURCE_KEY, '1'));

        return new WorkflowTransitionAdminAuthorizer(
            $securityContextResolver->reveal(),
            $securityChecker->reveal(),
            $provider->reveal(),
            $this->authenticatedTokenStorage(),
            $this->statusResolver(),
            $this->actionRegistry($actions),
            SuluKernel::CONTEXT_ADMIN,
            $this->prophesize(AccessControlManagerInterface::class)->reveal(),
        );
    }

    /**
     * @param list<StubWorkflowTransitionRequestAction> $actions
     */
    private function actionRegistry(array $actions): WorkflowTransitionRequestActionRegistryInterface
    {
        $registry = $this->prophesize(WorkflowTransitionRequestActionRegistryInterface::class);
        $registry->all()->willReturn($actions);

        return $registry->reveal();
    }

    private function authenticatedTokenStorage(): TokenStorageInterface
    {
        $token = $this->prophesize(TokenInterface::class);
        $token->getUser()->willReturn($this->prophesize(UserInterface::class)->reveal());

        $tokenStorage = $this->prophesize(TokenStorageInterface::class);
        $tokenStorage->getToken()->willReturn($token->reveal());

        return $tokenStorage->reveal();
    }
}
