<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\PreviewBundle\Tests\Unit\Preview;

use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Sulu\Bundle\PreviewBundle\Preview\Exception\ProviderNotFoundException;
use Sulu\Bundle\PreviewBundle\Preview\Exception\TokenNotFoundException;
use Sulu\Bundle\PreviewBundle\Preview\Exception\TokenNotOwnedException;
use Sulu\Bundle\PreviewBundle\Preview\Object\PreviewObjectProviderRegistry;
use Sulu\Bundle\PreviewBundle\Preview\Preview;
use Sulu\Bundle\PreviewBundle\Preview\PreviewContext;
use Sulu\Bundle\PreviewBundle\Preview\Provider\CachablePreviewDefaultsProviderInterface;
use Sulu\Bundle\PreviewBundle\Preview\Provider\PreviewDefaultsProviderInterface;
use Sulu\Bundle\PreviewBundle\Preview\Renderer\PreviewRendererInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

class PreviewTest extends TestCase
{
    use ProphecyTrait;

    private CacheItemPoolInterface $cache;

    /**
     * @var ObjectProphecy<PreviewRendererInterface>
     */
    private $renderer;

    /**
     * @var int
     */
    private $cacheLifeTime = 3600;

    /**
     * @var Preview
     */
    private $preview;

    private PreviewDefaultsProviderInterface $provider;

    /**
     * @var string
     */
    private $providerKey = 'test-provider';

    /**
     * @var string
     */
    private $locale = 'de';

    /**
     * @var string
     */
    private $webspaceKey = 'sulu_io';

    /**
     * @var array<string, mixed>
     */
    private $object;

    protected function setUp(): void
    {
        $this->cache = new ArrayAdapter();
        $this->renderer = $this->prophesize(PreviewRendererInterface::class);
        $this->object = ['object' => [], '_controller' => 'SuluTestBundle:Test:render'];

        $this->provider = new class() implements PreviewDefaultsProviderInterface {
            public function getDefaults(PreviewContext $previewContext): array
            {
                return ['object' => [], '_controller' => 'SuluTestBundle:Test:render'];
            }

            public function updateValues(PreviewContext $previewContext, array $defaults, array $data): array
            {
                $updateDefaults = $defaults;
                $updateDefaults['object'] = [
                    ...$defaults['object'],
                    ...$data,
                ];

                return $updateDefaults;
            }

            public function updateContext(PreviewContext $previewContext, array $defaults, array $context): array
            {
                $updateDefaults = $defaults;

                $updateDefaults['object'] = [
                    ...$defaults['object'],
                    ...$context,
                ];

                return $updateDefaults;
            }

            public function getSecurityContext(PreviewContext $previewContext): ?string
            {
                return 'sulu.page.pages';
            }
        };

        $providers = [$this->providerKey => $this->provider];
        $objectProviderRegistry = new PreviewObjectProviderRegistry($providers);

        $this->preview = new Preview($objectProviderRegistry, $this->cache, $this->renderer->reveal(), 'secret');
    }

    public function testStart(): void
    {
        $data = ['title' => 'Sulu'];

        $token = $this->preview->start($this->providerKey, '1', 1, $data, ['locale' => $this->locale]);

        $expectedData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => [
                ...$this->object,
                'object' => $data,
            ],
            'objectClass' => \get_debug_type($this->object),
            'userId' => 1,
            'html' => null,
            'locale' => $this->locale,
        ];

