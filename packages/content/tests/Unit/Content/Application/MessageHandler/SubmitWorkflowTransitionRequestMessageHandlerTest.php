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

namespace Sulu\Content\Tests\Unit\Content\Application\MessageHandler;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Content\Application\Message\SubmitWorkflowTransitionRequestMessage;
use Sulu\Content\Application\MessageHandler\SubmitWorkflowTransitionRequestMessageHandler;
use Sulu\Content\Application\Security\WorkflowTransitionAdminAuthorizerInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\WorkflowTransitionRequestSubmitter;
use Sulu\Content\Domain\Exception\MissingAuthenticatedUserException;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestSubmitNotAllowedException;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Repository\WorkflowTransitionRequestRepositoryInterface;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[CoversClass(SubmitWorkflowTransitionRequestMessageHandler::class)]
class SubmitWorkflowTransitionRequestMessageHandlerTest extends TestCase
{
    use ProphecyTrait;

    public function testInvokeSubmitsTheRequestOfItsCreator(): void
    {
        $creator = $this->createUser(1);
        $request = $this->createRequest($creator);

        $authorizer = $this->prophesize(WorkflowTransitionAdminAuthorizerInterface::class);
        $authorizer->assertHasPermission('pages', 'res-1', 'en', PermissionTypes::EDIT)->shouldBeCalledOnce();

        $submitter = $this->prophesize(WorkflowTransitionRequestSubmitter::class);
        $submitter->submit($request, ['note' => 'hi'])->shouldBeCalledOnce();

        $handler = $this->createHandler($request, $authorizer->reveal(), $submitter->reveal(), $creator);

        $this->assertSame($request, $handler(new SubmitWorkflowTransitionRequestMessage($request->getId(), ['note' => 'hi'])));
    }

    public function testInvokeRefusesAnotherUser(): void
    {
        $request = $this->createRequest($this->createUser(1));

        $submitter = $this->prophesize(WorkflowTransitionRequestSubmitter::class);
        $submitter->submit(Argument::cetera())->shouldNotBeCalled();

        $handler = $this->createHandler(
            $request,
            $this->prophesize(WorkflowTransitionAdminAuthorizerInterface::class)->reveal(),
            $submitter->reveal(),
            $this->createUser(2),
        );

        $this->expectException(WorkflowTransitionRequestSubmitNotAllowedException::class);

        $handler(new SubmitWorkflowTransitionRequestMessage($request->getId(), []));
    }

    public function testInvokeRefusesARequestWhoseCreatorIsGone(): void
    {
        $request = $this->createRequest(null);

        $submitter = $this->prophesize(WorkflowTransitionRequestSubmitter::class);
        $submitter->submit(Argument::cetera())->shouldNotBeCalled();

        $handler = $this->createHandler(
            $request,
            $this->prophesize(WorkflowTransitionAdminAuthorizerInterface::class)->reveal(),
            $submitter->reveal(),
            $this->createUser(1),
        );

        $this->expectException(WorkflowTransitionRequestSubmitNotAllowedException::class);

        $handler(new SubmitWorkflowTransitionRequestMessage($request->getId(), []));
    }

    public function testInvokeRefusesAUserWithoutTheEditPermission(): void
    {
        $creator = $this->createUser(1);
        $request = $this->createRequest($creator);

        $authorizer = $this->prophesize(WorkflowTransitionAdminAuthorizerInterface::class);
        $authorizer->assertHasPermission('pages', 'res-1', 'en', PermissionTypes::EDIT)
            ->willThrow(new AccessDeniedException('no'));

        $submitter = $this->prophesize(WorkflowTransitionRequestSubmitter::class);
        $submitter->submit(Argument::cetera())->shouldNotBeCalled();

        $handler = $this->createHandler($request, $authorizer->reveal(), $submitter->reveal(), $creator);

        $this->expectException(AccessDeniedException::class);

        $handler(new SubmitWorkflowTransitionRequestMessage($request->getId(), []));
    }

    public function testInvokeThrowsWithoutAnAuthenticatedUser(): void
    {
        $request = $this->createRequest($this->createUser(1));

        $repository = $this->prophesize(WorkflowTransitionRequestRepositoryInterface::class);
        $repository->getOneBy(['id' => $request->getId()])->willReturn($request);

        $tokenStorage = $this->prophesize(TokenStorageInterface::class);
        $tokenStorage->getToken()->willReturn(null);

        $handler = new SubmitWorkflowTransitionRequestMessageHandler(
            $repository->reveal(),
            $this->prophesize(WorkflowTransitionAdminAuthorizerInterface::class)->reveal(),
            $this->prophesize(WorkflowTransitionRequestSubmitter::class)->reveal(),
            $tokenStorage->reveal(),
        );

        $this->expectException(MissingAuthenticatedUserException::class);

        $handler(new SubmitWorkflowTransitionRequestMessage($request->getId(), []));
    }

    private function createHandler(
        WorkflowTransitionRequest $request,
        WorkflowTransitionAdminAuthorizerInterface $authorizer,
        WorkflowTransitionRequestSubmitter $submitter,
        UserInterface $currentUser,
    ): SubmitWorkflowTransitionRequestMessageHandler {
        $repository = $this->prophesize(WorkflowTransitionRequestRepositoryInterface::class);
        $repository->getOneBy(['id' => $request->getId()])->willReturn($request);

        $token = $this->prophesize(TokenInterface::class);
        $token->getUser()->willReturn($currentUser);
        $tokenStorage = $this->prophesize(TokenStorageInterface::class);
        $tokenStorage->getToken()->willReturn($token->reveal());

        return new SubmitWorkflowTransitionRequestMessageHandler(
            $repository->reveal(),
            $authorizer,
            $submitter,
            $tokenStorage->reveal(),
        );
    }

    private function createRequest(?UserInterface $creator): WorkflowTransitionRequest
    {
        $request = new WorkflowTransitionRequest('pages', 'res-1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED);
        $request->setCreator($creator);

        return $request;
    }

    private function createUser(int $id): UserInterface
    {
        $user = $this->prophesize(UserInterface::class);
        $user->getId()->willReturn($id);

        return $user->reveal();
    }
}
