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

namespace Sulu\Snippet\Infrastructure\Sulu\RequestWorkflow;

use Sulu\Content\Application\ContentMetadataInspector\ContentMetadataInspectorInterface;
use Sulu\Content\Application\RequestWorkflow\PreValidator\PreValidationCheckerInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\AbstractSubmitPreValidationSubscriber;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Infrastructure\Doctrine\DimensionContentQueryEnhancer;
use Sulu\Snippet\Domain\Model\SnippetDimensionContentInterface;
use Sulu\Snippet\Domain\Model\SnippetInterface;
use Sulu\Snippet\Domain\Repository\SnippetRepositoryInterface;

/**
 * @extends AbstractSubmitPreValidationSubscriber<SnippetDimensionContentInterface>
 *
 * @internal No BC promise is given for this class. Create your own event subscriber or use the
 * Symfony DependencyInjection container to override this service.
 */
class SnippetSubmitPreValidationSubscriber extends AbstractSubmitPreValidationSubscriber
{
    public function __construct(
        PreValidationCheckerInterface $preValidationChecker,
        ContentMetadataInspectorInterface $contentMetadataInspector,
        private readonly SnippetRepositoryInterface $snippetRepository,
    ) {
        parent::__construct($preValidationChecker, $contentMetadataInspector);
    }

    protected function getResourceKey(): string
    {
        return SnippetInterface::RESOURCE_KEY;
    }

    protected function load(string $resourceId, array $locales): ?SnippetInterface
    {
        return $this->snippetRepository->findOneBy(
            ['uuid' => $resourceId],
            [
                SnippetRepositoryInterface::SELECT_SNIPPET_CONTENT => [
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
