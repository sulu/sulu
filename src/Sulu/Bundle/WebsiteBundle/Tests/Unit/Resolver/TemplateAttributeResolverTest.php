<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\WebsiteBundle\Tests\Unit\Resolver;

use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Bundle\WebsiteBundle\Resolver\RequestAnalyzerResolver;
use Sulu\Bundle\WebsiteBundle\Resolver\RequestAnalyzerResolverInterface;
use Sulu\Bundle\WebsiteBundle\Resolver\TemplateAttributeResolver;
use Sulu\Component\Localization\Localization;
use Sulu\Component\Webspace\Analyzer\RequestAnalyzerInterface;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Sulu\Component\Webspace\Portal;
use Sulu\Component\Webspace\PortalInformation;
use Sulu\Component\Webspace\Webspace;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;

class TemplateAttributeResolverTest extends TestCase
{
    use ProphecyTrait;

    /**
     * @var ObjectProphecy<RequestAnalyzerInterface>
     */
    protected $requestAnalyzer;

    /**
     * @var RequestAnalyzerResolverInterface
     */
    protected $requestAnalyzerResolver;

    /**
     * @var ObjectProphecy<RouterInterface>
     */
    protected $router;

    /**
     * @var RequestStack
     */
    protected $requestStack;

    /**
     * @var PortalInformation[]
     */
    protected $portalInformations;

    /**
     * @var ObjectProphecy<WebspaceManagerInterface>
     */
    protected $webspaceManager;

    /**
     * @var ObjectProphecy<Webspace>
     */
    protected $webspace;

    /**
     * @var ObjectProphecy<Portal>
     */
    protected $portal;

    /**
     * @var TemplateAttributeResolver
     */
    protected $templateAttributeResolver;

    /**
     * @var string
     */
    protected $environment = 'test';

    public function setUp(): void
    {
        $webspacePortalKey = 'sulu_io';
        $webspacePortalName = 'Sulu';

        $this->requestAnalyzer = $this->prophesize(RequestAnalyzerInterface::class);
        $this->router = $this->prophesize(RouterInterface::class);
        $this->requestStack = new RequestStack();
        $this->webspaceManager = $this->prophesize(WebspaceManagerInterface::class);
        $this->webspace = $this->prophesize(Webspace::class);
        $this->portal = $this->prophesize(Portal::class);

        $portalInformationEn = $this->prophesize(PortalInformation::class);
        $portalInformationEn->getLocale()->willReturn('en');
        $portalInformationEn->getType()->willReturn(RequestAnalyzerInterface::MATCH_TYPE_FULL);
        $portalInformationEn->getPrefix()->willReturn('/en');
        $portalInformationEn->getPortalKey()->willReturn($webspacePortalKey);

        $portalInformationDe = $this->prophesize(PortalInformation::class);
        $portalInformationDe->getLocale()->willReturn('de');
        $portalInformationDe->getType()->willReturn(RequestAnalyzerInterface::MATCH_TYPE_FULL);
        $portalInformationDe->getPrefix()->willReturn('/de');
        $portalInformationDe->getPortalKey()->willReturn($webspacePortalKey);

        $this->portalInformations = [
            $portalInformationEn->reveal(),
            $portalInformationDe->reveal(),
        ];

        $this->webspaceManager->getPortalInformations($this->environment)->willReturn($this->portalInformations);

        $this->portal->getKey()->willReturn($webspacePortalKey);
        $this->portal->getName()->willReturn($webspacePortalName);
        $this->portal->getDefaultLocalization()->willReturn(Localization::createFromString('en'));
        $this->webspace->getKey()->willReturn($webspacePortalKey);
        $this->webspace->getName()->willReturn($webspacePortalName);

        $this->requestAnalyzer->getResourceLocatorPrefix()->willReturn('/de');
        $this->requestAnalyzer->getResourceLocator()->willReturn('/test');
        $this->requestAnalyzer->getPortalUrl()->willReturn('sulu.io/de');
        $this->requestAnalyzer->getPortal()->willReturn($this->portal->reveal());
        $this->requestAnalyzer->getWebspace()->willReturn($this->webspace->reveal());
        $this->requestAnalyzer->getSegment()->willReturn();

        $request = new Request();
        $request->attributes->set('_route', 'test');
        $request->attributes->set('_route_params', ['host' => 'sulu.io', 'prefix' => '/de']);
        $this->requestStack->push($request);

        $this->router->generate('test', ['host' => 'sulu.io', 'prefix' => '/de'], UrlGeneratorInterface::ABSOLUTE_URL)->willReturn('http://sulu.io/de/test');
        $this->router->generate('test', ['host' => 'sulu.io', 'prefix' => '/en'], UrlGeneratorInterface::ABSOLUTE_URL)->willReturn('http://sulu.io/en/test');

        $this->requestAnalyzerResolver = new RequestAnalyzerResolver(
            $this->webspaceManager->reveal(),
            $this->environment
        );
    }

