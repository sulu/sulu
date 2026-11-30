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

namespace Sulu\Content\Tests\Unit\Content\Application\ContentWorkflow;

use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Content\Application\ContentMerger\ContentMergerInterface;
use Sulu\Content\Application\ContentMetadataInspector\ContentMetadataInspectorInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflow;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Application\RequestWorkflow\PreValidator\PreValidationRunner;
use Sulu\Content\Application\RequestWorkflow\PreValidator\PreValidationRunnerInterface;
use Sulu\Content\Application\RequestWorkflow\RequestWorkflowResolverInterface;
use Sulu\Content\Domain\Exception\ContentNotFoundException;
use Sulu\Content\Domain\Exception\UnavailableContentTransitionException;
use Sulu\Content\Domain\Exception\UnknownContentTransitionException;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestPreValidationFailedException;
use Sulu\Content\Domain\Model\ContentRichEntityInterface;
use Sulu\Content\Domain\Model\DimensionContentCollection;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\ExampleDimensionContent;
use Sulu\Content\Tests\Unit\Mocks\DimensionContentMockWrapperTrait;
use Sulu\Content\Tests\Unit\Mocks\MockWrapper;
use Sulu\Content\Tests\Unit\Mocks\WorkflowMockWrapperTrait;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;

class ContentWorkflowTest extends TestCase
{
    use ProphecyTrait;

    protected function createContentWorkflowInstance(
        ContentMetadataInspectorInterface $contentMetadataInspector,
        ContentMergerInterface $contentMerger
    ): ContentWorkflowInterface {
        return new ContentWorkflow(
            $contentMetadataInspector,
            $contentMerger
        );
    }

    /**
     * @template T of DimensionContentInterface&WorkflowInterface
     *
     * @param ObjectProphecy<T> $templateMock
     *
     * @return T
     */
    protected function wrapWorkflowMock(ObjectProphecy $templateMock): WorkflowInterface
    {
        return new class($templateMock) extends MockWrapper implements // @phpstan-ignore-line
            DimensionContentInterface,
            WorkflowInterface {
            use DimensionContentMockWrapperTrait;
            use WorkflowMockWrapperTrait;

            /**
             * @var T
             */
            protected $instance;

            public static function getWorkflowName(): string
            {
                return 'content_workflow';
            }
        };
    }

    public function testTransitionNoWorkflowInterface(): void
    {
        $this->expectException(\RuntimeException::class);

        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMerger = $this->prophesize(ContentMergerInterface::class);

        $contentWorkflow = $this->createContentWorkflowInstance(
            $contentMetadataInspector->reveal(),
            $contentMerger->reveal()
        );

        $dimensionAttributes = ['locale' => 'de', 'stage' => 'draft'];

        $dimensionContent1 = $this->prophesize(DimensionContentInterface::class);
        $dimensionContent1->getStage()->willReturn('draft');
        $dimensionContent1->getLocale()->willReturn(null);
        $dimensionContent2 = $this->prophesize(DimensionContentInterface::class);
        $dimensionContent1->getStage()->willReturn('draft');
        $dimensionContent1->getLocale()->willReturn('de');
        $dimensionContent1->getVersion()->willReturn(DimensionContentInterface::CURRENT_VERSION);

        $this->expectExceptionMessage(\sprintf(
            'Expected "%s" but "%s" given.',
            WorkflowInterface::class,
            \get_class($dimensionContent2->reveal()))
        );

        $dimensionContents = new ArrayCollection([
            $dimensionContent1->reveal(),
            $dimensionContent2->reveal(),
        ]);

        $contentRichEntity = $this->prophesize(ContentRichEntityInterface::class);
        $contentRichEntity->getDimensionContents()->willReturn($dimensionContents);

        $contentMetadataInspector->getDimensionContentClass($contentRichEntity->reveal()::class)
            ->willReturn(ExampleDimensionContent::class);

        $contentWorkflow->apply(
            $contentRichEntity->reveal(),
            $dimensionAttributes,
            'request_for_review'
        );
    }

