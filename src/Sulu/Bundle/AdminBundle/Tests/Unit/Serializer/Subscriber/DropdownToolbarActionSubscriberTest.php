<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\AdminBundle\Tests\Unit\Serializer\Subscriber;

use JMS\Serializer\Context;
use JMS\Serializer\EventDispatcher\Events;
use JMS\Serializer\EventDispatcher\ObjectEvent;
use JMS\Serializer\GraphNavigatorInterface;
use JMS\Serializer\JsonSerializationVisitor;
use JMS\Serializer\Metadata\ClassMetadata;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Bundle\AdminBundle\Admin\View\DropdownToolbarAction;
use Sulu\Bundle\AdminBundle\Admin\View\ToolbarAction;
use Sulu\Bundle\AdminBundle\Serializer\Subscriber\DropdownToolbarActionSubscriber;
use Symfony\Contracts\Translation\TranslatorInterface;

class DropdownToolbarActionSubscriberTest extends TestCase
{
    use ProphecyTrait;

    /**
     * @var ObjectProphecy<TranslatorInterface>
     */
    private $translator;

    private DropdownToolbarActionSubscriber $subscriber;

    public function setUp(): void
    {
        $this->translator = $this->prophesize(TranslatorInterface::class);
        $this->subscriber = new DropdownToolbarActionSubscriber($this->translator->reveal());
    }

    public function testGetSubscribedEvents(): void
    {
        $this->assertSame(
            [
                [
                    'event' => Events::POST_SERIALIZE,
                    'format' => 'json',
                    'method' => 'onPostSerialize',
                    'class' => DropdownToolbarAction::class,
                ],
            ],
            DropdownToolbarActionSubscriber::getSubscribedEvents()
        );
    }

    public function testOnPostSerializeSendsKeyedEntriesAsAList(): void
    {
        $first = new ToolbarAction('sulu_admin.save');
        $second = new ToolbarAction('sulu_admin.publish');
        $toolbarAction = new DropdownToolbarAction('sulu_admin.save', 'su-save', ['save_draft' => $first, 'publish' => $second]);

        $this->translator->trans('sulu_admin.save', [], 'admin')->willReturn('Save');

        $navigator = $this->prophesize(GraphNavigatorInterface::class);
        $navigator->accept(Argument::any(), Argument::any())->will(fn (array $arguments) => $arguments[0]);
        $visitor = new JsonSerializationVisitor();
        $visitor->setNavigator($navigator->reveal());
        $metadata = new ClassMetadata(DropdownToolbarAction::class);
        $type = ['name' => DropdownToolbarAction::class, 'params' => []];
        $visitor->startVisitingObject($metadata, $toolbarAction, $type);

        $event = $this->prophesize(ObjectEvent::class);
        $event->getObject()->willReturn($toolbarAction);
        $event->getVisitor()->willReturn($visitor);
        $event->getContext()->willReturn($this->prophesize(Context::class)->reveal());

        $this->subscriber->onPostSerialize($event->reveal());

        $this->assertSame(
            [
                'options' => [
                    'label' => 'Save',
                    'icon' => 'su-save',
                    'toolbarActions' => [$first, $second],
                ],
            ],
            $visitor->endVisitingObject($metadata, $toolbarAction, $type)
        );
    }
}
