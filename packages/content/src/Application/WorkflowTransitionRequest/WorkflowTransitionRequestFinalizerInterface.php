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

use Sulu\Content\Domain\Exception\InvalidWorkflowTransitionRequestDataException;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestNotCreatedException;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;

interface WorkflowTransitionRequestFinalizerInterface
{
    /**
     * Hands a created request over: listeners check the data, then the request opens and its
     * validators run. Who may do this is decided by the caller.
     *
     * @param array<string, mixed> $data
     *
     * @throws WorkflowTransitionRequestNotCreatedException when the request is not in the place created
     * @throws InvalidWorkflowTransitionRequestDataException when a listener refuses the data
     */
    public function finalize(WorkflowTransitionRequest $workflowTransitionRequest, array $data): void;
}
