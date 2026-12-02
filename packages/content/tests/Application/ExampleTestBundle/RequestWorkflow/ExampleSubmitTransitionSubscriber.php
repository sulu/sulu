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

namespace Sulu\Content\Tests\Application\ExampleTestBundle\RequestWorkflow;

use Sulu\Content\Application\ContentMetadataInspector\ContentMetadataInspectorInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\AbstractSubmitTransitionSubscriber;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\Example;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\ExampleDimensionContent;
use Sulu\Content\Tests\Application\ExampleTestBundle\Repository\ExampleRepository;

/**
 * @extends AbstractSubmitTransitionSubscriber<ExampleDimensionContent>
 */
class ExampleSubmitTransitionSubscriber extends AbstractSubmitTransitionSubscriber
{
    public function __construct(
        ContentWorkflowInterface $contentWorkflow,
        ContentMetadataInspectorInterface $contentMetadataInspector,
        private readonly ExampleRepository $exampleRepository,
    ) {
        parent::__construct($contentWorkflow, $contentMetadataInspector);
    }

    protected function getResourceKey(): string
    {
        return Example::RESOURCE_KEY;
    }

    protected function load(string $resourceId, array $locales): ?Example
    {
        return $this->exampleRepository->findOneBy(
            ['id' => (int) $resourceId],
            [
                ExampleRepository::SELECT_EXAMPLE_CONTENT => [
                    'dimensionAttributes' => [
                        'locale' => $locales,
                        'stage' => [DimensionContentInterface::STAGE_DRAFT, DimensionContentInterface::STAGE_LIVE],
                    ],
                ],
            ],
        );
    }
}
