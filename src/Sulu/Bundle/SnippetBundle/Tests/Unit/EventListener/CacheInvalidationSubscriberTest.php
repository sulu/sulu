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
use Sulu\Bundle\SnippetBundle\Domain\Event\SnippetTranslationAddedEvent;
use Sulu\Bundle\SnippetBundle\Domain\Event\SnippetTranslationCopiedEvent;
use Sulu\Bundle\SnippetBundle\Domain\Event\SnippetTranslationRemovedEvent;
use Sulu\Bundle\SnippetBundle\Domain\Event\WebspaceDefaultSnippetModifiedEvent;
use Sulu\Bundle\SnippetBundle\Domain\Event\WebspaceDefaultSnippetRemovedEvent;
use Sulu\Bundle\SnippetBundle\EventListener\CacheInvalidationSubscriber;
use Sulu\Bundle\SnippetBundle\Snippet\DefaultSnippetManagerInterface;
use Sulu\Bundle\TestBundle\Testing\SetGetPrivatePropertyTrait;
use Sulu\Component\DocumentManager\Event\RemoveEvent;
use Sulu\Component\Webspace\Webspace;

class CacheInvalidationSubscriberTest extends TestCase
{
    use ProphecyTrait;
    use SetGetPrivatePropertyTrait;

    /**
     * @var ObjectProphecy<DefaultSnippetManagerInterface>
     */
    private $defaultSnippetManager;

    /**
     * @var ObjectProphecy<CacheManager>
     */
    private $cacheManager;

    /**
     * @var array<int, array{
     *     key: string,
     *     cache-invalidation: string
     * }>
     */
    private array $areas;

    private CacheInvalidationSubscriber $cacheInvalidationSubscriber;

    protected function setUp(): void
    {
        $this->defaultSnippetManager = $this->prophesize(DefaultSnippetManagerInterface::class);
        $this->cacheManager = $this->prophesize(CacheManager::class);
        $this->areas = [
            ['key' => 'area1', 'cache-invalidation' => 'true'],
            ['key' => 'area2', 'cache-invalidation' => 'false'],
        ];
        $this->cacheInvalidationSubscriber = new CacheInvalidationSubscriber(
            $this->defaultSnippetManager->reveal(),
            $this->cacheManager->reveal(),
            $this->areas
        );
    }

    public function testInvalidateSnippetAreaOnModified(): void
    {
        $snippet = new SnippetDocument();
        self::setPrivateProperty($snippet, 'uuid', '1234');

        $event = new SnippetModifiedEvent($snippet, 'de', []);
        $this->assignDefaultSnippet('1234', ['sulu_io' => ['area1']]);

        $this->cacheManager->invalidateReference('snippet_area', 'area1')
            ->shouldBeCalled();

        $this->cacheInvalidationSubscriber->invalidateSnippetAreaOnModified($event);
    }

    public function testInvalidateSnippetAreaOnRemoved(): void
    {
        $event = new SnippetRemovedEvent('1234', null, null);
        $this->assignDefaultSnippet('1234', ['sulu_io' => ['area1']]);
        $this->cacheInvalidationSubscriber->collectAreasOfRemovedSnippet($this->createRemoveEvent('1234'));
        // the removal removes the snippet from its areas
        $this->defaultSnippetManager->loadWebspaces('1234')->willReturn([]);

        $this->cacheManager->invalidateReference('snippet_area', 'area1')
            ->shouldBeCalled();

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
            $this->defaultSnippetManager->reveal(),
            null,
            $this->areas
        );

        $snippet = new SnippetDocument();
        self::setPrivateProperty($snippet, 'uuid', '1234');
        $event = new SnippetModifiedEvent($snippet, 'de', []);
        $this->defaultSnippetManager->loadWebspaces('1234')
            ->shouldNotBeCalled();

