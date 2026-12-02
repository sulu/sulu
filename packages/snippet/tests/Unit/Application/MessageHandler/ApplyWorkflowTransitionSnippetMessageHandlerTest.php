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

namespace Sulu\Snippet\Tests\Unit\Application\MessageHandler;

use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\ActiveWorkflowTransitionRequestProviderInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\WorkflowTransitionRequestCreator;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Sulu\Snippet\Application\Message\ApplyWorkflowTransitionSnippetMessage;
use Sulu\Snippet\Application\MessageHandler\ApplyWorkflowTransitionSnippetMessageHandler;
use Sulu\Snippet\Domain\Event\SnippetWorkflowTransitionAppliedEvent;
use Sulu\Snippet\Domain\Model\Snippet;
use Sulu\Snippet\Domain\Model\SnippetInterface;
use Sulu\Snippet\Domain\Repository\SnippetRepositoryInterface;

#[CoversClass(ApplyWorkflowTransitionSnippetMessageHandler::class)]
#[CoversClass(SnippetWorkflowTransitionAppliedEvent::class)]
class ApplyWorkflowTransitionSnippetMessageHandlerTest extends TestCase
{
    use ProphecyTrait;

    /** @var ObjectProphecy<ContentWorkflowInterface> */
    private ObjectProphecy $contentWorkflow;

    /** @var ObjectProphecy<DomainEventCollectorInterface> */
    private ObjectProphecy $domainEventCollector;

    /** @var ObjectProphecy<ActiveWorkflowTransitionRequestProviderInterface> */
    private ObjectProphecy $requestProvider;

    private SnippetInterface $snippet;

    /** @var DimensionContentInterface<SnippetInterface> */
    private DimensionContentInterface $dimensionContent;

    private ApplyWorkflowTransitionSnippetMessageHandler $handler;

    protected function setUp(): void
    {
        $this->snippet = new Snippet('snippet-123');

        $repository = $this->prophesize(SnippetRepositoryInterface::class);
        $repository->getOneBy(['uuid' => 'snippet-123'], Argument::any())->willReturn($this->snippet);

        $this->dimensionContent = $this->prophesize(DimensionContentInterface::class)->reveal();
        $this->contentWorkflow = $this->prophesize(ContentWorkflowInterface::class);
        $this->domainEventCollector = $this->prophesize(DomainEventCollectorInterface::class);
        $this->requestProvider = $this->prophesize(ActiveWorkflowTransitionRequestProviderInterface::class);

        $this->handler = $this->createHandler($this->requestProvider->reveal(), $repository->reveal());
    }

    public function testPublishWhileTheRequestIsNotApprovedCollectsTheEventThatMarksTheBypass(): void
    {
        $request = $this->createRequest();
        $this->requestProvider->find(SnippetInterface::RESOURCE_KEY, 'snippet-123', 'en')->willReturn($request);
        $dimensionContent = $this->dimensionContent;
        $this->contentWorkflow->apply(Argument::cetera())->will(static function() use ($request, $dimensionContent): DimensionContentInterface {
            $request->bypass();

            return $dimensionContent;
        });

        ($this->handler)($this->createMessage(WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH));

        $this->assertCollectedEventType('workflow_transition.publish_without_review', true);
    }

    public function testPublishOfAnApprovedRequestCollectsThePlainPublishEvent(): void
    {
        $request = $this->createRequest();
        $this->requestProvider->find(SnippetInterface::RESOURCE_KEY, 'snippet-123', 'en')->willReturn($request);
        $dimensionContent = $this->dimensionContent;
        $this->contentWorkflow->apply(Argument::cetera())->will(static function() use ($request, $dimensionContent): DimensionContentInterface {
            $request->publish();

            return $dimensionContent;
        });

        ($this->handler)($this->createMessage(WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH));

        $this->assertCollectedEventType('workflow_transition.publish', false);
    }

    public function testPublishWithoutARequestCollectsThePlainPublishEvent(): void
    {
        $this->contentWorkflow->apply(Argument::cetera())->willReturn($this->dimensionContent);
        $this->requestProvider->find(SnippetInterface::RESOURCE_KEY, 'snippet-123', 'en')->willReturn(null);

        ($this->handler)($this->createMessage(WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH));

        $this->assertCollectedEventType('workflow_transition.publish', false);
    }

    /**
     * The website context has no request services, so the handler gets no provider there.
     */
    public function testPublishWithoutAProviderCollectsThePlainPublishEvent(): void
    {
        $this->contentWorkflow->apply(Argument::cetera())->willReturn($this->dimensionContent);
        $repository = $this->prophesize(SnippetRepositoryInterface::class);
        $repository->getOneBy(['uuid' => 'snippet-123'], Argument::any())->willReturn($this->snippet);

        $handler = $this->createHandler(null, $repository->reveal());
        $handler($this->createMessage(WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH));

        $this->assertCollectedEventType('workflow_transition.publish', false);
    }

    public function testAnotherTransitionNeverLooksForARequest(): void
    {
        $this->contentWorkflow->apply(Argument::cetera())->willReturn($this->dimensionContent);
        $this->requestProvider->find(Argument::cetera())->shouldNotBeCalled();

        ($this->handler)($this->createMessage(WorkflowInterface::WORKFLOW_TRANSITION_UNPUBLISH));

        $this->assertCollectedEventType('workflow_transition.unpublish', false);
    }

