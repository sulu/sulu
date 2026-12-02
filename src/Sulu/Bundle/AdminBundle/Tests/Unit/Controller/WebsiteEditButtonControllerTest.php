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
use Symfony\Bridge\Twig\Extension\TranslationExtension;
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

        $this->assertStringContainsString('var LABEL = "sulu_admin.open_in_admin";', $script);
        $this->assertStringContainsString('var CLOSE_LABEL = "sulu_admin.close";', $script);
        $this->assertStringContainsString('encodeURIComponent("<svg xmlns=', $script);
        $this->assertStringContainsString('wrapper.appendChild(close);', $script);
    }

    public function testProjectOverridesVariables(): void
    {
        $script = $this->renderScript(<<<'TWIG'
            {% set label = 'Edit "this" page' %}
            {% set close_label = "Don't show" %}
            {% set icon %}<svg id="custom"></svg>{% endset %}
            TWIG);

        $this->assertStringContainsString('var LABEL = "Edit \"this\" page";', $script);
        $this->assertStringContainsString('var CLOSE_LABEL = "Don\'t show";', $script);
        $this->assertStringContainsString('encodeURIComponent("<svg id=\"custom\"><\/svg>")', $script);
    }

    public function testProjectOverridesBlocks(): void
    {
        $script = $this->renderScript(<<<'TWIG'
            {% block styles %}{{ parent() }} .button { color: red; }{% endblock %}
            {% block button %}button.textContent = LABEL;{% endblock %}
            {% block close %}{% endblock %}
            TWIG);

        $this->assertStringContainsString(':host { all: initial; }', $script);
        $this->assertStringContainsString('.button { color: red; }', $script);
        $this->assertStringContainsString('button.textContent = LABEL;', $script);
        $this->assertStringContainsString('wrapper.appendChild(button);', $script);
        $this->assertStringNotContainsString('wrapper.appendChild(close);', $script);
    }

    public function testProjectOverridesButtonParts(): void
    {
        $script = $this->renderScript('{% block button_label %}{% endblock %}');
        $this->assertStringContainsString('button.appendChild(icon);', $script);
        $this->assertStringNotContainsString('button.appendChild(text);', $script);

        $script = $this->renderScript('{% block button_icon %}{% endblock %}');
        $this->assertStringNotContainsString('button.appendChild(icon);', $script);
        $this->assertStringContainsString('button.appendChild(text);', $script);
    }

    public function testProjectAddsActionBetweenButtonAndClose(): void
    {
        $script = $this->renderScript('{% block actions %}wrapper.appendChild(customAction);{% endblock %}');

        $this->assertMatchesRegularExpression(
            '/wrapper\.appendChild\(button\);.*wrapper\.appendChild\(customAction\);.*wrapper\.appendChild\(close\);/s',
            $script,
        );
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

        return (string) (new WebsiteEditButtonController($twig))->scriptAction()->getContent();
    }
}
