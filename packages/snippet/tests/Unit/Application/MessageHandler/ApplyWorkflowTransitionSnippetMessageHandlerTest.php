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
    public function testCollectsTheAppliedEventUnlessTheTransitionOnlyCreatesARequest(string $transition, int $expectedEvents): void
    {
        $snippet = $this->prophesize(SnippetInterface::class);
        $snippet->getDimensionContents()->willReturn(new ArrayCollection());
        $snippet = $snippet->reveal();

        $repository = $this->prophesize(SnippetRepositoryInterface::class);
        $repository->getOneBy(Argument::cetera())->willReturn($snippet);

        $contentWorkflow = $this->prophesize(ContentWorkflowInterface::class);
        $contentWorkflow->apply($snippet, ['locale' => 'en'], $transition)->shouldBeCalledOnce();

        $collector = $this->prophesize(DomainEventCollectorInterface::class);
        $collector->collect(Argument::type(SnippetWorkflowTransitionAppliedEvent::class))->shouldBeCalledTimes($expectedEvents);

        $handler = new ApplyWorkflowTransitionSnippetMessageHandler($repository->reveal(), $contentWorkflow->reveal(), $collector->reveal(), $this->prophesize(ActiveWorkflowTransitionRequestProviderInterface::class)->reveal());

        $this->assertSame($snippet, $handler(new ApplyWorkflowTransitionSnippetMessage(['uuid' => 'abc'], 'en', $transition)));
    }

    #[DataProvider('provideRejects')]
    public function testLogsARejectOfACreatedRequestAsTheCancelItIs(string $transition, ?WorkflowTransitionRequestPlaceEnum $place, string $expectedActivity): void
    {
        $snippet = $this->prophesize(SnippetInterface::class);
        $snippet->getDimensionContents()->willReturn(new ArrayCollection());
        $snippet->getUuid()->willReturn('abc');
        $snippet = $snippet->reveal();

        $repository = $this->prophesize(SnippetRepositoryInterface::class);
        $repository->getOneBy(Argument::cetera())->willReturn($snippet);

        $request = null;
        if (null !== $place) {
            $request = $this->prophesize(WorkflowTransitionRequest::class);
            $request->getPlace()->willReturn($place);
            $request = $request->reveal();
        }
        $provider = $this->prophesize(ActiveWorkflowTransitionRequestProviderInterface::class);
        $provider->find(SnippetInterface::RESOURCE_KEY, 'abc', 'en')->willReturn($request);

        $contentWorkflow = $this->prophesize(ContentWorkflowInterface::class);
        $contentWorkflow->apply($snippet, ['locale' => 'en'], $transition)->shouldBeCalledOnce();

        $collector = $this->prophesize(DomainEventCollectorInterface::class);
        $collector->collect(Argument::that(
            static fn (SnippetWorkflowTransitionAppliedEvent $event): bool => $expectedActivity === $event->getWorkflowTransitionName(),
        ))->shouldBeCalledOnce();

        $handler = new ApplyWorkflowTransitionSnippetMessageHandler($repository->reveal(), $contentWorkflow->reveal(), $collector->reveal(), $provider->reveal());
        $handler(new ApplyWorkflowTransitionSnippetMessage(['uuid' => 'abc'], 'en', $transition));
    }

    /**
     * @return iterable<string, array{string, ?WorkflowTransitionRequestPlaceEnum, string}>
     */
    public static function provideRejects(): iterable
    {
        yield 'reject of a created request' => ['reject', WorkflowTransitionRequestPlaceEnum::CREATED, 'cancel_review'];
        yield 'reject of a draft with a created request' => ['reject_draft', WorkflowTransitionRequestPlaceEnum::CREATED, 'cancel_review_draft'];
        yield 'reject of an open request' => ['reject', WorkflowTransitionRequestPlaceEnum::OPEN, 'reject'];
        yield 'reject of a draft with an open request' => ['reject_draft', WorkflowTransitionRequestPlaceEnum::OPEN, 'reject_draft'];
        yield 'reject without a request' => ['reject', null, 'reject'];
    }

    /**
     * A request for review is logged when its request is submitted, which the request workflow does.
     *
     * @return iterable<string, array{string, int}>
     */
    public static function provideTransitions(): iterable
    {
        yield 'request for review' => [WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW, 0];
        yield 'request for review of a draft' => [WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT, 0];
        yield 'publish' => [WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH, 1];
        yield 'cancel review' => [WorkflowInterface::WORKFLOW_TRANSITION_CANCEL_REVIEW, 1];
    }
}
