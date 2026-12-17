<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\SecurityBundle\EventListener;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Blocks routes listed in "sulu_security.trusted_host_required_routes" while
 * "framework.trusted_hosts" is not configured.
 *
 * @internal
 */
class TrustedHostRequestListener
{
    /**
     * @param string[] $trustedHostRequiredRoutes
     */
    public function __construct(
        private array $trustedHostRequiredRoutes,
    ) {
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $routeName = $event->getRequest()->attributes->get('_route');

        if (!\is_string($routeName) || !self::isRouteBlockedWithoutTrustedHosts($this->trustedHostRequiredRoutes, $routeName)) {
            return;
        }

        throw new HttpException(Response::HTTP_NOT_IMPLEMENTED, \sprintf(
            'Route "%s" requires "framework.trusted_hosts" to be configured.',
            $routeName
        ));
    }

    /**
     * @param string[] $trustedHostRequiredRoutes
     */
    public static function isRouteBlockedWithoutTrustedHosts(array $trustedHostRequiredRoutes, ?string $routeName): bool
    {
        if (!\in_array($routeName, $trustedHostRequiredRoutes, true)) {
            return false;
        }

        return [] === Request::getTrustedHosts();
    }
}
