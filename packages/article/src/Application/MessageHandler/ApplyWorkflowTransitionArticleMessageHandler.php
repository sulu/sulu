<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Article\Application\MessageHandler;

use Sulu\Article\Application\Message\ApplyWorkflowTransitionArticleMessage;
use Sulu\Article\Domain\Event\ArticleWorkflowTransitionAppliedEvent;
use Sulu\Article\Domain\Model\ArticleInterface;
use Sulu\Article\Domain\Repository\ArticleRepositoryInterface;
use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\ActiveWorkflowTransitionRequestProviderInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Sulu\Content\Infrastructure\Doctrine\DimensionContentQueryEnhancer;

/**
 * @internal This class should not be instantiated by a project.
 *           Create your own Message and Handler instead.
 */
final class ApplyWorkflowTransitionArticleMessageHandler
{
    public function __construct(
        private ArticleRepositoryInterface $articleRepository,
        private ContentWorkflowInterface $contentWorkflow,
        private DomainEventCollectorInterface $domainEventCollector,
        private ?ActiveWorkflowTransitionRequestProviderInterface $activeWorkflowTransitionRequestProvider,
    ) {
    }

    public function __invoke(ApplyWorkflowTransitionArticleMessage $message): ArticleInterface
    {
        $locale = $message->getLocale();

        $article = $this->loadArticle($message, [$locale]);

        // The shadow source and dependent locales are only known once this locale is loaded.
        $relatedLocales = $this->resolveRelatedLocales($article, $locale);
        if ([] !== $relatedLocales) {
            $article = $this->loadArticle($message, [$locale, ...$relatedLocales]);
        }

        $activityTransition = $this->resolveActivityTransition($article, $message->getTransitionName(), $locale);

        // The publish closes the request, so it is looked up before and read again afterwards.
        $workflowTransitionRequest = WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH === $message->getTransitionName()
            ? $this->activeWorkflowTransitionRequestProvider?->find(ArticleInterface::RESOURCE_KEY, (string) $article->getId(), $locale)
            : null;

        $this->contentWorkflow->apply(
            $article,
            ['locale' => $locale],
            $message->getTransitionName(),
        );

        // A request for review is logged when the requester submits it, not while the request is only created.
        if (!\in_array($message->getTransitionName(), [
            WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW,
            WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT,
        ], true)) {
            $this->domainEventCollector->collect(new ArticleWorkflowTransitionAppliedEvent(
                $article,
                $activityTransition,
                $locale,
                $workflowTransitionRequest,
            ));
        }

        return $article;
    }

    /**
     * Rejecting content whose request was never submitted only cancels that request, so it is logged
     * as the cancel it is. The place has to be read before the transition, which cancels the request.
     */
    private function resolveActivityTransition(ArticleInterface $article, string $transitionName, string $locale): string
    {
        $cancelTransition = match ($transitionName) {
            WorkflowInterface::WORKFLOW_TRANSITION_REJECT => WorkflowInterface::WORKFLOW_TRANSITION_CANCEL_REVIEW,
            WorkflowInterface::WORKFLOW_TRANSITION_REJECT_DRAFT => WorkflowInterface::WORKFLOW_TRANSITION_CANCEL_REVIEW_DRAFT,
            default => null,
        };
        if (null === $cancelTransition) {
            return $transitionName;
        }

        $workflowTransitionRequest = $this->activeWorkflowTransitionRequestProvider?->find(ArticleInterface::RESOURCE_KEY, $article->getUuid(), $locale);

        return WorkflowTransitionRequestPlaceEnum::CREATED === $workflowTransitionRequest?->getPlace() ? $cancelTransition : $transitionName;
    }

    /**
     * @param string[] $locales
     */
    private function loadArticle(ApplyWorkflowTransitionArticleMessage $message, array $locales): ArticleInterface
    {
        return $this->articleRepository->getOneBy(
            $message->getIdentifier(),
            [
                ArticleRepositoryInterface::SELECT_ARTICLE_CONTENT => [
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
     * Resolve the shadow source and dependent locales so the caller can re-load the article
     * with them hydrated before the publish subscriber aggregates the source locale.
     *
     * @return string[]
     */
    private function resolveRelatedLocales(ArticleInterface $article, string $locale): array
    {
        foreach ($article->getDimensionContents() as $dimensionContent) {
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
