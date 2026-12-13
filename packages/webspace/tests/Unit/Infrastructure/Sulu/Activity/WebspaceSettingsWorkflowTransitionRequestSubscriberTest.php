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

namespace Sulu\Webspace\Tests\Unit\Infrastructure\Sulu\Activity;

use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Bundle\ActivityBundle\Application\Dispatcher\DomainEventDispatcherInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestActionEvent;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Sulu\Webspace\Domain\Event\WebspaceSettingsWorkflowTransitionAppliedEvent;
use Sulu\Webspace\Domain\Event\WebspaceSettingsWorkflowTransitionRequestEvent;
use Sulu\Webspace\Domain\Model\WebspaceSettingsDimensionContentInterface;
use Sulu\Webspace\Domain\Model\WebspaceSettingsInterface;
use Sulu\Webspace\Domain\Repository\WebspaceSettingsRepositoryInterface;
use Sulu\Webspace\Infrastructure\Sulu\Activity\WebspaceSettingsWorkflowTransitionRequestSubscriber;

#[CoversClass(WebspaceSettingsWorkflowTransitionRequestSubscriber::class)]
class WebspaceSettingsWorkflowTransitionRequestSubscriberTest extends TestCase
{
    use ProphecyTrait;

    /**
     * @var ObjectProphecy<WebspaceSettingsRepositoryInterface>
     */
    private ObjectProphecy $webspaceSettingsRepository;

    /**
     * @var ObjectProphecy<DomainEventCollectorInterface>
     */
    private ObjectProphecy $domainEventCollector;

    /**
     * @var ObjectProphecy<DomainEventDispatcherInterface>
     */
    private ObjectProphecy $domainEventDispatcher;

    private WebspaceSettingsWorkflowTransitionRequestSubscriber $subscriber;

    protected function setUp(): void
    {
        $this->webspaceSettingsRepository = $this->prophesize(WebspaceSettingsRepositoryInterface::class);
        $this->domainEventCollector = $this->prophesize(DomainEventCollectorInterface::class);
        $this->domainEventDispatcher = $this->prophesize(DomainEventDispatcherInterface::class);

        $this->subscriber = new WebspaceSettingsWorkflowTransitionRequestSubscriber(
            $this->webspaceSettingsRepository->reveal(),
            $this->domainEventCollector->reveal(),
            $this->domainEventDispatcher->reveal(),
        );
    }

    public function testSubscribesToTheActionEvent(): void
    {
        $this->assertArrayHasKey(WorkflowTransitionRequestActionEvent::class, WebspaceSettingsWorkflowTransitionRequestSubscriber::getSubscribedEvents());
    }

    public function testCollectsTheDomainEventForItsResourceKey(): void
    {
        $webspaceSettings = $this->createWebspaceSettings();
        $this->webspaceSettingsRepository->findOneBy(['webspaceKey' => 'resource-1'], Argument::type('array'))->willReturn($webspaceSettings);

        $this->domainEventCollector->collect(Argument::that(
            static fn (object $event) => $event instanceof WebspaceSettingsWorkflowTransitionRequestEvent
                && 'resource-1' === $event->getResourceWebspaceKey()
                && 'workflow_transition_request.approved' === $event->getEventType()
                && 'de' === $event->getResourceLocale()
                && ['comment' => 'Fine'] === $event->getEventContext(),
        ))->shouldBeCalledOnce();

        $this->subscriber->onWorkflowTransitionRequestAction(new WorkflowTransitionRequestActionEvent(
            new WorkflowTransitionRequest(WebspaceSettingsInterface::RESOURCE_KEY, 'resource-1', 'de', 'default', WorkflowTransitionRequestPlaceEnum::OPEN),
            WorkflowTransitionRequestActionEvent::APPROVED,
            ['comment' => 'Fine'],
        ));
    }