    public function testTransitionNoLocalizedDimensionContent(): void
    {
        $this->expectException(ContentNotFoundException::class);

        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMerger = $this->prophesize(ContentMergerInterface::class);

        $contentWorkflow = $this->createContentWorkflowInstance(
            $contentMetadataInspector->reveal(),
            $contentMerger->reveal()
        );

        $dimensionAttributes = ['locale' => 'de', 'stage' => 'draft'];

        $dimensionContent1 = $this->prophesize(DimensionContentInterface::class);
        $dimensionContent1->getLocale()->willReturn(null);
        $dimensionContent1->getStage()->willReturn('draft');

        $dimensionContents = new ArrayCollection([
            $dimensionContent1->reveal(),
        ]);

        $contentRichEntity = $this->prophesize(ContentRichEntityInterface::class);
        $contentRichEntity->getDimensionContents()->willReturn($dimensionContents);
        $contentRichEntity->getId()->willReturn('test-id');

        $contentMetadataInspector->getDimensionContentClass($contentRichEntity->reveal()::class)
            ->willReturn(ExampleDimensionContent::class);

        $contentWorkflow->apply(
            $contentRichEntity->reveal(),
            $dimensionAttributes,
            'request_for_review'
        );
    }

    public function testNotExistTransition(): void
    {
        $this->expectException(UnknownContentTransitionException::class);
        $this->expectExceptionMessage(
            'Transition "not-exist-transition" is not defined for workflow "content_workflow".'
        );

        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMerger = $this->prophesize(ContentMergerInterface::class);

        $contentWorkflow = $this->createContentWorkflowInstance(
            $contentMetadataInspector->reveal(),
            $contentMerger->reveal()
        );

        $dimensionAttributes = ['locale' => 'de', 'stage' => 'draft'];

        $dimensionContent1 = $this->prophesize(DimensionContentInterface::class);
        $dimensionContent1->willImplement(WorkflowInterface::class);
        $dimensionContent1->getLocale()->willReturn(null);
        $dimensionContent1->getStage()->willReturn('draft');
        $dimensionContent1->getVersion()->willReturn(DimensionContentInterface::CURRENT_VERSION);

        $dimensionContent2 = $this->prophesize(DimensionContentInterface::class);
        $dimensionContent2->willImplement(WorkflowInterface::class);
        $dimensionContent2->getLocale()->willReturn('de');
        $dimensionContent2->getStage()->willReturn('draft');
        $dimensionContent2->getVersion()->willReturn(DimensionContentInterface::CURRENT_VERSION);

        $dimensionContent2->getWorkflowPlace()
            ->willReturn('unpublished')
            ->shouldBeCalled();

        $dimensionContents = new ArrayCollection([
            $this->wrapWorkflowMock($dimensionContent1),
            $this->wrapWorkflowMock($dimensionContent2),
        ]);

        $contentRichEntity = $this->prophesize(ContentRichEntityInterface::class);
        $contentRichEntity->getDimensionContents()->willReturn($dimensionContents);

        $contentMetadataInspector->getDimensionContentClass($contentRichEntity->reveal()::class)
            ->willReturn(ExampleDimensionContent::class);

        $contentWorkflow->apply(
            $contentRichEntity->reveal(),
            $dimensionAttributes,
            'not-exist-transition'
        );
    }

    public function testPreValidateRunsThePreValidatorsWithoutApplyingTheTransition(): void
    {
        $runner = $this->prophesize(PreValidationRunnerInterface::class);
        $runner->run(Argument::type(DimensionContentInterface::class), Argument::type(DimensionContentCollection::class))
            ->shouldBeCalledTimes(1);

        [$contentWorkflow, $contentRichEntity] = $this->createPreValidateSetup('unpublished', $runner->reveal());

        $contentWorkflow->preValidate($contentRichEntity, ['locale' => 'de', 'stage' => 'draft'], 'request_for_review');
    }

    public function testPreValidateThrowsWhatThePreValidatorsThrow(): void
    {
        $this->expectException(WorkflowTransitionRequestPreValidationFailedException::class);

        $runner = $this->prophesize(PreValidationRunnerInterface::class);
        $runner->run(Argument::cetera())->willThrow(new WorkflowTransitionRequestPreValidationFailedException([
            ['key' => 'seo_required', 'passed' => false, 'messages' => []],
        ]));

        [$contentWorkflow, $contentRichEntity] = $this->createPreValidateSetup('unpublished', $runner->reveal());

        $contentWorkflow->preValidate($contentRichEntity, ['locale' => 'de', 'stage' => 'draft'], 'request_for_review');
    }

    /**
     * The pre-validators belong to the transition, so content that could not take it gets no verdict on its fields.
     */
    public function testPreValidateRefusesATransitionThePlaceDoesNotAllow(): void
    {
        $this->expectException(UnavailableContentTransitionException::class);

        $runner = $this->prophesize(PreValidationRunnerInterface::class);
        $runner->run(Argument::cetera())->shouldNotBeCalled();

        [$contentWorkflow, $contentRichEntity] = $this->createPreValidateSetup('review', $runner->reveal());

        $contentWorkflow->preValidate($contentRichEntity, ['locale' => 'de', 'stage' => 'draft'], 'request_for_review');
    }

