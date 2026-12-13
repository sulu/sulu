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

namespace Sulu\Snippet\Tests\Unit\Infrastructure\Sulu\HttpCache\EventSubscriber;

use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Bundle\HttpCacheBundle\Cache\CacheManagerInterface;
use Sulu\Content\Application\ContentAggregator\ContentAggregatorInterface;
use Sulu\Content\Domain\Exception\ContentNotFoundException;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Snippet\Domain\Event\SnippetRemovedEvent;
use Sulu\Snippet\Domain\Event\SnippetTranslationRemovedEvent;
use Sulu\Snippet\Domain\Event\SnippetWorkflowTransitionAppliedEvent;
use Sulu\Snippet\Domain\Model\Snippet;
use Sulu\Snippet\Domain\Model\SnippetArea;
use Sulu\Snippet\Domain\Model\SnippetAreaInterface;
use Sulu\Snippet\Domain\Repository\SnippetAreaRepositoryInterface;
use Sulu\Snippet\Infrastructure\Sulu\HttpCache\EventSubscriber\SnippetCacheInvalidationSubscriber;
use Symfony\Component\EventDispatcher\EventDispatcher;

class SnippetCacheInvalidationSubscriberTest extends TestCase
{
    use ProphecyTrait;

    /**
     * @var ObjectProphecy<CacheManagerInterface>
     */
    private ObjectProphecy $cacheManager;

    /**
     * @var ObjectProphecy<ContentAggregatorInterface>
     */
    private ObjectProphecy $contentAggregator;

    /**
     * @var ObjectProphecy<SnippetAreaRepositoryInterface>
     */
    private ObjectProphecy $snippetAreaRepository;

    private SnippetCacheInvalidationSubscriber $subscriber;

    protected function setUp(): void
    {
        $this->cacheManager = $this->prophesize(CacheManagerInterface::class);
        $this->contentAggregator = $this->prophesize(ContentAggregatorInterface::class);
        $this->snippetAreaRepository = $this->prophesize(SnippetAreaRepositoryInterface::class);
        $this->snippetAreaRepository->findBy(Argument::any())->willReturn($this->createSnippetAreas([]));

        $this->subscriber = new SnippetCacheInvalidationSubscriber(
            $this->cacheManager->reveal(),
            $this->contentAggregator->reveal(),
            $this->snippetAreaRepository->reveal(),
            []
        );
    }

    public function testInvalidateTagOnPublish(): void
    {
        $snippet = new Snippet('snippet-uuid-123');

        $event = new SnippetWorkflowTransitionAppliedEvent(
            $snippet,
            WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH,
            'en'
        );

        $this->contentAggregator->aggregate($snippet, [
            'locale' => 'en',
            'stage' => 'live',
        ])->willThrow(ContentNotFoundException::class);

        $this->cacheManager->invalidateTag('snippet-uuid-123')
            ->shouldBeCalled();

        $this->subscriber->onWorkflowTransition($event);
    }

    public function testInvalidateTagOnUnpublish(): void
    {
        $snippet = new Snippet('snippet-uuid-789');

        $event = new SnippetWorkflowTransitionAppliedEvent(
            $snippet,
            WorkflowInterface::WORKFLOW_TRANSITION_UNPUBLISH,
            'en'
        );

        $this->contentAggregator->aggregate($snippet, [
            'locale' => 'en',
            'stage' => 'live',
        ])->willThrow(ContentNotFoundException::class);

        $this->cacheManager->invalidateTag('snippet-uuid-789')
            ->shouldBeCalled();

        $this->subscriber->onWorkflowTransition($event);
    }

    public function testDoesNotInvalidateOnNonPublishTransition(): void
    {
        $snippet = new Snippet('snippet-uuid-999');

        $event = new SnippetWorkflowTransitionAppliedEvent(
            $snippet,
            'request_for_review',
            'en'
        );

        $this->cacheManager->invalidateReference()->shouldNotBeCalled();
        $this->cacheManager->invalidateTag()->shouldNotBeCalled();

        $this->subscriber->onWorkflowTransition($event);
    }

    public function testInvalidateOnRemove(): void
    {
        $event = new SnippetRemovedEvent(
            'snippet-uuid-456',
            'Test Snippet',
            ['locales' => ['en', 'de']]
        );

        $this->cacheManager->invalidateTag('snippet-uuid-456')
            ->shouldBeCalled();

        $this->subscriber->onSnippetRemoved($event);
    }

