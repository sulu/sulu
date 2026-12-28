<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\WebsiteBundle\Tests\Unit\Extension;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

class SeoTemplateTest extends TestCase
{
    /**
     * @param array<string, array{locale: string, url: string, alternate?: bool}>|null $localizations
     * @param array<string, string> $expectedLinks
     */
    #[DataProvider('provideLocalizations')]
    public function testAlternateLinks(?array $localizations, array $expectedLinks): void
    {
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 3) . '/Resources/views', 'SuluWebsite');

        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addFunction(new TwigFunction('sulu_content_path', static fn (string $url): string => $url));

        $html = $twig->render('@SuluWebsite/Extension/seo.html.twig', [
            'app' => ['request' => Request::create('https://example.com/page')],
            'content' => ['title' => 'Page'],
            'localizations' => $localizations,
            'shadowBaseLocale' => null,
        ]);

        \preg_match_all('/<link rel="alternate" href="([^"]+)" hreflang="([^"]+)">/', $html, $matches);

        $this->assertSame($expectedLinks, \array_combine($matches[2], $matches[1]));
        $this->assertStringContainsString('<link rel="canonical" href="https://example.com/page">', $html);
    }

    /**
     * @return iterable<string, array{array<string, array{locale: string, url: string, alternate?: bool}>|null, array<string, string>}>
     */
    public static function provideLocalizations(): iterable
    {
        $german = ['locale' => 'de_de', 'url' => 'https://example.com/seite'];
        $english = ['locale' => 'en_de', 'url' => 'https://example.com/en/page'];
        $french = ['locale' => 'fr_de', 'url' => 'https://example.com/fr'];

        yield 'no localizations' => [null, []];

        yield 'one localization' => [
            ['de_de' => $german + ['alternate' => true]],
            [],
        ];

        yield 'page exists in one of three localizations' => [
            [
                'de_de' => $german + ['alternate' => true],
                'en_de' => $english + ['alternate' => false],
                'fr_de' => $french + ['alternate' => false],
            ],
            [],
        ];

        yield 'page exists in two of three localizations' => [
            [
                'de_de' => $german + ['alternate' => true],
                'en_de' => $english + ['alternate' => true],
                'fr_de' => $french + ['alternate' => false],
            ],
            ['de-de' => 'https://example.com/seite', 'en-de' => 'https://example.com/en/page'],
        ];

        yield 'localizations without alternate flag' => [
            ['de_de' => $german, 'en_de' => $english],
            ['de-de' => 'https://example.com/seite', 'en-de' => 'https://example.com/en/page'],
        ];
    }
}
