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

namespace Sulu\Content\Domain\Exception;

use Sulu\Component\Rest\Exception\TranslationErrorMessagesExceptionInterface;

/**
 * For a listener of `WorkflowTransitionRequestSubmittingEvent` to refuse the data of the request form.
 * The caller answers with 400 and the translated messages.
 */
class InvalidWorkflowTransitionRequestDataException extends \RuntimeException implements TranslationErrorMessagesExceptionInterface
{
    public const EXCEPTION_CODE_INVALID_DATA = 1109;

    /**
     * Each message is an array with a translation key and its parameters, for example
     * `[['key' => 'my_bundle.publish_at_required', 'parameters' => []]]`. A plain list of keys is not accepted.
     *
     * @param list<array{key: string, parameters: array<string, float|int|string>}> $messages translation keys the admin shows the requester
     */
    public function __construct(
        private readonly array $messages = [],
        string $message = 'The data of the workflow transition request is invalid.',
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, self::EXCEPTION_CODE_INVALID_DATA, $previous);
    }

    public function getMessageTranslations(): array
    {
        return $this->messages;
    }
}
