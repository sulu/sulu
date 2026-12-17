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

namespace Sulu\Notifier\Tests\Unit\Application\Renderer;

use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Sulu\Notifier\Application\Notification\ChatNotification;
use Sulu\Notifier\Application\Notification\NotificationData;
use Sulu\Notifier\Application\Renderer\SlackNotificationRenderer;
use Symfony\Component\Notifier\Message\ChatMessage;
use Symfony\Component\Notifier\Recipient\NoRecipient;
use Symfony\Contracts\Translation\TranslatorInterface;

class SlackNotificationRendererTest extends TestCase
{
    use ProphecyTrait;

    private SlackNotificationRenderer $renderer;

    protected function setUp(): void
    {
        $translator = $this->prophesize(TranslatorInterface::class);
        $translator->trans('sulu_notifier.action.open', [], 'admin', 'en')->willReturn('Open');
        $this->renderer = new SlackNotificationRenderer($translator->reveal(), 'en');
    }

    public function testSupportsOnlySlackChannels(): void
    {
        $data = new NotificationData(new \stdClass(), 'Subject', 'Description');

        self::assertTrue($this->renderer->supports($data, 'chat/slack'));
        self::assertTrue($this->renderer->supports($data, 'chat/slack_ops'));
        self::assertFalse($this->renderer->supports($data, 'chat/discord'));
        self::assertFalse($this->renderer->supports($data, 'email'));
    }

    public function testRenderBuildsHeaderSectionAndButton(): void
    {
        $notification = $this->renderer->render(
            new NotificationData(new \stdClass(), 'Page published', 'Adam published "News"', link: 'https://example.org/admin/#/pages/1'),
            'chat/slack',
        );

        self::assertInstanceOf(ChatNotification::class, $notification);
        self::assertSame(['chat/slack'], $notification->getChannels(new NoRecipient()));

        $message = $notification->asChatMessage(new NoRecipient());
        self::assertSame('Page published', $message->getSubject());

        $blocks = self::blocks($message);
        self::assertSame('header', $blocks[0]['type']);
        self::assertSame('Page published', $blocks[0]['text']['text']);
        self::assertSame('section', $blocks[1]['type']);
        self::assertSame('Adam published "News"', $blocks[1]['text']['text']);
        self::assertSame('actions', $blocks[2]['type']);
        self::assertSame('Open', $blocks[2]['elements'][0]['text']['text']);
        self::assertSame('https://example.org/admin/#/pages/1', $blocks[2]['elements'][0]['url']);
        self::assertCount(3, $blocks);
    }

    public function testRenderWithoutLinkHasNoButton(): void
    {
        $message = $this->message(new NotificationData(new \stdClass(), 'Subject', 'Description'));

        self::assertCount(2, self::blocks($message));
    }

    public function testRenderIgnoresLinkWithoutHttpScheme(): void
    {
        $message = $this->message(
            new NotificationData(new \stdClass(), 'Subject', 'Description', link: 'javascript:alert(1)'),
        );

        self::assertCount(2, self::blocks($message));
    }

    public function testRenderEscapesMrkdwnAndTruncatesHeader(): void
    {
        $message = $this->message(
            new NotificationData(new \stdClass(), \str_repeat('a', 200) . '<!channel>', 'by <https://evil.example|click> & co'),
        );

        $blocks = self::blocks($message);
        self::assertLessThanOrEqual(150, \strlen($blocks[0]['text']['text']));
        self::assertStringEndsWith('...', $blocks[0]['text']['text']);
        self::assertSame('by &lt;https://evil.example|click&gt; &amp; co', $blocks[1]['text']['text']);
        self::assertStringContainsString('&lt;!channel&gt;', $message->getSubject());
    }

    private function message(NotificationData $data): ChatMessage
    {
        $notification = $this->renderer->render($data, 'chat/slack');
        self::assertInstanceOf(ChatNotification::class, $notification);

        return $notification->asChatMessage(new NoRecipient());
    }

    /**
     * @return list<array{type: string, text: array{text: string}, elements: list<array{text: array{text: string}, url: string}>}>
     */
    private static function blocks(ChatMessage $message): array
    {
        /** @var list<array{type: string, text: array{text: string}, elements: list<array{text: array{text: string}, url: string}>}> $blocks */
        $blocks = $message->getOptions()?->toArray()['blocks'] ?? [];

        return $blocks;
    }
}
