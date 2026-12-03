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
use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Content\Application\ContentMetadataInspector\ContentMetadataInspectorInterface;
use Sulu\Content\Application\RequestWorkflow\PreValidator\PreValidationCheckerInterface;
use Sulu\Content\Application\RequestWorkflow\RequestWorkflow;
use Sulu\Content\Application\RequestWorkflow\RequestWorkflowResolverInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\ActiveWorkflowTransitionRequestProviderInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\WorkflowTransitionRequestCreator;
use Sulu\Content\Domain\Exception\DuplicateActiveWorkflowTransitionRequestException;
use Sulu\Content\Domain\Exception\MissingAuthenticatedUserException;
use Sulu\Content\Domain\Exception\NoRequestWorkflowException;
use Sulu\Content\Domain\Exception\UnavailableContentTransitionException;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestPreValidationFailedException;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Repository\WorkflowTransitionRequestRepositoryInterface;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\Example;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\ExampleDimensionContent;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

#[CoversClass(WorkflowTransitionRequestCreator::class)]
class WorkflowTransitionRequestCreatorTest extends TestCase
{
    use ProphecyTrait;

    /**
     * @var ObjectProphecy<WorkflowTransitionRequestRepositoryInterface>
     */
    private ObjectProphecy $repository;

    /**
     * @var ObjectProphecy<ActiveWorkflowTransitionRequestProviderInterface>
     */
    private ObjectProphecy $provider;

    /**
     * @var ObjectProphecy<TokenStorageInterface>
     */
    private ObjectProphecy $tokenStorage;

    /**
     * @var ObjectProphecy<RequestWorkflowResolverInterface>
     */
    private ObjectProphecy $resolver;

    /**
     * @var ObjectProphecy<PreValidationCheckerInterface>
     */
    private ObjectProphecy $checker;

    private UserInterface $user;

    protected function setUp(): void
    {
        $this->repository = $this->prophesize(WorkflowTransitionRequestRepositoryInterface::class);
        $this->provider = $this->prophesize(ActiveWorkflowTransitionRequestProviderInterface::class);
        $this->provider->find(Argument::cetera())->willReturn(null);
        $this->user = $this->prophesize(UserInterface::class)->reveal();
        $token = $this->prophesize(TokenInterface::class);
        $token->getUser()->willReturn($this->user);
        $this->tokenStorage = $this->prophesize(TokenStorageInterface::class);
        $this->tokenStorage->getToken()->willReturn($token->reveal());
        $this->resolver = $this->prophesize(RequestWorkflowResolverInterface::class);
        $this->resolver->resolveForContent(Argument::any())->willReturn(new RequestWorkflow('default', [], 1));
        $this->checker = $this->prophesize(PreValidationCheckerInterface::class);
    }

    #[DataProvider('provideCreatablePlaces')]
    public function testCreatesTheRequestInThePlaceCreated(string $place): void
    {
        $example = $this->createExample($place);

        /** @var list<WorkflowTransitionRequest> $added */
        $added = [];
        $this->repository->add(Argument::type(WorkflowTransitionRequest::class))->will(static function(array $args) use (&$added): void {
            $added[] = $args[0];
        });
        $this->checker->check(Argument::type(ExampleDimensionContent::class), Argument::any())->shouldBeCalledOnce();

        $request = $this->createCreator()->create($example, 'en');

        $this->assertSame([$request], $added);
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CREATED, $request->getPlace());
        $this->assertSame('examples:1:en', $request->getActiveKey());
        $this->assertSame($this->user, $request->getCreator());
        $this->assertSame([], $request->getData());
        $this->assertSame([], $request->getDecisions());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideCreatablePlaces(): iterable
    {
        yield 'unpublished' => [WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED];
        yield 'draft' => [WorkflowInterface::WORKFLOW_PLACE_DRAFT];
    }

