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
use Sulu\Notifier\Application\Notification\EmailNotification;
use Sulu\Notifier\Application\Notification\NotificationData;
use Sulu\Notifier\Application\Renderer\EmailNotificationRenderer;
use Symfony\Component\Mime\Email;
use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Component\Notifier\Recipient\NoRecipient;
use Symfony\Component\Notifier\Recipient\Recipient;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

class EmailNotificationRendererTest extends TestCase
{
    use ProphecyTrait;

    private EmailNotificationRenderer $renderer;

    private TranslatorInterface $translator;

    protected function setUp(): void
    {
        $translator = $this->prophesize(TranslatorInterface::class);
        $translator->trans('sulu_notifier.action.open', [], 'admin', 'en')->willReturn('Open');
        $this->translator = $translator->reveal();
        $this->renderer = new EmailNotificationRenderer($this->translator, 'en', $this->twig());
    }

    public function testSupportsOnlyTheEmailChannel(): void
    {
        $data = new NotificationData(new \stdClass(), 'Subject', 'Description');

        self::assertTrue($this->renderer->supports($data, 'email'));
        self::assertFalse($this->renderer->supports($data, 'chat/slack'));
    }

    public function testRenderBuildsHeadingTextAndButton(): void
    {
        $notification = $this->renderer->render(
            new NotificationData(new \stdClass(), 'Page published', "Adam published\n\"News\"", link: 'https://example.org/admin/#/pages/1?a=1&b=2'),
            'email',
        );

        self::assertInstanceOf(EmailNotification::class, $notification);
        self::assertSame(['email'], $notification->getChannels(new NoRecipient()));

        $email = $this->email($notification);
        self::assertSame('Page published', $email->getSubject());
        self::assertSame("Adam published\n\"News\"\n\nhttps://example.org/admin/#/pages/1?a=1&b=2", $email->getTextBody());

        $html = (string) $email->getHtmlBody();
        self::assertStringContainsString('<h1 style="margin:0 0 16px;font-size:20px">Page published</h1>', $html);
        self::assertStringContainsString('Adam published<br />' . "\n" . '&quot;News&quot;', $html);
        self::assertStringContainsString('href="https://example.org/admin/#/pages/1?a=1&amp;b=2"', $html);
        self::assertStringContainsString('>Open</a>', $html);
    }

    public function testRenderWithoutLinkHasNoButton(): void
    {
        $email = $this->email($this->renderer->render(new NotificationData(new \stdClass(), 'Subject', 'Description'), 'email'));

        self::assertSame('Description', $email->getTextBody());
        self::assertStringNotContainsString('<a ', (string) $email->getHtmlBody());
    }

    public function testRenderIgnoresLinkWithoutHttpScheme(): void
    {
        $email = $this->email($this->renderer->render(
            new NotificationData(new \stdClass(), 'Subject', 'Description', link: 'javascript:alert(1)'),
            'email',
        ));

        self::assertSame('Description', $email->getTextBody());
        self::assertStringNotContainsString('<a ', (string) $email->getHtmlBody());
    }

    public function testRenderEscapesHtml(): void
    {
        $email = $this->email($this->renderer->render(
            new NotificationData(new \stdClass(), '<script>x</script>', 'a <b>bold</b> & co'),
            'email',
        ));

        $html = (string) $email->getHtmlBody();
        self::assertStringContainsString('&lt;script&gt;x&lt;/script&gt;', $html);
        self::assertStringContainsString('a &lt;b&gt;bold&lt;/b&gt; &amp; co', $html);
        self::assertStringNotContainsString('<script>', $html);
    }

    public function testRenderUsesAnOverriddenTemplate(): void
    {
        $loader = new ChainLoader([
            new ArrayLoader(['@SuluNotifier/email/notification.html.twig' => '<b>{{ subject }}</b>{% if link %} {{ buttonLabel }}{% endif %}']),
            $this->loader(),
        ]);
        $renderer = new EmailNotificationRenderer($this->translator, 'en', new Environment($loader));

        $email = $this->email($renderer->render(
            new NotificationData(new \stdClass(), 'Custom', 'Description', link: 'https://example.org'),
            'email',
        ));

        self::assertSame('<b>Custom</b> Open', $email->getHtmlBody());
    }

    private function twig(): Environment
    {
        return new Environment($this->loader(), ['autoescape' => 'html']);
    }

    private function loader(): FilesystemLoader
    {
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 4) . '/templates', 'SuluNotifier');

        return $loader;
    }

    private function email(Notification $notification): Email
    {
        self::assertInstanceOf(EmailNotification::class, $notification);
        $email = $notification->asEmailMessage(new Recipient('to@example.org'))->getMessage();
        self::assertInstanceOf(Email::class, $email);

        return $email;
    }
}
