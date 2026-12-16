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

use Doctrine\Common\Cache\Cache;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Bundle\PreviewBundle\Preview\Exception\ProviderNotFoundException;
use Sulu\Bundle\PreviewBundle\Preview\Exception\TokenNotFoundException;
use Sulu\Bundle\PreviewBundle\Preview\Exception\TokenNotOwnedException;
use Sulu\Bundle\PreviewBundle\Preview\Object\PreviewObjectProviderInterface;
use Sulu\Bundle\PreviewBundle\Preview\Object\PreviewObjectProviderRegistry;
use Sulu\Bundle\PreviewBundle\Preview\Preview;
use Sulu\Bundle\PreviewBundle\Preview\PreviewInterface;
use Sulu\Bundle\PreviewBundle\Preview\Renderer\PreviewRendererInterface;
use Sulu\Component\Security\Authentication\UserInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

class PreviewTest extends TestCase
{
    use ProphecyTrait;

    /**
     * @var ObjectProphecy<Cache>
     */
    private $cache;

    /**
     * @var ObjectProphecy<PreviewRendererInterface>
     */
    private $renderer;

    /**
     * @var int
     */
    private $cacheLifeTime = 3600;

    private string $secret = 'test-secret';

    /**
     * @var PreviewInterface
     */
    private $preview;

    /**
     * @var ObjectProphecy<PreviewObjectProviderInterface>
     */
    private $provider;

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
     * @var ObjectProphecy<\stdClass>
     */
    private $object;

    private PreviewObjectProviderRegistry $objectProviderRegistry;

    protected function setUp(): void
    {
        $this->cache = $this->prophesize(Cache::class);
        $this->renderer = $this->prophesize(PreviewRendererInterface::class);
        $this->provider = $this->prophesize(PreviewObjectProviderInterface::class);
        $this->object = $this->prophesize(\stdClass::class);

        $providers = [$this->providerKey => $this->provider->reveal()];
        $this->objectProviderRegistry = new PreviewObjectProviderRegistry($providers);

        $this->preview = new Preview(
            $this->objectProviderRegistry,
            $this->cache->reveal(),
            $this->renderer->reveal(),
            $this->cacheLifeTime,
            $this->createTokenStorage(1),
            $this->secret,
        );
    }

    public function testStart(): void
    {
        $data = ['title' => 'Sulu'];
        $dataJson = \json_encode($data);

        $this->provider->getObject(1, $this->locale)->willReturn($this->object->reveal());
        $this->provider->setValues($this->object->reveal(), $this->locale, $data)->shouldBeCalled();

        $this->provider->serialize($this->object->reveal())->willReturn($dataJson);

        $token = $this->preview->start($this->providerKey, 1, 1, $data, ['locale' => $this->locale]);

        $this->assertSame(\hash_hmac('sha256', 'test-provider.1.1', 'test-secret'), $token);

        $expectedData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => $dataJson,
            'objectClass' => \get_class($this->object->reveal()),
            'userId' => 1,
            'html' => null,
        ];

