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

class WebspaceSettingsWorkflowTransitionRequestEvent extends AbstractWebspaceSettingsEvent
{
    /**
     * @param array<string, scalar|null> $context
     */
    public function __construct(
        WebspaceSettingsInterface $webspaceSettings,
        private string $action,
        string $locale,
        private array $context,
    ) {
        parent::__construct($webspaceSettings, $locale);
    }

    public function getAction(): string
    {
        return $this->action;
    }

    public function getEventType(): string
    {
        return 'workflow_transition_request.' . $this->action;
    }

    /**
     * @return array<string, scalar|null>
     */
    public function getEventContext(): array
    {
        return $this->context;
    }
}