        $cacheInvalidationSubscriber->invalidateSnippetAreaOnModified($event);
    }

    public function testInvalidateSnippetAreaWhenCacheInvalidationIsFalse(): void
    {
        $snippet = new SnippetDocument();
        self::setPrivateProperty($snippet, 'uuid', '1234');
        $event = new SnippetModifiedEvent($snippet, 'de', []);
        $this->assignDefaultSnippet('1234', ['sulu_io' => ['area2']]);
        $this->cacheManager->invalidateReference('snippet_area', 'area2')
            ->shouldNotBeCalled();

        $this->cacheInvalidationSubscriber->invalidateSnippetAreaOnModified($event);
    }

    public function testInvalidateEveryAreaOfTheSnippet(): void
    {
        $cacheInvalidationSubscriber = new CacheInvalidationSubscriber(
            $this->defaultSnippetManager->reveal(),
            $this->cacheManager->reveal(),
            [
                ['key' => 'disabled', 'cache-invalidation' => 'false'],
                ['key' => 'header', 'cache-invalidation' => 'true'],
                ['key' => 'footer', 'cache-invalidation' => 'true'],
                ['key' => 'unassigned', 'cache-invalidation' => 'true'],
            ]
        );
        $this->assignDefaultSnippet('1234', ['sulu_io' => ['disabled', 'header'], 'blog' => ['header', 'footer']]);

        $this->cacheManager->invalidateReference('snippet_area', 'header')->shouldBeCalledOnce();
        $this->cacheManager->invalidateReference('snippet_area', 'footer')->shouldBeCalledOnce();
        $this->cacheManager->invalidateReference('snippet_area', 'disabled')->shouldNotBeCalled();
        $this->cacheManager->invalidateReference('snippet_area', 'unassigned')->shouldNotBeCalled();

        $cacheInvalidationSubscriber->collectAreasOfRemovedSnippet($this->createRemoveEvent('1234'));
        $cacheInvalidationSubscriber->invalidateSnippetAreaOnRemoved(new SnippetRemovedEvent('1234', null, null));
    }

    public function testInvalidateSnippetAreaOnTranslationChanges(): void
    {
        $snippet = new SnippetDocument();
        self::setPrivateProperty($snippet, 'uuid', '1234');
        $this->assignDefaultSnippet('1234', ['sulu_io' => ['area1']]);
        $subscribedEvents = CacheInvalidationSubscriber::getSubscribedEvents();

        $this->cacheManager->invalidateReference('snippet_area', 'area1')
            ->shouldBeCalledTimes(3);

        foreach ([
            new SnippetTranslationAddedEvent($snippet, 'de', []),
            new SnippetTranslationCopiedEvent($snippet, 'de', 'en', []),
            new SnippetTranslationRemovedEvent($snippet, 'de'),
        ] as $event) {
            $this->assertArrayHasKey($event::class, $subscribedEvents);
            $this->cacheInvalidationSubscriber->invalidateSnippetAreaOnModified($event);
        }
    }

    private function createRemoveEvent(string $uuid): RemoveEvent
    {
        $snippet = new SnippetDocument();
        self::setPrivateProperty($snippet, 'uuid', $uuid);

        return new RemoveEvent($snippet);
    }

    /**
     * @param array<string, string[]> $assignments area keys per webspace key
     */
    private function assignDefaultSnippet(string $uuid, array $assignments): void
    {
        $webspaces = [];
        $this->defaultSnippetManager->loadIdentifier(Argument::any(), Argument::any())->willReturn(null);

        foreach ($assignments as $webspaceKey => $areaKeys) {
            $webspace = new Webspace();
            $webspace->setKey($webspaceKey);
            $webspaces[] = $webspace;

            foreach ($areaKeys as $areaKey) {
                $this->defaultSnippetManager->loadIdentifier($webspaceKey, $areaKey)->willReturn($uuid);
            }
        }

        $this->defaultSnippetManager->loadWebspaces($uuid)->willReturn($webspaces);
    }
}
