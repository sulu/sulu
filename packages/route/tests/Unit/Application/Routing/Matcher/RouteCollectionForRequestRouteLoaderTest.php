<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Route\Tests\Unit\Application\Routing\Matcher;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Bundle\TestBundle\Testing\SetGetPrivatePropertyTrait;
use Sulu\Component\Webspace\Analyzer\Attributes\RequestAttributes;
use Sulu\Component\Webspace\Analyzer\RequestAnalyzerInterface;
use Sulu\Component\Webspace\PortalInformation;
use Sulu\Route\Application\Routing\Matcher\RouteCollectionForRequestRouteLoader;
use Sulu\Route\Application\Routing\Matcher\RouteDefaultsProviderInterface;
use Sulu\Route\Domain\Model\Route;
use Sulu\Route\Domain\Repository\RouteRepositoryInterface;
use Sulu\Route\Domain\Value\RequestAttributeEnum;
use Symfony\Bundle\FrameworkBundle\Controller\RedirectController;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RequestContext;

#[CoversClass(RouteCollectionForRequestRouteLoader::class)]
class RouteCollectionForRequestRouteLoaderTest extends TestCase
{
    use SetGetPrivatePropertyTrait;
    use ProphecyTrait;

    /**
     * @var ObjectProphecy<RouteRepositoryInterface>
     */
    private ObjectProphecy $routeRepository;

    private RequestContext $requestContext;

    private RouteCollectionForRequestRouteLoader $routeCollectionForRequestRouteLoader;

    protected function setUp(): void
    {
        $container = new Container();
        $container->set('resource_key_example', new class() implements RouteDefaultsProviderInterface {
            public function getDefaults(Route $route): array
            {
                return [
                    '_controller' => 'example.controller',
                ];
            }
        });
        $container->set('redirect_example', new class() implements RouteDefaultsProviderInterface {
            public function getDefaults(Route $route): array
            {
                // the resource id is used as redirect target to test the different kinds of urls
                return [
                    '_controller' => RedirectController::class,
                    'path' => $route->getResourceId(),
                    'permanent' => true,
                ];
            }
        });

        $this->routeRepository = $this->prophesize(RouteRepositoryInterface::class);
        $this->requestContext = new RequestContext();

        $this->routeCollectionForRequestRouteLoader = new RouteCollectionForRequestRouteLoader(
            $this->routeRepository->reveal(),
            $container,
            $this->requestContext,
        );
    }

    public function testGetRouteCollectionForRequestIncorrectWebspace(): void
    {
        $request = Request::create('/en/test');
        $request->attributes->set(RequestAttributeEnum::SLUG->value, new \stdClass());

        $this->routeRepository->findFirstBy(Argument::cetera())->shouldNotBeCalled();
        $routeCollection = $this->routeCollectionForRequestRouteLoader->getRouteCollectionForRequest($request);

        $this->assertCount(0, $routeCollection);
    }

    public function testGetRouteCollectionForRequestNoSlug(): void
    {
        $request = Request::create('/en/test');
        $request->attributes->set(RequestAttributeEnum::WEBSPACE->value, 'the_site');

        $this->routeRepository->findFirstBy(Argument::cetera())->shouldNotBeCalled();
        $routeCollection = $this->routeCollectionForRequestRouteLoader->getRouteCollectionForRequest($request);

        $this->assertCount(0, $routeCollection);
    }

    public function testGetRouteCollectionForRequestNoRoute(): void
    {
        $request = Request::create('/test');
        $request->attributes->set(RequestAttributeEnum::WEBSPACE->value, 'the_site');
        $request->attributes->set(RequestAttributeEnum::SLUG->value, '/test');

        $this->routeRepository->findFirstBy(Argument::cetera())->willReturn(null);
        $routeCollection = $this->routeCollectionForRequestRouteLoader->getRouteCollectionForRequest($request);

        $this->assertCount(0, $routeCollection);
    }

    public function testGetRouteCollectionForRequestHomepageWithTrailingSlashDoesNotMatch(): void
    {
        $request = Request::create('/de/');
        $request->attributes->set('_sulu', $this->createSuluAttributes('/', '/de'));

        $this->routeRepository->findFirstBy(Argument::cetera())->shouldNotBeCalled();
        $routeCollection = $this->routeCollectionForRequestRouteLoader->getRouteCollectionForRequest($request);

        $this->assertCount(0, $routeCollection);
    }

