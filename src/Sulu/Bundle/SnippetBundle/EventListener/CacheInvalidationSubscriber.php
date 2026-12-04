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

namespace Sulu\Bundle\SnippetBundle\EventListener;

use Sulu\Bundle\HttpCacheBundle\Cache\CacheManager;
use Sulu\Bundle\SnippetBundle\Document\SnippetDocument;
use Sulu\Bundle\SnippetBundle\Domain\Event\SnippetModifiedEvent;
use Sulu\Bundle\SnippetBundle\Domain\Event\SnippetRemovedEvent;
use Sulu\Bundle\SnippetBundle\Domain\Event\SnippetTranslationAddedEvent;
use Sulu\Bundle\SnippetBundle\Domain\Event\SnippetTranslationCopiedEvent;
use Sulu\Bundle\SnippetBundle\Domain\Event\SnippetTranslationRemovedEvent;
use Sulu\Bundle\SnippetBundle\Domain\Event\WebspaceDefaultSnippetModifiedEvent;
use Sulu\Bundle\SnippetBundle\Domain\Event\WebspaceDefaultSnippetRemovedEvent;
use Sulu\Bundle\SnippetBundle\Snippet\DefaultSnippetManagerInterface;
use Sulu\Component\DocumentManager\Event\RemoveEvent;
use Sulu\Component\DocumentManager\Events;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class CacheInvalidationSubscriber implements EventSubscriberInterface
{
    /**
     * @var array<string, string[]>
     */
    private array $removedSnippetAreaKeys = [];

    /**
     * @param array<int, array{
     *     key: string,
     *     cache-invalidation: string
     * }> $areas
     */
    public function __construct(
        private DefaultSnippetManagerInterface $defaultSnippetManager,
        private ?CacheManager $cacheManager,
        private array $areas
    ) {
    }

    public static function getSubscribedEvents()
    {
        return [
            WebspaceDefaultSnippetModifiedEvent::class => 'invalidateSnippetAreaOnAreaModified',
            WebspaceDefaultSnippetRemovedEvent::class => 'invalidateSnippetAreaOnAreaRemoved',
            SnippetModifiedEvent::class => 'invalidateSnippetAreaOnModified',
            SnippetRemovedEvent::class => 'invalidateSnippetAreaOnRemoved',
            SnippetTranslationAddedEvent::class => 'invalidateSnippetAreaOnModified',
            SnippetTranslationCopiedEvent::class => 'invalidateSnippetAreaOnModified',
            SnippetTranslationRemovedEvent::class => 'invalidateSnippetAreaOnModified',
            Events::REMOVE => ['collectAreasOfRemovedSnippet', 1024],
        ];
    }

    public function invalidateSnippetAreaOnModified(SnippetModifiedEvent|SnippetTranslationAddedEvent|SnippetTranslationCopiedEvent|SnippetTranslationRemovedEvent $event): void
    {
        if (!$this->cacheManager) {
            return;
        }

        $this->invalidateAreaKeys($this->loadAreaKeys($event->getResourceId()));
    }

    /**
     * The areas have to be read before the removal, which also removes the snippet from them.
     */
    public function collectAreasOfRemovedSnippet(RemoveEvent $event): void
    {
        $document = $event->getDocument();

        if (!$this->cacheManager || !$document instanceof SnippetDocument) {
            return;
        }

        $this->removedSnippetAreaKeys[$document->getUuid()] = $this->loadAreaKeys($document->getUuid());
    }

    public function invalidateSnippetAreaOnRemoved(SnippetRemovedEvent $event): void
    {
        $snippetUuid = $event->getResourceId();
        $this->invalidateAreaKeys($this->removedSnippetAreaKeys[$snippetUuid] ?? []);
        unset($this->removedSnippetAreaKeys[$snippetUuid]);
    }

    public function invalidateSnippetAreaOnAreaRemoved(WebspaceDefaultSnippetRemovedEvent $event): void
    {
        $this->invalidateAreaKeys([$event->getSnippetAreaKey()]);
    }

    public function invalidateSnippetAreaOnAreaModified(WebspaceDefaultSnippetModifiedEvent $event): void
    {
        $this->invalidateAreaKeys([$event->getSnippetAreaKey()]);
    }

    /**
     * @param string[] $areaKeys
     */
    private function invalidateAreaKeys(array $areaKeys): void
    {
        if (!$this->cacheManager) {
            return;
        }

        foreach ($this->areas as $area) {
            if (!\in_array($area['key'], $areaKeys, true) || 'false' === $area['cache-invalidation']) {
                continue;
            }

            $this->cacheManager->invalidateReference('snippet_area', $area['key']);
        }
    }

    /**
     * @return string[]
     */
    private function loadAreaKeys(string $snippetUuid): array
    {
        $areaKeys = [];

        foreach ($this->defaultSnippetManager->loadWebspaces($snippetUuid) as $webspace) {
            foreach ($this->areas as $area) {
                if ($this->defaultSnippetManager->loadIdentifier($webspace->getKey(), $area['key']) === $snippetUuid) {
                    $areaKeys[] = $area['key'];
                }
            }
        }

        return $areaKeys;
    }
}
