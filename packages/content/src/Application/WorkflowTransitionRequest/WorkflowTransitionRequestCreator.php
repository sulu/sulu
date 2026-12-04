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

namespace Sulu\Content\Application\WorkflowTransitionRequest;

use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Content\Application\ContentMetadataInspector\ContentMetadataInspectorInterface;
use Sulu\Content\Application\RequestWorkflow\PreValidator\PreValidationCheckerInterface;
use Sulu\Content\Application\RequestWorkflow\RequestWorkflowResolverInterface;
use Sulu\Content\Domain\Exception\ContentNotFoundException;
use Sulu\Content\Domain\Exception\DuplicateActiveWorkflowTransitionRequestException;
use Sulu\Content\Domain\Exception\MissingAuthenticatedUserException;
use Sulu\Content\Domain\Exception\NoRequestWorkflowException;
use Sulu\Content\Domain\Exception\UnavailableContentTransitionException;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestPreValidationFailedException;
use Sulu\Content\Domain\Model\ContentRichEntityInterface;
use Sulu\Content\Domain\Model\DimensionContentCollection;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Repository\WorkflowTransitionRequestRepositoryInterface;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Creates the request in the place created. The place of the content stays as it is, it changes when
 * the request is submitted.
 *
 * @final
 *
 * @internal this class is internal and should not be extended from or used in another context
 */
class WorkflowTransitionRequestCreator
{
    public function __construct(
        private readonly WorkflowTransitionRequestRepositoryInterface $workflowTransitionRequestRepository,
        private readonly ActiveWorkflowTransitionRequestProviderInterface $activeWorkflowTransitionRequestProvider,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly RequestWorkflowResolverInterface $requestWorkflowResolver,
        private readonly PreValidationCheckerInterface $preValidationChecker,
        private readonly ContentMetadataInspectorInterface $contentMetadataInspector,
    ) {
    }

    /**
     * Replaces a request in created, which holds no data, decisions or activity. Does not flush the new
     * request, the caller does.
     *
     * @template T of DimensionContentInterface
     *
     * @param ContentRichEntityInterface<T> $entity loaded with the draft dimension of the locale
     *
     * @throws ContentNotFoundException
     * @throws NoRequestWorkflowException
     * @throws DuplicateActiveWorkflowTransitionRequestException when another request is open
     * @throws UnavailableContentTransitionException when the content is neither unpublished nor a draft
     * @throws WorkflowTransitionRequestPreValidationFailedException
     */
    public function create(ContentRichEntityInterface $entity, string $locale): WorkflowTransitionRequest
    {
        $collection = new DimensionContentCollection(
            $entity->getDimensionContents(),
            ['locale' => $locale],
            $this->contentMetadataInspector->getDimensionContentClass($entity::class),
        );
        $dimensionAttributes = $collection->getDimensionAttributes();

        $draft = $collection->getDimensionContent($dimensionAttributes);
        if (null === $draft) {
            throw new ContentNotFoundException($entity, $dimensionAttributes);
        }

        $resourceKey = $draft::getResourceKey();
        $resourceId = (string) $draft->getResource()->getId();

        $workflow = $this->requestWorkflowResolver->resolveForContent($draft);
        if (null === $workflow) {
            throw new NoRequestWorkflowException($resourceKey, $resourceId, $locale);
        }

        // Asked before the place: an open request puts the content in review, so the place alone would
        // report an unavailable transition instead of the conflict.
        $activeRequest = $this->activeWorkflowTransitionRequestProvider->find($resourceKey, $resourceId, $locale);
        if (null !== $activeRequest && $activeRequest->isReviewable()) {
            throw new DuplicateActiveWorkflowTransitionRequestException($resourceKey, $resourceId, $locale);
        }

        $place = $draft instanceof WorkflowInterface ? $draft->getWorkflowPlace() : null;
        if (!\in_array($place, [WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED, WorkflowInterface::WORKFLOW_PLACE_DRAFT], true)) {
            throw new UnavailableContentTransitionException(\sprintf(
                'A request for review needs the place "unpublished" or "draft", the content "%s" "%s" is in "%s".',
                $resourceKey,
                $resourceId,
                $place ?? 'none',
            ));
        }

        // Nothing is removed or created for content that does not pass.
        $this->preValidationChecker->check($draft, $collection);

        $user = $this->tokenStorage->getToken()?->getUser();
        if (!$user instanceof UserInterface) {
            throw new MissingAuthenticatedUserException('create a workflow transition request');
        }

        if (null !== $activeRequest && !$this->workflowTransitionRequestRepository->removeCreated($activeRequest)) {
            throw new DuplicateActiveWorkflowTransitionRequestException($resourceKey, $resourceId, $locale);
        }

        // The data, the check rows and the validator messages follow when the request is submitted.
        $workflowTransitionRequest = new WorkflowTransitionRequest(
            $resourceKey,
            $resourceId,
            $locale,
            $workflow->name,
            WorkflowTransitionRequestPlaceEnum::CREATED,
        );
        $workflowTransitionRequest->setCreator($user);

        $this->workflowTransitionRequestRepository->add($workflowTransitionRequest);

        return $workflowTransitionRequest;
    }
}
