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

namespace Sulu\Content\Tests\Unit\Content\Application\RequestWorkflow;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Sulu\Content\Application\RequestWorkflow\RequestWorkflowRegistryInterface;
use Sulu\Content\Application\RequestWorkflow\WorkflowTransitionRequestStatusResolver;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestStatusEnum;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\Example;

#[CoversClass(WorkflowTransitionRequestStatusResolver::class)]
class WorkflowTransitionRequestStatusResolverTest extends TestCase
{
    use ProphecyTrait;

    public function testAnOpenRequestWhoseWorkflowIsGoneIsUnknown(): void
    {
        $this->assertSame(WorkflowTransitionRequestStatusEnum::UNKNOWN, $this->resolveWithoutWorkflow($this->createRequest()));
    }

    public function testACreatedRequestIsPendingWhateverItsWorkflowSays(): void
    {
        $request = new WorkflowTransitionRequest(Example::RESOURCE_KEY, '1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED);

        $this->assertSame(WorkflowTransitionRequestStatusEnum::PENDING, $this->resolveWithoutWorkflow($request));
    }

    /**
     * @return iterable<string, array{string, WorkflowTransitionRequestStatusEnum}>
     */
    public static function provideClosingTransitions(): iterable
    {
        yield 'cancelled' => ['cancel', WorkflowTransitionRequestStatusEnum::CANCELLED];
        yield 'published' => ['publish', WorkflowTransitionRequestStatusEnum::PUBLISHED];
        yield 'bypassed' => ['bypass', WorkflowTransitionRequestStatusEnum::BYPASSED];
    }

    #[DataProvider('provideClosingTransitions')]
    public function testAClosedRequestKeepsItsStatusWhenItsWorkflowIsGone(
        string $transition,
        WorkflowTransitionRequestStatusEnum $expectedStatus,
    ): void {
        $workflowTransitionRequest = $this->createRequest();
        $workflowTransitionRequest->{$transition}();

        $this->assertSame($expectedStatus, $this->resolveWithoutWorkflow($workflowTransitionRequest));
    }

    private function resolveWithoutWorkflow(WorkflowTransitionRequest $workflowTransitionRequest): WorkflowTransitionRequestStatusEnum
    {
        $requestWorkflowRegistry = $this->prophesize(RequestWorkflowRegistryInterface::class);
        $requestWorkflowRegistry->has('default')->willReturn(false);

        return (new WorkflowTransitionRequestStatusResolver($requestWorkflowRegistry->reveal()))->resolve($workflowTransitionRequest);
    }

    private function createRequest(): WorkflowTransitionRequest
    {
        return new WorkflowTransitionRequest(Example::RESOURCE_KEY, '1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::OPEN);
    }
}
