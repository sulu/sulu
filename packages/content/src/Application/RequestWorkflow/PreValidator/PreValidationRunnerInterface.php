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

namespace Sulu\Content\Application\RequestWorkflow\PreValidator;

use Sulu\Content\Domain\Exception\WorkflowTransitionRequestPreValidationFailedException;
use Sulu\Content\Domain\Model\DimensionContentCollectionInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;

interface PreValidationRunnerInterface
{
    /**
     * The transitions that take content towards live. Applying them runs the pre-validators, and
     * a check ahead of a transition has to agree with that set.
     */
    public const TRANSITIONS = [
        WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW,
        WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT,
        WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH,
    ];

    /**
     * Runs the pre-validators of the request workflow that covers the content. Returns without
     * checking anything when no workflow covers it or when no Sulu user is logged in.
     *
     * @template T of DimensionContentInterface
     *
     * @param T $dimensionContent the dimension the transition runs on
     * @param DimensionContentCollectionInterface<T>|null $dimensionContentCollection
     *
     * @throws WorkflowTransitionRequestPreValidationFailedException when a pre-validator refuses the content
     */
    public function run(DimensionContentInterface $dimensionContent, ?DimensionContentCollectionInterface $dimensionContentCollection = null): void;
}
