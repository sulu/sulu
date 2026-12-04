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
use Sulu\Bundle\SnippetBundle\Domain\Event\SnippetModifiedEvent;
use Sulu\Bundle\SnippetBundle\Domain\Event\SnippetRemovedEvent;
use Sulu\Bundle\SnippetBundle\Domain\Event\WebspaceDefaultSnippetModifiedEvent;
use Sulu\Bundle\SnippetBundle\Domain\Event\WebspaceDefaultSnippetRemovedEvent;
use Sulu\Bundle\SnippetBundle\Snippet\DefaultSnippetManagerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class CacheInvalidationSubscriber implements EventSubscriberInterface
{
    /**
     * @param array<int, array{
     *     key: string,
     *     template: string,
     *     cache-invalidation: string
     * }> $areas
     */
    public function __construct(
        ?DefaultSnippetManagerInterface $defaultSnippetManager,
        private ?CacheManager $cacheManager,
        private array $areas
    ) {
        if (null !== $defaultSnippetManager) {
            @trigger_deprecation(
                'sulu/sulu',
                '2.6',
                'Passing the $defaultSnippetManager argument to the CacheInvalidationSubscriber is deprecated!'
            );
        }
    }

    public static function getSubscribedEvents()
    {
        return [
            WebspaceDefaultSnippetModifiedEvent::class => 'invalidateSnippetAreaOnAreaModified',
            WebspaceDefaultSnippetRemovedEvent::class => 'invalidateSnippetAreaOnAreaRemoved',
            SnippetModifiedEvent::class => 'invalidateSnippetAreaOnModified',
            SnippetRemovedEvent::class => 'invalidateSnippetAreaOnRemoved',
        ];
    }

    public function invalidateSnippetAreaOnModified(SnippetModifiedEvent $event): void
    {
        $template = $event->getSnippetDocument()->getStructureType();

        $this->invalidateSnippetAreas(fn (array $area) => $area['template'] === $template);
    }

    public function invalidateSnippetAreaOnRemoved(SnippetRemovedEvent $event): void
    {
        // The event does not know the template of the removed snippet.
        $this->invalidateSnippetAreas(fn (array $area) => true);
    }

    public function invalidateSnippetAreaOnAreaRemoved(WebspaceDefaultSnippetRemovedEvent $event): void
    {
        $this->invalidateSnippetAreas(fn (array $area) => $area['key'] === $event->getSnippetAreaKey());
    }

    public function invalidateSnippetAreaOnAreaModified(WebspaceDefaultSnippetModifiedEvent $event): void
    {
        $this->invalidateSnippetAreas(fn (array $area) => $area['key'] === $event->getSnippetAreaKey());
    }

    /**
     * @param \Closure(array{key: string, template: string, cache-invalidation: string}): bool $filter
     */
    private function invalidateSnippetAreas(\Closure $filter): void
    {
        $cacheManager = $this->cacheManager;
        if (!$cacheManager) {
            return;
        }

        foreach ($this->areas as $area) {
            if ('false' === $area['cache-invalidation'] || !$filter($area)) {
                continue;
            }

            $cacheManager->invalidateReference('snippet_area', $area['key']);
        }
    }
}
