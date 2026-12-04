<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\SnippetBundle\Tests\Unit\EventListener;

use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Sulu\Bundle\DocumentManagerBundle\Collector\DocumentDomainEventCollectorInterface;
use Sulu\Bundle\SnippetBundle\EventListener\DomainEventSubscriber;
use Sulu\Component\DocumentManager\DocumentManagerInterface;
use Sulu\Component\DocumentManager\Events;
use Sulu\Component\DocumentManager\PropertyEncoder;

class DomainEventSubscriberTest extends TestCase
{
    use ProphecyTrait;

    public function testHandleClear(): void
    {
        $this->assertSame('handleClear', DomainEventSubscriber::getSubscribedEvents()[Events::CLEAR]);

        $domainEventSubscriber = new DomainEventSubscriber(
            $this->prophesize(DocumentDomainEventCollectorInterface::class)->reveal(),
            $this->prophesize(DocumentManagerInterface::class)->reveal(),
            $this->prophesize(PropertyEncoder::class)->reveal()
        );

        $properties = ['eventsToBeDispatchedAfterFlush', 'persistEventsWithNewDocument', 'persistEventsWithNewLocale'];

        foreach ($properties as $property) {
            $reflection = new \ReflectionProperty(DomainEventSubscriber::class, $property);
            $reflection->setAccessible(true);
            $reflection->setValue($domainEventSubscriber, ['leftover']);
        }

        $domainEventSubscriber->handleClear();

        foreach ($properties as $property) {
            $reflection = new \ReflectionProperty(DomainEventSubscriber::class, $property);
            $reflection->setAccessible(true);
            $this->assertSame([], $reflection->getValue($domainEventSubscriber));
        }
    }
}
