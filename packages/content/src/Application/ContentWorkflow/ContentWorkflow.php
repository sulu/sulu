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

namespace Sulu\Content\Application\ContentWorkflow;

use Doctrine\ORM\PersistentCollection;
use Sulu\Content\Application\ContentMerger\ContentMergerInterface;
use Sulu\Content\Application\ContentMetadataInspector\ContentMetadataInspectorInterface;
use Sulu\Content\Application\RequestWorkflow\PreValidator\PreValidationRunnerInterface;
use Sulu\Content\Domain\Exception\ContentNotFoundException;
use Sulu\Content\Domain\Exception\UnavailableContentTransitionException;
use Sulu\Content\Domain\Exception\UnknownContentTransitionException;
use Sulu\Content\Domain\Model\ContentRichEntityInterface;
use Sulu\Content\Domain\Model\DimensionContentCollection;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Workflow\DefinitionBuilder;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Symfony\Component\Workflow\Exception\UndefinedTransitionException;
use Symfony\Component\Workflow\MarkingStore\MethodMarkingStore;
use Symfony\Component\Workflow\Registry;
use Symfony\Component\Workflow\SupportStrategy\InstanceOfSupportStrategy;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\TransitionBlockerList;
use Symfony\Component\Workflow\Workflow;
use Symfony\Component\Workflow\WorkflowInterface as SymfonyWorkflowInterface;

class ContentWorkflow implements ContentWorkflowInterface
{
    private Registry $workflowRegistry;
    private EventDispatcherInterface $eventDispatcher;

    public function __construct(
        private ContentMetadataInspectorInterface $contentMetadataInspector,
        private ContentMergerInterface $contentMerger,
        ?Registry $workflowRegistry = null,
        ?EventDispatcherInterface $eventDispatcher = null,
        private bool $debug = false,
        private ?PreValidationRunnerInterface $preValidationRunner = null,
    ) {
        $this->eventDispatcher = $eventDispatcher ?: new EventDispatcher();
        $this->workflowRegistry = $workflowRegistry ?: new Registry();
        $this->workflowRegistry->addWorkflow(
            $this->getWorkflow(),
            new InstanceOfSupportStrategy(WorkflowInterface::class)
        );
    }

    public function apply(
        ContentRichEntityInterface $contentRichEntity,
        array $dimensionAttributes,
        string $transitionName,
        array $workflowTransitionRequestData = []
    ): DimensionContentInterface {
        [$dimensionContentCollection, $localizedDimensionContent, $workflow, $dimensionAttributes] = $this->prepare($contentRichEntity, $dimensionAttributes);

        try {
            $workflow->apply($localizedDimensionContent, $transitionName, [
                ContentWorkflowInterface::CONTENT_RICH_ENTITY_CONTEXT_KEY => $contentRichEntity,
                ContentWorkflowInterface::DIMENSION_CONTENT_COLLECTION_CONTEXT_KEY => $dimensionContentCollection,
                ContentWorkflowInterface::DIMENSION_ATTRIBUTES_CONTEXT_KEY => $dimensionAttributes,
                ContentWorkflowInterface::WORKFLOW_TRANSITION_REQUEST_DATA_CONTEXT_KEY => $workflowTransitionRequestData,
            ]);
        } catch (UndefinedTransitionException $e) {
            throw new UnknownContentTransitionException($e->getMessage(), $e->getCode(), $e);
        } catch (NotEnabledTransitionException $e) {
            $this->throwBlocker($e->getTransitionBlockerList(), $e);
        }

        return $this->contentMerger->merge($dimensionContentCollection);
    }

    public function preValidate(
        ContentRichEntityInterface $contentRichEntity,
        array $dimensionAttributes,
        string $transitionName
    ): void {
        [$dimensionContentCollection, $localizedDimensionContent, $workflow] = $this->prepare($contentRichEntity, $dimensionAttributes);

        $place = $localizedDimensionContent->getWorkflowPlace();

        try {
            $blockerList = $workflow->buildTransitionBlockerList($localizedDimensionContent, $transitionName);
        } catch (UndefinedTransitionException $e) {
            throw new UnknownContentTransitionException($e->getMessage(), $e->getCode(), $e);
        } finally {
            // Symfony writes the initial place into content that has none yet. A check must not change the entity.
            // The `entered` event for that initial place still fires.
            if (null === $place) {
                $localizedDimensionContent->setWorkflowPlace(null);
            }
        }

        if (!$blockerList->isEmpty()) {
            $this->throwBlocker($blockerList);
        }

        // The runner is only registered in the admin context.
        if (\in_array($transitionName, PreValidationRunnerInterface::TRANSITIONS, true)) {
            $this->preValidationRunner?->run($localizedDimensionContent, $dimensionContentCollection);
        }
    }

