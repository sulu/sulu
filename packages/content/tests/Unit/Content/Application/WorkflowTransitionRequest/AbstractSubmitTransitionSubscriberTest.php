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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Sulu\Content\Application\ContentMetadataInspector\ContentMetadataInspectorInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\AbstractSubmitTransitionSubscriber;
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestSubmittingEvent;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestNotCreatedException;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestPreValidationFailedException;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\Example;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\ExampleDimensionContent;

#[CoversClass(AbstractSubmitTransitionSubscriber::class)]
class AbstractSubmitTransitionSubscriberTest extends TestCase
{
    use ProphecyTrait;

    public function testGetSubscribedEventsRunsAheadOfTheListenersOfBundles(): void
    {
        $this->assertSame(
            [WorkflowTransitionRequestSubmittingEvent::class => ['onSubmitting', 100]],
            AbstractSubmitTransitionSubscriber::getSubscribedEvents(),
        );
    }

    #[DataProvider('providePlaces')]
    public function testAppliesTheTransitionOfThePlaceToTheEntityWithAllItsDimensions(string $place, string $transition): void
    {
        $example = new Example();
        $draft = $this->addDimensionContent($example, DimensionContentInterface::STAGE_DRAFT, 'en', $place);
        $this->addDimensionContent($example, DimensionContentInterface::STAGE_DRAFT, null);
        $this->addDimensionContent($example, DimensionContentInterface::STAGE_LIVE, 'en');

        $contentWorkflow = $this->prophesize(ContentWorkflowInterface::class);
        $contentWorkflow->apply($example, ['locale' => 'en'], $transition)->shouldBeCalledOnce()->willReturn($draft);

        $subscriber = $this->createSubscriber($contentWorkflow->reveal(), $example);
        $subscriber->onSubmitting($this->createEvent('examples', 'en'));

        $this->assertSame([['1', ['en']]], $subscriber->loaded);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function providePlaces(): iterable
    {
        yield 'unpublished' => [WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED, WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW];
        yield 'draft' => [WorkflowInterface::WORKFLOW_PLACE_DRAFT, WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT];
    }

    #[DataProvider('provideForeignPlaces')]
    public function testARequestWhoseContentChangedItsPlaceCannotBeSubmitted(string $place): void
    {
        $example = new Example();
        $this->addDimensionContent($example, DimensionContentInterface::STAGE_DRAFT, 'en', $place);

        $contentWorkflow = $this->prophesize(ContentWorkflowInterface::class);
        $contentWorkflow->apply(Argument::cetera())->shouldNotBeCalled();

        $subscriber = $this->createSubscriber($contentWorkflow->reveal(), $example);

        $this->expectException(WorkflowTransitionRequestNotCreatedException::class);

        $subscriber->onSubmitting($this->createEvent('examples', 'en'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideForeignPlaces(): iterable
    {
        yield 'published' => [WorkflowInterface::WORKFLOW_PLACE_PUBLISHED];
        yield 'review' => [WorkflowInterface::WORKFLOW_PLACE_REVIEW];
        yield 'review draft' => [WorkflowInterface::WORKFLOW_PLACE_REVIEW_DRAFT];
    }

    public function testLeavesAnotherResourceToItsOwnSubscriber(): void
    {
        $contentWorkflow = $this->prophesize(ContentWorkflowInterface::class);
        $contentWorkflow->apply(Argument::cetera())->shouldNotBeCalled();

        $subscriber = $this->createSubscriber($contentWorkflow->reveal(), new Example());
        $subscriber->onSubmitting($this->createEvent('pages', 'en'));

        $this->assertSame([], $subscriber->loaded);
    }

    public function testARequestForContentThatIsGoneCannotBeSubmitted(): void
    {
        $contentWorkflow = $this->prophesize(ContentWorkflowInterface::class);
        $contentWorkflow->apply(Argument::cetera())->shouldNotBeCalled();

        $subscriber = $this->createSubscriber($contentWorkflow->reveal(), null);

        $this->expectException(WorkflowTransitionRequestNotCreatedException::class);

        $subscriber->onSubmitting($this->createEvent('examples', 'en'));
    }

    public function testARequestWithoutADraftOfTheLocaleCannotBeSubmitted(): void
    {
        $example = new Example();
        $this->addDimensionContent($example, DimensionContentInterface::STAGE_DRAFT, 'de');

        $contentWorkflow = $this->prophesize(ContentWorkflowInterface::class);
        $contentWorkflow->apply(Argument::cetera())->shouldNotBeCalled();

        $subscriber = $this->createSubscriber($contentWorkflow->reveal(), $example);

        $this->expectException(WorkflowTransitionRequestNotCreatedException::class);

        $subscriber->onSubmitting($this->createEvent('examples', 'en'));
    }

    public function testARedCheckPassesTheExceptionOn(): void
    {
        $example = new Example();
        $this->addDimensionContent($example, DimensionContentInterface::STAGE_DRAFT, 'en', WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED);

        $contentWorkflow = $this->prophesize(ContentWorkflowInterface::class);
        $contentWorkflow->apply(Argument::cetera())->willThrow(new WorkflowTransitionRequestPreValidationFailedException([], '1'));

        $subscriber = $this->createSubscriber($contentWorkflow->reveal(), $example);

        $this->expectException(WorkflowTransitionRequestPreValidationFailedException::class);

        $subscriber->onSubmitting($this->createEvent('examples', 'en'));
    }

    private function addDimensionContent(Example $example, string $stage, ?string $locale, ?string $place = null): ExampleDimensionContent
    {
        $dimensionContent = new ExampleDimensionContent($example);
        $dimensionContent->setStage($stage);
        $dimensionContent->setLocale($locale);
        $dimensionContent->setWorkflowPlace($place);
        $example->addDimensionContent($dimensionContent);

        return $dimensionContent;
    }

    private function createEvent(string $resourceKey, string $locale): WorkflowTransitionRequestSubmittingEvent
    {
        return new WorkflowTransitionRequestSubmittingEvent(
            new WorkflowTransitionRequest($resourceKey, '1', $locale, 'default', WorkflowTransitionRequestPlaceEnum::CREATED),
            [],
        );
    }

    private function createSubscriber(ContentWorkflowInterface $contentWorkflow, ?Example $example): RecordingSubmitTransitionSubscriber
    {
        $inspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $inspector->getDimensionContentClass(Example::class)->willReturn(ExampleDimensionContent::class);

        return new RecordingSubmitTransitionSubscriber($contentWorkflow, $inspector->reveal(), $example);
    }
}