    public function testGetRouteCollectionForRequestHomepageOfPrefixedPortalMatches(): void
    {
        // the homepage has no resourceLocator, the RequestAttributes filter out its empty string
        $request = Request::create('/de');
        $request->attributes->set('_sulu', $this->createSuluAttributes(null, '/de'));

        $routeModel = new Route('resource_key_example', '1', 'en', '/', 'the_site');
        static::setPrivateProperty($routeModel, 'id', 1);

        $this->routeRepository->findFirstBy(['webspaceOrNull' => 'the_site', 'locale' => 'en', 'slug' => '/'], Argument::cetera())
            ->willReturn($routeModel);
        $routeCollection = $this->routeCollectionForRequestRouteLoader->getRouteCollectionForRequest($request);

        $this->assertCount(1, $routeCollection);
    }

    public function testGetRouteCollectionForRequestHomepageOfPortalWithoutPrefixMatches(): void
    {
        // without a prefix "/" is the canonical homepage url, it must keep matching
        $request = Request::create('/');
        $request->attributes->set('_sulu', $this->createSuluAttributes('/', null));

        $routeModel = new Route('resource_key_example', '1', 'en', '/', 'the_site');
        static::setPrivateProperty($routeModel, 'id', 1);

        $this->routeRepository->findFirstBy(['webspaceOrNull' => 'the_site', 'locale' => 'en', 'slug' => '/'], Argument::cetera())
            ->willReturn($routeModel);
        $routeCollection = $this->routeCollectionForRequestRouteLoader->getRouteCollectionForRequest($request);

        $this->assertCount(1, $routeCollection);
    }

    private function createSuluAttributes(?string $resourceLocator, ?string $resourceLocatorPrefix): RequestAttributes
    {
        $portalInformation = $this->prophesize(PortalInformation::class);
        $portalInformation->getWebspaceKey()->willReturn('the_site');

        return new RequestAttributes([
            'portalInformation' => $portalInformation->reveal(),
            'matchType' => RequestAnalyzerInterface::MATCH_TYPE_FULL,
            'resourceLocator' => $resourceLocator,
            'resourceLocatorPrefix' => $resourceLocatorPrefix,
        ]);
    }

    public function testGetRouteCollectionForRequestMatch(): void
    {
        $request = Request::create('/test');
        $request->attributes->set(RequestAttributeEnum::WEBSPACE->value, 'the_site');
        $request->attributes->set(RequestAttributeEnum::SLUG->value, '/test');

        $routeModel = new Route('resource_key_example', '1', 'en', '/test', 'the_site');
        static::setPrivateProperty($routeModel, 'id', 1);

        $this->routeRepository->findFirstBy(Argument::cetera())->willReturn($routeModel);
        $routeCollection = $this->routeCollectionForRequestRouteLoader->getRouteCollectionForRequest($request);

        $this->assertCount(1, $routeCollection);
        $route = $routeCollection->get('sulu_route.route_id_1');

        $this->assertNotNull($route);

        $this->assertSame(
            [
                '_controller' => 'example.controller',
                '_sulu_route' => $routeModel,
            ],
            $route->getDefaults(),
        );
    }

    public function testGetRouteCollectionForRequestRedirectsHtmlFormatToCanonicalUrl(): void
    {
        $request = Request::create('/test.html');
        $request->setRequestFormat('html');
        $request->attributes->set(RequestAttributeEnum::WEBSPACE->value, 'the_site');
        $request->attributes->set(RequestAttributeEnum::SLUG->value, '/test');

        $routeModel = new Route('resource_key_example', '1', 'en', '/test', 'the_site');
        static::setPrivateProperty($routeModel, 'id', 1);

        $this->routeRepository->findFirstBy(Argument::cetera())->willReturn($routeModel);
        $routeCollection = $this->routeCollectionForRequestRouteLoader->getRouteCollectionForRequest($request);

        $this->assertCount(1, $routeCollection);
        $route = $routeCollection->get('sulu_route.html_redirect_route_id_1');

        $this->assertNotNull($route);
        $this->assertSame('/test.html', $route->getPath());
        $this->assertSame(
            [
                '_controller' => RedirectController::class,
                'path' => '/test',
                'permanent' => true,
            ],
            $route->getDefaults(),
        );
    }

    public function testGetRouteCollectionForRequestDoesNotRedirectOtherFormats(): void
    {
        $request = Request::create('/test.rss');
        $request->setRequestFormat('rss');
        $request->attributes->set(RequestAttributeEnum::WEBSPACE->value, 'the_site');
        $request->attributes->set(RequestAttributeEnum::SLUG->value, '/test');

        $routeModel = new Route('resource_key_example', '1', 'en', '/test', 'the_site');
        static::setPrivateProperty($routeModel, 'id', 1);

        $this->routeRepository->findFirstBy(Argument::cetera())->willReturn($routeModel);
        $routeCollection = $this->routeCollectionForRequestRouteLoader->getRouteCollectionForRequest($request);

        $this->assertCount(1, $routeCollection);
        $this->assertNotNull($routeCollection->get('sulu_route.route_id_1'));
    }

