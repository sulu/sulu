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
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Sulu\Content\Application\ContentMetadataInspector\ContentMetadataInspectorInterface;
use Sulu\Content\Application\RequestWorkflow\PreValidator\PreValidationCheckerInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\AbstractSubmitPreValidationSubscriber;
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestSubmittingEvent;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestPreValidationFailedException;
use Sulu\Content\Domain\Model\DimensionContentCollectionInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\Example;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\ExampleDimensionContent;

#[CoversClass(AbstractSubmitPreValidationSubscriber::class)]
class AbstractSubmitPreValidationSubscriberTest extends TestCase
{
    use ProphecyTrait;

    public function testGetSubscribedEventsRunsAheadOfTheListenersOfBundles(): void
    {
        $this->assertSame(
            [WorkflowTransitionRequestSubmittingEvent::class => ['onSubmitting', 100]],
            AbstractSubmitPreValidationSubscriber::getSubscribedEvents(),
        );
    }

    public function testChecksTheDraftOfTheLocaleWithAllItsDimensions(): void
    {
        $example = new Example();
        $draft = $this->addDimensionContent($example, DimensionContentInterface::STAGE_DRAFT, 'en');
        $this->addDimensionContent($example, DimensionContentInterface::STAGE_DRAFT, null);
        $this->addDimensionContent($example, DimensionContentInterface::STAGE_LIVE, 'en');

        $checker = $this->prophesize(PreValidationCheckerInterface::class);
        $checker->check($draft, Argument::type(DimensionContentCollectionInterface::class))->shouldBeCalledOnce();

        $subscriber = $this->createSubscriber($checker->reveal(), $example);
        $subscriber->onSubmitting($this->createEvent('examples', 'en'));

        $this->assertSame([['1', ['en']]], $subscriber->loaded);
    }

    public function testLeavesAnotherResourceToItsOwnSubscriber(): void
    {
        $checker = $this->prophesize(PreValidationCheckerInterface::class);
        $checker->check(Argument::cetera())->shouldNotBeCalled();

        $subscriber = $this->createSubscriber($checker->reveal(), new Example());
        $subscriber->onSubmitting($this->createEvent('pages', 'en'));

        $this->assertSame([], $subscriber->loaded);
    }

    public function testChecksNothingForContentThatIsGone(): void
    {
        $checker = $this->prophesize(PreValidationCheckerInterface::class);
        $checker->check(Argument::cetera())->shouldNotBeCalled();

        $subscriber = $this->createSubscriber($checker->reveal(), null);
        $subscriber->onSubmitting($this->createEvent('examples', 'en'));
    }

    public function testChecksNothingWithoutADraftOfTheLocale(): void
    {
        $example = new Example();
        $this->addDimensionContent($example, DimensionContentInterface::STAGE_DRAFT, 'de');

        $checker = $this->prophesize(PreValidationCheckerInterface::class);
        $checker->check(Argument::cetera())->shouldNotBeCalled();

        $subscriber = $this->createSubscriber($checker->reveal(), $example);
        $subscriber->onSubmitting($this->createEvent('examples', 'en'));
    }

    public function testARedCheckPassesTheExceptionOn(): void
    {
        $example = new Example();
        $draft = $this->addDimensionContent($example, DimensionContentInterface::STAGE_DRAFT, 'en');

        $checker = $this->prophesize(PreValidationCheckerInterface::class);
        $checker->check($draft, Argument::cetera())->willThrow(new WorkflowTransitionRequestPreValidationFailedException([], '1'));

        $subscriber = $this->createSubscriber($checker->reveal(), $example);

        $this->expectException(WorkflowTransitionRequestPreValidationFailedException::class);

        $subscriber->onSubmitting($this->createEvent('examples', 'en'));
    }

    private function addDimensionContent(Example $example, string $stage, ?string $locale): ExampleDimensionContent
    {
        $dimensionContent = new ExampleDimensionContent($example);
        $dimensionContent->setStage($stage);
        $dimensionContent->setLocale($locale);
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

    private function createSubscriber(PreValidationCheckerInterface $checker, ?Example $example): RecordingSubmitPreValidationSubscriber
    {
        $inspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $inspector->getDimensionContentClass(Example::class)->willReturn(ExampleDimensionContent::class);

        return new RecordingSubmitPreValidationSubscriber($checker, $inspector->reveal(), $example);
    }
}