    private function assertCollectedEventType(string $expectedType, bool $expectedBypass): void
    {
        $this->domainEventCollector
            ->collect(Argument::that(static function(SnippetWorkflowTransitionAppliedEvent $event) use ($expectedType, $expectedBypass): bool {
                return $expectedType === $event->getEventType() && $expectedBypass === $event->isReviewBypassed();
            }))
            ->shouldBeCalledOnce();
    }

    private function createHandler(?ActiveWorkflowTransitionRequestProviderInterface $requestProvider, SnippetRepositoryInterface $repository): ApplyWorkflowTransitionSnippetMessageHandler
    {
        return new ApplyWorkflowTransitionSnippetMessageHandler(
            $repository,
            $this->contentWorkflow->reveal(),
            $this->domainEventCollector->reveal(),
            $requestProvider,
            null,
        );
    }

    private function createMessage(string $transition): ApplyWorkflowTransitionSnippetMessage
    {
        return new ApplyWorkflowTransitionSnippetMessage(['uuid' => 'snippet-123'], 'en', $transition);
    }

    private function createRequest(): WorkflowTransitionRequest
    {
        return new WorkflowTransitionRequest(SnippetInterface::RESOURCE_KEY, 'snippet-123', 'en', 'default');
    }

    #[DataProvider('provideTransitions')]
    public function testCollectsTheAppliedEventForEveryOtherTransition(string $transition): void
    {
        $snippet = $this->createSnippet();

        $repository = $this->prophesize(SnippetRepositoryInterface::class);
        $repository->getOneBy(Argument::cetera())->willReturn($snippet);

        $contentWorkflow = $this->prophesize(ContentWorkflowInterface::class);
        $contentWorkflow->apply($snippet, ['locale' => 'en'], $transition)->shouldBeCalledOnce();

        $creator = $this->prophesize(WorkflowTransitionRequestCreator::class);
        $creator->create(Argument::cetera())->shouldNotBeCalled();

        $collector = $this->prophesize(DomainEventCollectorInterface::class);
        $collector->collect(Argument::that(
            static fn (SnippetWorkflowTransitionAppliedEvent $event): bool => $transition === $event->getWorkflowTransitionName(),
        ))->shouldBeCalledOnce();

        $handler = new ApplyWorkflowTransitionSnippetMessageHandler($repository->reveal(), $contentWorkflow->reveal(), $collector->reveal(), null, $creator->reveal());

        $this->assertSame($snippet, $handler(new ApplyWorkflowTransitionSnippetMessage(['uuid' => 'abc'], 'en', $transition)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideTransitions(): iterable
    {
        yield 'publish' => [WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH];
        yield 'cancel review' => [WorkflowInterface::WORKFLOW_TRANSITION_CANCEL_REVIEW];
        yield 'reject' => [WorkflowInterface::WORKFLOW_TRANSITION_REJECT];
        yield 'reject of a draft' => [WorkflowInterface::WORKFLOW_TRANSITION_REJECT_DRAFT];
    }

    /**
     * The place changes when the request is submitted, which also logs the activity.
     */
    #[DataProvider('provideRequestsForReview')]
    public function testARequestForReviewOnlyCreatesTheRequest(string $transition): void
    {
        $snippet = $this->createSnippet();

        $repository = $this->prophesize(SnippetRepositoryInterface::class);
        $repository->getOneBy(Argument::cetera())->willReturn($snippet);

        $contentWorkflow = $this->prophesize(ContentWorkflowInterface::class);
        $contentWorkflow->apply(Argument::cetera())->shouldNotBeCalled();

        $creator = $this->prophesize(WorkflowTransitionRequestCreator::class);
        $creator->create($snippet, 'en')
            ->willReturn(new WorkflowTransitionRequest('snippets', 'abc', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED))
            ->shouldBeCalledOnce();

        $collector = $this->prophesize(DomainEventCollectorInterface::class);
        $collector->collect(Argument::cetera())->shouldNotBeCalled();

        $handler = new ApplyWorkflowTransitionSnippetMessageHandler($repository->reveal(), $contentWorkflow->reveal(), $collector->reveal(), null, $creator->reveal());

        $this->assertSame($snippet, $handler(new ApplyWorkflowTransitionSnippetMessage(['uuid' => 'abc'], 'en', $transition)));
    }

    /**
     * Without the admin there is no request that is submitted later, so the transition applies as before.
     */
    #[DataProvider('provideRequestsForReview')]
    public function testARequestForReviewAppliesTheTransitionWithoutTheAdmin(string $transition): void
    {
        $snippet = $this->createSnippet();

        $repository = $this->prophesize(SnippetRepositoryInterface::class);
        $repository->getOneBy(Argument::cetera())->willReturn($snippet);

        $contentWorkflow = $this->prophesize(ContentWorkflowInterface::class);
        $contentWorkflow->apply($snippet, ['locale' => 'en'], $transition)->shouldBeCalledOnce();

        $collector = $this->prophesize(DomainEventCollectorInterface::class);
        $collector->collect(Argument::cetera())->shouldNotBeCalled();

        $handler = new ApplyWorkflowTransitionSnippetMessageHandler($repository->reveal(), $contentWorkflow->reveal(), $collector->reveal(), null, null);
        $handler(new ApplyWorkflowTransitionSnippetMessage(['uuid' => 'abc'], 'en', $transition));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRequestsForReview(): iterable
    {
        yield 'request for review' => [WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW];
        yield 'request for review of a draft' => [WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT];
    }

    private function createSnippet(): SnippetInterface
    {
        $snippet = $this->prophesize(SnippetInterface::class);
        $snippet->getDimensionContents()->willReturn(new ArrayCollection());

        return $snippet->reveal();
    }
}
