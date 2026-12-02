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

namespace Sulu\Content\Tests\Unit\Content\Infrastructure\Sulu\Security;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Sulu\Component\Security\Authorization\SecurityCondition;
use Sulu\Content\Application\Security\SecurityConditionProviderInterface;
use Sulu\Content\Infrastructure\Sulu\Security\WorkflowTransitionRequestSecurityContextResolver;
use Symfony\Component\DependencyInjection\ServiceLocator;

#[CoversClass(WorkflowTransitionRequestSecurityContextResolver::class)]
class WorkflowTransitionRequestSecurityContextResolverTest extends TestCase
{
    use ProphecyTrait;

    public function testResolveTakesTheDeclaredContextOfTheResource(): void
    {
        $resolver = new WorkflowTransitionRequestSecurityContextResolver([
            'articles' => ['security_context' => 'sulu.article.articles'],
            'snippets' => ['security_context' => 'sulu.global.snippets'],
        ], new ServiceLocator([]));

        $condition = $resolver->resolve('articles', 'article-id-1', 'en');

        $this->assertSame('sulu.article.articles', $condition->getSecurityContext());
        $this->assertSame('en', $condition->getLocale());
        $this->assertSame('sulu.global.snippets', $resolver->resolve('snippets', 'snippet-id-1', 'de')->getSecurityContext());
    }

    public function testResolveAsksTheProviderOfTheResource(): void
    {
        $condition = new SecurityCondition('sulu.article.articles_blog', 'en');
        $provider = $this->prophesize(SecurityConditionProviderInterface::class);
        $provider->resolve('article-id-1', 'en')->willReturn($condition);

        $resolver = new WorkflowTransitionRequestSecurityContextResolver(
            ['articles' => ['security_context' => 'sulu.article.articles']],
            new ServiceLocator(['articles' => fn () => $provider->reveal()]),
        );

        $this->assertSame($condition, $resolver->resolve('articles', 'article-id-1', 'en'));
    }

    public function testAResourceWithAProviderIsSecured(): void
    {
        $resolver = new WorkflowTransitionRequestSecurityContextResolver(
            [],
            new ServiceLocator(['products' => fn () => $this->prophesize(SecurityConditionProviderInterface::class)->reveal()]),
        );

        $this->assertTrue($resolver->has('products'));
        $this->assertFalse($resolver->has('events'));
    }

    public function testResolveThrowsWhenTheResourceDeclaresNoContext(): void
    {
        $resolver = new WorkflowTransitionRequestSecurityContextResolver([
            'products' => ['routes' => ['detail' => 'app.get_product']],
        ], new ServiceLocator([]));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Add it to "sulu_admin.resources.products"');

        $resolver->resolve('products', 'anything', 'en');
    }

    public function testResolveThrowsWhenAPlaceholderHasNoProviderToFillIt(): void
    {
        $resolver = new WorkflowTransitionRequestSecurityContextResolver([
            'pages' => ['security_context' => 'sulu.webspaces.#webspace#'],
        ], new ServiceLocator([]));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('has a placeholder, which only a');

        $resolver->resolve('pages', 'page-id-1', 'en');
    }

    public function testAProviderFillsAPlaceholderOfTheDeclaredContext(): void
    {
        $condition = new SecurityCondition('sulu.webspaces.example.webspace-setting', 'en');
        $provider = $this->prophesize(SecurityConditionProviderInterface::class);
        $provider->resolve('example', 'en')->willReturn($condition);

        $resolver = new WorkflowTransitionRequestSecurityContextResolver([
            'webspace_setting' => ['security_context' => 'sulu.webspaces.#webspace#.webspace-setting'],
        ], new ServiceLocator(['webspace_setting' => fn () => $provider->reveal()]));

        $this->assertTrue($resolver->has('webspace_setting'));
        $this->assertSame($condition, $resolver->resolve('webspace_setting', 'example', 'en'));
    }

    public function testHasTellsWhetherTheResourceDeclaresAContext(): void
    {
        $resolver = new WorkflowTransitionRequestSecurityContextResolver([
            'articles' => ['security_context' => 'sulu.article.articles'],
            'products' => ['routes' => ['detail' => 'app.get_product']],
        ], new ServiceLocator([]));

        $this->assertTrue($resolver->has('articles'));
        $this->assertFalse($resolver->has('products'));
        $this->assertFalse($resolver->has('unknown'));
    }
}
