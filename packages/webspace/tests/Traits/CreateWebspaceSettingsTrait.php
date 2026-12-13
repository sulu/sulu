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

namespace Sulu\Webspace\Tests\Traits;

use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Messenger\Infrastructure\Symfony\Messenger\FlushMiddleware\EnableFlushStamp;
use Sulu\Webspace\Application\Message\ApplyWorkflowTransitionWebspaceSettingsMessage;
use Sulu\Webspace\Application\Message\CreateOrModifyWebspaceSettingsMessage;
use Sulu\Webspace\Domain\Model\WebspaceSettingsInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\HandledStamp;

trait CreateWebspaceSettingsTrait
{
    /**
     * @param array<string, array{draft?: array<string, mixed>, live?: array<string, mixed>}> $dataSet
     */
    protected static function createWebspaceSettings(string $webspaceKey, array $dataSet): WebspaceSettingsInterface
    {
        $messageBus = self::getContainer()->get('sulu_message_bus');

        $webspaceSettings = null;
        foreach ($dataSet as $locale => $localeData) {
            $data = ['locale' => $locale, ...($localeData['live'] ?? $localeData['draft'] ?? [])];

            /** @var HandledStamp $handledStamp */
            $handledStamp = $messageBus
                ->dispatch(new Envelope(new CreateOrModifyWebspaceSettingsMessage(['webspaceKey' => $webspaceKey], $data), [new EnableFlushStamp()]))
                ->last(HandledStamp::class);
            /** @var WebspaceSettingsInterface $webspaceSettings */
            $webspaceSettings = $handledStamp->getResult();

            if (!isset($localeData['live'])) {
                continue;
            }

            $messageBus->dispatch(new Envelope(
                new ApplyWorkflowTransitionWebspaceSettingsMessage(
                    ['webspaceKey' => $webspaceKey],
                    $locale,
                    WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH,
                ),
                [new EnableFlushStamp()],
            ));

            if (isset($localeData['draft'])) {
                $messageBus->dispatch(new Envelope(
                    new CreateOrModifyWebspaceSettingsMessage(
                        ['webspaceKey' => $webspaceKey],
                        ['locale' => $locale, ...$localeData['draft']],
                    ),
                    [new EnableFlushStamp()],
                ));
            }
        }

        if (null === $webspaceSettings) {
            throw new \InvalidArgumentException('The data set must contain at least one locale.');
        }

        return $webspaceSettings;
    }
}
