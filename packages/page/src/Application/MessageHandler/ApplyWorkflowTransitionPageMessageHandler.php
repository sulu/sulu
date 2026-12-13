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
use Sulu\Content\Application\WorkflowTransitionRequest\WorkflowTransitionRequestCreator;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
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
        private ?WorkflowTransitionRequestCreator $workflowTransitionRequestCreator,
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

        $transitionName = $message->getTransitionName();
        $isRequestForReview = \in_array($transitionName, [
            WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW,
            WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT,
        ], true);

        // The content enters review when the request is submitted, which also logs the activity. The click
        // only creates the request. Without the admin context there is no request, so the transition applies.
        if ($isRequestForReview && null !== $this->workflowTransitionRequestCreator) {
            $this->workflowTransitionRequestCreator->create($page, $locale);

            return $page;
        }

        // The publish closes the request, so it is looked up before and read again afterwards.
        $workflowTransitionRequest = WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH === $transitionName
            ? $this->activeWorkflowTransitionRequestProvider?->find(PageInterface::RESOURCE_KEY, (string) $page->getId(), $locale)
            : null;

        $this->contentWorkflow->apply(
            $page,
            ['locale' => $locale],
            $transitionName,
        );

        if (!$isRequestForReview) {
            $this->domainEventCollector->collect(new PageWorkflowTransitionAppliedEvent(
                $page,
                $transitionName,
                $locale,
                $workflowTransitionRequest,
            ));
        }

        return $page;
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
