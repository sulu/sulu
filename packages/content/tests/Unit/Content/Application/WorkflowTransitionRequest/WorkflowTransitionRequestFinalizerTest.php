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
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestFinalizingEvent;
use Sulu\Content\Application\WorkflowTransitionRequest\WorkflowTransitionRequestFinalizer;
use Sulu\Content\Domain\Exception\InvalidWorkflowTransitionRequestDataException;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestNotCreatedException;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

#[CoversClass(WorkflowTransitionRequestFinalizer::class)]
#[CoversClass(WorkflowTransitionRequestFinalizingEvent::class)]
class WorkflowTransitionRequestFinalizerTest extends TestCase
{
    use ProphecyTrait;

    /**
     * @var list<Envelope>
     */
    private array $dispatched = [];

    private EventDispatcher $eventDispatcher;

    protected function setUp(): void
    {
        $this->dispatched = [];
        $this->eventDispatcher = new EventDispatcher();
    }

    public function testFinalizeStoresTheDataOpensTheRequestAndStartsTheChecks(): void
    {
        $request = $this->createRequest();

        $this->createFinalizer(['first', 'second'])->finalize($request, ['publishAt' => '2026-12-01T10:00:00+00:00']);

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

    public function testFinalizeSendsNoMessageWithoutValidators(): void
    {
        $request = $this->createRequest();

        $this->createFinalizer([])->finalize($request, []);

        $this->assertSame(WorkflowTransitionRequestPlaceEnum::OPEN, $request->getPlace());
        $this->assertSame([], $this->dispatched);
    }

    public function testFinalizeOpensTheRequestWhenItsWorkflowIsGone(): void
    {
        $request = $this->createRequest();

        $registry = $this->prophesize(RequestWorkflowRegistryInterface::class);
        $registry->has('default')->willReturn(false);

        $this->createFinalizer([], $registry->reveal())->finalize($request, ['a' => 'b']);

        $this->assertSame(WorkflowTransitionRequestPlaceEnum::OPEN, $request->getPlace());
        $this->assertSame([], $this->dispatched);
    }

    public function testFinalizeDispatchesTheEventWithTheRequestAndTheData(): void
    {
        $request = $this->createRequest();

        /** @var list<WorkflowTransitionRequestFinalizingEvent> $events */
        $events = [];
        $this->eventDispatcher->addListener(
            WorkflowTransitionRequestFinalizingEvent::class,
            static function(WorkflowTransitionRequestFinalizingEvent $event) use (&$events): void {
                $events[] = $event;
            },
        );

        $this->createFinalizer([])->finalize($request, ['note' => 'hi']);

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
            WorkflowTransitionRequestFinalizingEvent::class,
            static function(): void {
                throw new InvalidWorkflowTransitionRequestDataException([['key' => 'bundle.invalid', 'parameters' => []]]);
            },
        );

        try {
            $this->createFinalizer(['first'])->finalize($request, ['note' => 'bad']);
            $this->fail('The refusal of the listener must reach the caller.');
        } catch (InvalidWorkflowTransitionRequestDataException $exception) {
            $this->assertSame([['key' => 'bundle.invalid', 'parameters' => []]], $exception->getMessageTranslations());
        }

        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CREATED, $request->getPlace());
        $this->assertSame([], $request->getData());
        $this->assertSame([], $request->getDecisions());
        $this->assertSame([], $this->dispatched);
    }

    #[DataProvider('provideNotCreatedPlaces')]
    public function testFinalizeThrowsWhenTheRequestIsNotCreated(WorkflowTransitionRequestPlaceEnum $place): void
    {
        $request = new WorkflowTransitionRequest('pages', 'res-1', 'en', 'default', $place);

        $called = false;
        $this->eventDispatcher->addListener(
            WorkflowTransitionRequestFinalizingEvent::class,
            static function() use (&$called): void {
                $called = true;
            },
        );

        try {
            $this->createFinalizer(['first'])->finalize($request, ['note' => 'x']);
            $this->fail('Only a created request can be finalized.');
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
    private function createFinalizer(array $validatorKeys, ?RequestWorkflowRegistryInterface $registry = null): WorkflowTransitionRequestFinalizer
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

        return new WorkflowTransitionRequestFinalizer($registry, $this->eventDispatcher, $messageBus->reveal());
    }
}