        $this->cache->save(
            $token,
            Argument::that(
                function($json) use ($expectedData) {
                    $this->assertEquals($expectedData, \json_decode($json, true));

                    return true;
                }
            ),
            $this->cacheLifeTime
        )->shouldBeCalled();
    }

    public function testStartWithoutData(): void
    {
        $data = ['title' => 'Sulu is awesome'];
        $dataJson = \json_encode($data);

        $this->provider->getObject(1, $this->locale)->willReturn($this->object->reveal());
        $this->provider->setValues(Argument::cetera())->shouldNotBeCalled();

        $this->provider->serialize($this->object->reveal())->willReturn($dataJson);

        $token = $this->preview->start($this->providerKey, 1, 1, [], ['locale' => $this->locale]);

        $expectedData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => $dataJson,
            'objectClass' => \get_class($this->object->reveal()),
            'userId' => 1,
            'html' => null,
        ];

        $this->cache->save(
            $token,
            Argument::that(
                function($json) use ($expectedData) {
                    $this->assertEquals($expectedData, \json_decode($json, true));

                    return true;
                }
            ),
            $this->cacheLifeTime
        )->shouldBeCalled();
    }

    public function testStartWithoutProvider(): void
    {
        $this->expectException(ProviderNotFoundException::class);

        $this->preview->start('xxx', 1, 1, ['locale' => $this->locale]);
    }

    public function testStop(): void
    {
        $this->cache->contains('123-123-123')->willReturn(true);
        $this->cache->fetch('123-123-123')->willReturn(\json_encode(['userId' => 1]));
        $this->cache->delete('123-123-123')->shouldBeCalled();

        $this->preview->stop('123-123-123');
    }

    public function testStopNotExists(): void
    {
        $this->cache->contains('123-123-123')->willReturn(false);
        $this->cache->delete(Argument::any())->shouldNotBeCalled();

        $this->preview->stop('123-123-123');

        // nothing should happen
    }

    public function testExists(): void
    {
        $this->cache->contains('123-123-123')->willReturn(true);

        $this->assertTrue($this->preview->exists('123-123-123'));
    }

    public function testExistsNot(): void
    {
        $this->cache->contains('123-123-123')->willReturn(false);

        $this->assertFalse($this->preview->exists('123-123-123'));
    }

    public function testUpdate(): void
    {
        $data = ['title' => 'Sulu'];
        $dataJson = \json_encode($data);

        $token = \hash_hmac('sha256', \sprintf('%s.%s.%s', $this->providerKey, 1, 1), $this->secret);
        $cacheData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => \json_encode(['title' => 'test']),
            'objectClass' => \get_class($this->object->reveal()),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
        ];
        $expectedData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => $dataJson,
            'objectClass' => \get_class($this->object->reveal()),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
        ];

        $this->cache->contains($token)->willReturn(true);
        $this->cache->fetch($token)->willReturn(\json_encode($cacheData));

        $this->provider->deserialize($cacheData['object'], $cacheData['objectClass'])->willReturn($this->object);
        $this->provider->setValues($this->object->reveal(), $this->locale, $data)->shouldBeCalled();
        $this->provider->serialize($this->object->reveal())->willReturn($dataJson)->shouldBeCalled();

        $this->renderer->render(
            $this->object->reveal(),
            1,
            true,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        )->willReturn('<h1 property="title">SULU</h1>');

        $this->cache->save(
            $token,
            Argument::that(
                function($json) use ($expectedData) {
                    $this->assertEquals($expectedData, \json_decode($json, true));

                    return true;
                }
            ),
            $this->cacheLifeTime
        )->shouldBeCalled();

        $result = $this->preview->update(
            $token,
            $data,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        );

        $this->assertEquals(
            '<html><body><div id="content"><h1 property="title">SULU</h1></div></body></html>',
            $result
        );
    }

    public function testUpdateNoData(): void
    {
        $data = ['title' => 'Sulu'];
        $dataJson = \json_encode($data);

        $token = \hash_hmac('sha256', \sprintf('%s.%s.%s', $this->providerKey, 1, 1), $this->secret);
        $cacheData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => $dataJson,
            'objectClass' => \get_class($this->object->reveal()),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
        ];

        $this->cache->contains($token)->willReturn(true);
        $this->cache->fetch($token)->willReturn(\json_encode($cacheData));

        $this->provider->deserialize($cacheData['object'], $cacheData['objectClass'])->willReturn($this->object);
        $this->provider->setValues(Argument::cetera())->shouldNotBeCalled();
        $this->provider->serialize(Argument::cetera())->shouldNotBeCalled();

        $this->renderer->render(
            $this->object->reveal(),
            1,
            true,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        )->willReturn('<h1 property="title">SULU</h1>');

        $this->cache->save(Argument::cetera())->shouldNotBeCalled();

        $result = $this->preview->update(
            $token,
            [],
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        );

        $this->assertEquals(
            '<html><body><div id="content"><h1 property="title">SULU</h1></div></body></html>',
            $result
        );
    }

    public function testUpdateTokenNotExists(): void
    {
        $this->expectException(TokenNotFoundException::class);

        $object = $this->prophesize(\stdClass::class);

        $token = '123-123-123';
        $this->cache->contains($token)->willReturn(false);
        $this->cache->fetch(Argument::cetera())->shouldNotBecalled();
        $this->cache->save(Argument::cetera())->shouldNotBeCalled();
        $this->provider->deserialize(Argument::cetera())->shouldNotBeCalled();
        $this->renderer->render(Argument::cetera())->shouldNotBeCalled();

        $this->preview->update($token, ['title' => 'SULU'], ['webspaceKey' => $this->webspaceKey]);
    }

    public function testUpdateWithOptions(): void
    {
        $data = ['title' => 'Sulu'];
        $dataJson = \json_encode($data);

        $token = \hash_hmac('sha256', \sprintf('%s.%s.%s', $this->providerKey, 1, 1), $this->secret);
        $cacheData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => $dataJson,
            'objectClass' => \get_class($this->object->reveal()),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
        ];

        $this->cache->contains($token)->willReturn(true);
        $this->cache->fetch($token)->willReturn(\json_encode($cacheData));

        $this->provider->deserialize($cacheData['object'], $cacheData['objectClass'])->willReturn($this->object);
        $this->provider->setValues(Argument::cetera())->shouldNotBeCalled();
        $this->provider->serialize(Argument::cetera())->shouldNotBeCalled();

        $this->renderer->render(
            $this->object->reveal(),
            1,
            true,
            [
                'targetGroupId' => null,
                'segmentKey' => 'w',
                'webspaceKey' => $this->webspaceKey,
                'locale' => $this->locale,
            ]
        )->willReturn('<h1 property="title">SULU</h1>');

        $this->cache->save(Argument::cetera())->shouldNotBeCalled();

        $result = $this->preview->update(
            $token,
            [],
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
    }

    public function testUpdateContext(): void
    {
        $data = ['title' => 'Sulu', 'template' => 'default'];
        $dataJson = \json_encode($data);

        $context = ['template' => 'expert'];

        $token = \hash_hmac('sha256', \sprintf('%s.%s.%s', $this->providerKey, 1, 1), $this->secret);
        $cacheData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => $dataJson,
            'objectClass' => \get_class($this->object->reveal()),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
        ];

        $newObject = $this->prophesize(\stdClass::class);
        $expectedData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => \json_encode(\array_merge($data, $context)),
            'objectClass' => \get_class($newObject->reveal()),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
        ];

        $this->cache->contains($token)->willReturn(true);
        $this->cache->fetch($token)->willReturn(\json_encode($cacheData));

        $this->provider->deserialize($dataJson, $cacheData['objectClass'])->willReturn($this->object->reveal());
        $this->provider->setContext($this->object->reveal(), $this->locale, $context)->willReturn($newObject->reveal());
        $this->provider->setValues($this->object->reveal(), $this->locale, $data)->shouldBeCalled();
        $this->provider->serialize($newObject->reveal())->willReturn($expectedData['object'])->shouldBeCalled();

        $this->renderer->render(
            $newObject->reveal(),
            1,
            false,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        )->willReturn(
            '<html><body><div id="content"><!-- CONTENT-REPLACER --><h1 property="title">SULU</h1><!-- CONTENT-REPLACER --></div></body></html>'
        );

        $this->renderer->render(
            $newObject->reveal(),
            1,
            true,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        )->willReturn('<h1 property="title">SULU</h1>');

        $this->cache->save(
            $token,
            Argument::that(
                function($json) use ($expectedData) {
                    $this->assertEquals($expectedData, \json_decode($json, true));

                    return true;
                }
            ),
            $this->cacheLifeTime
        )->shouldBeCalled();

        $result = $this->preview->updateContext(
            $token,
            $context,
            $data,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        );

        $this->assertEquals(
            '<html><body><div id="content"><h1 property="title">SULU</h1></div></body></html>',
            $result
        );
    }

    public function testUpdateContextNoContentReplacer(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The "{% block content %}" could not be found in the twig template');

        $data = ['title' => 'Sulu', 'template' => 'default'];
        $dataJson = \json_encode($data);

        $context = ['template' => 'expert'];

        $token = \hash_hmac('sha256', \sprintf('%s.%s.%s.%s', $this->providerKey, 1, $this->locale, 1), $this->secret);
        $cacheData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => $dataJson,
            'objectClass' => \get_class($this->object->reveal()),
            'userId' => 1,
            'html' => '<html><body><div id="content"></div></body></html>',
        ];

        $newObject = $this->prophesize(\stdClass::class);

        $this->cache->contains($token)->willReturn(true);
        $this->cache->fetch($token)->willReturn(\json_encode($cacheData));

        $this->provider->setValues($this->object->reveal(), $this->locale, $data)->shouldBeCalled();
        $this->provider->deserialize($dataJson, $cacheData['objectClass'])->willReturn($this->object->reveal());
        $this->provider->setContext($this->object->reveal(), $this->locale, $context)->willReturn($newObject->reveal());

        $this->renderer->render(
            $newObject->reveal(),
            1,
            false,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        )->willReturn('<html><body><div id="content"><h1 property="title">SULU</h1></div></body></html>');

        $this->preview->updateContext(
            $token,
            $context,
            $data,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        );
    }

    public function testUpdateContextNoContext(): void
    {
        $data = ['title' => 'Sulu', 'template' => 'default'];
        $dataJson = \json_encode($data);

        $context = [];

        $token = \hash_hmac('sha256', \sprintf('%s.%s.%s', $this->providerKey, 1, 1), $this->secret);
        $cacheData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => $dataJson,
            'objectClass' => \get_class($this->object->reveal()),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
        ];

        $this->cache->contains($token)->willReturn(true);
        $this->cache->fetch($token)->willReturn(\json_encode($cacheData));

        $this->provider->deserialize($dataJson, $cacheData['objectClass'])->willReturn($this->object->reveal());
        $this->provider->setValues($this->object->reveal(), $this->locale, $data)->shouldBeCalled();
        $this->provider->setContext(Argument::cetera())->shouldNotBeCalled();
        $this->provider->serialize(Argument::cetera())->shouldNotBeCalled();

        $this->renderer->render(
            $this->object->reveal(),
            1,
            false,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        )->willReturn(
            '<html><body><div id="content"><h1 property="title">SULU</h1></div></body></html>'
        );

        $this->cache->save(Argument::cetera())->shouldNotBeCalled();

        $result = $this->preview->updateContext(
            $token,
            $context,
            $data,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        );

        $this->assertEquals(
            '<html><body><div id="content"><h1 property="title">SULU</h1></div></body></html>',
            $result
        );
    }

    public function testUpdateContextWithOptions(): void
    {
        $data = ['title' => 'Sulu', 'template' => 'default'];
        $dataJson = \json_encode($data);

        $context = ['template' => 'expert'];

        $token = \hash_hmac('sha256', \sprintf('%s.%s.%s', $this->providerKey, 1, 1), $this->secret);
        $cacheData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => $dataJson,
            'objectClass' => \get_class($this->object->reveal()),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
        ];

        $newObject = $this->prophesize(\stdClass::class);
        $expectedData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => \json_encode(\array_merge($data, $context)),
            'objectClass' => \get_class($newObject->reveal()),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
        ];

        $this->cache->contains($token)->willReturn(true);
        $this->cache->fetch($token)->willReturn(\json_encode($cacheData));

        $this->provider->deserialize($dataJson, $cacheData['objectClass'])->willReturn($this->object->reveal());
        $this->provider->setContext($this->object->reveal(), $this->locale, $context)->willReturn($newObject->reveal());
        $this->provider->setValues($this->object->reveal(), $this->locale, $data)->shouldBeCalled();
        $this->provider->serialize($newObject->reveal())->willReturn($expectedData['object'])->shouldBeCalled();

        $this->renderer->render(
            $newObject->reveal(),
            1,
            false,
            ['targetGroupId' => 2, 'segmentKey' => null, 'webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        )->willReturn(
            '<html><body><div id="content"><!-- CONTENT-REPLACER --><h1 property="title">SULU</h1><!-- CONTENT-REPLACER --></div></body></html>'
        );

        $this->renderer->render(
            $newObject->reveal(),
            1,
            true,
            ['targetGroupId' => 2, 'segmentKey' => null, 'webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        )->willReturn('<h1 property="title">SULU</h1>');

        $this->cache->save(
            $token,
            Argument::that(
                function($json) use ($expectedData) {
                    $this->assertEquals($expectedData, \json_decode($json, true));

                    return true;
                }
            ),
            $this->cacheLifeTime
        )->shouldBeCalled();

        $result = $this->preview->updateContext(
            $token,
            $context,
            $data,
            ['targetGroupId' => 2, 'segmentKey' => null, 'webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        );

        $this->assertEquals(
            '<html><body><div id="content"><h1 property="title">SULU</h1></div></body></html>',
            $result
        );
    }

    public function testRender(): void
    {
        $data = ['title' => 'Sulu'];
        $dataJson = \json_encode($data);

        $token = \hash_hmac('sha256', \sprintf('%s.%s.%s', $this->providerKey, 1, 1), $this->secret);
        $cacheData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => $dataJson,
            'objectClass' => \get_class($this->object->reveal()),
            'userId' => 1,
            'html' => null,
        ];
        $expectedData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => $dataJson,
            'objectClass' => \get_class($this->object->reveal()),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
        ];

        $this->cache->contains($token)->willReturn(true);
        $this->cache->fetch($token)->willReturn(\json_encode($cacheData));

        $this->provider->deserialize($cacheData['object'], $cacheData['objectClass'])->willReturn($this->object);
        $this->provider->setValues(Argument::cetera())->shouldNotBeCalled();
        $this->provider->serialize($this->object->reveal())->willReturn($dataJson)->shouldBeCalled();

        $this->renderer->render(
            $this->object->reveal(),
            1,
            false,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        )->willReturn('<html><body><div id="content"><!-- CONTENT-REPLACER --><h1 property="title">SULU</h1><!-- CONTENT-REPLACER --></div></body></html>');

        $this->renderer->render(
            $this->object->reveal(),
            1,
            true,
            ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]
        )->shouldBeCalled()->willReturn('<h1 property="title">SULU</h1>');

        $this->cache->save(
            $token,
            Argument::that(
                function($json) use ($expectedData) {
                    $this->assertEquals($expectedData, \json_decode($json, true));

                    return true;
                }
            ),
            $this->cacheLifeTime
        )->shouldBeCalled();

        $result = $this->preview->render($token, ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]);

        $this->assertEquals(
            '<html><body><div id="content"><h1 property="title">SULU</h1></div></body></html>',
            $result
        );
    }

    public function testRenderWithOptions(): void
    {
        $data = ['title' => 'Sulu'];
        $dataJson = \json_encode($data);

        $token = \hash_hmac('sha256', \sprintf('%s.%s.%s', $this->providerKey, 1, 1), $this->secret);
        $cacheData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => $dataJson,
            'objectClass' => \get_class($this->object->reveal()),
            'userId' => 1,
            'html' => null,
        ];
        $expectedData = [
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => $dataJson,
            'objectClass' => \get_class($this->object->reveal()),
            'userId' => 1,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
        ];

        $this->cache->contains($token)->willReturn(true);
        $this->cache->fetch($token)->willReturn(\json_encode($cacheData));

        $this->provider->deserialize($cacheData['object'], $cacheData['objectClass'])->willReturn($this->object);
        $this->provider->setValues(Argument::cetera())->shouldNotBeCalled();
        $this->provider->serialize($this->object->reveal())->willReturn($dataJson)->shouldBeCalled();

        $this->renderer->render(
            $this->object->reveal(),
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
            $this->object->reveal(),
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

        $this->cache->save(
            $token,
            Argument::that(
                function($json) use ($expectedData) {
                    $this->assertEquals($expectedData, \json_decode($json, true));

                    return true;
                }
            ),
            $this->cacheLifeTime
        )->shouldBeCalled();

        $result = $this->preview->render(
            $token,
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
    }

    public function testStopOtherUser(): void
    {
        $this->cache->contains('123-123-123')->willReturn(true);
        $this->cache->fetch('123-123-123')->willReturn(\json_encode(['userId' => 2]));
        $this->cache->delete(Argument::any())->shouldNotBeCalled();

        $this->expectException(TokenNotOwnedException::class);

        $this->preview->stop('123-123-123');
    }

    public function testRenderOtherUser(): void
    {
        $this->givenCachedSessionOfUser('123-123-123', 2);
        $this->renderer->render(Argument::cetera())->shouldNotBeCalled();

        $this->expectException(TokenNotOwnedException::class);
        $this->expectExceptionMessage('Token "123-123-123" belongs to user "2", not to user "1".');

        $this->preview->render('123-123-123', ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]);
    }

    public function testUpdateOtherUser(): void
    {
        $this->givenCachedSessionOfUser('123-123-123', 2);
        $this->provider->setValues(Argument::cetera())->shouldNotBeCalled();
        $this->cache->save(Argument::cetera())->shouldNotBeCalled();

        $this->expectException(TokenNotOwnedException::class);

        $this->preview->update('123-123-123', ['title' => 'Changed'], ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]);
    }

    public function testUpdateContextOtherUser(): void
    {
        $this->givenCachedSessionOfUser('123-123-123', 2);
        $this->provider->setContext(Argument::cetera())->shouldNotBeCalled();
        $this->cache->save(Argument::cetera())->shouldNotBeCalled();

        $this->expectException(TokenNotOwnedException::class);

        $this->preview->updateContext('123-123-123', ['template' => 'default'], ['title' => 'Changed'], ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]);
    }

    public function testRenderWithoutUser(): void
    {
        $tokenStorage = $this->prophesize(TokenStorageInterface::class);
        $tokenStorage->getToken()->willReturn(null);
        $preview = new Preview($this->objectProviderRegistry, $this->cache->reveal(), $this->renderer->reveal(), $this->cacheLifeTime, $tokenStorage->reveal(), $this->secret);

        $this->givenCachedSessionOfUser('123-123-123', 1);
        $this->renderer->render(Argument::cetera())->shouldNotBeCalled();

        $this->expectException(TokenNotOwnedException::class);
        $this->expectExceptionMessage('Token "123-123-123" belongs to user "1", not to user "anonymous".');

        $preview->render('123-123-123', ['webspaceKey' => $this->webspaceKey, 'locale' => $this->locale]);
    }

    public function testWithoutTokenStorageDeprecation(): void
    {
        $deprecations = $this->collectDeprecations(fn () => new Preview($this->objectProviderRegistry, $this->cache->reveal(), $this->renderer->reveal(), $this->cacheLifeTime, null, $this->secret));

        $this->assertContains('Since sulu/sulu 2.6.30: Instantiating Preview without the $tokenStorage argument is deprecated.', $deprecations);
    }

    public function testWithoutSecretDeprecation(): void
    {
        $deprecations = $this->collectDeprecations(fn () => new Preview($this->objectProviderRegistry, $this->cache->reveal(), $this->renderer->reveal(), $this->cacheLifeTime, $this->createTokenStorage(1)));

        $this->assertContains('Since sulu/sulu 2.6.30: Instantiating Preview without the $secret argument is deprecated.', $deprecations);
    }

    /**
     * @return string[]
     */
    private function collectDeprecations(callable $callable): array
    {
        $deprecations = [];
        \set_error_handler(static function(int $type, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED);

        try {
            $callable();
        } finally {
            \restore_error_handler();
        }

        return $deprecations;
    }

    private function givenCachedSessionOfUser(string $token, int $userId): void
    {
        $this->cache->contains($token)->willReturn(true);
        $this->cache->fetch($token)->willReturn(\json_encode([
            'id' => '1',
            'providerKey' => $this->providerKey,
            'object' => \json_encode(['title' => 'test']),
            'objectClass' => \get_class($this->object->reveal()),
            'userId' => $userId,
            'html' => '<html><body><div id="content"><!-- CONTENT-REPLACER --></div></body></html>',
        ]));
        $this->provider->deserialize(Argument::cetera())->willReturn($this->object->reveal());
    }

    private function createTokenStorage(int $userId): TokenStorageInterface
    {
        $user = $this->prophesize(UserInterface::class);
        $user->getId()->willReturn($userId);
        $token = $this->prophesize(TokenInterface::class);
        $token->getUser()->willReturn($user->reveal());
        $tokenStorage = $this->prophesize(TokenStorageInterface::class);
        $tokenStorage->getToken()->willReturn($token->reveal());

        return $tokenStorage->reveal();
    }
}
