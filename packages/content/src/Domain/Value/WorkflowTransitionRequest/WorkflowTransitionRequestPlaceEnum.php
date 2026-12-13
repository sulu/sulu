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

namespace Sulu\Content\Domain\Value\WorkflowTransitionRequest;

use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;

/**
 * The persisted part of a request's state. Everything else is derived from the decision rows by
 * {@see WorkflowTransitionRequest::getStatus()}.
 */
enum WorkflowTransitionRequestPlaceEnum: string
{
    /** Made once the pre-validators passed. It waits for the requester's form data and has no reviewers yet. */
    case CREATED = 'created';
    case OPEN = 'open';
    case CANCELLED = 'cancelled';
    case PUBLISHED = 'published';
    case BYPASSED = 'bypassed';

    /**
     * Whether the request is unfinished. It holds the active key, so a content and locale has one at most.
     */
    public function isActive(): bool
    {
        return self::CREATED === $this || self::OPEN === $this;
    }

    /**
     * Whether validators and reviewers may act on it and it locks the content. A created request has not
     * been handed over yet, so the content stays editable and a new request replaces it.
     */
    public function isReviewable(): bool
    {
        return self::OPEN === $this;
    }
}