    public function testReplacesACreatedRequest(): void
    {
        $example = $this->createExample(WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED);
        $created = new WorkflowTransitionRequest('examples', '1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED);
        $this->provider->find('examples', '1', 'en')->willReturn($created);

        /** @var list<string> $calls */
        $calls = [];
        $this->repository->removeCreated($created)->will(static function() use (&$calls): bool {
            $calls[] = 'remove';

            return true;
        })->shouldBeCalledOnce();
        $this->repository->add(Argument::type(WorkflowTransitionRequest::class))->will(static function() use (&$calls): void {
            $calls[] = 'add';
        })->shouldBeCalledOnce();

        $request = $this->createCreator()->create($example, 'en');

        $this->assertSame(['remove', 'add'], $calls);
        $this->assertNotSame($created, $request);
    }

    public function testRefusesWhenTheCreatedRequestWasSubmittedBeforeItWasRemoved(): void
    {
        $example = $this->createExample(WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED);
        $created = new WorkflowTransitionRequest('examples', '1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED);
        $this->provider->find('examples', '1', 'en')->willReturn($created);
        $this->repository->removeCreated($created)->willReturn(false)->shouldBeCalledOnce();
        $this->repository->add(Argument::any())->shouldNotBeCalled();

        $this->expectException(DuplicateActiveWorkflowTransitionRequestException::class);

        $this->createCreator()->create($example, 'en');
    }

    public function testRefusesASecondRequestWhileOneIsOpen(): void
    {
        $example = $this->createExample(WorkflowInterface::WORKFLOW_PLACE_REVIEW);
        $open = new WorkflowTransitionRequest('examples', '1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::OPEN);
        $this->provider->find('examples', '1', 'en')->willReturn($open);
        $this->repository->add(Argument::any())->shouldNotBeCalled();
        $this->repository->removeCreated(Argument::any())->shouldNotBeCalled();

        $this->expectException(DuplicateActiveWorkflowTransitionRequestException::class);

        $this->createCreator()->create($example, 'en');
    }

    public function testARedCheckDeletesAndCreatesNothing(): void
    {
        $example = $this->createExample(WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED);
        $created = new WorkflowTransitionRequest('examples', '1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED);
        $this->provider->find('examples', '1', 'en')->willReturn($created);
        $this->checker->check(Argument::cetera())->willThrow(new WorkflowTransitionRequestPreValidationFailedException([], '1'));
        $this->repository->add(Argument::any())->shouldNotBeCalled();
        $this->repository->removeCreated(Argument::any())->shouldNotBeCalled();

        $this->expectException(WorkflowTransitionRequestPreValidationFailedException::class);

        $this->createCreator()->create($example, 'en');
    }

    #[DataProvider('provideForeignPlaces')]
    public function testRefusesContentThatIsNotUnpublishedOrADraft(?string $place): void
    {
        $example = $this->createExample($place);
        $this->repository->add(Argument::any())->shouldNotBeCalled();
        $this->checker->check(Argument::cetera())->shouldNotBeCalled();

        $this->expectException(UnavailableContentTransitionException::class);

        $this->createCreator()->create($example, 'en');
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function provideForeignPlaces(): iterable
    {
        yield 'published' => [WorkflowInterface::WORKFLOW_PLACE_PUBLISHED];
        yield 'review' => [WorkflowInterface::WORKFLOW_PLACE_REVIEW];
        yield 'review draft' => [WorkflowInterface::WORKFLOW_PLACE_REVIEW_DRAFT];
        yield 'none' => [null];
    }

    public function testRefusesContentWithoutARequestWorkflow(): void
    {
        $example = $this->createExample(WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED);
        $this->resolver->resolveForContent(Argument::any())->willReturn(null);
        $this->repository->add(Argument::any())->shouldNotBeCalled();

        $this->expectException(NoRequestWorkflowException::class);

        $this->createCreator()->create($example, 'en');
    }

    /**
     * The admin always has a token, so only a CLI or a message consumer can reach this. The request
     * needs a creator, because only the creator may cancel it again.
     */
    public function testKeepsTheCreatedRequestWhenThereIsNoUser(): void
    {
        $example = $this->createExample(WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED);
        $created = new WorkflowTransitionRequest('examples', '1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED);
        $this->provider->find('examples', '1', 'en')->willReturn($created);
        $this->tokenStorage->getToken()->willReturn(null);
        $this->repository->add(Argument::any())->shouldNotBeCalled();
        $this->repository->removeCreated(Argument::any())->shouldNotBeCalled();

        $this->expectException(MissingAuthenticatedUserException::class);

        $this->createCreator()->create($example, 'en');
    }

    private function createCreator(): WorkflowTransitionRequestCreator
    {
        $inspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $inspector->getDimensionContentClass(Example::class)->willReturn(ExampleDimensionContent::class);

        return new WorkflowTransitionRequestCreator(
            $this->repository->reveal(),
            $this->provider->reveal(),
            $this->tokenStorage->reveal(),
            $this->resolver->reveal(),
            $this->checker->reveal(),
            $inspector->reveal(),
        );
    }

    private function createExample(?string $place): Example
    {
        $example = new Example();
        (new \ReflectionClass($example))->getProperty('id')->setValue($example, '1');

        $draft = new ExampleDimensionContent($example);
        $draft->setStage(DimensionContentInterface::STAGE_DRAFT);
        $draft->setLocale('en');
        $draft->setWorkflowPlace($place);
        $example->addDimensionContent($draft);

        return $example;
    }
}