    /**
     * @template T of DimensionContentInterface
     *
     * @param ContentRichEntityInterface<T> $contentRichEntity
     * @param mixed[] $dimensionAttributes
     *
     * @return array{DimensionContentCollection<T>, T&WorkflowInterface, SymfonyWorkflowInterface, mixed[]}
     */
    private function prepare(ContentRichEntityInterface $contentRichEntity, array $dimensionAttributes): array
    {
        /*
         * Transition should always be applied to the STAGE_DRAFT content-dimension of the given $dimensionAttributes.
         * This ensures that the STAGE_DRAFT content-dimension is the single source of truth for the current
         * 'workflowPlace'. The registered WorkflowSubscribers are free to load and modify other content-dimensions.
         */
        $dimensionContents = $contentRichEntity->getDimensionContents();

        if ($this->debug && $dimensionContents instanceof PersistentCollection && !$dimensionContents->isInitialized()) {
            throw new \RuntimeException(\sprintf(
                'Dimension contents must be eager-loaded before calling apply(). '
                . 'Entity "%s" has uninitialized dimension contents. '
                . 'Fix: Add ->leftJoin(\'entity.dimensionContents\', \'dimensionContent\') to your query.',
                $contentRichEntity::class
            ));
        }

        $dimensionContentClass = $this->contentMetadataInspector->getDimensionContentClass($contentRichEntity::class);
        $dimensionContentCollection = new DimensionContentCollection($dimensionContents, $dimensionAttributes, $dimensionContentClass);
        $dimensionAttributes = $dimensionContentCollection->getDimensionAttributes();
        $localizedDimensionContent = $dimensionContentCollection->getDimensionContent($dimensionAttributes);

        if (!$localizedDimensionContent) {
            throw new ContentNotFoundException($contentRichEntity, $dimensionAttributes);
        }

        if (!$localizedDimensionContent instanceof WorkflowInterface) {
            throw new \RuntimeException(\sprintf('Expected "%s" but "%s" given.', WorkflowInterface::class, $localizedDimensionContent::class));
        }

        $workflow = $this->workflowRegistry->get(
            $localizedDimensionContent,
            $localizedDimensionContent::getWorkflowName()
        );

        return [$dimensionContentCollection, $localizedDimensionContent, $workflow, $dimensionAttributes];
    }

    /**
     * A guard that refuses for its own reason reports it, so the caller sees that reason instead of
     * a generic "transition not enabled".
     */
    private function throwBlocker(TransitionBlockerList $transitionBlockerList, ?NotEnabledTransitionException $previous = null): never
    {
        foreach ($transitionBlockerList as $transitionBlocker) {
            if (ContentWorkflowInterface::BLOCKER_CODE_EXCEPTION !== $transitionBlocker->getCode()) {
                continue;
            }

            $reported = $transitionBlocker->getParameters()[ContentWorkflowInterface::BLOCKER_EXCEPTION_PARAMETER] ?? null;
            if ($reported instanceof \Throwable) {
                throw $reported;
            }
        }

        $messages = [];
        foreach ($transitionBlockerList as $transitionBlocker) {
            $messages[] = $transitionBlocker->getMessage();
        }

        throw new UnavailableContentTransitionException(
            $previous?->getMessage() ?? \implode(' ', $messages),
            $previous?->getCode() ?? 0,
            $previous,
        );
    }

