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

namespace Sulu\Content\Tests\Unit\Content\Application\WorkflowTransitionRequest;

use Sulu\Content\Application\ContentMetadataInspector\ContentMetadataInspectorInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\AbstractSubmitTransitionSubscriber;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\Example;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\ExampleDimensionContent;

/**
 * @extends AbstractSubmitTransitionSubscriber<ExampleDimensionContent>
 */
final class RecordingSubmitTransitionSubscriber extends AbstractSubmitTransitionSubscriber
{
    /**
     * @var list<array{string, string[]}>
     */
    public array $loaded = [];

    public function __construct(
        ContentWorkflowInterface $contentWorkflow,
        ContentMetadataInspectorInterface $inspector,
        private readonly ?Example $example,
    ) {
        parent::__construct($contentWorkflow, $inspector);
    }

    protected function getResourceKey(): string
    {
        return Example::RESOURCE_KEY;
    }

    protected function load(string $resourceId, array $locales): ?Example
    {
        $this->loaded[] = [$resourceId, $locales];

        return $this->example;
    }
}
