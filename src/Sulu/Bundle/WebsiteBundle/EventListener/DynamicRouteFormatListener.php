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

namespace Sulu\Bundle\WebsiteBundle\EventListener;

use Symfony\Cmf\Component\Routing\Event\Events;
use Symfony\Cmf\Component\Routing\Event\RouterMatchEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;

/**
 * Lets the dynamic routers only look at requests whose file extension is a known one. An extension is known when the
 * request knows a mime type for it, like html, json or xml.
 *
 * @internal
 */
class DynamicRouteFormatListener implements EventSubscriberInterface
{
    public const REJECTED_FORMAT_ATTRIBUTE = '_sulu_rejected_format';

    public static function getSubscribedEvents(): array
    {
        return [
            Events::PRE_DYNAMIC_MATCH_REQUEST => 'onPreDynamicMatchRequest',
        ];
    }

    public function onPreDynamicMatchRequest(RouterMatchEvent $event): void
    {
        $request = $event->getRequest();

        if (null === $request) {
            return;
        }

        $pathInfo = $request->getPathInfo();

        foreach ([$pathInfo, \rawurldecode($pathInfo)] as $path) {
            $segment = \substr($path, (int) \strrpos($path, '/'));
            $dot = \strpos($segment, '.');

            if (false === $dot) {
                continue;
            }

            $format = \substr($segment, $dot + 1);

            if ('' !== $format && !$this->isKnownFormat($format)) {
                // keeps RedirectExceptionSubscriber from canonicalizing the path to a page that exists
                $request->attributes->set(self::REJECTED_FORMAT_ATTRIBUTE, true);

                throw new ResourceNotFoundException('The requested path has an unknown format.');
            }
        }
    }

    private function isKnownFormat(string $format): bool
    {
        foreach (\explode('.', \strtolower($format)) as $extension) {
            if ([] === Request::getMimeTypes($extension)) {
                return false;
            }
        }

        return true;
    }
}
