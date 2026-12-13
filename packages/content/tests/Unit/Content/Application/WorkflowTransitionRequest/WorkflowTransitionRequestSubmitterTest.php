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
use Sulu\Content\Application\Message\ValidateWorkflowTransitionRequestMessage;
use Sulu\Content\Application\RequestWorkflow\RequestWorkflow;
use Sulu\Content\Application\RequestWorkflow\RequestWorkflowRegistryInterface;
use Sulu\Content\Application\RequestWorkflow\Validator\RequestWorkflowValidatorInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestActionEvent;
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestSubmittingEvent;
use Sulu\Content\Application\WorkflowTransitionRequest\WorkflowTransitionRequestSubmitter;
use Sulu\Content\Domain\Exception\InvalidWorkflowTransitionRequestDataException;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestNotCreatedException;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Repository\WorkflowTransitionRequestRepositoryInterface;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

#[CoversClass(WorkflowTransitionRequestSubmitter::class)]
#[CoversClass(WorkflowTransitionRequestSubmittingEvent::class)]
class WorkflowTransitionRequestSubmitterTest extends TestCase
{
    use ProphecyTrait;

    /**
     * @var list<Envelope>
     */
    private array $dispatched = [];

    private EventDispatcher $eventDispatcher;

    /**
     * Runs before the closure of the repository, like a writer that committed while this one waited for the lock.
     *
     * @var (\Closure(WorkflowTransitionRequest): void)|null
     */
    private ?\Closure $concurrentWriter = null;

    private int $lockCalls = 0;

    protected function setUp(): void
    {
        $this->dispatched = [];
        $this->concurrentWriter = null;
        $this->lockCalls = 0;
        $this->eventDispatcher = new EventDispatcher();
    }

    public function testSubmitStoresTheDataOpensTheRequestAndStartsTheChecks(): void
    {
        $request = $this->createRequest();

        $this->createSubmitter(['first', 'second'])->submit($request, ['publishAt' => '2026-12-01T10:00:00+00:00']);

        $this->assertSame(WorkflowTransitionRequestPlaceEnum::OPEN, $request->getPlace());
        $this->assertSame(['publishAt' => '2026-12-01T10:00:00+00:00'], $request->getData());
        $this->assertCount(2, $request->getDecisions());
        $this->assertTrue($request->getValidatorDecision('first')?->isPending());

        $validatorKeys = [];
        foreach ($this->dispatched as $envelope) {
            $message = $envelope->getMessage();
            $this->assertInstanceOf(ValidateWorkflowTransitionRequestMessage::class, $message);
            $this->assertSame($request->getId(), $message->getWorkflowTransitionRequestId());
            $this->assertNotEmpty($envelope->all(DispatchAfterCurrentBusStamp::class));
            $validatorKeys[] = $message->getValidatorKey();
        }

        $this->assertSame(['first', 'second'], $validatorKeys);
    }

    public function testSubmitSendsNoMessageWithoutValidators(): void
    {
        $request = $this->createRequest();

        $this->createSubmitter([])->submit($request, []);

        $this->assertSame(WorkflowTransitionRequestPlaceEnum::OPEN, $request->getPlace());
        $this->assertSame([], $this->dispatched);
    }

    public function testSubmitOpensTheRequestWhenItsWorkflowIsGone(): void
    {
        $request = $this->createRequest();

        $registry = $this->prophesize(RequestWorkflowRegistryInterface::class);
        $registry->has('default')->willReturn(false);

        $this->createSubmitter([], $registry->reveal())->submit($request, ['a' => 'b']);

        $this->assertSame(WorkflowTransitionRequestPlaceEnum::OPEN, $request->getPlace());
        $this->assertSame([], $this->dispatched);
    }

