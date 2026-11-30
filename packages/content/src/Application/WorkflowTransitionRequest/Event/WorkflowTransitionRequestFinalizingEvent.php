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

namespace Sulu\Content\Application\WorkflowTransitionRequest\Event;

use Sulu\Content\Domain\Exception\InvalidWorkflowTransitionRequestDataException;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;

/**
 * Dispatched before a created request takes the data of the request form and opens. The core reads nothing
 * from the data, so a listener of a bundle that extends the form checks its own keys here.
 *
 * A listener refuses the data by throwing {@see InvalidWorkflowTransitionRequestDataException}. The request
 * stays created then, so the requester can correct the form and send it again.
 *
 * @experimental This is an experimental feature and may change in future releases.
 */
final class WorkflowTransitionRequestFinalizingEvent
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        private readonly WorkflowTransitionRequest $workflowTransitionRequest,
        private readonly array $data,
    ) {
    }

    public function getResourceKey(): string
    {
        return $this->workflowTransitionRequest->getResourceKey();
    }

    public function getResourceId(): string
    {
        return $this->workflowTransitionRequest->getResourceId();
    }

    public function getLocale(): string
    {
        return $this->workflowTransitionRequest->getLocale();
    }

    /**
     * @internal the request entity is not part of the public surface, use the getters above
     */
    public function getWorkflowTransitionRequest(): WorkflowTransitionRequest
    {
        return $this->workflowTransitionRequest;
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return $this->data;
    }
}
