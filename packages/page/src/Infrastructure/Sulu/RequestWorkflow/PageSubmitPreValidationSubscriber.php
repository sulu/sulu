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

namespace Sulu\Page\Infrastructure\Sulu\RequestWorkflow;

use Sulu\Content\Application\ContentMetadataInspector\ContentMetadataInspectorInterface;
use Sulu\Content\Application\RequestWorkflow\PreValidator\PreValidationCheckerInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\AbstractSubmitPreValidationSubscriber;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Infrastructure\Doctrine\DimensionContentQueryEnhancer;
use Sulu\Page\Domain\Model\PageDimensionContentInterface;
use Sulu\Page\Domain\Model\PageInterface;
use Sulu\Page\Domain\Repository\PageRepositoryInterface;

/**
 * @extends AbstractSubmitPreValidationSubscriber<PageDimensionContentInterface>
 *
 * @internal No BC promise is given for this class. Create your own event subscriber or use the
 * Symfony DependencyInjection container to override this service.
 */
class PageSubmitPreValidationSubscriber extends AbstractSubmitPreValidationSubscriber
{
    public function __construct(
        PreValidationCheckerInterface $preValidationChecker,
        ContentMetadataInspectorInterface $contentMetadataInspector,
        private readonly PageRepositoryInterface $pageRepository,
    ) {
        parent::__construct($preValidationChecker, $contentMetadataInspector);
    }

    protected function getResourceKey(): string
    {
        return PageInterface::RESOURCE_KEY;
    }

    protected function load(string $resourceId, array $locales): ?PageInterface
    {
        return $this->pageRepository->findOneBy(
            ['uuid' => $resourceId],
            [
                PageRepositoryInterface::SELECT_PAGE_CONTENT => [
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
