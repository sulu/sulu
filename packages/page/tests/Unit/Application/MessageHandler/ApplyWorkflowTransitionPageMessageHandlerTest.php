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

namespace Sulu\Page\Tests\Unit\Application\MessageHandler;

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
use Sulu\Page\Application\Message\ApplyWorkflowTransitionPageMessage;
use Sulu\Page\Application\MessageHandler\ApplyWorkflowTransitionPageMessageHandler;
use Sulu\Page\Domain\Event\PageWorkflowTransitionAppliedEvent;
use Sulu\Page\Domain\Model\Page;
use Sulu\Page\Domain\Model\PageInterface;
use Sulu\Page\Domain\Repository\PageRepositoryInterface;

#[CoversClass(ApplyWorkflowTransitionPageMessageHandler::class)]
#[CoversClass(PageWorkflowTransitionAppliedEvent::class)]
class ApplyWorkflowTransitionPageMessageHandlerTest extends TestCase
{
    use ProphecyTrait;

    /** @var ObjectProphecy<ContentWorkflowInterface> */
    private ObjectProphecy $contentWorkflow;

    /** @var ObjectProphecy<DomainEventCollectorInterface> */
    private ObjectProphecy $domainEventCollector;

    /** @var ObjectProphecy<ActiveWorkflowTransitionRequestProviderInterface> */
    private ObjectProphecy $requestProvider;

    private PageInterface $page;

    /** @var DimensionContentInterface<PageInterface> */
    private DimensionContentInterface $dimensionContent;

    private ApplyWorkflowTransitionPageMessageHandler $handler;

    protected function setUp(): void
    {
        $this->page = new Page('page-123');

        $repository = $this->prophesize(PageRepositoryInterface::class);
        $repository->getOneBy(['uuid' => 'page-123'], Argument::any())->willReturn($this->page);

        $this->dimensionContent = $this->prophesize(DimensionContentInterface::class)->reveal();
        $this->contentWorkflow = $this->prophesize(ContentWorkflowInterface::class);
        $this->domainEventCollector = $this->prophesize(DomainEventCollectorInterface::class);
        $this->requestProvider = $this->prophesize(ActiveWorkflowTransitionRequestProviderInterface::class);

        $this->handler = $this->createHandler($this->requestProvider->reveal(), $repository->reveal());
    }

    public function testPublishWhileTheRequestIsNotApprovedCollectsTheEventThatMarksTheBypass(): void
    {
        $request = $this->createRequest();
        $this->requestProvider->find(PageInterface::RESOURCE_KEY, 'page-123', 'en')->willReturn($request);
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
        $this->requestProvider->find(PageInterface::RESOURCE_KEY, 'page-123', 'en')->willReturn($request);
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
        $this->requestProvider->find(PageInterface::RESOURCE_KEY, 'page-123', 'en')->willReturn(null);

        ($this->handler)($this->createMessage(WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH));

        $this->assertCollectedEventType('workflow_transition.publish', false);
    }

    /**
     * The website context has no request services, so the handler gets no provider there.
     */
    public function testPublishWithoutAProviderCollectsThePlainPublishEvent(): void
    {
        $this->contentWorkflow->apply(Argument::cetera())->willReturn($this->dimensionContent);
        $repository = $this->prophesize(PageRepositoryInterface::class);
        $repository->getOneBy(['uuid' => 'page-123'], Argument::any())->willReturn($this->page);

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
            ->collect(Argument::that(static function(PageWorkflowTransitionAppliedEvent $event) use ($expectedType, $expectedBypass): bool {
                return $expectedType === $event->getEventType() && $expectedBypass === $event->isReviewBypassed();
            }))
            ->shouldBeCalledOnce();
    }

    private function createHandler(?ActiveWorkflowTransitionRequestProviderInterface $requestProvider, PageRepositoryInterface $repository): ApplyWorkflowTransitionPageMessageHandler
    {
        return new ApplyWorkflowTransitionPageMessageHandler(
            $repository,
            $this->contentWorkflow->reveal(),
            $this->domainEventCollector->reveal(),
            $requestProvider,
            null,
        );
    }

