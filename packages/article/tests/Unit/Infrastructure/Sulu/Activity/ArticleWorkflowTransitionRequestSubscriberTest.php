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

namespace Sulu\Article\Tests\Unit\Infrastructure\Sulu\Activity;

use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Article\Domain\Event\ArticleWorkflowTransitionAppliedEvent;
use Sulu\Article\Domain\Event\ArticleWorkflowTransitionRequestEvent;
use Sulu\Article\Domain\Model\ArticleDimensionContentInterface;
use Sulu\Article\Domain\Model\ArticleInterface;
use Sulu\Article\Domain\Repository\ArticleRepositoryInterface;
use Sulu\Article\Infrastructure\Sulu\Activity\ArticleWorkflowTransitionRequestSubscriber;
use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Bundle\ActivityBundle\Application\Dispatcher\DomainEventDispatcherInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestActionEvent;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;

#[CoversClass(ArticleWorkflowTransitionRequestSubscriber::class)]
class ArticleWorkflowTransitionRequestSubscriberTest extends TestCase
{
    use ProphecyTrait;

    /**
     * @var ObjectProphecy<ArticleRepositoryInterface>
     */
    private ObjectProphecy $articleRepository;

    /**
     * @var ObjectProphecy<DomainEventCollectorInterface>
     */
    private ObjectProphecy $domainEventCollector;

    /**
     * @var ObjectProphecy<DomainEventDispatcherInterface>
     */
    private ObjectProphecy $domainEventDispatcher;

    private ArticleWorkflowTransitionRequestSubscriber $subscriber;

    protected function setUp(): void
    {
        $this->articleRepository = $this->prophesize(ArticleRepositoryInterface::class);
        $this->domainEventCollector = $this->prophesize(DomainEventCollectorInterface::class);
        $this->domainEventDispatcher = $this->prophesize(DomainEventDispatcherInterface::class);

        $this->subscriber = new ArticleWorkflowTransitionRequestSubscriber(
            $this->articleRepository->reveal(),
            $this->domainEventCollector->reveal(),
            $this->domainEventDispatcher->reveal(),
        );
    }

    public function testSubscribesToTheActionEvent(): void
    {
        $this->assertArrayHasKey(WorkflowTransitionRequestActionEvent::class, ArticleWorkflowTransitionRequestSubscriber::getSubscribedEvents());
    }

    public function testCollectsTheDomainEventForItsResourceKey(): void
    {
        $article = $this->prophesize(ArticleInterface::class)->reveal();
        $this->articleRepository->findOneBy(['uuid' => 'resource-1'], Argument::type('array'))->willReturn($article);

        $this->domainEventCollector->collect(Argument::that(
            static fn (object $event) => $event instanceof ArticleWorkflowTransitionRequestEvent
                && $article === $event->getArticle()
                && 'workflow_transition_request.approved' === $event->getEventType()
                && 'de' === $event->getResourceLocale()
                && ['comment' => 'Fine'] === $event->getEventContext(),
        ))->shouldBeCalledOnce();

        $this->subscriber->onWorkflowTransitionRequestAction(new WorkflowTransitionRequestActionEvent(
            new WorkflowTransitionRequest(ArticleInterface::RESOURCE_KEY, 'resource-1', 'de', 'default', WorkflowTransitionRequestPlaceEnum::OPEN),
            WorkflowTransitionRequestActionEvent::APPROVED,
            ['comment' => 'Fine'],
        ));
    }

