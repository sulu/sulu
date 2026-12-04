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

namespace Sulu\Webspace\Tests\Unit\Infrastructure\Sulu\RequestWorkflow;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Sulu\Content\Application\ContentMetadataInspector\ContentMetadataInspectorInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestSubmittingEvent;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestNotCreatedException;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Sulu\Webspace\Domain\Model\WebspaceSettingsInterface;
use Sulu\Webspace\Domain\Repository\WebspaceSettingsRepositoryInterface;
use Sulu\Webspace\Infrastructure\Sulu\RequestWorkflow\WebspaceSettingsSubmitTransitionSubscriber;

#[CoversClass(WebspaceSettingsSubmitTransitionSubscriber::class)]
class WebspaceSettingsSubmitTransitionSubscriberTest extends TestCase
{
    use ProphecyTrait;

    public function testLoadsTheSettingsOfTheWebspaceWithTheDraftAndLiveDimensionsOfTheLocale(): void
    {
        $repository = $this->prophesize(WebspaceSettingsRepositoryInterface::class);
        $repository->findOneBy(
            ['webspaceKey' => 'sulu-io'],
            Argument::that(static function(array $selects): bool {
                $content = $selects[WebspaceSettingsRepositoryInterface::SELECT_WEBSPACE_SETTINGS_CONTENT] ?? null;

                return \is_array($content)
                    && ['locale' => ['en'], 'stage' => [DimensionContentInterface::STAGE_DRAFT, DimensionContentInterface::STAGE_LIVE]] === ($content['dimensionAttributes'] ?? null);
            }),
        )->willReturn(null)->shouldBeCalledOnce();

        $subscriber = $this->createSubscriber($repository->reveal());

        // Content that is gone cannot enter review, which ends the run after the load.
        $this->expectException(WorkflowTransitionRequestNotCreatedException::class);

        $subscriber->onSubmitting($this->createEvent(WebspaceSettingsInterface::RESOURCE_KEY));
    }

    public function testLeavesAnotherResourceToItsOwnSubscriber(): void
    {
        $repository = $this->prophesize(WebspaceSettingsRepositoryInterface::class);
        $repository->findOneBy(Argument::cetera())->shouldNotBeCalled();

        $this->createSubscriber($repository->reveal())->onSubmitting($this->createEvent('pages'));
    }

    private function createSubscriber(WebspaceSettingsRepositoryInterface $repository): WebspaceSettingsSubmitTransitionSubscriber
    {
        return new WebspaceSettingsSubmitTransitionSubscriber(
            $this->prophesize(ContentWorkflowInterface::class)->reveal(),
            $this->prophesize(ContentMetadataInspectorInterface::class)->reveal(),
            $repository,
        );
    }

    private function createEvent(string $resourceKey): WorkflowTransitionRequestSubmittingEvent
    {
        return new WorkflowTransitionRequestSubmittingEvent(
            new WorkflowTransitionRequest($resourceKey, 'sulu-io', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED),
            ['message' => 'Please check'],
        );
    }
}
