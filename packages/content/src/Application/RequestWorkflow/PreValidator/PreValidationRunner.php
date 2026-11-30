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

use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Content\Application\ContentMerger\ContentMergerInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Application\RequestWorkflow\RequestWorkflowResolverInterface;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestPreValidationFailedException;
use Sulu\Content\Domain\Model\DimensionContentCollectionInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Runs the pre-validators of the request workflow that covers a content. Shared by the transition
 * subscriber and by {@see ContentWorkflowInterface::preValidate()}.
 *
 * @final
 *
 * @internal use {@see PreValidationRunnerInterface} instead
 */
class PreValidationRunner implements PreValidationRunnerInterface
{
    public function __construct(
        private readonly TokenStorageInterface $tokenStorage,
        private readonly RequestWorkflowResolverInterface $requestWorkflowResolver,
        private readonly ContentMergerInterface $contentMerger,
    ) {
    }

    public function run(DimensionContentInterface $dimensionContent, ?DimensionContentCollectionInterface $dimensionContentCollection = null): void
    {
        // A command, a fixture or a consumer publishes on the system's behalf, with no editor to tell
        // what is missing. `sulu:page:initialize` publishes an empty homepage this way. A check without
        // a transition must agree with the transition, so the rule lives here for both.
        if (!$this->tokenStorage->getToken()?->getUser() instanceof UserInterface) {
            return;
        }

        $workflow = $this->requestWorkflowResolver->resolveForContent($dimensionContent);
        if (null === $workflow) {
            return;
        }

        // The transition runs on the draft dimension alone, but what goes live is all its dimensions merged.
        $mergedDimensionContent = null !== $dimensionContentCollection
            ? $this->contentMerger->merge($dimensionContentCollection)
            : $dimensionContent;

        // Passed checks travel too, so the author sees what is done as well as what is left.
        $results = [];
        $passed = true;
        foreach ($workflow->preValidators as $key => $entry) {
            $context = new PreValidationContext($mergedDimensionContent, $entry['config'], $workflow->name);
            $result = $entry['pre_validator']->check($context);

            $results[] = [
                'key' => $key,
                'passed' => $result->approved,
                'messages' => $result->messagesToArray(),
            ];
            $passed = $passed && $result->approved;
        }

        if ($passed) {
            return;
        }

        throw new WorkflowTransitionRequestPreValidationFailedException(
            $results,
            (string) $dimensionContent->getResource()->getId(),
        );
    }
}
