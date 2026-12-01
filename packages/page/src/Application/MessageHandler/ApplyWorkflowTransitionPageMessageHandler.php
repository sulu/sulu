<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Page\Application\MessageHandler;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\ActiveWorkflowTransitionRequestProviderInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Sulu\Content\Infrastructure\Doctrine\DimensionContentQueryEnhancer;
use Sulu\Page\Application\Message\ApplyWorkflowTransitionPageMessage;
use Sulu\Page\Domain\Event\PageWorkflowTransitionAppliedEvent;
use Sulu\Page\Domain\Model\PageInterface;
use Sulu\Page\Domain\Repository\PageRepositoryInterface;

/**
 * @internal This class should not be instantiated by a project.
 *           Create your own Message and Handler instead.
 */
final class ApplyWorkflowTransitionPageMessageHandler
{
    public function __construct(
        private PageRepositoryInterface $pageRepository,
        private ContentWorkflowInterface $contentWorkflow,
        private DomainEventCollectorInterface $domainEventCollector,
        private ?ActiveWorkflowTransitionRequestProviderInterface $activeWorkflowTransitionRequestProvider,
    ) {
    }

    public function __invoke(ApplyWorkflowTransitionPageMessage $message): PageInterface
    {
        $locale = $message->getLocale();

        $page = $this->loadPage($message, [$locale]);

        // The shadow source and dependent locales are only known once this locale is loaded.
        $relatedLocales = $this->resolveRelatedLocales($page, $locale);
        if ([] !== $relatedLocales) {
            $page = $this->loadPage($message, [$locale, ...$relatedLocales]);
        }

        $activityTransition = $this->resolveActivityTransition($page, $message->getTransitionName(), $locale);

        // The publish closes the request, so it is looked up before and read again afterwards.
        $workflowTransitionRequest = WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH === $message->getTransitionName()
            ? $this->activeWorkflowTransitionRequestProvider?->find(PageInterface::RESOURCE_KEY, (string) $page->getId(), $locale)
            : null;

        $this->contentWorkflow->apply(
            $page,
            ['locale' => $locale],
            $message->getTransitionName(),
        );

        // A request for review is logged when the requester submits it, not while the request is only created.
        if (!\in_array($message->getTransitionName(), [
            WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW,
            WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT,
        ], true)) {
            $this->domainEventCollector->collect(new PageWorkflowTransitionAppliedEvent(
                $page,
                $activityTransition,
                $locale,
                $workflowTransitionRequest,
            ));
        }

        return $page;
    }

    /**
     * Rejecting content whose request was never submitted only cancels that request, so it is logged
     * as the cancel it is. The place has to be read before the transition, which cancels the request.
     */
    private function resolveActivityTransition(PageInterface $page, string $transitionName, string $locale): string
    {
        $cancelTransition = match ($transitionName) {
            WorkflowInterface::WORKFLOW_TRANSITION_REJECT => WorkflowInterface::WORKFLOW_TRANSITION_CANCEL_REVIEW,
            WorkflowInterface::WORKFLOW_TRANSITION_REJECT_DRAFT => WorkflowInterface::WORKFLOW_TRANSITION_CANCEL_REVIEW_DRAFT,
            default => null,
        };
        if (null === $cancelTransition) {
            return $transitionName;
        }

        $workflowTransitionRequest = $this->activeWorkflowTransitionRequestProvider?->find(PageInterface::RESOURCE_KEY, $page->getUuid(), $locale);

        return WorkflowTransitionRequestPlaceEnum::CREATED === $workflowTransitionRequest?->getPlace() ? $cancelTransition : $transitionName;
    }

    /**
     * @param string[] $locales
     */
    private function loadPage(ApplyWorkflowTransitionPageMessage $message, array $locales): PageInterface
    {
        return $this->pageRepository->getOneBy(
            $message->getIdentifier(),
            [
                PageRepositoryInterface::SELECT_PAGE_CONTENT => [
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
     * Resolve the shadow source and dependent locales so the caller can re-load the page
     * with them hydrated before the publish subscriber aggregates the source locale.
     *
     * @return string[]
     */
    private function resolveRelatedLocales(PageInterface $page, string $locale): array
    {
        foreach ($page->getDimensionContents() as $dimensionContent) {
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
