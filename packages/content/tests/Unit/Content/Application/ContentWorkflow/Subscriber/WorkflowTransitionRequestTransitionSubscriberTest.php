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

namespace Sulu\Content\Tests\Unit\Content\Application\ContentWorkflow\Subscriber;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Sulu\Content\Application\ContentWorkflow\Subscriber\WorkflowTransitionRequestTransitionSubscriber;
use Sulu\Content\Application\WorkflowTransitionRequest\ActiveWorkflowTransitionRequestProviderInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\Example;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\ExampleDimensionContent;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;

#[CoversClass(WorkflowTransitionRequestTransitionSubscriber::class)]
class WorkflowTransitionRequestTransitionSubscriberTest extends TestCase
{
    use ProphecyTrait;

    public function testGetSubscribedEvents(): void
    {
        $this->assertSame(
            [
                'workflow.content_workflow.guard.' . WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW => 'onRequestForReview',
                'workflow.content_workflow.guard.' . WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT => 'onRequestForReview',
            ],
            WorkflowTransitionRequestTransitionSubscriber::getSubscribedEvents(),
        );
    }

    public function testPassesWhenARequestInCreatedExists(): void
    {
        $event = $this->createGuardEvent();

        $this->createSubscriber(new WorkflowTransitionRequest('examples', '1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED))->onRequestForReview($event);

        $this->assertFalse($event->isBlocked());
    }

    public function testBlocksWithoutARequest(): void
    {
        $event = $this->createGuardEvent();

        $this->createSubscriber(null)->onRequestForReview($event);

        $this->assertTrue($event->isBlocked());
        $messages = \array_map(
            static fn ($blocker) => $blocker->getMessage(),
            \iterator_to_array($event->getTransitionBlockerList()),
        );
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('"examples" "1" in locale "en"', \reset($messages));
    }

    public function testBlocksWhenTheRequestIsOpen(): void
    {
        $open = new WorkflowTransitionRequest('examples', '1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::OPEN);
        $event = $this->createGuardEvent();

        $this->createSubscriber($open)->onRequestForReview($event);

        $this->assertTrue($event->isBlocked());
    }

    public function testIgnoresForeignSubjects(): void
    {
        $provider = $this->prophesize(ActiveWorkflowTransitionRequestProviderInterface::class);
        $provider->findForContent(Argument::cetera())->shouldNotBeCalled();

        $event = new GuardEvent(new \stdClass(), new Marking(), new Transition('request_for_review', 'a', 'b'));
        (new WorkflowTransitionRequestTransitionSubscriber($provider->reveal()))->onRequestForReview($event);

        $this->assertFalse($event->isBlocked());
    }

    private function createSubscriber(?WorkflowTransitionRequest $active): WorkflowTransitionRequestTransitionSubscriber
    {
        $provider = $this->prophesize(ActiveWorkflowTransitionRequestProviderInterface::class);
        $provider->findForContent(Argument::any())->willReturn($active);

        return new WorkflowTransitionRequestTransitionSubscriber($provider->reveal());
    }

    /**
     * @return GuardEvent<ExampleDimensionContent>
     */
    private function createGuardEvent(): GuardEvent
    {
        $example = new Example();
        (new \ReflectionClass($example))->getProperty('id')->setValue($example, '1');

        $dimensionContent = new ExampleDimensionContent($example);
        $dimensionContent->setLocale('en');

        return new GuardEvent($dimensionContent, new Marking(), new Transition('request_for_review', 'unpublished', 'review'));
    }
}
