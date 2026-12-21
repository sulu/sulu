<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Route\Application\Routing\Matcher;

use Psr\Container\ContainerInterface;
use Sulu\Component\Webspace\Analyzer\Attributes\RequestAttributes;
use Sulu\Component\Webspace\Analyzer\RequestAnalyzerInterface;
use Sulu\Component\Webspace\PortalInformation;
use Sulu\Route\Domain\Repository\RouteRepositoryInterface;
use Sulu\Route\Domain\Value\RequestAttributeEnum;
use Symfony\Bundle\FrameworkBundle\Controller\RedirectController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route as SymfonyRoute;
use Symfony\Component\Routing\RouteCollection;

/**
 * @internal This is an internal class overwrite by decorate the service and use the `RouteCollectionForRequestLoaderInterface` not this class.
 *
 * The RouteLoader requires that a previous request listener has set the webspace and slug attributes. In case of Sulu
 * this is done inside the PageBundle via a WebspaceRequestListener.
 */
final readonly class RouteCollectionForRequestRouteLoader implements RouteCollectionForRequestLoaderInterface
{
    public function __construct(
        private RouteRepositoryInterface $routeRepository,
        private ContainerInterface $routeDefaultsProviderLocator,
        private RequestContext $requestContext,
    ) {
    }

    public function getRouteCollectionForRequest(Request $request): RouteCollection
    {
        $locale = $request->getLocale();
        $webspace = $request->attributes->get(RequestAttributeEnum::WEBSPACE->value);
        $slug = $request->attributes->get(RequestAttributeEnum::SLUG->value);

        if (null === $webspace) {
            // TODO remove this bridge the routing should not know about webspaces and the sulu routes attributes
            $suluAttribute = $request->attributes->get('_sulu');
            if ($suluAttribute instanceof RequestAttributes) {
                $portalInformation = $suluAttribute->getAttribute('portalInformation');

                if ($portalInformation instanceof PortalInformation) {
                    $webspace = $portalInformation->getWebspaceKey();

                    if ($webspace) {
                        $request->attributes->set(RequestAttributeEnum::WEBSPACE->value, $webspace);
                        $this->requestContext->setParameter(RequestAttributeEnum::WEBSPACE->value, $webspace);
                    }
                }

                $matchType = $suluAttribute->getAttribute('matchType');

                if (null === $slug
                    && RequestAnalyzerInterface::MATCH_TYPE_FULL === $matchType // only full matches should have a slug
                ) {
                    // Important: This fix is only possible because we check that the matchType
                    // ResourceLocator is not set for homepage, because it is an empty string
                    // and the constructor of the RequestAttributes filters the given attributes via array_filter
                    $resourceLocator = $suluAttribute->getAttribute('resourceLocator');

                    // The homepage of a portal whose url carries a prefix (e.g. "{host}/{localization}")
                    // has no resourceLocator. Requesting it with a trailing slash gives "/" instead, which
                    // is not its canonical url: no route may match, so that the RedirectExceptionSubscriber
                    // redirects to the url without the trailing slash.
                    if ('/' === $resourceLocator && '' !== ($suluAttribute->getAttribute('resourceLocatorPrefix') ?? '')) {
                        return new RouteCollection();
                    }

                    $slug = $resourceLocator ?? '/';

                    if ($slug) {
                        $request->attributes->set(RequestAttributeEnum::SLUG->value, $slug);
                        $this->requestContext->setParameter(RequestAttributeEnum::SLUG->value, $slug);
                    }
                }
            }
        }

        if ((null !== $webspace && !\is_string($webspace))
            || !\is_string($slug)
        ) {
            return new RouteCollection();
        }

        $route = $this->routeRepository->findFirstBy([
            'webspaceOrNull' => $webspace,
            'locale' => $locale,
            'slug' => \rawurldecode($slug),
        ], ['webspace' => 'desc']);

        if (null === $route) {
            return new RouteCollection();
        }

        $pathInfo = \rawurldecode($request->getPathInfo());
        $requestFormat = $request->getRequestFormat(null);

        if (\in_array($requestFormat, ['htm', 'html'], true)
            && \str_ends_with($pathInfo, '.' . $requestFormat)
        ) {
            // redirect "<url>.html" and "<url>.htm" to the canonical "<url>" to avoid duplicated content
            $routeCollection = new RouteCollection();
            $routeCollection->add('sulu_route.html_redirect_route_id_' . $route->getId(), new SymfonyRoute(
                $pathInfo,
                [
                    '_controller' => RedirectController::class,
                    'path' => \substr($pathInfo, 0, -(\strlen($requestFormat) + 1)),
                    'permanent' => true,
                ],
                host: $request->getHost(),
            ));

            return $routeCollection;
        }

        $routeDefaultsProvider = $this->routeDefaultsProviderLocator->get($route->getResourceKey());
        \assert($routeDefaultsProvider instanceof RouteDefaultsProviderInterface, 'The RouteDefaultsProvider must implement RouteDefaultsProviderInterface but got: ' . \get_debug_type($routeDefaultsProvider));
        $defaults = $this->appendRequestFormatToRedirectPath(
            $routeDefaultsProvider->getDefaults($route),
            $requestFormat,
            $request->getHost(),
        );
        $defaults['_sulu_route'] = $route;

        $routeCollection = new RouteCollection();
        $symfonyRoute = new SymfonyRoute(
            \rawurldecode($request->getPathInfo()),
            $defaults,
            host: $request->getHost(),
        );

        $routeCollection->add('sulu_route.route_id_' . $route->getId(), $symfonyRoute);

        return $routeCollection;
    }

    /**
     * The request format was removed from the url to match the route, so add it back to the redirect target:
     * e.g. "<old-url>.json" redirects to "<new-url>.json" instead of the html page (as in 2.x, see #7061).
     *
     * Only targets on the requested host are changed, external urls (e.g. of a link page) are kept as is.
     *
     * @param array<string, mixed> $defaults
     *
     * @return array<string, mixed>
     */
    private function appendRequestFormatToRedirectPath(array $defaults, ?string $requestFormat, string $host): array
    {
        $controller = $defaults['controller'] ?? $defaults['_controller'] ?? null;
        $path = $defaults['path'] ?? null;

        if (RedirectController::class !== $controller
            || null === $requestFormat
            || '' === $requestFormat
            || \in_array($requestFormat, ['htm', 'html'], true) // html is the canonical url without extension
            || !\is_string($path)
        ) {
            return $defaults;
        }

        $urlParts = \parse_url($path);

        if (false === $urlParts
            || (isset($urlParts['host']) && $urlParts['host'] !== $host)
        ) {
            return $defaults;
        }

        $urlPath = $urlParts['path'] ?? '';

        if ('' === $urlPath || \str_ends_with($urlPath, '/')) {
            return $defaults;
        }

        // keep the query string and the anchor after the format
        $suffixPosition = \strcspn($path, '?#');
        $defaults['path'] = \substr($path, 0, $suffixPosition) . '.' . $requestFormat . \substr($path, $suffixPosition);

        return $defaults;
    }
}