        /** @var CacheItemInterface $cacheItem */
        $cacheItem = $this->cache->getItem($token);
        $cacheItemResult = $cacheItem->get();
        $this->assertEquals(
            $expectedData,
            \json_decode($cacheItemResult, true)
        );
    }

    public function testStartWithoutData(): void
    {
        $token = $this->preview->start($this->providerKey, '1', 1, [], ['locale' => $this->locale]);

        $expectedData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => [...$this->object, 'object' => []],
            'objectClass' => \get_debug_type($this->object),
            'userId' => 1,
            'html' => null,
            'locale' => $this->locale,
        ];

        /** @var CacheItemInterface $cacheItem */
        $cacheItem = $this->cache->getItem($token);
        $cacheItemResult = $cacheItem->get();
        $this->assertEquals(
            $expectedData,
            \json_decode($cacheItemResult, true)
        );
    }

    public function testStartWithoutProvider(): void
    {
        $this->expectException(ProviderNotFoundException::class);

        $this->preview->start('xxx', '1', 1, [], ['locale' => $this->locale]);
    }

    public function testStop(): void
    {
        $token = '123-123-123';

        $cacheItem = $this->cache->getItem($token);
        $cacheItem->set(\json_encode(['userId' => 1]));
        $this->cache->save($cacheItem);
        $this->assertTrue($this->cache->getItem($token)->isHit());

        $this->preview->stop($token, 1);

        $this->assertFalse($this->cache->getItem($token)->isHit());
    }

    public function testStopNotExists(): void
    {
        $token = '123-123-123';

        $this->preview->stop($token, 1);

        $this->assertFalse($this->cache->getItem($token)->isHit());
    }

    public function testStartTokenIsNotGuessable(): void
    {
        $token = $this->preview->start($this->providerKey, '1', 1, [], ['locale' => $this->locale]);

        $this->assertNotSame(\md5(\sprintf('%s.%s.%s', $this->providerKey, '1', 1)), $token);

        $otherSecretPreview = new Preview(
            new PreviewObjectProviderRegistry([$this->providerKey => $this->provider]),
            new ArrayAdapter(),
            $this->renderer->reveal(),
            'other-secret',
        );
        $this->assertNotSame($token, $otherSecretPreview->start($this->providerKey, '1', 1, [], ['locale' => $this->locale]));
    }

    public function testStopOtherUser(): void
    {
        $token = $this->preview->start($this->providerKey, '1', 1, [], ['locale' => $this->locale]);

        try {
            $this->preview->stop($token, 2);
            $this->fail('Expected ' . TokenNotOwnedException::class);
        } catch (TokenNotOwnedException) {
        }

        $this->assertTrue($this->cache->getItem($token)->isHit());
    }

    public function testRenderOtherUser(): void
    {
        $token = $this->preview->start($this->providerKey, '1', 1, [], ['locale' => $this->locale]);
        $this->renderer->render(Argument::cetera())->shouldNotBeCalled();

        $this->expectException(TokenNotOwnedException::class);
        $this->expectExceptionMessage(\sprintf('Token "%s" belongs to user "1", not to user "2".', $token));

        $this->preview->render($token, 2, ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]);
    }

    public function testUpdateOtherUser(): void
    {
        $token = $this->preview->start($this->providerKey, '1', 1, [], ['locale' => $this->locale]);
        $cachedContent = $this->cache->getItem($token)->get();

        try {
            $this->preview->update($token, 2, ['title' => 'Changed'], ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]);
            $this->fail('Expected ' . TokenNotOwnedException::class);
        } catch (TokenNotOwnedException) {
        }

        $this->assertSame($cachedContent, $this->cache->getItem($token)->get());
    }

    public function testUpdateContextOtherUser(): void
    {
        $token = $this->preview->start($this->providerKey, '1', 1, [], ['locale' => $this->locale]);
        $cachedContent = $this->cache->getItem($token)->get();

        try {
            $this->preview->updateContext($token, 2, ['template' => 'default'], ['title' => 'Changed'], ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]);
            $this->fail('Expected ' . TokenNotOwnedException::class);
        } catch (TokenNotOwnedException) {
        }

        $this->assertSame($cachedContent, $this->cache->getItem($token)->get());
    }

    public function testExists(): void
    {
        $token = '123-123-123';

        $cacheItem = $this->cache->getItem($token);
        $cacheItem->set(['object' => []]);
        $this->cache->save($cacheItem);
        $this->assertTrue($this->cache->getItem($token)->isHit());

        $this->assertTrue($this->preview->exists($token));
    }

    public function testExistsNot(): void
    {
        $token = '123-123-123';

        $this->assertFalse($this->preview->exists($token));
    }

    public function testUpdate(): void
    {
        $data = ['title' => 'Sulu'];

        $token = \hash_hmac('sha256', \sprintf('%s.%s.%s', $this->providerKey, 1, 1), 'secret');
        $cacheData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => \json_encode(['title' => 'test']),
            'objectClass' => \get_debug_type($this->object),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
            'locale' => $this->locale,
        ];

        $cacheItem = $this->cache->getItem($token);
        $cacheItem->set(\json_encode($cacheData));
        $this->cache->save($cacheItem);

        $expectedData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => [
                ...$this->object,
                'object' => $data,
            ],
            'objectClass' => \get_debug_type($this->object),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
            'locale' => $this->locale,
        ];

        $this->renderer->render(
            [
                ...$this->object,
                'object' => $data,
            ],
            1,
            true,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        )->willReturn('<h1 property="title">SULU</h1>');

        $result = $this->preview->update(
            $token,
            1,
            $data,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        );

        $this->assertEquals(
            '<html><body><div id="content"><h1 property="title">SULU</h1></div></body></html>',
            $result
        );

        /** @var CacheItemInterface $cacheItem */
        $cacheItem = $this->cache->getItem($token);
        $cacheItemResult = $cacheItem->get();
        $this->assertEquals(
            $expectedData,
            \json_decode($cacheItemResult, true)
        );
    }

    public function testUpdateNoData(): void
    {
        $data = [];

        $token = \hash_hmac('sha256', \sprintf('%s.%s.%s', $this->providerKey, 1, 1), 'secret');
        $cacheData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => [
                ...$this->object,
                'object' => $data,
            ],
            'objectClass' => \get_debug_type($this->object),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
            'locale' => $this->locale,
        ];

        $cacheItem = $this->cache->getItem($token);
        $cacheItem->set(\json_encode($cacheData));
        $this->cache->save($cacheItem);

        $this->renderer->render(
            [
                ...$this->object,
                'object' => $data,
            ],
            1,
            true,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        )->willReturn('<h1 property="title">SULU</h1>');

        $result = $this->preview->update(
            $token,
            1,
            [],
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        );

        $this->assertEquals(
            '<html><body><div id="content"><h1 property="title">SULU</h1></div></body></html>',
            $result
        );

        /** @var CacheItemInterface $cacheItem */
        $cacheItem = $this->cache->getItem($token);
        $cacheItemResult = $cacheItem->get();
        $this->assertEquals(
            $cacheData,
            \json_decode($cacheItemResult, true)
        );
    }

    public function testUpdateTokenNotExists(): void
    {
        $token = \hash_hmac('sha256', \sprintf('%s.%s.%s', $this->providerKey, 1, 1), 'secret');

        $this->expectException(TokenNotFoundException::class);

        $this->preview->update($token, 1, ['title' => 'SULU'], ['webspaceKey' => $this->webspaceKey]);
    }

    public function testUpdateWithOptions(): void
    {
        $data = ['title' => 'Sulu'];

        $token = \hash_hmac('sha256', \sprintf('%s.%s.%s', $this->providerKey, 1, 1), 'secret');
        $cacheData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => [
                ...$this->object,
                'object' => $data,
            ],
            'objectClass' => \get_debug_type($this->object),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
            'locale' => $this->locale,
        ];

        $cacheItem = $this->cache->getItem($token);
        $cacheItem->set(\json_encode($cacheData));
        $this->cache->save($cacheItem);

        $this->renderer->render(
            [
                ...$this->object,
                'object' => $data,
            ],
            1,
            true,
            [
                'targetGroupId' => null,
                'segmentKey' => 'w',
                'webspaceKey' => $this->webspaceKey,
                'locale' => $this->locale,
            ]
        )->willReturn('<h1 property="title">SULU</h1>');

        $result = $this->preview->update(
            $token,
            1,
            $data,
            [
                'targetGroupId' => null,
                'segmentKey' => 'w',
                'webspaceKey' => $this->webspaceKey,
                'locale' => $this->locale,
            ]
        );

        $this->assertEquals(
            '<html><body><div id="content"><h1 property="title">SULU</h1></div></body></html>',
            $result
        );

        /** @var CacheItemInterface $cacheItem */
        $cacheItem = $this->cache->getItem($token);
        $cacheItemResult = $cacheItem->get();
        $this->assertEquals(
            $cacheData,
            \json_decode($cacheItemResult, true)
        );
    }

    public function testUpdateContext(): void
    {
        $data = ['title' => 'Sulu', 'template' => 'default'];

        $context = ['template' => 'expert'];

        $token = \hash_hmac('sha256', \sprintf('%s.%s.%s', $this->providerKey, 1, 1), 'secret');
        $cacheData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => [
                ...$this->object,
                'object' => $data,
            ],
            'objectClass' => \get_debug_type($this->object),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
            'locale' => $this->locale,
        ];

        $expectedData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => [
                ...$this->object,
                'object' => [
                    ...$context,
                ],
            ],
            'objectClass' => \get_debug_type($this->object),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
            'locale' => $this->locale,
        ];

        $cacheItem = $this->cache->getItem($token);
        $cacheItem->set(\json_encode($cacheData));
        $this->cache->save($cacheItem);

        $this->renderer->render(
            [
                ...$this->object,
                'object' => [
                    ...$context,
                ],
            ],
            '1',
            false,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        )->willReturn(
            '<html><body><div id="content"><!-- CONTENT-REPLACER --><h1 property="title">SULU</h1><!-- CONTENT-REPLACER --></div></body></html>'
        );

        $this->renderer->render(
            [
                ...$this->object,
                'object' => [
                    ...$context,
                ],
            ],
            1,
            true,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        )->willReturn('<h1 property="title">SULU</h1>');

        $result = $this->preview->updateContext(
            $token,
            1,
            $context,
            $data,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        );

        $this->assertEquals(
            '<html><body><div id="content"><h1 property="title">SULU</h1></div></body></html>',
            $result
        );

        /** @var CacheItemInterface $cacheItem */
        $cacheItem = $this->cache->getItem($token);
        $cacheItemResult = $cacheItem->get();
        $this->assertEquals(
            $expectedData,
            \json_decode($cacheItemResult, true)
        );
    }

    public function testUpdateContextNoContentReplacer(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The "{% block content %}" could not be found in the twig template');

        $data = ['title' => 'Sulu', 'template' => 'default'];
        $context = ['template' => 'expert'];

        $token = \md5(\sprintf('%s.%s.%s.%s', $this->providerKey, 1, $this->locale, 1));
        $cacheData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => [
                ...$this->object,
                'object' => $data,
            ],
            'objectClass' => \get_debug_type($this->object),
            'userId' => 1,
            'html' => '<html><body><div id="content"></div></body></html>',
            'locale' => $this->locale,
        ];

        $cacheItem = $this->cache->getItem($token);
        $cacheItem->set(\json_encode($cacheData));
        $this->cache->save($cacheItem);

        $this->renderer->render(Argument::cetera())
            ->willReturn('<html><body><div id="content"><h1 property="title">SULU</h1></div></body></html>');

        $this->preview->updateContext(
            $token,
            1,
            $context,
            $data,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        );
    }

    public function testUpdateContextNoContext(): void
    {
        $data = ['title' => 'Sulu', 'template' => 'default'];

        $context = [];

        $token = \hash_hmac('sha256', \sprintf('%s.%s.%s', $this->providerKey, 1, 1), 'secret');
        $cacheData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => [
                ...$this->object,
                'object' => $data,
            ],
            'objectClass' => \get_debug_type($this->object),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
            'locale' => $this->locale,
        ];

        $cacheItem = $this->cache->getItem($token);
        $cacheItem->set(\json_encode($cacheData));
        $this->cache->save($cacheItem);

        $this->renderer->render(Argument::cetera())
            ->willReturn(
                '<html><body><div id="content"><h1 property="title">SULU</h1></div></body></html>'
            );

        $result = $this->preview->updateContext(
            $token,
            1,
            $context,
            $data,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        );

        $this->assertEquals(
            '<html><body><div id="content"><h1 property="title">SULU</h1></div></body></html>',
            $result
        );

        /** @var CacheItemInterface $cacheItem */
        $cacheItem = $this->cache->getItem($token);
        $cacheItemResult = $cacheItem->get();
        $this->assertEquals(
            $cacheData,
            \json_decode($cacheItemResult, true)
        );
    }

    public function testUpdateContextWithOptions(): void
    {
        $data = ['title' => 'Sulu', 'template' => 'default'];

        $context = ['template' => 'expert'];

        $token = \hash_hmac('sha256', \sprintf('%s.%s.%s', $this->providerKey, 1, 1), 'secret');
        $cacheData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => [
                ...$this->object,
                'object' => $data,
            ],
            'objectClass' => \get_debug_type($this->object),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
            'locale' => $this->locale,
        ];

        $expectedData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => [
                ...$this->object,
                'object' => [
                    ...$context,
                ],
            ],
            'objectClass' => \get_debug_type($this->object),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
            'locale' => $this->locale,
        ];

        $cacheItem = $this->cache->getItem($token);
        $cacheItem->set(\json_encode($cacheData));
        $this->cache->save($cacheItem);

        $this->renderer->render(
            [
                ...$this->object,
                'object' => [
                    ...$context,
                ],
            ],
            1,
            false,
            ['targetGroupId' => 2, 'segmentKey' => null, 'webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        )->willReturn(
            '<html><body><div id="content"><!-- CONTENT-REPLACER --><h1 property="title">SULU</h1><!-- CONTENT-REPLACER --></div></body></html>'
        );

        $this->renderer->render(
            [
                ...$this->object,
                'object' => [
                    ...$context,
                ],
            ],
            1,
            true,
            ['targetGroupId' => 2, 'segmentKey' => null, 'webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        )->willReturn('<h1 property="title">SULU</h1>');

        $result = $this->preview->updateContext(
            $token,
            1,
            $context,
            $data,
            ['targetGroupId' => 2, 'segmentKey' => null, 'webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        );

        $this->assertEquals(
            '<html><body><div id="content"><h1 property="title">SULU</h1></div></body></html>',
            $result
        );

        /** @var CacheItemInterface $cacheItem */
        $cacheItem = $this->cache->getItem($token);
        $cacheItemResult = $cacheItem->get();
        $this->assertEquals(
            $expectedData,
            \json_decode($cacheItemResult, true)
        );
    }

    public function testRender(): void
    {
        $data = ['title' => 'Sulu'];

        $token = \hash_hmac('sha256', \sprintf('%s.%s.%s', $this->providerKey, 1, 1), 'secret');
        $cacheData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => [
                ...$this->object,
                'object' => $data,
            ],
            'objectClass' => \get_debug_type($this->object),
            'userId' => 1,
            'html' => null,
            'locale' => $this->locale,
        ];
        $expectedData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => [
                ...$this->object,
                'object' => [],
            ],
            'objectClass' => \get_debug_type($this->object),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
            'locale' => $this->locale,
        ];

        $cacheItem = $this->cache->getItem($token);
        $cacheItem->set(\json_encode($cacheData));
        $this->cache->save($cacheItem);

        $this->renderer->render(
            $this->object,
            1,
            false,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        )->willReturn('<html><body><div id="content"><!-- CONTENT-REPLACER --><h1 property="title">SULU</h1><!-- CONTENT-REPLACER --></div></body></html>');

        $this->renderer->render(
            $this->object,
            1,
            true,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        )->shouldBeCalled()->willReturn('<h1 property="title">SULU</h1>');

        $result = $this->preview->render($token, 1, ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]);

        $this->assertEquals(
            '<html><body><div id="content"><h1 property="title">SULU</h1></div></body></html>',
            $result
        );

        /** @var CacheItemInterface $cacheItem */
        $cacheItem = $this->cache->getItem($token);
        $cacheItemResult = $cacheItem->get();
        $this->assertEquals(
            $expectedData,
            \json_decode($cacheItemResult, true)
        );
    }

    public function testRenderWithOptions(): void
    {
        $data = ['title' => 'Sulu'];

        $token = \hash_hmac('sha256', \sprintf('%s.%s.%s', $this->providerKey, 1, 1), 'secret');
        $cacheData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => [
                ...$this->object,
                'object' => $data,
            ],
            'objectClass' => \get_debug_type($this->object),
            'userId' => 1,
            'html' => null,
            'locale' => $this->locale,
        ];
        $expectedData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => [
                ...$this->object,
                'object' => [],
            ],
            'objectClass' => \get_debug_type($this->object),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
            'locale' => $this->locale,
        ];

        $cacheItem = $this->cache->getItem($token);
        $cacheItem->set(\json_encode($cacheData));
        $this->cache->save($cacheItem);

        $this->renderer->render(
            $this->object,
            1,
            false,
            [
                'targetGroupId' => null,
                'segmentKey' => 's',
                'webspaceKey' => $this->webspaceKey,
                'locale' => $this->locale,
            ]
        )->willReturn('<html><body><div id="content"><!-- CONTENT-REPLACER --><h1 property="title">SULU</h1><!-- CONTENT-REPLACER --></div></body></html>');

        $this->renderer->render(
            $this->object,
            1,
            true,
            [
                'targetGroupId' => null,
                'segmentKey' => 's',
                'webspaceKey' => $this->webspaceKey,
                'locale' => $this->locale,
            ]
        )
            ->willReturn('<h1 property="title">SULU</h1>');

        $result = $this->preview->render(
            $token,
            1,
            [
                'targetGroupId' => null,
                'segmentKey' => 's',
                'webspaceKey' => $this->webspaceKey,
                'locale' => $this->locale,
            ]
        );

        $this->assertEquals(
            '<html><body><div id="content"><h1 property="title">SULU</h1></div></body></html>',
            $result
        );

        /** @var CacheItemInterface $cacheItem */
        $cacheItem = $this->cache->getItem($token);
        $cacheItemResult = $cacheItem->get();
        $this->assertEquals(
            $expectedData,
            \json_decode($cacheItemResult, true)
        );
    }

    public function testRenderAfterUpdateKeepsTheEditedStateOfACachableProvider(): void
    {
        $preview = $this->createPreviewWithCachableProvider();
        $options = ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale];

        $token = $preview->start('cachable-provider', '1', 1, [], $options);

        $this->assertSame('<html><body><h1>Saved</h1></body></html>', $preview->render($token, 1, $options));
        $this->assertSame('<html><body><h1>Edited</h1></body></html>', $preview->update($token, 1, ['title' => 'Edited'], $options));

        // the reload button of the preview renders again without sending the form data
        $this->assertSame('<html><body><h1>Edited</h1></body></html>', $preview->render($token, 1, $options));

        /** @var string $cachedContent */
        $cachedContent = $this->cache->getItem($token)->get();
        $this->assertStringContainsString('"object":"{\\"title\\":\\"Edited\\"}"', $cachedContent);
    }

    public function testRenderFallsBackToTheDefaultsForAnEntryNotSerializedByTheCachableProvider(): void
    {
        $preview = $this->createPreviewWithCachableProvider();
        $options = ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale];

        $token = \hash_hmac('sha256', 'cachable-provider.1.1', 'secret');
        $cacheItem = $this->cache->getItem($token);
        $cacheItem->set(\json_encode([
            'id' => '1',
            'providerKey' => 'cachable-provider',
            'object' => ['object' => ['title' => 'Edited'], '_controller' => 'SuluTestBundle:Test:render'],
            'objectClass' => 'array',
            'userId' => 1,
            'html' => null,
            'locale' => $this->locale,
        ]));
        $this->cache->save($cacheItem);

        $this->assertSame('<html><body><h1>Saved</h1></body></html>', $preview->render($token, 1, $options));
    }

    private function createPreviewWithCachableProvider(): Preview
    {
        $provider = new class() implements CachablePreviewDefaultsProviderInterface {
            public function getDefaults(PreviewContext $previewContext): array
            {
                return ['object' => ['title' => 'Saved'], '_controller' => 'SuluTestBundle:Test:render'];
            }

            public function updateValues(PreviewContext $previewContext, array $defaults, array $data): array
            {
                return [...$defaults, 'object' => $data];
            }

            public function updateContext(PreviewContext $previewContext, array $defaults, array $context): array
            {
                return $defaults;
            }

            public function getSecurityContext(PreviewContext $previewContext): ?string
            {
                return null;
            }

            public function serialize(PreviewContext $previewContext, array $defaults): string
            {
                return (string) \json_encode($defaults['object']);
            }

            public function deserialize(PreviewContext $previewContext, string $serializedDefaults): array
            {
                return [...$this->getDefaults($previewContext), 'object' => \json_decode($serializedDefaults, true)];
            }
        };

        $options = ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale];
        foreach (['Saved', 'Edited'] as $title) {
            $defaults = ['object' => ['title' => $title], '_controller' => 'SuluTestBundle:Test:render'];

            $this->renderer->render($defaults, '1', false, $options)
                ->willReturn('<html><body><!-- CONTENT-REPLACER --><h1>' . $title . '</h1><!-- CONTENT-REPLACER --></body></html>');
            $this->renderer->render($defaults, '1', true, $options)
                ->willReturn('<h1>' . $title . '</h1>');
        }

        return new Preview(
            new PreviewObjectProviderRegistry(['cachable-provider' => $provider]),
            $this->cache,
            $this->renderer->reveal(),
            'secret',
        );
    }
}
