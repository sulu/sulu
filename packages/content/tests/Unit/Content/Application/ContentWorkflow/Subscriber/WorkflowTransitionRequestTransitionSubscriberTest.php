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
use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Content\Application\ContentWorkflow\Subscriber\WorkflowTransitionRequestTransitionSubscriber;
use Sulu\Content\Application\RequestWorkflow\RequestWorkflow;
use Sulu\Content\Application\RequestWorkflow\RequestWorkflowResolverInterface;
use Sulu\Content\Application\RequestWorkflow\Validator\RequestWorkflowValidatorInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\ActiveWorkflowTransitionRequestProviderInterface;
use Sulu\Content\Domain\Exception\DuplicateActiveWorkflowTransitionRequestException;
use Sulu\Content\Domain\Exception\MissingAuthenticatedUserException;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Repository\WorkflowTransitionRequestRepositoryInterface;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\Example;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\ExampleDimensionContent;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Workflow\Event\TransitionEvent;
use Symfony\Component\Workflow\Marking;

#[CoversClass(WorkflowTransitionRequestTransitionSubscriber::class)]
class WorkflowTransitionRequestTransitionSubscriberTest extends TestCase
{
    use ProphecyTrait;

    public function testGetSubscribedEvents(): void
    {
        $this->assertSame(
            [
                'workflow.content_workflow.transition.' . WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW => 'onRequestForReview',
                'workflow.content_workflow.transition.' . WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT => 'onRequestForReview',
            ],
            WorkflowTransitionRequestTransitionSubscriber::getSubscribedEvents(),
        );
    }

    /**
     * The admin always has a token, so only a CLI or a message consumer can reach this. The request
     * needs a creator, because only the creator may cancel it again.
     */
    public function testOnRequestForReviewThrowsWithoutAnAuthenticatedUser(): void
    {
        $dimensionContent = $this->createDimensionContent($this->createExample('1'), 'en');

        $repository = $this->prophesize(WorkflowTransitionRequestRepositoryInterface::class);
        $repository->add(Argument::any())->shouldNotBeCalled();

        $provider = $this->prophesize(ActiveWorkflowTransitionRequestProviderInterface::class);
        $provider->find(Argument::cetera())->willReturn(null);

        $tokenStorage = $this->prophesize(TokenStorageInterface::class);
        $tokenStorage->getToken()->willReturn(null);

        $resolver = $this->prophesize(RequestWorkflowResolverInterface::class);
        $resolver->resolveForContent($dimensionContent)->willReturn(new RequestWorkflow('default', [], 1));

        $subscriber = new WorkflowTransitionRequestTransitionSubscriber(
            $repository->reveal(),
            $provider->reveal(),
            $tokenStorage->reveal(),
            $resolver->reveal(),
        );

        $this->expectException(MissingAuthenticatedUserException::class);

        $subscriber->onRequestForReview(new TransitionEvent($dimensionContent, new Marking()));
    }

