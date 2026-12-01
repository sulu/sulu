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

namespace Sulu\Content\Application\MessageHandler;

use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Content\Application\Message\FinalizeWorkflowTransitionRequestMessage;
use Sulu\Content\Application\Security\WorkflowTransitionAdminAuthorizerInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\WorkflowTransitionRequestFinalizerInterface;
use Sulu\Content\Domain\Exception\MissingAuthenticatedUserException;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestFinalizeNotAllowedException;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Repository\WorkflowTransitionRequestRepositoryInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * @internal
 */
final class FinalizeWorkflowTransitionRequestMessageHandler
{
    public function __construct(
        private readonly WorkflowTransitionRequestRepositoryInterface $workflowTransitionRequestRepository,
        private readonly WorkflowTransitionAdminAuthorizerInterface $workflowTransitionAdminAuthorizer,
        private readonly WorkflowTransitionRequestFinalizerInterface $finalizer,
        private readonly ?TokenStorageInterface $tokenStorage = null,
    ) {
    }

    public function __invoke(FinalizeWorkflowTransitionRequestMessage $message): WorkflowTransitionRequest
    {
        $workflowTransitionRequest = $this->workflowTransitionRequestRepository->getOneBy([
            'id' => $message->getWorkflowTransitionRequestId(),
        ]);

        $user = $this->tokenStorage?->getToken()?->getUser();
        if (!$user instanceof UserInterface) {
            throw new MissingAuthenticatedUserException('finalize a workflow transition request');
        }

        // Asked here and not only where the controller dispatches this: the message is on the public bus.
        $this->workflowTransitionAdminAuthorizer->assertHasPermission(
            $workflowTransitionRequest->getResourceKey(),
            $workflowTransitionRequest->getResourceId(),
            $workflowTransitionRequest->getLocale(),
            PermissionTypes::EDIT,
        );

        // The overlay belongs to whoever requested, so a colleague cannot fill in or take over the form.
        $creator = $workflowTransitionRequest->getCreator();
        if (null === $creator || $creator->getId() !== $user->getId()) {
            throw new WorkflowTransitionRequestFinalizeNotAllowedException($workflowTransitionRequest);
        }

        $this->finalizer->finalize($workflowTransitionRequest, $message->getData());

        return $workflowTransitionRequest;
    }
}