    #[DataProvider('provideSubmittedPlaces')]
    public function testLogsTheTransitionThatCreatedTheRequestWhenItIsSubmitted(string $workflowPlace, string $expectedType): void
    {
        $dimensionContent = $this->prophesize(WebspaceSettingsDimensionContentInterface::class);
        $dimensionContent->getStage()->willReturn(DimensionContentInterface::STAGE_DRAFT);
        $dimensionContent->getLocale()->willReturn('de');
        $dimensionContent->getWorkflowPlace()->willReturn($workflowPlace);

        $webspaceSettings = $this->prophesize(WebspaceSettingsInterface::class);
        $webspaceSettings->getWebspaceKey()->willReturn('resource-1');
        $webspaceSettings->getDimensionContents()->willReturn(new ArrayCollection([$dimensionContent->reveal()]));
        $webspaceSettings = $webspaceSettings->reveal();
        $this->webspaceSettingsRepository->findOneBy(['webspaceKey' => 'resource-1'], Argument::type('array'))->willReturn($webspaceSettings);

        $this->domainEventCollector->collect(Argument::that(
            static fn (object $event) => $event instanceof WebspaceSettingsWorkflowTransitionAppliedEvent
                && 'resource-1' === $event->getResourceWebspaceKey()
                && $expectedType === $event->getEventType()
                && 'de' === $event->getResourceLocale(),
        ))->shouldBeCalledOnce();
        $this->domainEventDispatcher->dispatch(Argument::any())->shouldNotBeCalled();

        $this->subscriber->onWorkflowTransitionRequestAction(new WorkflowTransitionRequestActionEvent(
            new WorkflowTransitionRequest(WebspaceSettingsInterface::RESOURCE_KEY, 'resource-1', 'de', 'default', WorkflowTransitionRequestPlaceEnum::OPEN),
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
        $webspaceSettings = $this->createWebspaceSettings();
        $this->webspaceSettingsRepository->findOneBy(['webspaceKey' => 'resource-1'], Argument::type('array'))->willReturn($webspaceSettings);

        $this->domainEventDispatcher->dispatch(Argument::that(
            static fn (object $event) => $event instanceof WebspaceSettingsWorkflowTransitionRequestEvent
                && 'workflow_transition_request.validated' === $event->getEventType()
                && ['approved' => 1, 'rejected' => 2] === $event->getEventContext(),
        ))->shouldBeCalledOnce();
        $this->domainEventCollector->collect(Argument::any())->shouldNotBeCalled();

        $this->subscriber->onWorkflowTransitionRequestAction(new WorkflowTransitionRequestActionEvent(
            new WorkflowTransitionRequest(WebspaceSettingsInterface::RESOURCE_KEY, 'resource-1', 'de', 'default', WorkflowTransitionRequestPlaceEnum::OPEN),
            WorkflowTransitionRequestActionEvent::VALIDATED,
            ['approved' => 1, 'rejected' => 2],
        ));
    }

    public function testIgnoresOtherResourceKeys(): void
    {
        $this->webspaceSettingsRepository->findOneBy(Argument::cetera())->shouldNotBeCalled();
        $this->domainEventCollector->collect(Argument::any())->shouldNotBeCalled();

        $this->subscriber->onWorkflowTransitionRequestAction(new WorkflowTransitionRequestActionEvent(
            new WorkflowTransitionRequest('other', 'resource-1', 'de', 'default', WorkflowTransitionRequestPlaceEnum::OPEN),
            WorkflowTransitionRequestActionEvent::APPROVED,
            [],
        ));
    }

    public function testCollectsNothingWhenTheContentIsGone(): void
    {
        $this->webspaceSettingsRepository->findOneBy(Argument::cetera())->willReturn(null);
        $this->domainEventCollector->collect(Argument::any())->shouldNotBeCalled();

        $this->subscriber->onWorkflowTransitionRequestAction(new WorkflowTransitionRequestActionEvent(
            new WorkflowTransitionRequest(WebspaceSettingsInterface::RESOURCE_KEY, 'resource-1', 'de', 'default', WorkflowTransitionRequestPlaceEnum::OPEN),
            WorkflowTransitionRequestActionEvent::VALIDATED,
            ['approved' => 1, 'rejected' => 0],
        ));
    }

    private function createWebspaceSettings(): WebspaceSettingsInterface
    {
        $webspaceSettings = $this->prophesize(WebspaceSettingsInterface::class);
        $webspaceSettings->getWebspaceKey()->willReturn('resource-1');

        return $webspaceSettings->reveal();
    }
}
