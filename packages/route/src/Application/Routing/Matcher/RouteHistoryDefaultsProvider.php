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

use Sulu\Route\Application\Routing\Generator\RouteGeneratorInterface;
use Sulu\Route\Domain\Model\Route;
use Sulu\Route\Domain\Repository\RouteRepositoryInterface;
use Symfony\Bundle\FrameworkBundle\Controller\RedirectController;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\GoneHttpException;

/**
 * @internal This class is internal and should not be used or extended.
 *           If you want to overwrite the service create a new class implementing RouteDefaultsProviderInterface.
 *           And decorate the `sulu_route.route_history_defaults_provider` service.
 */
final readonly class RouteHistoryDefaultsProvider implements RouteDefaultsProviderInterface
{
    public function __construct(
        private RouteRepositoryInterface $routeRepository,
        private RouteGeneratorInterface $routeGenerator,
        private ?RequestStack $requestStack = null,
    ) {
    }

    public function getDefaults(Route $route): array
    {
        \assert($route->isHistory(), \sprintf('Route must be of type "%s", but "%s" given.', Route::HISTORY_RESOURCE_KEY, $route->getResourceKey()));

        $resourceIdParts = \explode('::', $route->getResourceId(), 2);
        $resourceKey = $resourceIdParts[0];
        $resourceId = $resourceIdParts[1] ?? '';

        if ('' === $resourceKey || '' === $resourceId) {
            throw new \RuntimeException(\sprintf('The given history route "resourceId" has to contain resourceKey and resourceId separated by "::", but "%s" given.', $route->getResourceId()));
        }

        $targetRoute = $this->routeRepository->findOneBy([
            'resourceKey' => $resourceKey,
            'resourceId' => $resourceId,
            'locale' => $route->getLocale(),
        ]);

        if (null === $targetRoute) {
            throw new GoneHttpException(\sprintf('The target route with resourceKey "%s" and resourceId "%s" no longer exists.', $resourceKey, $resourceId));
        }

        $url = $this->appendRequestFormat(
            $this->routeGenerator->generate($targetRoute->getSlug(), $targetRoute->getLocale(), $targetRoute->getWebspace()),
        );

        return [
            '_controller' => RedirectController::class,
            'path' => $url,
            'permanent' => true,
            '_sulu_route_target' => $targetRoute, // TODO add a kernel.controller listener to the content bundle which validates if the target is published else throw 410 like above
        ];
    }

    public static function getResourceKey(): string
    {
        return Route::HISTORY_RESOURCE_KEY;
    }

    /**
     * Keeps the requested format (e.g. "<old-url>.json" redirects to "<new-url>.json"),
     * as the ContentRouteProvider did in 2.x (see https://github.com/sulu/sulu/pull/7061).
     */
    private function appendRequestFormat(string $url): string
    {
        $requestFormat = $this->requestStack?->getCurrentRequest()?->getRequestFormat(null);

        if (!\is_string($requestFormat)
            || '' === $requestFormat
            || \in_array($requestFormat, ['htm', 'html'], true) // html is the canonical url without extension
        ) {
            return $url;
        }

        $urlParts = \explode('?', $url, 2);

        if (\str_ends_with($urlParts[0], '/')) {
            return $url;
        }

        return $urlParts[0] . '.' . $requestFormat . (isset($urlParts[1]) ? '?' . $urlParts[1] : '');
    }
}
