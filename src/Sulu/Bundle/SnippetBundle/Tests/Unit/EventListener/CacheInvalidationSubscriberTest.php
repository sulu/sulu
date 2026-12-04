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

namespace Sulu\Bundle\SnippetBundle\Tests\Unit\EventListener;

use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Bundle\HttpCacheBundle\Cache\CacheManager;
use Sulu\Bundle\SnippetBundle\Document\SnippetDocument;
use Sulu\Bundle\SnippetBundle\Domain\Event\SnippetModifiedEvent;
use Sulu\Bundle\SnippetBundle\Domain\Event\SnippetRemovedEvent;
use Sulu\Bundle\SnippetBundle\Domain\Event\WebspaceDefaultSnippetModifiedEvent;
use Sulu\Bundle\SnippetBundle\Domain\Event\WebspaceDefaultSnippetRemovedEvent;
use Sulu\Bundle\SnippetBundle\EventListener\CacheInvalidationSubscriber;
use Sulu\Bundle\SnippetBundle\Snippet\DefaultSnippetManagerInterface;
use Sulu\Bundle\TestBundle\Testing\SetGetPrivatePropertyTrait;

class CacheInvalidationSubscriberTest extends TestCase
{
    use ProphecyTrait;
    use SetGetPrivatePropertyTrait;

    /**
     * @var ObjectProphecy<CacheManager>
     */
    private $cacheManager;

    /**
     * @var array<int, array{
     *     key: string,
     *     template: string,
     *     cache-invalidation: string
     * }>
     */
    private array $areas;

    private CacheInvalidationSubscriber $cacheInvalidationSubscriber;

    protected function setUp(): void
    {
        $this->cacheManager = $this->prophesize(CacheManager::class);
        $this->areas = [
            ['key' => 'area1', 'template' => 'default', 'cache-invalidation' => 'true'],
            ['key' => 'area2', 'template' => 'default', 'cache-invalidation' => 'false'],
            ['key' => 'area3', 'template' => 'default', 'cache-invalidation' => 'true'],
            ['key' => 'area4', 'template' => 'other', 'cache-invalidation' => 'true'],
            ['key' => 'area5', 'template' => 'disabled', 'cache-invalidation' => 'false'],
        ];
        $this->cacheInvalidationSubscriber = new CacheInvalidationSubscriber(
            null,
            $this->cacheManager->reveal(),
            $this->areas
        );
    }

    public function testInvalidateSnippetAreaOnModified(): void
    {
        $snippet = new SnippetDocument();
        self::setPrivateProperty($snippet, 'uuid', '1234');
        $snippet->setStructureType('default');

        $event = new SnippetModifiedEvent($snippet, 'de', []);

        $this->cacheManager->invalidateReference('snippet_area', 'area1')
            ->shouldBeCalled();
        $this->cacheManager->invalidateReference('snippet_area', 'area2')
            ->shouldNotBeCalled();
        $this->cacheManager->invalidateReference('snippet_area', 'area3')
            ->shouldBeCalled();
        $this->cacheManager->invalidateReference('snippet_area', 'area4')
            ->shouldNotBeCalled();

        $this->cacheInvalidationSubscriber->invalidateSnippetAreaOnModified($event);
    }

    public function testInvalidateSnippetAreaOnRemoved(): void
    {
        $event = new SnippetRemovedEvent('1234', null, null);

        $this->cacheManager->invalidateReference('snippet_area', 'area1')
            ->shouldBeCalled();
        $this->cacheManager->invalidateReference('snippet_area', 'area2')
            ->shouldNotBeCalled();
        $this->cacheManager->invalidateReference('snippet_area', 'area3')
            ->shouldBeCalled();
        $this->cacheManager->invalidateReference('snippet_area', 'area4')
            ->shouldBeCalled();
        $this->cacheManager->invalidateReference('snippet_area', 'area5')
            ->shouldNotBeCalled();

        $this->cacheInvalidationSubscriber->invalidateSnippetAreaOnRemoved($event);
    }

    public function testInvalidateSnippetAreaOnAreaRemoved(): void
    {
        $event = new WebspaceDefaultSnippetRemovedEvent('1234', 'area1');

        $this->cacheManager->invalidateReference('snippet_area', 'area1')
            ->shouldBeCalled();

        $this->cacheInvalidationSubscriber->invalidateSnippetAreaOnAreaRemoved($event);
    }

    public function testInvalidateSnippetAreaOnAreaModified(): void
    {
        $snippet = new SnippetDocument();
        self::setPrivateProperty($snippet, 'uuid', '1234');

        $event = new WebspaceDefaultSnippetModifiedEvent('1234', 'area1', $snippet);

        $this->cacheManager->invalidateReference('snippet_area', 'area1')
            ->shouldBeCalled();

        $this->cacheInvalidationSubscriber->invalidateSnippetAreaOnAreaModified($event);
    }

    public function testInvalidateSnippetAreaWhenCacheManagerIsNull(): void
    {
        $cacheInvalidationSubscriber = new CacheInvalidationSubscriber(
            null,
            null,
            $this->areas
        );

        $snippet = new SnippetDocument();
        self::setPrivateProperty($snippet, 'uuid', '1234');
        $event = new SnippetModifiedEvent($snippet, 'de', []);
        $this->cacheManager->invalidateReference(Argument::any(), Argument::any())
            ->shouldNotBeCalled();

        $cacheInvalidationSubscriber->invalidateSnippetAreaOnModified($event);
    }

    public function testInvalidateSnippetAreaWhenCacheInvalidationIsFalse(): void
    {
        $snippet = new SnippetDocument();
        self::setPrivateProperty($snippet, 'uuid', '1234');
        $snippet->setStructureType('disabled');
        $event = new SnippetModifiedEvent($snippet, 'de', []);
        $this->cacheManager->invalidateReference(Argument::any(), Argument::any())
            ->shouldNotBeCalled();

        $this->cacheInvalidationSubscriber->invalidateSnippetAreaOnModified($event);
    }

    public function testPassingDefaultSnippetManagerIsDeprecated(): void
    {
        $messages = [];
        \set_error_handler(function(int $type, string $message) use (&$messages): bool {
            $messages[] = $message;

            return true;
        }, \E_USER_DEPRECATED);

        try {
            new CacheInvalidationSubscriber(
                $this->prophesize(DefaultSnippetManagerInterface::class)->reveal(),
                null,
                $this->areas
            );
        } finally {
            \restore_error_handler();
        }

        $this->assertSame(
            ['Since sulu/sulu 2.6: Passing the $defaultSnippetManager argument to the CacheInvalidationSubscriber is deprecated!'],
            $messages
        );
    }
}
