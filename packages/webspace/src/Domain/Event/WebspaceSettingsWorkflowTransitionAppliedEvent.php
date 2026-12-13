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

namespace Sulu\Webspace\Domain\Event;

use Sulu\Webspace\Domain\Model\WebspaceSettingsInterface;

class WebspaceSettingsWorkflowTransitionAppliedEvent extends AbstractWebspaceSettingsEvent
{
    public function __construct(
        WebspaceSettingsInterface $webspaceSettings,
        private string $workflowTransitionName,
        string $locale,
    ) {
        parent::__construct($webspaceSettings, $locale);
    }

    public function getWorkflowTransitionName(): string
    {
        return $this->workflowTransitionName;
    }

    public function getEventType(): string
    {
        return 'workflow_transition.' . $this->workflowTransitionName;
    }
}
