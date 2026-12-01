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

use Sulu\Content\Application\Message\ValidateWorkflowTransitionRequestMessage;
use Sulu\Content\Application\RequestWorkflow\RequestWorkflowRegistryInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestActionEvent;
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestSubmittingEvent;
use Sulu\Content\Domain\Exception\InvalidWorkflowTransitionRequestDataException;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestNotCreatedException;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Repository\WorkflowTransitionRequestRepositoryInterface;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * @final
 *
 * @internal
 */
class WorkflowTransitionRequestSubmitter
{
    public function __construct(
        private readonly RequestWorkflowRegistryInterface $requestWorkflowRegistry,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly MessageBusInterface $messageBus,
        private readonly WorkflowTransitionRequestRepositoryInterface $workflowTransitionRequestRepository,
    ) {
    }

    /**
     * Hands a created request over: listeners check the data, then the request opens and its
     * validators run. Who may do this is decided by the caller.
     *
     * @param array<string, mixed> $data
     *
     * @throws WorkflowTransitionRequestNotCreatedException when the request is not in the place created
     * @throws InvalidWorkflowTransitionRequestDataException when a listener refuses the data
     */
    public function submit(WorkflowTransitionRequest $workflowTransitionRequest, array $data): void
    {
        // Under a row lock and on a reloaded entity: a cancel committed after the caller loaded the
        // request must not be overwritten, and of two submits only the first finds the place created.
        $this->workflowTransitionRequestRepository->modifyLocked(
            $workflowTransitionRequest,
            function(WorkflowTransitionRequest $workflowTransitionRequest) use ($data): void {
                $this->doSubmit($workflowTransitionRequest, $data);
            },
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function doSubmit(WorkflowTransitionRequest $workflowTransitionRequest, array $data): void
    {
        // Checked before the listeners run, so they never see data of a request that cannot take it.
        if (WorkflowTransitionRequestPlaceEnum::CREATED !== $workflowTransitionRequest->getPlace()) {
            throw new WorkflowTransitionRequestNotCreatedException($workflowTransitionRequest);
        }

        $this->eventDispatcher->dispatch(new WorkflowTransitionRequestSubmittingEvent($workflowTransitionRequest, $data));

        $workflowTransitionRequest->submit($data);

        // The request is the signal that the review is asked for. The resource packages log it as that.
        $this->eventDispatcher->dispatch(new WorkflowTransitionRequestActionEvent(
            $workflowTransitionRequest,
            WorkflowTransitionRequestActionEvent::SUBMITTED,
        ));

        // The workflow can be gone since the request was created. Then there is nothing to run, and
        // the status resolver reports the request as unknown, so it can still be cancelled.
        $workflowName = $workflowTransitionRequest->getWorkflowName();
        if (!$this->requestWorkflowRegistry->has($workflowName)) {
            return;
        }

        // One pending row per validator. Whether it blocks is read from the config on every status
        // check, so it is not copied here.
        $validatorKeys = \array_keys($this->requestWorkflowRegistry->get($workflowName)->validators);
        foreach ($validatorKeys as $validatorKey) {
            $workflowTransitionRequest->addValidatorDecision($validatorKey);
        }

        // Held back until the rows are flushed, so the validation run finds them.
        foreach ($validatorKeys as $validatorKey) {
            $this->messageBus->dispatch(new Envelope(
                new ValidateWorkflowTransitionRequestMessage($workflowTransitionRequest->getId(), $validatorKey),
                [new DispatchAfterCurrentBusStamp()],
            ));
        }
    }
}
