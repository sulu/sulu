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

namespace Sulu\Webspace\Tests\Unit\Application\MessageHandler;

use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\WorkflowTransitionRequestCreator;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Sulu\Webspace\Application\Message\ApplyWorkflowTransitionWebspaceSettingsMessage;
use Sulu\Webspace\Application\MessageHandler\ApplyWorkflowTransitionWebspaceSettingsMessageHandler;
use Sulu\Webspace\Domain\Event\WebspaceSettingsWorkflowTransitionAppliedEvent;
use Sulu\Webspace\Domain\Model\WebspaceSettingsInterface;
use Sulu\Webspace\Domain\Repository\WebspaceSettingsRepositoryInterface;

#[CoversClass(ApplyWorkflowTransitionWebspaceSettingsMessageHandler::class)]
class ApplyWorkflowTransitionWebspaceSettingsMessageHandlerTest extends TestCase
{
    use ProphecyTrait;

    #[DataProvider('provideTransitions')]
    public function testCollectsTheAppliedEventForEveryOtherTransition(string $transition): void
    {
        $webspaceSettings = $this->createWebspaceSettings();

        $repository = $this->prophesize(WebspaceSettingsRepositoryInterface::class);
        $repository->getOneBy(Argument::cetera())->willReturn($webspaceSettings);

        $contentWorkflow = $this->prophesize(ContentWorkflowInterface::class);
        $contentWorkflow->apply($webspaceSettings, ['locale' => 'en'], $transition)->shouldBeCalledOnce();

        $creator = $this->prophesize(WorkflowTransitionRequestCreator::class);
        $creator->create(Argument::cetera())->shouldNotBeCalled();

        $collector = $this->prophesize(DomainEventCollectorInterface::class);
        $collector->collect(Argument::that(
            static fn (WebspaceSettingsWorkflowTransitionAppliedEvent $event): bool => $transition === $event->getWorkflowTransitionName(),
        ))->shouldBeCalledOnce();

        $handler = new ApplyWorkflowTransitionWebspaceSettingsMessageHandler($repository->reveal(), $contentWorkflow->reveal(), $collector->reveal(), $creator->reveal());

        $this->assertSame($webspaceSettings, $handler(new ApplyWorkflowTransitionWebspaceSettingsMessage(['webspaceKey' => 'sulu-io'], 'en', $transition)));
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
        $webspaceSettings = $this->createWebspaceSettings();

        $repository = $this->prophesize(WebspaceSettingsRepositoryInterface::class);
        $repository->getOneBy(Argument::cetera())->willReturn($webspaceSettings);

        $contentWorkflow = $this->prophesize(ContentWorkflowInterface::class);
        $contentWorkflow->apply(Argument::cetera())->shouldNotBeCalled();

        $creator = $this->prophesize(WorkflowTransitionRequestCreator::class);
        $creator->create($webspaceSettings, 'en')
            ->willReturn(new WorkflowTransitionRequest('webspace_settings', 'sulu-io', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED))
            ->shouldBeCalledOnce();

        $collector = $this->prophesize(DomainEventCollectorInterface::class);
        $collector->collect(Argument::cetera())->shouldNotBeCalled();

        $handler = new ApplyWorkflowTransitionWebspaceSettingsMessageHandler($repository->reveal(), $contentWorkflow->reveal(), $collector->reveal(), $creator->reveal());

        $this->assertSame($webspaceSettings, $handler(new ApplyWorkflowTransitionWebspaceSettingsMessage(['webspaceKey' => 'sulu-io'], 'en', $transition)));
    }

    /**
     * Without the admin there is no request that is submitted later, so the transition applies as before.
     */
    #[DataProvider('provideRequestsForReview')]
    public function testARequestForReviewAppliesTheTransitionWithoutTheAdmin(string $transition): void
    {
        $webspaceSettings = $this->createWebspaceSettings();

        $repository = $this->prophesize(WebspaceSettingsRepositoryInterface::class);
        $repository->getOneBy(Argument::cetera())->willReturn($webspaceSettings);

        $contentWorkflow = $this->prophesize(ContentWorkflowInterface::class);
        $contentWorkflow->apply($webspaceSettings, ['locale' => 'en'], $transition)->shouldBeCalledOnce();

        $collector = $this->prophesize(DomainEventCollectorInterface::class);
        $collector->collect(Argument::cetera())->shouldNotBeCalled();

        $handler = new ApplyWorkflowTransitionWebspaceSettingsMessageHandler($repository->reveal(), $contentWorkflow->reveal(), $collector->reveal(), null);
        $handler(new ApplyWorkflowTransitionWebspaceSettingsMessage(['webspaceKey' => 'sulu-io'], 'en', $transition));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRequestsForReview(): iterable
    {
        yield 'request for review' => [WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW];
        yield 'request for review of a draft' => [WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT];
    }

    private function createWebspaceSettings(): WebspaceSettingsInterface
    {
        $webspaceSettings = $this->prophesize(WebspaceSettingsInterface::class);
        $webspaceSettings->getDimensionContents()->willReturn(new ArrayCollection());

        return $webspaceSettings->reveal();
    }
}