    public function testOnRequestForReviewCreatesTheRequestInThePlaceCreated(): void
    {
        $dimensionContent = $this->createDimensionContent($this->createExample('1'), 'en');

        /** @var list<WorkflowTransitionRequest> $added */
        $added = [];
        $repository = $this->prophesize(WorkflowTransitionRequestRepositoryInterface::class);
        $repository->add(Argument::type(WorkflowTransitionRequest::class))->will(static function(array $args) use (&$added): void {
            $added[] = $args[0];
        });

        $provider = $this->prophesize(ActiveWorkflowTransitionRequestProviderInterface::class);
        $provider->find(Argument::cetera())->willReturn(null);

        $user = $this->prophesize(UserInterface::class)->reveal();
        $token = $this->prophesize(TokenInterface::class);
        $token->getUser()->willReturn($user);
        $tokenStorage = $this->prophesize(TokenStorageInterface::class);
        $tokenStorage->getToken()->willReturn($token->reveal());

        // Validators are configured, but they only get their rows and messages when the request is submitted.
        $validator = $this->prophesize(RequestWorkflowValidatorInterface::class)->reveal();
        $resolver = $this->prophesize(RequestWorkflowResolverInterface::class);
        $resolver->resolveForContent($dimensionContent)->willReturn(new RequestWorkflow('default', [
            'first' => ['validator' => $validator, 'config' => [], 'required' => false],
        ], 1));

        $subscriber = new WorkflowTransitionRequestTransitionSubscriber(
            $repository->reveal(),
            $provider->reveal(),
            $tokenStorage->reveal(),
            $resolver->reveal(),
        );

        $subscriber->onRequestForReview(new TransitionEvent($dimensionContent, new Marking()));

        $this->assertCount(1, $added);
        $request = $added[0];
        $this->assertInstanceOf(WorkflowTransitionRequest::class, $request);
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CREATED, $request->getPlace());
        $this->assertSame('examples:1:en', $request->getActiveKey());
        $this->assertSame($user, $request->getCreator());
        $this->assertSame([], $request->getData());
        $this->assertSame([], $request->getDecisions());
    }

    public function testOnRequestForReviewRefusesASecondRequestWhileOneIsOpen(): void
    {
        $dimensionContent = $this->createDimensionContent($this->createExample('1'), 'en');

        $open = new WorkflowTransitionRequest('examples', '1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::OPEN);

        $repository = $this->prophesize(WorkflowTransitionRequestRepositoryInterface::class);
        $repository->add(Argument::any())->shouldNotBeCalled();
        $repository->remove(Argument::any())->shouldNotBeCalled();

        $provider = $this->prophesize(ActiveWorkflowTransitionRequestProviderInterface::class);
        $provider->find('examples', '1', 'en')->willReturn($open);

        $resolver = $this->prophesize(RequestWorkflowResolverInterface::class);
        $resolver->resolveForContent($dimensionContent)->willReturn(new RequestWorkflow('default', [], 1));

        $subscriber = new WorkflowTransitionRequestTransitionSubscriber(
            $repository->reveal(),
            $provider->reveal(),
            $this->prophesize(TokenStorageInterface::class)->reveal(),
            $resolver->reveal(),
        );

        $this->expectException(DuplicateActiveWorkflowTransitionRequestException::class);

        $subscriber->onRequestForReview(new TransitionEvent($dimensionContent, new Marking()));
    }

    /**
     * The active key is unique and Doctrine inserts before it deletes, so the old request has to be
     * gone before the new one is added.
     */
    public function testOnRequestForReviewReplacesACreatedRequest(): void
    {
        $dimensionContent = $this->createDimensionContent($this->createExample('1'), 'en');

        $created = new WorkflowTransitionRequest('examples', '1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED);

        /** @var list<string> $calls */
        $calls = [];
        $added = null;
        $repository = $this->prophesize(WorkflowTransitionRequestRepositoryInterface::class);
        $repository->remove($created)->will(static function() use (&$calls): void {
            $calls[] = 'remove';
        })->shouldBeCalledOnce();
        $repository->add(Argument::type(WorkflowTransitionRequest::class))->will(static function(array $args) use (&$calls, &$added): void {
            $calls[] = 'add';
            $added = $args[0];
        })->shouldBeCalledOnce();

        $provider = $this->prophesize(ActiveWorkflowTransitionRequestProviderInterface::class);
        $provider->find('examples', '1', 'en')->willReturn($created);

        $user = $this->prophesize(UserInterface::class)->reveal();
        $token = $this->prophesize(TokenInterface::class);
        $token->getUser()->willReturn($user);
        $tokenStorage = $this->prophesize(TokenStorageInterface::class);
        $tokenStorage->getToken()->willReturn($token->reveal());

        $resolver = $this->prophesize(RequestWorkflowResolverInterface::class);
        $resolver->resolveForContent($dimensionContent)->willReturn(new RequestWorkflow('default', [], 1));

        $subscriber = new WorkflowTransitionRequestTransitionSubscriber(
            $repository->reveal(),
            $provider->reveal(),
            $tokenStorage->reveal(),
            $resolver->reveal(),
        );

        $subscriber->onRequestForReview(new TransitionEvent($dimensionContent, new Marking()));

        $this->assertSame(['remove', 'add'], $calls);
        $this->assertInstanceOf(WorkflowTransitionRequest::class, $added);
        $this->assertNotSame($created, $added);
        $this->assertSame($user, $added->getCreator());
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CREATED, $added->getPlace());
    }

    /**
     * Without a user the new request cannot be created, so the old one must stay.
     */
    public function testOnRequestForReviewKeepsTheCreatedRequestWhenTheNewOneCannotBeCreated(): void
    {
        $dimensionContent = $this->createDimensionContent($this->createExample('1'), 'en');

        $created = new WorkflowTransitionRequest('examples', '1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED);

        $repository = $this->prophesize(WorkflowTransitionRequestRepositoryInterface::class);

        $provider = $this->prophesize(ActiveWorkflowTransitionRequestProviderInterface::class);
        $provider->find('examples', '1', 'en')->willReturn($created);

        $tokenStorage = $this->prophesize(TokenStorageInterface::class);
        $tokenStorage->getToken()->willReturn(null);

        $resolver = $this->prophesize(RequestWorkflowResolverInterface::class);
        $resolver->resolveForContent($dimensionContent)->willReturn(new RequestWorkflow('default', [], 1));

        $subscriber = new WorkflowTransitionRequestTransitionSubscriber(
            $repository->reveal(),
            $provider->reveal(),
            $tokenStorage->reveal(),
            $resolver->reveal(),
        );

        try {
            $subscriber->onRequestForReview(new TransitionEvent($dimensionContent, new Marking()));
            $this->fail('The missing user has to stop the request.');
        } catch (MissingAuthenticatedUserException) {
            $repository->remove(Argument::any())->shouldNotHaveBeenCalled();
        }
    }

    private function createExample(string $id): Example
    {
        $example = new Example();
        $reflection = new \ReflectionClass($example);
        $property = $reflection->getProperty('id');
        $property->setValue($example, $id);

        return $example;
    }

    private function createDimensionContent(Example $example, string $locale): ExampleDimensionContent
    {
        $dimensionContent = new ExampleDimensionContent($example);
        $dimensionContent->setLocale($locale);

        return $dimensionContent;
    }
}