    public function testInvalidateSnippetAreaOnPublish(): void
    {
        $snippet = new Snippet('snippet-uuid-with-area');
        $dimensionContent = new \Sulu\Snippet\Domain\Model\SnippetDimensionContent($snippet);
        $dimensionContent->setTemplateKey('footer');

        $event = new SnippetWorkflowTransitionAppliedEvent(
            $snippet,
            WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH,
            'en'
        );

        $areas = [
            'footer' => [
                'areaKey' => 'footer',
                'template' => 'footer',
                'cache-invalidation' => true,
            ],
        ];

        $subscriber = new SnippetCacheInvalidationSubscriber(
            $this->cacheManager->reveal(),
            $this->contentAggregator->reveal(),
            $this->snippetAreaRepository->reveal(),
            $areas
        );

        $this->snippetAreaRepository->findBy(['snippetUuid' => 'snippet-uuid-with-area'])->willReturn($this->createSnippetAreas([['footer', 'sulu-io', $snippet]]));

        $this->contentAggregator->aggregate($snippet, [
            'locale' => 'en',
            'stage' => 'live',
        ])->willReturn($dimensionContent);

        $this->cacheManager->invalidateTag('snippet-uuid-with-area')
            ->shouldBeCalled();
        $this->cacheManager->invalidateReference(SnippetAreaInterface::RESOURCE_KEY, 'footer')
            ->shouldBeCalled();

        $subscriber->onWorkflowTransition($event);
    }

    public function testDoesNotInvalidateSnippetAreaWhenCacheInvalidationDisabled(): void
    {
        $snippet = new Snippet('snippet-uuid-no-cache');
        $dimensionContent = new \Sulu\Snippet\Domain\Model\SnippetDimensionContent($snippet);
        $dimensionContent->setTemplateKey('header');

        $event = new SnippetWorkflowTransitionAppliedEvent(
            $snippet,
            WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH,
            'en'
        );

        $areas = [
            'header' => [
                'areaKey' => 'header',
                'template' => 'header',
                'cache-invalidation' => false,
            ],
        ];

        $subscriber = new SnippetCacheInvalidationSubscriber(
            $this->cacheManager->reveal(),
            $this->contentAggregator->reveal(),
            $this->snippetAreaRepository->reveal(),
            $areas
        );

        $this->snippetAreaRepository->findBy(['snippetUuid' => 'snippet-uuid-no-cache'])->willReturn($this->createSnippetAreas([['header', 'sulu-io', $snippet]]));

        $this->contentAggregator->aggregate($snippet, [
            'locale' => 'en',
            'stage' => 'live',
        ])->willReturn($dimensionContent);

        $this->cacheManager->invalidateTag('snippet-uuid-no-cache')
            ->shouldBeCalled();
        $this->cacheManager->invalidateReference(SnippetAreaInterface::RESOURCE_KEY, 'header')
            ->shouldNotBeCalled();

        $subscriber->onWorkflowTransition($event);
    }

    public function testInvalidatesOnlyTheAreasTheSnippetIsChosenIn(): void
    {
        $snippet = new Snippet('snippet-uuid-chosen');
        $areas = [];
        foreach (['header', 'footer', 'disabled', 'unchosen'] as $areaKey) {
            $areas[$areaKey] = ['areaKey' => $areaKey, 'template' => 'footer', 'cache-invalidation' => 'disabled' !== $areaKey];
        }

        $this->snippetAreaRepository->findBy(['snippetUuid' => 'snippet-uuid-chosen'])->willReturn($this->createSnippetAreas([
            ['header', 'sulu-io', $snippet],
            ['header', 'blog', $snippet],
            ['footer', 'blog', $snippet],
            ['disabled', 'sulu-io', $snippet],
        ]));
        $this->contentAggregator->aggregate($snippet, ['locale' => 'en', 'stage' => 'live'])
            ->willThrow(ContentNotFoundException::class);

        $subscriber = new SnippetCacheInvalidationSubscriber(
            $this->cacheManager->reveal(),
            $this->contentAggregator->reveal(),
            $this->snippetAreaRepository->reveal(),
            $areas
        );

        $this->cacheManager->invalidateTag('snippet-uuid-chosen')->shouldBeCalled();
        $this->cacheManager->invalidateReference(SnippetAreaInterface::RESOURCE_KEY, 'header')->shouldBeCalledOnce();
        $this->cacheManager->invalidateReference(SnippetAreaInterface::RESOURCE_KEY, 'footer')->shouldBeCalledOnce();
        $this->cacheManager->invalidateReference(SnippetAreaInterface::RESOURCE_KEY, 'disabled')->shouldNotBeCalled();
        $this->cacheManager->invalidateReference(SnippetAreaInterface::RESOURCE_KEY, 'unchosen')->shouldNotBeCalled();

        $subscriber->onWorkflowTransition(new SnippetWorkflowTransitionAppliedEvent(
            $snippet,
            WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH,
            'en'
        ));
    }

    public function testInvalidateTagOnTranslationRemoved(): void
    {
        $this->cacheManager->invalidateTag('snippet-uuid-translation')->shouldBeCalled();

        $eventDispatcher = new EventDispatcher();
        $eventDispatcher->addSubscriber($this->subscriber);
        $eventDispatcher->dispatch(
            new SnippetTranslationRemovedEvent(new Snippet('snippet-uuid-translation'), 'de')
        );
    }

    /**
     * @param array<array{string, string, Snippet|null}> $assignments
     *
     * @return \Generator<SnippetArea>
     */
    private function createSnippetAreas(array $assignments): \Generator
    {
        foreach ($assignments as [$areaKey, $webspaceKey, $snippet]) {
            $snippetArea = new SnippetArea($areaKey, $webspaceKey);
            $snippetArea->setSnippet($snippet);

            yield $snippetArea;
        }
    }
}