    /**
     * @return iterable<string, array{string|null, string, string}>
     */
    public static function provideRedirectRequestFormat(): iterable
    {
        yield 'json format is kept' => ['json', '/new-test', '/new-test.json'];
        yield 'xml format is kept' => ['xml', '/new-test', '/new-test.xml'];
        yield 'html format is dropped' => ['html', '/new-test', '/new-test'];
        yield 'htm format is dropped' => ['htm', '/new-test', '/new-test'];
        yield 'no format' => [null, '/new-test', '/new-test'];
        yield 'format is added before the query and the anchor' => ['json', '/new-test?page=2#top', '/new-test.json?page=2#top'];
        yield 'format is added before the anchor' => ['json', '/new-test#top', '/new-test.json#top'];
        yield 'trailing slash url is kept as is' => ['json', '/en/', '/en/'];
        yield 'absolute url on the requested host keeps the format' => ['json', 'http://localhost/new-test', 'http://localhost/new-test.json'];
        yield 'absolute url without path is kept as is' => ['json', 'http://localhost', 'http://localhost'];
        yield 'external url is kept as is' => ['json', 'https://example.org/new-test', 'https://example.org/new-test'];
    }

    #[DataProvider('provideRedirectRequestFormat')]
    public function testGetRouteCollectionForRequestRedirectKeepsRequestFormat(?string $requestFormat, string $targetPath, string $expectedPath): void
    {
        $request = Request::create('/test');
        if (null !== $requestFormat) {
            $request->setRequestFormat($requestFormat);
        }
        $request->attributes->set(RequestAttributeEnum::WEBSPACE->value, 'the_site');
        $request->attributes->set(RequestAttributeEnum::SLUG->value, '/test');

        $routeModel = new Route('redirect_example', $targetPath, 'en', '/test', 'the_site');
        static::setPrivateProperty($routeModel, 'id', 1);

        $this->routeRepository->findFirstBy(Argument::cetera())->willReturn($routeModel);
        $routeCollection = $this->routeCollectionForRequestRouteLoader->getRouteCollectionForRequest($request);

        $route = $routeCollection->get('sulu_route.route_id_1');

        $this->assertNotNull($route);
        $this->assertSame($expectedPath, $route->getDefault('path'));
    }

    public function testGetRouteCollectionForRequestDoesNotChangeNonRedirectDefaults(): void
    {
        $request = Request::create('/test.json');
        $request->setRequestFormat('json');
        $request->attributes->set(RequestAttributeEnum::WEBSPACE->value, 'the_site');
        $request->attributes->set(RequestAttributeEnum::SLUG->value, '/test');

        $routeModel = new Route('resource_key_example', '1', 'en', '/test', 'the_site');
        static::setPrivateProperty($routeModel, 'id', 1);

        $this->routeRepository->findFirstBy(Argument::cetera())->willReturn($routeModel);
        $routeCollection = $this->routeCollectionForRequestRouteLoader->getRouteCollectionForRequest($request);

        $route = $routeCollection->get('sulu_route.route_id_1');
        $this->assertNotNull($route);
        $this->assertSame(
            [
                '_controller' => 'example.controller',
                '_sulu_route' => $routeModel,
            ],
            $route->getDefaults(),
        );
    }

    #[DataProvider('provideEncodedSlugMatches')]
    public function testGetRouteCollectionForRequestMatchDecodesEncodedSlug(string $encodedSlug, string $decodedSlug): void
    {
        $request = Request::create($encodedSlug);
        $request->attributes->set(RequestAttributeEnum::WEBSPACE->value, 'the_site');
        $request->attributes->set(RequestAttributeEnum::SLUG->value, $encodedSlug);

        $routeModel = new Route('resource_key_example', '1', 'en', $decodedSlug, 'the_site');
        static::setPrivateProperty($routeModel, 'id', 1);

        $this->routeRepository->findFirstBy([
            'webspaceOrNull' => 'the_site',
            'locale' => 'en',
            'slug' => $decodedSlug,
        ], ['webspace' => 'desc'])->willReturn($routeModel);

        $routeCollection = $this->routeCollectionForRequestRouteLoader->getRouteCollectionForRequest($request);

        $this->assertCount(1, $routeCollection);
        $route = $routeCollection->get('sulu_route.route_id_1');

        $this->assertNotNull($route);
        $this->assertSame(
            [
                '_controller' => 'example.controller',
                '_sulu_route' => $routeModel,
            ],
            $route->getDefaults(),
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function provideEncodedSlugMatches(): array
    {
        return [
            'umlaut' => ['/design-system-k%C3%B6nnen', '/design-system-können'],
            'cjk' => ['/%E4%BD%A0%E5%A5%BD', '/你好'],
            'emoji' => ['/%F0%9F%98%80', '/😀'],
        ];
    }
}