    private function getWorkflow(): SymfonyWorkflowInterface
    {
        $definitionBuilder = new DefinitionBuilder();

        //                                                             unpublish
        //                   +----------------------------------------------------------------------------------------------+
        //                   |                                                                                              |
        //                   |                                publish                                                       |
        //                   |     +----------------------------------------------------------+                             |
        //                   |     |                                                          |                             |
        //                   |     |                         unpublish                        |           publish           |
        //                   |     |     +------------------------------------------------+   |   +---------------------+   |
        //                   V     |     V                                                |   V   V                     |   |
        // +-----+          +-------------+   request for review   +--------+           +------------+  remove draft  +-------+  request draft for review   +---------------+
        // |     |  create  |             |----------------------->|        |  publish  |            |<---------------|       |---------------------------->|               |
        // | New |--------->| Unpublished |                        | Review |---------->| Published  |                | draft |                             | Review draft  |
        // |     |          |             |<-----------------------|        |           |            |--------------->|       |<----------------------------|               |
        // +-----+          +-------------+ reject / cancel review +--------+           +------------+      edit      +-------+    reject / cancel draft    +---------------+
        //                     A   |                                                      A   |    A                    A    |                                      |
        //                     +---+                                                      +---+    |                    +----+                                      |
        //                     edit                                                      publish   |                     edit                                       |
        //                                                                                         |                          publish                               |
        //                                                                                         +----------------------------------------------------------------+
        //

        // Configures places
        $definition = $definitionBuilder
            ->addPlaces([
                WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED,
                WorkflowInterface::WORKFLOW_PLACE_REVIEW,
                WorkflowInterface::WORKFLOW_PLACE_PUBLISHED,
                WorkflowInterface::WORKFLOW_PLACE_DRAFT,
                WorkflowInterface::WORKFLOW_PLACE_REVIEW_DRAFT,
            ])
            ->setInitialPlaces([
                WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED,
            ])
            ->addTransition(new Transition(
                WorkflowInterface::WORKFLOW_TRANSITION_EDIT,
                WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED,
                WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED
            ))
            // Transfer a unpublished to review
            ->addTransition(new Transition(
                WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW,
                WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED,
                WorkflowInterface::WORKFLOW_PLACE_REVIEW
            ))
            // Reject a review back to unpublish
            ->addTransition(new Transition(
                WorkflowInterface::WORKFLOW_TRANSITION_REJECT,
                WorkflowInterface::WORKFLOW_PLACE_REVIEW,
                WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED
            ))
            // Transfer to publish
            ->addTransition(new Transition(
                WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH,
                WorkflowInterface::WORKFLOW_PLACE_PUBLISHED,
                WorkflowInterface::WORKFLOW_PLACE_PUBLISHED
            ))
            ->addTransition(new Transition(
                WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH,
                WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED,
                WorkflowInterface::WORKFLOW_PLACE_PUBLISHED
            ))
            ->addTransition(new Transition(
                WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH,
                WorkflowInterface::WORKFLOW_PLACE_REVIEW,
                WorkflowInterface::WORKFLOW_PLACE_PUBLISHED
            ))
            ->addTransition(new Transition(
                WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH,
                WorkflowInterface::WORKFLOW_PLACE_DRAFT,
                WorkflowInterface::WORKFLOW_PLACE_PUBLISHED
            ))
            ->addTransition(new Transition(
                WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH,
                WorkflowInterface::WORKFLOW_PLACE_REVIEW_DRAFT,
                WorkflowInterface::WORKFLOW_PLACE_PUBLISHED
            ))
            // Unpublish published
            ->addTransition(new Transition(
                WorkflowInterface::WORKFLOW_TRANSITION_UNPUBLISH,
                WorkflowInterface::WORKFLOW_PLACE_PUBLISHED,
                WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED
            ))
            // Unpublish draft
            ->addTransition(new Transition(
                WorkflowInterface::WORKFLOW_TRANSITION_UNPUBLISH,
                WorkflowInterface::WORKFLOW_PLACE_DRAFT,
                WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED
            ))
            // Editing content that is in review, so a guard can hold it there
            ->addTransition(new Transition(
                WorkflowInterface::WORKFLOW_TRANSITION_EDIT,
                WorkflowInterface::WORKFLOW_PLACE_REVIEW,
                WorkflowInterface::WORKFLOW_PLACE_REVIEW
            ))
            ->addTransition(new Transition(
                WorkflowInterface::WORKFLOW_TRANSITION_EDIT,
                WorkflowInterface::WORKFLOW_PLACE_REVIEW_DRAFT,
                WorkflowInterface::WORKFLOW_PLACE_REVIEW_DRAFT
            ))
            // Create a draft out of a published
            ->addTransition(new Transition(
                WorkflowInterface::WORKFLOW_TRANSITION_EDIT,
                WorkflowInterface::WORKFLOW_PLACE_PUBLISHED,
                WorkflowInterface::WORKFLOW_PLACE_DRAFT
            ))
            ->addTransition(new Transition(
                WorkflowInterface::WORKFLOW_TRANSITION_EDIT,
                WorkflowInterface::WORKFLOW_PLACE_DRAFT,
                WorkflowInterface::WORKFLOW_PLACE_DRAFT
            ))
            // Remove a draft
            ->addTransition(new Transition(
                WorkflowInterface::WORKFLOW_TRANSITION_REMOVE_DRAFT,
                WorkflowInterface::WORKFLOW_PLACE_DRAFT,
                WorkflowInterface::WORKFLOW_PLACE_PUBLISHED
            ))
            // Request a review for a draft
            ->addTransition(new Transition(
                WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT,
                WorkflowInterface::WORKFLOW_PLACE_DRAFT,
                WorkflowInterface::WORKFLOW_PLACE_REVIEW_DRAFT
            ))
            // Reject a review of a draft
            ->addTransition(new Transition(
                WorkflowInterface::WORKFLOW_TRANSITION_REJECT_DRAFT,
                WorkflowInterface::WORKFLOW_PLACE_REVIEW_DRAFT,
                WorkflowInterface::WORKFLOW_PLACE_DRAFT
            ))
            // Withdraw a review request, the way back out without publishing
            ->addTransition(new Transition(
                WorkflowInterface::WORKFLOW_TRANSITION_CANCEL_REVIEW,
                WorkflowInterface::WORKFLOW_PLACE_REVIEW,
                WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED
            ))
            // Withdraw a review request for a draft
            ->addTransition(new Transition(
                WorkflowInterface::WORKFLOW_TRANSITION_CANCEL_REVIEW_DRAFT,
                WorkflowInterface::WORKFLOW_PLACE_REVIEW_DRAFT,
                WorkflowInterface::WORKFLOW_PLACE_DRAFT
            ))
            ->build();

        $singleState = true;
        $property = 'workflowPlace';
        $marking = new MethodMarkingStore($singleState, $property);

        return new Workflow(
            $definition,
            $marking,
            $this->eventDispatcher,
            WorkflowInterface::WORKFLOW_DEFAULT_NAME
        );
    }
}