    public function testPreValidateReportsTheReasonOfAGuard(): void
    {
        $this->expectException(AccessDeniedException::class);

        $runner = $this->prophesize(PreValidationRunnerInterface::class);
        $runner->run(Argument::cetera())->shouldNotBeCalled();

        $eventDispatcher = new EventDispatcher();
        $eventDispatcher->addListener('workflow.content_workflow.guard.publish', static function(GuardEvent $event): void {
            $event->addTransitionBlocker(new TransitionBlocker(
                'No live permission.',
                ContentWorkflowInterface::BLOCKER_CODE_EXCEPTION,
                [ContentWorkflowInterface::BLOCKER_EXCEPTION_PARAMETER => new AccessDeniedException('No live permission.')],
            ));
        });

        [$contentWorkflow, $contentRichEntity] = $this->createPreValidateSetup('unpublished', $runner->reveal(), $eventDispatcher);

        $contentWorkflow->preValidate($contentRichEntity, ['locale' => 'de', 'stage' => 'draft'], 'publish');
    }

    public function testPreValidateWithAnUnknownTransition(): void
    {
        $this->expectException(UnknownContentTransitionException::class);

        [$contentWorkflow, $contentRichEntity] = $this->createPreValidateSetup('unpublished', $this->prophesize(PreValidationRunnerInterface::class)->reveal());

        $contentWorkflow->preValidate($contentRichEntity, ['locale' => 'de', 'stage' => 'draft'], 'not-exist-transition');
    }

    /**
     * The place and the guards refuse a transition without a runner too.
     */
    public function testPreValidateWithoutARunnerStillRefusesATransitionThePlaceDoesNotAllow(): void
    {
        $this->expectException(UnavailableContentTransitionException::class);

        [$contentWorkflow, $contentRichEntity] = $this->createPreValidateSetup('review', null);

        $contentWorkflow->preValidate($contentRichEntity, ['locale' => 'de', 'stage' => 'draft'], 'request_for_review');
    }

    public function testPreValidateWithoutARunnerChecksNothingElse(): void
    {
        [$contentWorkflow, $contentRichEntity] = $this->createPreValidateSetup('unpublished', null);

        $contentWorkflow->preValidate($contentRichEntity, ['locale' => 'de', 'stage' => 'draft'], 'request_for_review');
    }

    /**
     * A command or a consumer has no signed-in editor. The transition skips the pre-validators then,
     * so the check must not report what `apply()` would let through.
     */
    public function testPreValidateWithoutAnAuthenticatedUserRunsNoPreValidator(): void
    {
        $resolver = $this->prophesize(RequestWorkflowResolverInterface::class);
        $resolver->resolveForContent(Argument::any())->shouldNotBeCalled();

        $tokenStorage = $this->prophesize(TokenStorageInterface::class);
        $tokenStorage->getToken()->willReturn(null);

        $runner = new PreValidationRunner($tokenStorage->reveal(), $resolver->reveal(), $this->prophesize(ContentMergerInterface::class)->reveal());

        [$contentWorkflow, $contentRichEntity] = $this->createPreValidateSetup('unpublished', $runner);

        $contentWorkflow->preValidate($contentRichEntity, ['locale' => 'de', 'stage' => 'draft'], 'request_for_review');
    }

