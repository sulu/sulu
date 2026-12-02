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
use Sulu\Content\Application\RequestWorkflow\PreValidator\PreValidationCheckerInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\AbstractSubmitPreValidationSubscriber;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\Example;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\ExampleDimensionContent;

/**
 * @extends AbstractSubmitPreValidationSubscriber<ExampleDimensionContent>
 */
final class RecordingSubmitPreValidationSubscriber extends AbstractSubmitPreValidationSubscriber
{
    /**
     * @var list<array{string, string[]}>
     */
    public array $loaded = [];

    public function __construct(
        PreValidationCheckerInterface $checker,
        ContentMetadataInspectorInterface $inspector,
        private readonly ?Example $example,
    ) {
        parent::__construct($checker, $inspector);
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
