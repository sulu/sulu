<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\WebsiteBundle\Controller;

use Sulu\Bundle\HttpCacheBundle\Cache\SuluHttpCache;
use Sulu\Bundle\WebsiteBundle\Sitemap\SitemapProviderPoolInterface;
use Sulu\Bundle\WebsiteBundle\Sitemap\XmlSitemapDumperInterface;
use Sulu\Bundle\WebsiteBundle\Sitemap\XmlSitemapRendererInterface;
use Sulu\Component\Localization\Localization;
use Sulu\Component\Webspace\Analyzer\Attributes\RequestAttributes;
use Sulu\Component\Webspace\PortalInformation;
use Sulu\Component\Webspace\Url\ReplacerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Renders a xml sitemap.
 */
class SitemapController
{
    public function __construct(
        private XmlSitemapRendererInterface $xmlSitemapRenderer,
        private SitemapProviderPoolInterface $sitemapProviderPool,
        private XmlSitemapDumperInterface $xmlSitemapDumper,
        private Filesystem $filesystem,
        private UrlGeneratorInterface $router,
        private int $cacheLifeTime,
        private bool $debug = false,
    ) {
    }

    /**
     * Render sitemap-index of all available sitemap.xml files.
     * If only one provider exists this provider will be rendered directly.
     *
     * @return Response
     */
    public function indexAction(Request $request)
    {
        $redirectResponse = $this->getHostRedirectResponse($request);
        if ($redirectResponse) {
            return $redirectResponse;
        }

        $response = $this->getDumpedIndexResponse($request);

        if (!$response) {
            $sitemap = $this->xmlSitemapRenderer->renderIndex($request->getScheme(), $request->getHost());
            if (!$sitemap) {
                $sitemapAlias = null;

                foreach ($this->sitemapProviderPool->getProviders() as $sitemapAlias => $provider) {
                    if ($provider->getMaxPage($request->getScheme(), $request->getHost()) > 0) {
                        $sitemapAlias = $provider->getAlias();

                        break;
                    }
                }

                if (!$sitemapAlias) {
                    throw new NotFoundHttpException(\sprintf(
                        'No sitemaps found for "%s".',
                        $request->getHttpHost()
                    ));
                }

                return $this->sitemapPaginatedAction($request, $sitemapAlias, 1);
            }

            $response = new Response($sitemap);
        }

        $response->headers->set('Content-Type', 'application/xml');

        return $this->setCacheLifetime($response);
    }

    /**
     * Redirects to the same sitemap on the target host if the portal redirects to another host.
     */
    private function getHostRedirectResponse(Request $request): ?RedirectResponse
    {
        $attributes = $request->attributes->get('_sulu');
        if (!$attributes instanceof RequestAttributes) {
            return null;
        }

        $portalInformation = $attributes->getAttribute('portalInformation');
        if (!$portalInformation instanceof PortalInformation || !$portalInformation->getRedirect()) {
            return null;
        }

        $localization = $portalInformation->getPortal()->getDefaultLocalization();
        $redirect = \strtr($portalInformation->getRedirect(), [
            ReplacerInterface::REPLACER_LANGUAGE => $localization->getLanguage(),
            ReplacerInterface::REPLACER_COUNTRY => (string) $localization->getCountry(),
            ReplacerInterface::REPLACER_LOCALIZATION => $localization->getLocale(Localization::DASH),
        ]);

        $redirectUrl = \preg_match('{^https?://}', $redirect) ? $redirect : 'http://' . $redirect;
        $host = \parse_url($redirectUrl, \PHP_URL_HOST);
        if (!$host || $host === $request->getHost()) {
            return null;
        }

        $port = \substr($request->getHttpHost(), \strlen($request->getHost()));

        return new RedirectResponse($request->getScheme() . '://' . $host . $port . $request->getRequestUri(), 301);
    }

    /**
     * Returns index-response if dumped file exists.
     *
     * @return null|BinaryFileResponse
     */
    private function getDumpedIndexResponse(Request $request)
    {
        $path = $this->xmlSitemapDumper->getIndexDumpPath(
            $request->getScheme(),
            $request->getHost()
        );

        if (!$this->filesystem->exists($path)) {
            return;
        }

        return $this->createBinaryFileResponse($path);
    }

    /**
     * Redirect to the first page of a single sitemap provider.
     *
     * @param string $alias
     *
     * @return Response
     */
    public function sitemapAction($alias)
    {
        if (!$this->sitemapProviderPool->hasProvider($alias)) {
            return new Response(null, 404);
        }

        return new RedirectResponse(
            $this->router->generate(
                'sulu_website.paginated_sitemap',
                ['alias' => $alias, 'page' => 1]
            ),
            301
        );
    }

    /**
     * Render a single page for a single sitemap.xml provider.
     *
     * @param string $alias
     * @param int $page
     *
     * @return Response
     */
    public function sitemapPaginatedAction(Request $request, $alias, $page)
    {
        $redirectResponse = $this->getHostRedirectResponse($request);
        if ($redirectResponse) {
            return $redirectResponse;
        }

        $response = $this->getDumpedSitemapResponse($request, $alias, $page);

        if (!$response) {
            $sitemap = $this->xmlSitemapRenderer->renderSitemap(
                $alias,
                $page,
                $request->getScheme(),
                $request->getHost()
            );

            if (!$sitemap) {
                return new Response(null, 404);
            }

            $response = new Response($sitemap);
        }

        $response->headers->set('Content-Type', 'application/xml');

        return $this->setCacheLifetime($response);
    }

    /**
     * Returns index-response if dumped file exists.
     *
     * @param string $alias
     * @param int $page
     *
     * @return null|BinaryFileResponse
     */
    private function getDumpedSitemapResponse(Request $request, $alias, $page)
    {
        $path = $this->xmlSitemapDumper->getDumpPath(
            $request->getScheme(),
            $request->getHttpHost(),
            $alias,
            $page
        );

        if (!$this->filesystem->exists($path)) {
            return;
        }

        return $this->createBinaryFileResponse($path);
    }

    /**
     * Set cache headers.
     *
     * @return Response
     */
    private function setCacheLifetime(Response $response)
    {
        $response->headers->set(
            SuluHttpCache::HEADER_REVERSE_PROXY_TTL,
            $response->getAge() + $this->cacheLifeTime
        );

        if ($this->debug) {
            return $response;
        }

        return $response->setMaxAge(240)
            ->setSharedMaxAge(960);
    }

    /**
     * Create a binary file response.
     *
     * @param string $file
     *
     * @return BinaryFileResponse
     */
    private function createBinaryFileResponse($file)
    {
        $response = new BinaryFileResponse($file);
        $response->headers->addCacheControlDirective('no-store', true);

        return $response;
    }
}
