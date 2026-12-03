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
use Sulu\Notifier\Application\Notification\NotificationData;
use Sulu\Notifier\Application\Renderer\PlaintextNotificationRenderer;
use Symfony\Component\Notifier\Recipient\NoRecipient;

class PlaintextNotificationRendererTest extends TestCase
{
    public function testSupportsAnyDataAndChannel(): void
    {
        $renderer = new PlaintextNotificationRenderer();
        $data = new NotificationData(new \stdClass(), 'Subject', 'Description');

        self::assertTrue($renderer->supports($data, 'chat/slack'));
        self::assertTrue($renderer->supports($data, 'email'));
    }

    public function testRenderCreatesNotificationForOnlyTheGivenChannel(): void
    {
        $notification = (new PlaintextNotificationRenderer())->render(
            new NotificationData(new \stdClass(), 'Page published', 'Adam published the page "News"'),
            'chat/slack',
        );

        self::assertSame('Page published', $notification->getSubject());
        self::assertSame('Adam published the page "News"', $notification->getContent());
        self::assertSame(['chat/slack'], $notification->getChannels(new NoRecipient()));
    }

    public function testRenderAppendsLink(): void
    {
        $notification = (new PlaintextNotificationRenderer())->render(
            new NotificationData(new \stdClass(), 'Subject', 'Description', link: 'https://example.org/admin/#/pages/1?a=1&b=2'),
            'chat/slack',
        );

        self::assertSame("Description\n\nhttps://example.org/admin/#/pages/1?a=1&b=2", $notification->getContent());
    }

    public function testRenderEscapesChatMarkup(): void
    {
        $notification = (new PlaintextNotificationRenderer())->render(
            new NotificationData(new \stdClass(), '<!channel> & more', 'by <https://evil.example|click>'),
            'chat/slack',
        );

        self::assertSame('&lt;!channel&gt; &amp; more', $notification->getSubject());
        self::assertSame('by &lt;https://evil.example|click&gt;', $notification->getContent());
    }

    public function testRenderKeepsTextOfNonChatChannelsUnescaped(): void
    {
        $notification = (new PlaintextNotificationRenderer())->render(
            new NotificationData(new \stdClass(), 'Q&A <draft>', 'by Tom & Jerry'),
            'email',
        );

        self::assertSame('Q&A <draft>', $notification->getSubject());
        self::assertSame('by Tom & Jerry', $notification->getContent());
    }
}
