<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\WebsiteBundle\Resolver;

use Sulu\Component\Webspace\Analyzer\RequestAnalyzerInterface;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;

/**
 * Resolve all needed template attributes.
 */
class TemplateAttributeResolver implements TemplateAttributeResolverInterface
{
    /**
     * @var RequestAnalyzerInterface
     */
    protected $requestAnalyzer;

    /**
     * @var RequestAnalyzerResolverInterface
     */
    protected $requestAnalyzerResolver;

    /**
     * @var RouterInterface
     */
    protected $router;

    /**
     * @var WebspaceManagerInterface
     */
    protected $webspaceManager;

    /**
     * @var RequestStack
     */
    protected $requestStack;

    /**
     * @var string
     */
    protected $environment;

    /**
     * @var array
     */
    private $enabledTwigAttributes;

    /**
     * TemplateAttributeResolver constructor.
     *
     * @param string $environment
     */
    public function __construct(
        RequestAnalyzerInterface $requestAnalyzer,
        RequestAnalyzerResolverInterface $requestAnalyzerResolver,
        WebspaceManagerInterface $webspaceManager,
        RouterInterface $router,
        RequestStack $requestStack,
        $environment,
        array $enabledTwigAttributes = [
            'urls' => true,
        ]
    ) {
        $this->requestAnalyzer = $requestAnalyzer;
        $this->requestAnalyzerResolver = $requestAnalyzerResolver;
        $this->webspaceManager = $webspaceManager;
        $this->router = $router;
        $this->requestStack = $requestStack;
        $this->environment = $environment;
        $this->enabledTwigAttributes = $enabledTwigAttributes;
    }

    public function resolve($customParameters = [])
    {
        $parameters = \array_merge(
            $this->getDefaultParameters(),
            $this->requestAnalyzerResolver->resolve($this->requestAnalyzer)
        );

        if (!isset($customParameters['localizations'])) {
            $localizations = [];
            $urls = $customParameters['urls'] ?? $this->getUrls();

            foreach ($urls as $locale => $url) {
                $localizations[$locale] = [
                    'locale' => $locale,
                    'url' => $url,
                    'alternate' => true,
                ];
            }

            $customParameters['localizations'] = $localizations;
        }

        if ($this->enabledTwigAttributes['urls'] ?? true) {
            @trigger_deprecation('sulu/sulu', '2.2', 'Enabling the "urls" parameter is deprecated.');

            if (!isset($customParameters['urls'])) {
                $customParameters['urls'] = [];
                foreach ($customParameters['localizations'] as $localization) {
                    $customParameters['urls'][$localization['locale']] = $localization['url'];
                }
            }
        }

        return \array_merge(
            $parameters,
            $customParameters
        );
    }

    /**
     * @return array
     */
    protected function getDefaultParameters()
    {
        return [
            'extension' => [
                'excerpt' => [
                ],
                'seo' => [
                ],
            ],
            'content' => [],
            'view' => [],
            'shadowBaseLocale' => null,
        ];
    }

    /**
     * @return array
     */
    protected function getUrls()
    {
        $request = $this->requestStack->getCurrentRequest();
        $urls = [];

        if ($request && $request->attributes->get('_route')) {
            $portalInformations = $this->webspaceManager->getPortalInformations($this->environment);
            $routeParams = $request->attributes->get('_route_params');
            $routeName = $request->attributes->get('_route');

            foreach ($portalInformations as $portalInformation) {
                if (
                    $portalInformation->getPortalKey() === $this->requestAnalyzer->getPortal()->getKey()
                    && RequestAnalyzerInterface::MATCH_TYPE_FULL === $portalInformation->getType()
                ) {
                    // A fresh copy for each portal URL: a prefix set to null by a portal URL without prefix
                    // must not hide the prefix parameter from the portal URLs that follow it
                    $portalRouteParams = $routeParams;

                    if (isset($portalRouteParams['prefix'])) {
                        $portalRouteParams['prefix'] = $portalInformation->getPrefix();
                    }

                    if (isset($portalRouteParams['_locale'])) {
                        $portalRouteParams['_locale'] = $portalInformation->getLocale();
                    }

                    $url = $this->router->generate(
                        $routeName,
                        $portalRouteParams,
                        UrlGeneratorInterface::ABSOLUTE_URL
                    );

                    $urls[$portalInformation->getLocale()] = $url;
                }
            }
        }

        return $urls;
    }
}
