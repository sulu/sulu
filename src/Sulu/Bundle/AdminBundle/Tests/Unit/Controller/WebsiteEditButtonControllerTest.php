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

namespace Sulu\Bundle\AdminBundle\Tests\Unit\Controller;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Controller\WebsiteEditButtonController;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

class WebsiteEditButtonControllerTest extends TestCase
{
    private const TEMPLATE = '@SuluAdmin/WebsiteEditButton/website_edit_button.js.twig';

    public function testDefaults(): void
    {
        $script = $this->renderScript();

        $this->assertStringContainsString('var ENDPOINT = "https:\/\/sulu.io\/admin\/resource-view-url-redirect";', $script);
        $this->assertStringContainsString('<span part="label">sulu_admin.open_in_admin</span>', $script);
        $this->assertStringContainsString('aria-label="sulu_admin.close"', $script);
        $this->assertStringContainsString('encodeURIComponent("<svg xmlns=', $script);
    }

    public function testProjectOverridesVariables(): void
    {
        $script = $this->renderScript(<<<'TWIG'
            {% set label = '<b>`${x}`' %}
            {% set close_label = 'Hide' %}
            {% set icon %}<svg id="custom"></svg>{% endset %}
            TWIG);

        // Escaped for HTML first, then for the surrounding JS template literal.
        $this->assertStringContainsString(
            '<span part="label">\u0026lt\u003Bb\u0026gt\u003B\u0060\u0024\u007Bx\u007D\u0060</span>',
            $script,
        );
        $this->assertStringContainsString('aria-label="Hide"', $script);
        $this->assertStringContainsString('encodeURIComponent("<svg id=\"custom\"><\/svg>")', $script);
    }

    public function testProjectOverridesBlocks(): void
    {
        $script = $this->renderScript(<<<'TWIG'
            {% block styles %}{{ parent() }} .button { color: red; }{% endblock %}
            {% block button %}<a class="button">Custom</a>{% endblock %}
            {% block close %}{% endblock %}
            {% block script %}button.dataset.custom = '1';{% endblock %}
            TWIG);

        $this->assertStringContainsString(':host { all: initial; }', $script);
        $this->assertStringContainsString('.button { color: red; }', $script);
        $this->assertStringContainsString('<a class="button">Custom</a>', $script);
        $this->assertStringContainsString("button.dataset.custom = '1';", $script);
        $this->assertStringNotContainsString('part="label"', $script);
        $this->assertStringNotContainsString('part="close"', $script);
    }

    public function testProjectOverridesButtonParts(): void
    {
        $script = $this->renderScript('{% block button_label %}{% endblock %}');
        $this->assertStringContainsString('part="icon"', $script);
        $this->assertStringNotContainsString('part="label"', $script);

        $script = $this->renderScript('{% block button_icon %}{% endblock %}');
        $this->assertStringNotContainsString('part="icon"', $script);
        $this->assertStringContainsString('part="label"', $script);
    }

    public function testProjectAddsActionBetweenButtonAndClose(): void
    {
        $script = $this->renderScript('{% block actions %}<button class="custom"></button>{% endblock %}');

        $this->assertMatchesRegularExpression('/part="button".*class="custom".*part="close"/s', $script);
    }

    private function renderScript(?string $override = null): string
    {
        $views = \dirname(__DIR__, 3) . '/Resources/views';
        $filesystemLoader = new FilesystemLoader();
        $filesystemLoader->addPath($views, 'SuluAdmin');
        $filesystemLoader->addPath($views, '!SuluAdmin');

        $templates = null === $override ? [] : [
            self::TEMPLATE => \sprintf("{%% extends '%s' %%}\n%s", \str_replace('@', '@!', self::TEMPLATE), $override),
        ];

        $twig = new Environment(
            new ChainLoader([new ArrayLoader($templates), $filesystemLoader]),
            ['strict_variables' => true, 'autoescape' => 'name'],
        );
        $twig->addExtension(new TranslationExtension());

        $routes = new RouteCollection();
        $routes->add('sulu_admin.resource_view_url_redirect', new Route('/admin/resource-view-url-redirect'));
        $twig->addExtension(new RoutingExtension(new UrlGenerator($routes, new RequestContext(host: 'sulu.io', scheme: 'https'))));

        return (string) (new WebsiteEditButtonController($twig))->scriptAction()->getContent();
    }
}