    public function testSubmitDispatchesTheEventWithTheRequestAndTheData(): void
    {
        $request = $this->createRequest();

        /** @var list<WorkflowTransitionRequestSubmittingEvent> $events */
        $events = [];
        $this->eventDispatcher->addListener(
            WorkflowTransitionRequestSubmittingEvent::class,
            static function(WorkflowTransitionRequestSubmittingEvent $event) use (&$events): void {
                $events[] = $event;
            },
        );

        $this->createSubmitter([])->submit($request, ['note' => 'hi']);

        $this->assertCount(1, $events);
        $this->assertSame($request, $events[0]->getWorkflowTransitionRequest());
        $this->assertSame(['note' => 'hi'], $events[0]->getData());
        $this->assertSame('pages', $events[0]->getResourceKey());
        $this->assertSame('res-1', $events[0]->getResourceId());
        $this->assertSame('en', $events[0]->getLocale());
    }

    public function testAListenerCanRefuseTheDataAndTheRequestStaysCreated(): void
    {
        $request = $this->createRequest();

        $this->eventDispatcher->addListener(
            WorkflowTransitionRequestSubmittingEvent::class,
            static function(): void {
                throw new InvalidWorkflowTransitionRequestDataException([['key' => 'bundle.invalid', 'parameters' => []]]);
            },
        );

        try {
            $this->createSubmitter(['first'])->submit($request, ['note' => 'bad']);
            $this->fail('The refusal of the listener must reach the caller.');
        } catch (InvalidWorkflowTransitionRequestDataException $exception) {
            $this->assertSame([['key' => 'bundle.invalid', 'parameters' => []]], $exception->getMessageTranslations());
        }

        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CREATED, $request->getPlace());
        $this->assertSame([], $request->getData());
        $this->assertSame([], $request->getDecisions());
        $this->assertSame([], $this->dispatched);
    }

    public function testSubmitRunsUnderTheRowLockOfTheRepository(): void
    {
        $request = $this->createRequest();

        $this->createSubmitter([])->submit($request, ['a' => 'b']);

        $this->assertSame(1, $this->lockCalls);
    }

    public function testACancelThatWonTheLockIsNotOverwritten(): void
    {
        $request = $this->createRequest();
        $this->concurrentWriter = static function(WorkflowTransitionRequest $locked): void {
            $locked->cancel();
        };

        $called = false;
        $this->eventDispatcher->addListener(
            WorkflowTransitionRequestSubmittingEvent::class,
            static function() use (&$called): void {
                $called = true;
            },
        );

        try {
            $this->createSubmitter(['first'])->submit($request, ['note' => 'late']);
            $this->fail('A request that was cancelled while the submit waited cannot be submitted.');
        } catch (WorkflowTransitionRequestNotCreatedException) {
            $this->assertFalse($called, 'The listeners must not run for a request that was cancelled first.');
        }

        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CANCELLED, $request->getPlace());
        $this->assertSame([], $request->getData());
        $this->assertSame([], $request->getDecisions());
        $this->assertSame([], $this->dispatched);
    }

    public function testSubmitDispatchesTheSubmittedActionEventAfterTheRequestOpened(): void
    {
        $request = $this->createRequest();

        /** @var list<array{string, WorkflowTransitionRequestPlaceEnum}> $actions */
        $actions = [];
        $this->eventDispatcher->addListener(
            WorkflowTransitionRequestActionEvent::class,
            static function(WorkflowTransitionRequestActionEvent $event) use (&$actions): void {
                $actions[] = [$event->getAction(), $event->getWorkflowTransitionRequest()->getPlace()];
            },
        );

        $this->createSubmitter([])->submit($request, []);

        $this->assertSame([[WorkflowTransitionRequestActionEvent::SUBMITTED, WorkflowTransitionRequestPlaceEnum::OPEN]], $actions);
    }

    public function testAListenerRefusalSendsNoSubmittedActionEvent(): void
    {
        $request = $this->createRequest();

        $this->eventDispatcher->addListener(
            WorkflowTransitionRequestSubmittingEvent::class,
            static function(): void {
                throw new InvalidWorkflowTransitionRequestDataException([['key' => 'bundle.invalid', 'parameters' => []]]);
            },
        );
        $sent = false;
        $this->eventDispatcher->addListener(
            WorkflowTransitionRequestActionEvent::class,
            static function() use (&$sent): void {
                $sent = true;
            },
        );

        try {
            $this->createSubmitter([])->submit($request, []);
            $this->fail('The refusal must reach the caller.');
        } catch (InvalidWorkflowTransitionRequestDataException) {
            $this->assertFalse($sent);
        }
    }

    #[DataProvider('provideNotCreatedPlaces')]
    public function testSubmitThrowsWhenTheRequestIsNotCreated(WorkflowTransitionRequestPlaceEnum $place): void
    {
        $request = new WorkflowTransitionRequest('pages', 'res-1', 'en', 'default', $place);

        $called = false;
        $this->eventDispatcher->addListener(
            WorkflowTransitionRequestSubmittingEvent::class,
            static function() use (&$called): void {
                $called = true;
            },
        );

        try {
            $this->createSubmitter(['first'])->submit($request, ['note' => 'x']);
            $this->fail('Only a created request can be submitted.');
        } catch (WorkflowTransitionRequestNotCreatedException) {
            $this->assertFalse($called, 'The listeners must not see data of a request that cannot take it.');
            $this->assertSame($place, $request->getPlace());
            $this->assertSame([], $this->dispatched);
        }
    }

    /**
     * @return iterable<string, array{WorkflowTransitionRequestPlaceEnum}>
     */
    public static function provideNotCreatedPlaces(): iterable
    {
        yield 'open' => [WorkflowTransitionRequestPlaceEnum::OPEN];
        yield 'cancelled' => [WorkflowTransitionRequestPlaceEnum::CANCELLED];
        yield 'published' => [WorkflowTransitionRequestPlaceEnum::PUBLISHED];
    }

    private function createRequest(): WorkflowTransitionRequest
    {
        return new WorkflowTransitionRequest('pages', 'res-1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED);
    }

    /**
     * @param list<string> $validatorKeys
     */
    private function createSubmitter(array $validatorKeys, ?RequestWorkflowRegistryInterface $registry = null): WorkflowTransitionRequestSubmitter
    {
        if (null === $registry) {
            $validator = $this->prophesize(RequestWorkflowValidatorInterface::class)->reveal();
            $validators = [];
            foreach ($validatorKeys as $key) {
                $validators[$key] = ['validator' => $validator, 'config' => [], 'required' => false];
            }

            $registryProphecy = $this->prophesize(RequestWorkflowRegistryInterface::class);
            $registryProphecy->has('default')->willReturn(true);
            $registryProphecy->get('default')->willReturn(new RequestWorkflow('default', $validators, 1));
            $registry = $registryProphecy->reveal();
        }

        $dispatched = &$this->dispatched;
        $messageBus = $this->prophesize(MessageBusInterface::class);
        $messageBus->dispatch(Argument::type(Envelope::class))->will(static function(array $args) use (&$dispatched): Envelope {
            /** @var Envelope $envelope */
            $envelope = $args[0];
            $dispatched[] = $envelope;

            return $envelope;
        });

        $repository = $this->prophesize(WorkflowTransitionRequestRepositoryInterface::class);
        $test = $this;
        $repository->modifyLocked(Argument::type(WorkflowTransitionRequest::class), Argument::type(\Closure::class))->will(static function(array $args) use ($test): void {
            /** @var WorkflowTransitionRequest $locked */
            $locked = $args[0];
            /** @var \Closure(WorkflowTransitionRequest): void $modify */
            $modify = $args[1];

            ++$test->lockCalls;
            $test->concurrentWriter?->__invoke($locked);
            $modify($locked);
        });

        return new WorkflowTransitionRequestSubmitter($registry, $this->eventDispatcher, $messageBus->reveal(), $repository->reveal());
    }
}
