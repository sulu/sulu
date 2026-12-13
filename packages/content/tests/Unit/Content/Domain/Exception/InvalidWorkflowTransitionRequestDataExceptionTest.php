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

namespace Sulu\Content\Tests\Unit\Content\Domain\Exception;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Sulu\Component\Rest\FlattenExceptionNormalizer;
use Sulu\Content\Domain\Exception\InvalidWorkflowTransitionRequestDataException;
use Symfony\Component\ErrorHandler\Exception\FlattenException;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[CoversClass(InvalidWorkflowTransitionRequestDataException::class)]
class InvalidWorkflowTransitionRequestDataExceptionTest extends TestCase
{
    use ProphecyTrait;

    public function testItTakesTheMessagesInTheDocumentedFormatAndAnswersWithTheCode1109(): void
    {
        $messages = [['key' => 'my_bundle.publish_at_required', 'parameters' => []]];

        $exception = new InvalidWorkflowTransitionRequestDataException($messages);

        $this->assertSame($messages, $exception->getMessageTranslations());
        $this->assertSame(InvalidWorkflowTransitionRequestDataException::EXCEPTION_CODE_INVALID_DATA, $exception->getCode());
        $this->assertSame(1109, $exception->getCode());
    }

    public function testTheNormalizerTranslatesTheDocumentedFormatIntoTheDetail(): void
    {
        $exception = new InvalidWorkflowTransitionRequestDataException([
            ['key' => 'my_bundle.publish_at_required', 'parameters' => []],
            ['key' => 'my_bundle.too_early', 'parameters' => ['date' => '2026-12-01']],
        ]);
        $flattenException = FlattenException::createFromThrowable($exception);
        $context = ['exception' => $exception, 'debug' => false];

        $decorated = $this->prophesize(NormalizerInterface::class);
        $decorated->normalize($flattenException, 'json', $context)->willReturn(['message' => 'Bad Request']);
        $translator = $this->prophesize(TranslatorInterface::class);
        $translator->trans('my_bundle.publish_at_required', [], 'admin')->willReturn('Publish date is required.');
        $translator->trans('my_bundle.too_early', ['{date}' => '2026-12-01'], 'admin')->willReturn('2026-12-01 is too early.');

        $result = (new FlattenExceptionNormalizer($decorated->reveal(), $translator->reveal()))
            ->normalize($flattenException, 'json', $context);

        $this->assertSame(1109, $result['code']);
        $this->assertSame('Publish date is required. 2026-12-01 is too early.', $result['detail']);
    }
}