    private function createMessage(string $transition): ApplyWorkflowTransitionPageMessage
    {
        return new ApplyWorkflowTransitionPageMessage(['uuid' => 'page-123'], 'en', $transition);
    }

    private function createRequest(): WorkflowTransitionRequest
    {
        return new WorkflowTransitionRequest(PageInterface::RESOURCE_KEY, 'page-123', 'en', 'default');
    }

    #[DataProvider('provideTransitions')]
    public function testCollectsTheAppliedEventForEveryOtherTransition(string $transition): void
    {
        $page = $this->createPage();

        $repository = $this->prophesize(PageRepositoryInterface::class);
        $repository->getOneBy(Argument::cetera())->willReturn($page);

        $contentWorkflow = $this->prophesize(ContentWorkflowInterface::class);
        $contentWorkflow->apply($page, ['locale' => 'en'], $transition)->shouldBeCalledOnce();

        $creator = $this->prophesize(WorkflowTransitionRequestCreator::class);
        $creator->create(Argument::cetera())->shouldNotBeCalled();

        $collector = $this->prophesize(DomainEventCollectorInterface::class);
        $collector->collect(Argument::that(
            static fn (PageWorkflowTransitionAppliedEvent $event): bool => $transition === $event->getWorkflowTransitionName(),
        ))->shouldBeCalledOnce();

        $handler = new ApplyWorkflowTransitionPageMessageHandler($repository->reveal(), $contentWorkflow->reveal(), $collector->reveal(), null, $creator->reveal());

        $this->assertSame($page, $handler(new ApplyWorkflowTransitionPageMessage(['uuid' => 'abc'], 'en', $transition)));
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
        $page = $this->createPage();

        $repository = $this->prophesize(PageRepositoryInterface::class);
        $repository->getOneBy(Argument::cetera())->willReturn($page);

        $contentWorkflow = $this->prophesize(ContentWorkflowInterface::class);
        $contentWorkflow->apply(Argument::cetera())->shouldNotBeCalled();

        $creator = $this->prophesize(WorkflowTransitionRequestCreator::class);
        $creator->create($page, 'en')
            ->willReturn(new WorkflowTransitionRequest('pages', 'abc', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED))
            ->shouldBeCalledOnce();

        $collector = $this->prophesize(DomainEventCollectorInterface::class);
        $collector->collect(Argument::cetera())->shouldNotBeCalled();

        $handler = new ApplyWorkflowTransitionPageMessageHandler($repository->reveal(), $contentWorkflow->reveal(), $collector->reveal(), null, $creator->reveal());

        $this->assertSame($page, $handler(new ApplyWorkflowTransitionPageMessage(['uuid' => 'abc'], 'en', $transition)));
    }

    /**
     * Without the admin there is no request that is submitted later, so the transition applies as before.
     */
    #[DataProvider('provideRequestsForReview')]
    public function testARequestForReviewAppliesTheTransitionWithoutTheAdmin(string $transition): void
    {
        $page = $this->createPage();

        $repository = $this->prophesize(PageRepositoryInterface::class);
        $repository->getOneBy(Argument::cetera())->willReturn($page);

        $contentWorkflow = $this->prophesize(ContentWorkflowInterface::class);
        $contentWorkflow->apply($page, ['locale' => 'en'], $transition)->shouldBeCalledOnce();

        $collector = $this->prophesize(DomainEventCollectorInterface::class);
        $collector->collect(Argument::cetera())->shouldNotBeCalled();

        $handler = new ApplyWorkflowTransitionPageMessageHandler($repository->reveal(), $contentWorkflow->reveal(), $collector->reveal(), null, null);
        $handler(new ApplyWorkflowTransitionPageMessage(['uuid' => 'abc'], 'en', $transition));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRequestsForReview(): iterable
    {
        yield 'request for review' => [WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW];
        yield 'request for review of a draft' => [WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT];
    }

    private function createPage(): PageInterface
    {
        $page = $this->prophesize(PageInterface::class);
        $page->getDimensionContents()->willReturn(new ArrayCollection());

        return $page->reveal();
    }
}
