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

namespace Sulu\Content\Tests\Unit\Content\Application\WorkflowTransitionRequest\Action;

use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;

/**
 * Derives its answers from the data of the request form, like a scheduled publish does, and cannot
 * answer without it.
 */
class DataDependentWorkflowTransitionRequestAction extends StubWorkflowTransitionRequestAction
{
    public function getStatusMessage(WorkflowTransitionRequest $request): ?array
    {
        return ['message' => 'acme.scheduled', 'parameters' => ['date' => $this->publishAt($request)]];
    }

    public function replacesPublish(WorkflowTransitionRequest $request): bool
    {
        return '' !== $this->publishAt($request);
    }

    private function publishAt(WorkflowTransitionRequest $request): string
    {
        $publishAt = $request->getData()['publishAt'] ?? null;
        if (!\is_string($publishAt)) {
            throw new \LogicException('The request carries no publishAt, it was not submitted yet.');
        }

        return $publishAt;
    }
}
