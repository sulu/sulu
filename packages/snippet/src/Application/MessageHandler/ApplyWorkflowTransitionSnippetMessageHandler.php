<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Snippet\Application\MessageHandler;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\ActiveWorkflowTransitionRequestProviderInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Sulu\Content\Infrastructure\Doctrine\DimensionContentQueryEnhancer;
use Sulu\Snippet\Application\Message\ApplyWorkflowTransitionSnippetMessage;
use Sulu\Snippet\Domain\Event\SnippetWorkflowTransitionAppliedEvent;
use Sulu\Snippet\Domain\Model\SnippetInterface;
use Sulu\Snippet\Domain\Repository\SnippetRepositoryInterface;

/**
 * @internal This class should not be instantiated by a project.
 *           Create your own Message and Handler instead.
 */
final class ApplyWorkflowTransitionSnippetMessageHandler
{
    public function __construct(
        private SnippetRepositoryInterface $snippetRepository,
        private ContentWorkflowInterface $contentWorkflow,
        private DomainEventCollectorInterface $domainEventCollector,
        private ?ActiveWorkflowTransitionRequestProviderInterface $activeWorkflowTransitionRequestProvider,
    ) {
    }

    public function __invoke(ApplyWorkflowTransitionSnippetMessage $message): SnippetInterface
    {
        $locale = $message->getLocale();

        $snippet = $this->loadSnippet($message, [$locale]);

        // The shadow source and dependent locales are only known once this locale is loaded.
        $relatedLocales = $this->resolveRelatedLocales($snippet, $locale);
        if ([] !== $relatedLocales) {
            $snippet = $this->loadSnippet($message, [$locale, ...$relatedLocales]);
        }

        $activityTransition = $this->resolveActivityTransition($snippet, $message->getTransitionName(), $locale);

        // The publish closes the request, so it is looked up before and read again afterwards.
        $workflowTransitionRequest = WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH === $message->getTransitionName()
            ? $this->activeWorkflowTransitionRequestProvider?->find(SnippetInterface::RESOURCE_KEY, (string) $snippet->getId(), $locale)
            : null;

        $this->contentWorkflow->apply(
            $snippet,
            ['locale' => $locale],
            $message->getTransitionName(),
        );

        // A request for review is logged when the requester submits it, not while the request is only created.
        if (!\in_array($message->getTransitionName(), [
            WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW,
            WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT,
        ], true)) {
            $this->domainEventCollector->collect(new SnippetWorkflowTransitionAppliedEvent(
                $snippet,
                $activityTransition,
                $locale,
                $workflowTransitionRequest,
            ));
        }

        return $snippet;
    }

    /**
     * Rejecting content whose request was never submitted only cancels that request, so it is logged
     * as the cancel it is. The place has to be read before the transition, which cancels the request.
     */
    private function resolveActivityTransition(SnippetInterface $snippet, string $transitionName, string $locale): string
    {
        $cancelTransition = match ($transitionName) {
            WorkflowInterface::WORKFLOW_TRANSITION_REJECT => WorkflowInterface::WORKFLOW_TRANSITION_CANCEL_REVIEW,
            WorkflowInterface::WORKFLOW_TRANSITION_REJECT_DRAFT => WorkflowInterface::WORKFLOW_TRANSITION_CANCEL_REVIEW_DRAFT,
            default => null,
        };
        if (null === $cancelTransition) {
            return $transitionName;
        }

        $workflowTransitionRequest = $this->activeWorkflowTransitionRequestProvider?->find(SnippetInterface::RESOURCE_KEY, $snippet->getUuid(), $locale);

        return WorkflowTransitionRequestPlaceEnum::CREATED === $workflowTransitionRequest?->getPlace() ? $cancelTransition : $transitionName;
    }

    /**
     * @param string[] $locales
     */
    private function loadSnippet(ApplyWorkflowTransitionSnippetMessage $message, array $locales): SnippetInterface
    {
        return $this->snippetRepository->getOneBy(
            $message->getIdentifier(),
            [
                SnippetRepositoryInterface::SELECT_SNIPPET_CONTENT => [
                    'selects' => [DimensionContentQueryEnhancer::GROUP_SELECT_CONTENT_ADMIN => true],
                    'dimensionAttributes' => [
                        'locale' => $locales,
                        'stage' => [DimensionContentInterface::STAGE_DRAFT, DimensionContentInterface::STAGE_LIVE],
                    ],
                ],
            ]
        );
    }

    /**
     * @return string[]
     */
    private function resolveRelatedLocales(SnippetInterface $snippet, string $locale): array
    {
        foreach ($snippet->getDimensionContents() as $dimensionContent) {
            if (DimensionContentInterface::STAGE_DRAFT !== $dimensionContent->getStage()
                || null !== $dimensionContent->getLocale()
            ) {
                continue;
            }

            $relatedLocales = $dimensionContent->getShadowLocalesForLocale($locale);
            $sourceLocale = ($dimensionContent->getShadowLocales() ?? [])[$locale] ?? null;
            if (null !== $sourceLocale) {
                $relatedLocales[] = $sourceLocale;
            }

            return \array_values(\array_unique($relatedLocales));
        }

        return [];
    }
}
