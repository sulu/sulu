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

namespace Sulu\Article\Infrastructure\Sulu\RequestWorkflow;

use Sulu\Article\Domain\Model\ArticleDimensionContentInterface;
use Sulu\Article\Domain\Model\ArticleInterface;
use Sulu\Article\Domain\Repository\ArticleRepositoryInterface;
use Sulu\Content\Application\ContentMetadataInspector\ContentMetadataInspectorInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\AbstractSubmitTransitionSubscriber;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Infrastructure\Doctrine\DimensionContentQueryEnhancer;

/**
 * @extends AbstractSubmitTransitionSubscriber<ArticleDimensionContentInterface>
 *
 * @internal No BC promise is given for this class. Create your own event subscriber or use the
 * Symfony DependencyInjection container to override this service.
 */
class ArticleSubmitTransitionSubscriber extends AbstractSubmitTransitionSubscriber
{
    public function __construct(
        ContentWorkflowInterface $contentWorkflow,
        ContentMetadataInspectorInterface $contentMetadataInspector,
        private readonly ArticleRepositoryInterface $articleRepository,
    ) {
        parent::__construct($contentWorkflow, $contentMetadataInspector);
    }

    protected function getResourceKey(): string
    {
        return ArticleInterface::RESOURCE_KEY;
    }

    protected function load(string $resourceId, array $locales): ?ArticleInterface
    {
        return $this->articleRepository->findOneBy(
            ['uuid' => $resourceId],
            [
                ArticleRepositoryInterface::SELECT_ARTICLE_CONTENT => [
                    'selects' => [DimensionContentQueryEnhancer::GROUP_SELECT_CONTENT_ADMIN => true],
                    'dimensionAttributes' => [
                        'locale' => $locales,
                        'stage' => [DimensionContentInterface::STAGE_DRAFT, DimensionContentInterface::STAGE_LIVE],
                    ],
                ],
            ],
        );
    }
}