    public function testResolve(): void
    {
        $templateAttributeResolver = $this->createTemplateAttributeResolver();

        $resolved = $templateAttributeResolver->resolve(['custom' => 'test']);

        $this->assertEquals([
            'extension' => [
                'seo' => [],
                'excerpt' => [],
            ],
            'content' => [],
            'view' => [],
            'shadowBaseLocale' => null,
            'custom' => 'test',
            'urls' => [
                'en' => 'http://sulu.io/en/test',
                'de' => 'http://sulu.io/de/test',
            ],
            'localizations' => [
                'en' => [
                    'locale' => 'en',
                    'url' => 'http://sulu.io/en/test',
                    'alternate' => true,
                ],
                'de' => [
                    'locale' => 'de',
                    'url' => 'http://sulu.io/de/test',
                    'alternate' => true,
                ],
            ],
            'request' => [
                'webspaceKey' => 'sulu_io',
                'webspaceName' => 'Sulu',
                'defaultLocale' => 'en',
                'portalKey' => 'sulu_io',
                'portalName' => 'Sulu',
                'portalUrl' => 'sulu.io/de',
                'resourceLocatorPrefix' => '/de',
                'resourceLocator' => '/test',
                'segmentKey' => null,
            ],
        ], $resolved);
    }

    public function testResolveUrlsAfterAPortalUrlWithoutPrefix(): void
    {
        $portalInformationStageEn = $this->prophesize(PortalInformation::class);
        $portalInformationStageEn->getLocale()->willReturn('en');
        $portalInformationStageEn->getType()->willReturn(RequestAnalyzerInterface::MATCH_TYPE_FULL);
        $portalInformationStageEn->getPrefix()->willReturn('/en');
        $portalInformationStageEn->getPortalKey()->willReturn('sulu_io');

        $portalInformationDe = $this->prophesize(PortalInformation::class);
        $portalInformationDe->getLocale()->willReturn('de');
        $portalInformationDe->getType()->willReturn(RequestAnalyzerInterface::MATCH_TYPE_FULL);
        $portalInformationDe->getPrefix()->willReturn(null);
        $portalInformationDe->getPortalKey()->willReturn('sulu_io');

        $portalInformationEn = $this->prophesize(PortalInformation::class);
        $portalInformationEn->getLocale()->willReturn('en');
        $portalInformationEn->getType()->willReturn(RequestAnalyzerInterface::MATCH_TYPE_FULL);
        $portalInformationEn->getPrefix()->willReturn('/en');
        $portalInformationEn->getPortalKey()->willReturn('sulu_io');

        $this->webspaceManager->getPortalInformations($this->environment)->willReturn([
            $portalInformationStageEn->reveal(),
            $portalInformationDe->reveal(),
            $portalInformationEn->reveal(),
        ]);

        $request = new Request();
        $request->attributes->set('_route', 'search');
        $request->attributes->set('_route_params', ['host' => 'sulu.io', 'prefix' => '/en']);
        $this->requestStack->push($request);

        $this->router->generate('search', ['host' => 'sulu.io', 'prefix' => '/en'], UrlGeneratorInterface::ABSOLUTE_URL)
            ->willReturn('http://sulu.io/en/search')->shouldBeCalledTimes(2);
        $this->router->generate('search', ['host' => 'sulu.io', 'prefix' => null], UrlGeneratorInterface::ABSOLUTE_URL)
            ->willReturn('http://sulu.io/search')->shouldBeCalledTimes(1);

        $resolved = $this->createTemplateAttributeResolver()->resolve([]);

        $this->assertSame([
            'en' => ['locale' => 'en', 'url' => 'http://sulu.io/en/search', 'alternate' => true],
            'de' => ['locale' => 'de', 'url' => 'http://sulu.io/search', 'alternate' => true],
        ], $resolved['localizations']);
    }

