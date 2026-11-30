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

namespace Sulu\Content\Application\Message;

final class FinalizeWorkflowTransitionRequestMessage
{
    /**
     * @param array<string, mixed> $data what the requester filled into the request form
     */
    public function __construct(
        private readonly string $workflowTransitionRequestId,
        private readonly array $data = [],
    ) {
    }

    public function getWorkflowTransitionRequestId(): string
    {
        return $this->workflowTransitionRequestId;
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return $this->data;
    }
}