    #[DataProvider('provideSubmittedPlaces')]
    public function testLogsTheTransitionThatCreatedTheRequestWhenItIsSubmitted(string $workflowPlace, string $expectedType): void
    {
        $dimensionContent = $this->prophesize(ArticleDimensionContentInterface::class);
        $dimensionContent->getStage()->willReturn(DimensionContentInterface::STAGE_DRAFT);
        $dimensionContent->getLocale()->willReturn('de');
        $dimensionContent->getWorkflowPlace()->willReturn($workflowPlace);

        $page = $this->prophesize(ArticleInterface::class);
        $page->getDimensionContents()->willReturn(new ArrayCollection([$dimensionContent->reveal()]));
        $page = $page->reveal();
        $this->articleRepository->findOneBy(['uuid' => 'resource-1'], Argument::type('array'))->willReturn($page);

        $this->domainEventCollector->collect(Argument::that(
            static fn (object $event) => $event instanceof ArticleWorkflowTransitionAppliedEvent
                && $page === $event->getArticle()
                && $expectedType === $event->getEventType()
                && 'de' === $event->getResourceLocale(),
        ))->shouldBeCalledOnce();
        $this->domainEventDispatcher->dispatch(Argument::any())->shouldNotBeCalled();

        $this->subscriber->onWorkflowTransitionRequestAction(new WorkflowTransitionRequestActionEvent(
            new WorkflowTransitionRequest(ArticleInterface::RESOURCE_KEY, 'resource-1', 'de', 'default', WorkflowTransitionRequestPlaceEnum::OPEN),
            WorkflowTransitionRequestActionEvent::SUBMITTED,
        ));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideSubmittedPlaces(): iterable
    {
        yield 'unpublished content in review' => [WorkflowInterface::WORKFLOW_PLACE_REVIEW, 'workflow_transition.request_for_review'];
        yield 'draft of published content in review' => [WorkflowInterface::WORKFLOW_PLACE_REVIEW_DRAFT, 'workflow_transition.request_for_review_draft'];
    }

    public function testDispatchesValidatedRightAwayInsteadOfCollectingIt(): void
    {
        $article = $this->prophesize(ArticleInterface::class)->reveal();
        $this->articleRepository->findOneBy(['uuid' => 'resource-1'], Argument::type('array'))->willReturn($article);

        $this->domainEventDispatcher->dispatch(Argument::that(
            static fn (object $event) => $event instanceof ArticleWorkflowTransitionRequestEvent
                && 'workflow_transition_request.validated' === $event->getEventType()
                && ['approved' => 1, 'rejected' => 2] === $event->getEventContext(),
        ))->shouldBeCalledOnce();
        $this->domainEventCollector->collect(Argument::any())->shouldNotBeCalled();

        $this->subscriber->onWorkflowTransitionRequestAction(new WorkflowTransitionRequestActionEvent(
            new WorkflowTransitionRequest(ArticleInterface::RESOURCE_KEY, 'resource-1', 'de', 'default', WorkflowTransitionRequestPlaceEnum::OPEN),
            WorkflowTransitionRequestActionEvent::VALIDATED,
            ['approved' => 1, 'rejected' => 2],
        ));
    }

    public function testIgnoresOtherResourceKeys(): void
    {
        $this->articleRepository->findOneBy(Argument::cetera())->shouldNotBeCalled();
        $this->domainEventCollector->collect(Argument::any())->shouldNotBeCalled();

        $this->subscriber->onWorkflowTransitionRequestAction(new WorkflowTransitionRequestActionEvent(
            new WorkflowTransitionRequest('other', 'resource-1', 'de', 'default', WorkflowTransitionRequestPlaceEnum::OPEN),
            WorkflowTransitionRequestActionEvent::APPROVED,
            [],
        ));
    }

    public function testCollectsNothingWhenTheContentIsGone(): void
    {
        $this->articleRepository->findOneBy(Argument::cetera())->willReturn(null);
        $this->domainEventCollector->collect(Argument::any())->shouldNotBeCalled();

        $this->subscriber->onWorkflowTransitionRequestAction(new WorkflowTransitionRequestActionEvent(
            new WorkflowTransitionRequest(ArticleInterface::RESOURCE_KEY, 'resource-1', 'de', 'default', WorkflowTransitionRequestPlaceEnum::OPEN),
            WorkflowTransitionRequestActionEvent::VALIDATED,
            ['approved' => 1, 'rejected' => 0],
        ));
    }
}