    public function testResolveStaticRoute(): void
    {
        $templateAttributeResolver = $this->createTemplateAttributeResolver();

        $request = new Request();
        $request->attributes->set('_route', 'test_static');
        $request->attributes->set('_route_params', ['host' => 'sulu.io', '_locale' => 'de']);
        $this->requestStack->push($request);

        $this->router->generate('test_static', ['host' => 'sulu.io', '_locale' => 'de'], UrlGeneratorInterface::ABSOLUTE_URL)
            ->willReturn('http://sulu.io/de/test')->shouldBeCalledTimes(1);
        $this->router->generate('test_static', ['host' => 'sulu.io', '_locale' => 'en'], UrlGeneratorInterface::ABSOLUTE_URL)
            ->willReturn('http://sulu.io/en/test')->shouldBeCalledTimes(1);

        $resolved = $templateAttributeResolver->resolve(['custom' => 'test']);

        $this->assertEquals([
            'extension' => [
                'seo' => [],
                'excerpt' => [],
            ],
            'content' => [],
            'view' => [],
            'shadowBaseLocale' => null,
            'custom' => 'test',
            'urls' => [
                'en' => 'http://sulu.io/en/test',
                'de' => 'http://sulu.io/de/test',
            ],
            'localizations' => [
                'en' => [
                    'locale' => 'en',
                    'url' => 'http://sulu.io/en/test',
                    'alternate' => true,
                ],
                'de' => [
                    'locale' => 'de',
                    'url' => 'http://sulu.io/de/test',
                    'alternate' => true,
                ],
            ],
            'request' => [
                'webspaceKey' => 'sulu_io',
                'webspaceName' => 'Sulu',
                'defaultLocale' => 'en',
                'portalKey' => 'sulu_io',
                'portalName' => 'Sulu',
                'portalUrl' => 'sulu.io/de',
                'resourceLocatorPrefix' => '/de',
                'resourceLocator' => '/test',
                'segmentKey' => null,
            ],
        ], $resolved);
    }

    public function testResolveStaticRouteWithoutUrls(): void
    {
        $request = new Request();
        $request->attributes->set('_route', 'test_static');
        $request->attributes->set('_route_params', ['host' => 'sulu.io', '_locale' => 'de']);
        $this->requestStack->push($request);

        $this->router->generate('test_static', ['host' => 'sulu.io', '_locale' => 'de'], UrlGeneratorInterface::ABSOLUTE_URL)
            ->willReturn('http://sulu.io/de/test')->shouldBeCalledTimes(1);
        $this->router->generate('test_static', ['host' => 'sulu.io', '_locale' => 'en'], UrlGeneratorInterface::ABSOLUTE_URL)
            ->willReturn('http://sulu.io/en/test')->shouldBeCalledTimes(1);

        $templateAttributeResolver = $this->createTemplateAttributeResolver(['urls' => false]);
        $resolved = $templateAttributeResolver->resolve(['custom' => 'test']);

        $this->assertEquals([
            'extension' => [
                'seo' => [],
                'excerpt' => [],
            ],
            'content' => [],
            'view' => [],
            'shadowBaseLocale' => null,
            'custom' => 'test',
            'localizations' => [
                'en' => [
                    'locale' => 'en',
                    'url' => 'http://sulu.io/en/test',
                    'alternate' => true,
                ],
                'de' => [
                    'locale' => 'de',
                    'url' => 'http://sulu.io/de/test',
                    'alternate' => true,
                ],
            ],
            'request' => [
                'webspaceKey' => 'sulu_io',
                'webspaceName' => 'Sulu',
                'defaultLocale' => 'en',
                'portalKey' => 'sulu_io',
                'portalName' => 'Sulu',
                'portalUrl' => 'sulu.io/de',
                'resourceLocatorPrefix' => '/de',
                'resourceLocator' => '/test',
                'segmentKey' => null,
            ],
        ], $resolved);
    }

    private function createTemplateAttributeResolver(array $enabledTwigAttributes = ['urls' => true])
    {
        return new TemplateAttributeResolver(
            $this->requestAnalyzer->reveal(),
            $this->requestAnalyzerResolver,
            $this->webspaceManager->reveal(),
            $this->router->reveal(),
            $this->requestStack,
            $this->environment,
            $enabledTwigAttributes
        );
    }
}