    /**
     * Applying these transitions does not run the pre-validators, so the check must not run them either.
     */
    #[DataProvider('transitionsWithoutPreValidationProvider')]
    public function testPreValidateRunsNoPreValidatorForATransitionThatSkipsThem(string $place, string $transitionName): void
    {
        $runner = $this->prophesize(PreValidationRunnerInterface::class);
        $runner->run(Argument::cetera())->shouldNotBeCalled();

        [$contentWorkflow, $contentRichEntity] = $this->createPreValidateSetup($place, $runner->reveal());

        $contentWorkflow->preValidate($contentRichEntity, ['locale' => 'de', 'stage' => 'draft'], $transitionName);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function transitionsWithoutPreValidationProvider(): iterable
    {
        yield 'edit' => ['published', 'edit'];
        yield 'unpublish' => ['published', 'unpublish'];
        yield 'reject' => ['review', 'reject'];
        yield 'cancel_review' => ['review', 'cancel_review'];
    }

    /**
     * Symfony writes the initial place into content that has none. A check must leave the entity as it was.
     */
    public function testPreValidateLeavesAnEmptyWorkflowPlaceEmpty(): void
    {
        $runner = $this->prophesize(PreValidationRunnerInterface::class);
        $runner->run(Argument::cetera())->shouldBeCalledTimes(1);

        $currentPlace = null;
        [$contentWorkflow, $contentRichEntity] = $this->createPreValidateSetup(null, $runner->reveal(), null, $currentPlace);

        $contentWorkflow->preValidate($contentRichEntity, ['locale' => 'de', 'stage' => 'draft'], 'request_for_review');

        $this->assertNull($currentPlace);
    }

    public function testPreValidateLeavesAnEmptyWorkflowPlaceEmptyWhenAGuardRefuses(): void
    {
        $this->expectException(AccessDeniedException::class);

        $eventDispatcher = new EventDispatcher();
        $eventDispatcher->addListener('workflow.content_workflow.guard.publish', static function(GuardEvent $event): void {
            $event->addTransitionBlocker(new TransitionBlocker(
                'No live permission.',
                ContentWorkflowInterface::BLOCKER_CODE_EXCEPTION,
                [ContentWorkflowInterface::BLOCKER_EXCEPTION_PARAMETER => new AccessDeniedException('No live permission.')],
            ));
        });

        $currentPlace = null;

        try {
            [$contentWorkflow, $contentRichEntity] = $this->createPreValidateSetup(null, null, $eventDispatcher, $currentPlace);
            $contentWorkflow->preValidate($contentRichEntity, ['locale' => 'de', 'stage' => 'draft'], 'publish');
        } finally {
            $this->assertNull($currentPlace);
        }
    }

    /**
     * With a place the setter must not be called at all. Without one, the place is tracked in
     * `$currentPlace` so a test can see what is left on the entity.
     *
     * @return array{ContentWorkflowInterface, ContentRichEntityInterface<ExampleDimensionContent>}
     */
    private function createPreValidateSetup(?string $place, ?PreValidationRunnerInterface $runner, ?EventDispatcher $eventDispatcher = null, ?string &$currentPlace = null): array
    {
        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMerger = $this->prophesize(ContentMergerInterface::class);
        $contentMerger->merge(Argument::cetera())->shouldNotBeCalled();

        $contentWorkflow = new ContentWorkflow(
            $contentMetadataInspector->reveal(),
            $contentMerger->reveal(),
            null,
            $eventDispatcher,
            false,
            $runner,
        );

        $dimensionContent1 = $this->prophesize(DimensionContentInterface::class);
        $dimensionContent1->willImplement(WorkflowInterface::class);
        $dimensionContent1->getLocale()->willReturn(null);
        $dimensionContent1->getStage()->willReturn('draft');
        $dimensionContent1->getVersion()->willReturn(DimensionContentInterface::CURRENT_VERSION);

        $dimensionContent2 = $this->prophesize(DimensionContentInterface::class);
        $dimensionContent2->willImplement(WorkflowInterface::class);
        $dimensionContent2->getLocale()->willReturn('de');
        $dimensionContent2->getStage()->willReturn('draft');
        $dimensionContent2->getVersion()->willReturn(DimensionContentInterface::CURRENT_VERSION);
        if (null === $place) {
            $dimensionContent2->getWorkflowPlace()->will(static function() use (&$currentPlace): ?string {
                return $currentPlace;
            });
            $dimensionContent2->setWorkflowPlace(Argument::cetera())->will(static function(array $arguments) use (&$currentPlace): void {
                $currentPlace = $arguments[0];
            });
        } else {
            $dimensionContent2->getWorkflowPlace()->willReturn($place);
            $dimensionContent2->setWorkflowPlace(Argument::cetera())->shouldNotBeCalled();
        }

        $contentRichEntity = $this->prophesize(ContentRichEntityInterface::class);
        $contentRichEntity->getDimensionContents()->willReturn(new ArrayCollection([
            $this->wrapWorkflowMock($dimensionContent1),
            $this->wrapWorkflowMock($dimensionContent2),
        ]));

        $contentMetadataInspector->getDimensionContentClass($contentRichEntity->reveal()::class)
            ->willReturn(ExampleDimensionContent::class);

        return [$contentWorkflow, $contentRichEntity->reveal()];
    }

    #[DataProvider('transitionProvider')]
    public function testTransitions(
        string $currentPlace,
        string $transitionName,
        bool $isTransitionAllowed
    ): void {
        if (!$isTransitionAllowed) {
            $this->expectException(UnavailableContentTransitionException::class);
        }

        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMerger = $this->prophesize(ContentMergerInterface::class);

        $contentWorkflow = $this->createContentWorkflowInstance(
            $contentMetadataInspector->reveal(),
            $contentMerger->reveal()
        );

        $dimensionAttributes = ['locale' => 'de', 'stage' => 'draft'];

        $dimensionContent1 = $this->prophesize(DimensionContentInterface::class);
        $dimensionContent1->willImplement(WorkflowInterface::class);
        $dimensionContent1->getLocale()->willReturn(null);
        $dimensionContent1->getStage()->willReturn('draft');
        $dimensionContent1->getVersion()->willReturn(DimensionContentInterface::CURRENT_VERSION);

        $dimensionContent2 = $this->prophesize(DimensionContentInterface::class);
        $dimensionContent2->willImplement(WorkflowInterface::class);
        $dimensionContent2->getLocale()->willReturn('de');
        $dimensionContent2->getStage()->willReturn('draft');
        $dimensionContent2->getVersion()->willReturn(DimensionContentInterface::CURRENT_VERSION);

        $dimensionContent2->getWorkflowPlace()
            ->willReturn($currentPlace)
            ->shouldBeCalled();

        if ($isTransitionAllowed) {
            $dimensionContent2->setWorkflowPlace(Argument::any(), Argument::any())
                ->shouldBeCalled();
        }

        $dimensionContents = new ArrayCollection([
            $this->wrapWorkflowMock($dimensionContent1),
            $this->wrapWorkflowMock($dimensionContent2),
        ]);

        $contentRichEntity = $this->prophesize(ContentRichEntityInterface::class);
        $contentRichEntity->getDimensionContents()->willReturn($dimensionContents);

        $contentMetadataInspector->getDimensionContentClass($contentRichEntity->reveal()::class)
            ->willReturn(ExampleDimensionContent::class);

        $dimensionContentCollection = new DimensionContentCollection($dimensionContents, $dimensionAttributes, ExampleDimensionContent::class);

        $mergedDimensionContent = $this->prophesize(DimensionContentInterface::class);

        $contentMerger->merge(Argument::type(DimensionContentCollection::class))
            ->willReturn($mergedDimensionContent)
            ->shouldBeCalledTimes($isTransitionAllowed ? 1 : 0);

        $this->assertSame(
            $isTransitionAllowed ? $mergedDimensionContent->reveal() : null,
            $contentWorkflow->apply(
                $contentRichEntity->reveal(),
                $dimensionAttributes,
                $transitionName
            )
        );
    }

    /**
     * @return \Generator<mixed[]>
     */
    public static function transitionProvider(): \Generator
    {
        $places = [
            'unpublished' => [
                'request_for_review' => true,
                'reject' => false,
                'cancel_review' => false,
                'publish' => true,
                'unpublish' => false,
                'edit' => true,
                'remove_draft' => false,
                'request_for_review_draft' => false,
                'reject_draft' => false,
                'cancel_review_draft' => false,
            ],
            'review' => [
                'request_for_review' => false,
                'reject' => true,
                'cancel_review' => true,
                'publish' => true,
                'unpublish' => false,
                'edit' => true,
                'remove_draft' => false,
                'request_for_review_draft' => false,
                'reject_draft' => false,
                'cancel_review_draft' => false,
            ],
            'published' => [
                'request_for_review' => false,
                'reject' => false,
                'cancel_review' => false,
                'publish' => true,
                'unpublish' => true,
                'edit' => true,
                'remove_draft' => false,
                'request_for_review_draft' => false,
                'reject_draft' => false,
                'cancel_review_draft' => false,
            ],
            'draft' => [
                'request_for_review' => false,
                'reject' => false,
                'cancel_review' => false,
                'publish' => true,
                'unpublish' => true,
                'edit' => true,
                'remove_draft' => true,
                'request_for_review_draft' => true,
                'reject_draft' => false,
                'cancel_review_draft' => false,
            ],
            'review_draft' => [
                'request_for_review' => false,
                'reject' => false,
                'cancel_review' => false,
                'publish' => true,
                'unpublish' => false,
                'edit' => true,
                'remove_draft' => false,
                'request_for_review_draft' => false,
                'reject_draft' => true,
                'cancel_review_draft' => true,
            ],
        ];

        foreach ($places as $place => $transitions) {
            foreach ($transitions as $transition => $allowed) {
                yield [
                    $place,
                    $transition,
                    $allowed,
                ];
            }
        }
    }
}
