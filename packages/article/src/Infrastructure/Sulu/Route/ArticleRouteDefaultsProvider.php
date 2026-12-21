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

namespace Sulu\Article\Infrastructure\Sulu\Route;

use Sulu\Article\Domain\Model\ArticleDimensionContentInterface;
use Sulu\Article\Domain\Repository\ArticleRepositoryInterface;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\CacheLifetimeMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\TemplateMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\TypedFormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\MetadataProviderRegistry;
use Sulu\Bundle\HttpCacheBundle\CacheLifetime\CacheLifetimeRequestStore;
use Sulu\Bundle\HttpCacheBundle\CacheLifetime\CacheLifetimeResolverInterface;
use Sulu\Component\Webspace\Analyzer\Attributes\RequestAttributes;
use Sulu\Component\Webspace\Webspace;
use Sulu\Content\Application\ContentAggregator\ContentAggregatorInterface;
use Sulu\Content\Domain\Exception\ContentNotFoundException;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Infrastructure\Doctrine\DimensionContentQueryEnhancer;
use Sulu\Route\Application\Routing\Generator\RouteGeneratorInterface;
use Sulu\Route\Application\Routing\Matcher\RouteDefaultsProviderInterface;
use Sulu\Route\Domain\Exception\MissingRequestContextParameterException;
use Sulu\Route\Domain\Model\Route;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * @internal this class is internal and should not be extended or relied on in custom code
 */
class ArticleRouteDefaultsProvider implements RouteDefaultsProviderInterface
{
    public function __construct(
        private readonly ArticleRepositoryInterface $articleRepository,
        private readonly ContentAggregatorInterface $contentAggregator,
        private readonly MetadataProviderRegistry $metadataProviderRegistry,
        private readonly CacheLifetimeResolverInterface $cacheLifetimeResolver,
        private readonly RouteGeneratorInterface $routeGenerator,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function getDefaults(Route $route): array
    {
        $id = $route->getResourceId();
        $locale = $route->getLocale();
        $dimensionAttributes = [
            'locale' => $locale,
            'stage' => DimensionContentInterface::STAGE_LIVE,
            'version' => DimensionContentInterface::CURRENT_VERSION,
        ];

        $article = $this->articleRepository->findOneBy(
            [
                'uuid' => $id,
            ],
            [
                ArticleRepositoryInterface::SELECT_ARTICLE_CONTENT => [
                    'dimensionAttributes' => $dimensionAttributes,
                    'selects' => [
                        DimensionContentQueryEnhancer::SELECT_EXCERPT_TAGS => true,
                        DimensionContentQueryEnhancer::SELECT_EXCERPT_CATEGORIES => true,
                        DimensionContentQueryEnhancer::SELECT_EXCERPT_CATEGORIES_TRANSLATION => true,
                    ],
                ],
            ],
        );

        if (null === $article) {
            throw new ResourceNotFoundException(\sprintf('No article found for id "%s" and locale "%s"', $id, $locale));
        }

        try {
            $dimensionContent = $this->contentAggregator->aggregate($article, $dimensionAttributes);
        } catch (ContentNotFoundException $exception) {
            throw new ResourceNotFoundException(\sprintf('No article found for id "%s" and locale "%s"', $id, $locale), 0, $exception);
        }

        $contentLocale = $dimensionContent->getLocale();
        if (!$contentLocale) {
            throw new ResourceNotFoundException(\sprintf('No article found for id "%s" and locale "%s"', $id, $locale));
        }

        // Article routes are stored without a webspace (see RoutableDataMapper), so a single route matches every
        // webspace via the "webspaceOrNull" filter. The article is therefore only served through its configured
        // main or additional webspaces; requesting it through any other webspace results in a 404.
        $requestWebspace = $this->getRequestWebspaceKey();
        if (null !== $requestWebspace
            && $requestWebspace !== $dimensionContent->getMainWebspace()
            && !\in_array($requestWebspace, $dimensionContent->getAdditionalWebspaces(), true)
        ) {
            throw new ResourceNotFoundException(\sprintf('No article found for id "%s" and locale "%s" in webspace "%s"', $id, $locale, $requestWebspace));
        }

        $templateKey = $dimensionContent->getTemplateKey();
        if (!$templateKey) {
            throw new ResourceNotFoundException(\sprintf('No template found for id "%s" and locale "%s"', $id, $locale));
        }

        $templateMetadata = $this->resolveTemplateMetadata($dimensionContent::getTemplateType(), $templateKey, $contentLocale);

        $defaults = [
            'object' => $dimensionContent,
            'view' => $templateMetadata->getView(),
            '_controller' => $templateMetadata->getController(),
        ];

        $canonicalUrl = $this->resolveAdditionalWebspaceCanonicalUrl($route, $dimensionContent);
        if (null !== $canonicalUrl) {
            $defaults['_seo'] = ['canonicalUrl' => $canonicalUrl];
        }

        $cacheLifetime = $this->getCacheLifetime($templateMetadata);
        if (null !== $cacheLifetime) {
            $defaults[CacheLifetimeRequestStore::ATTRIBUTE_KEY] = $cacheLifetime;
        }

        return $defaults;
    }

    /**
     * When an article is served through one of its additional webspaces, the canonical URL should point
     * to the article URL of its main webspace.
     */
    private function resolveAdditionalWebspaceCanonicalUrl(Route $route, ArticleDimensionContentInterface $dimensionContent): ?string
    {
        $mainWebspace = $dimensionContent->getMainWebspace();
        if (null === $mainWebspace) {
            return null;
        }

        $requestWebspace = $this->getRequestWebspaceKey();
        if (null === $requestWebspace || $requestWebspace === $mainWebspace) {
            return null;
        }

        if (!\in_array($requestWebspace, $dimensionContent->getAdditionalWebspaces(), true)) {
            return null;
        }

        try {
            return $this->routeGenerator->generate(
                $route->getSlug(),
                $route->getLocale(),
                $mainWebspace,
                UrlGeneratorInterface::ABSOLUTE_URL,
            );
        } catch (MissingRequestContextParameterException) {
            return null;
        }
    }

    private function getRequestWebspaceKey(): ?string
    {
        $request = $this->requestStack->getCurrentRequest();
        if (null === $request) {
            return null;
        }

        $suluAttribute = $request->attributes->get('_sulu');
        if (!$suluAttribute instanceof RequestAttributes) {
            return null;
        }

        $webspace = $suluAttribute->getAttribute('webspace');

        return $webspace instanceof Webspace ? $webspace->getKey() : null;
    }

    private function getCacheLifetime(TemplateMetadata $templateMetadata): ?int
    {
        $cacheLifetime = $templateMetadata->getCacheLifetime();
        if (!$cacheLifetime instanceof CacheLifetimeMetadata) {
            return null;
        }

        $cacheLifeTimeType = $cacheLifetime->getType();
        $cacheLifeTimeValue = $cacheLifetime->getValue();

        if (!$this->cacheLifetimeResolver->supports($cacheLifeTimeType, $cacheLifeTimeValue)) {
            throw new \InvalidArgumentException(\sprintf('Invalid cacheLifeTime in route default provider: %s', \json_encode([
                'type' => $cacheLifeTimeType,
                'value' => $cacheLifeTimeValue,
            ], flags: \JSON_THROW_ON_ERROR)));
        }

        return $this->cacheLifetimeResolver->resolve($cacheLifeTimeType, $cacheLifeTimeValue);
    }

    private function resolveTemplateMetadata(string $type, string $templateKey, string $locale): TemplateMetadata
    {
        $typedMetadata = $this->metadataProviderRegistry->getMetadataProvider('form')
            ->getMetadata($type, $locale, []);

        if (!$typedMetadata instanceof TypedFormMetadata) {
            throw new \RuntimeException(\sprintf('Could not find metadata "%s" of type "%s".', 'form', $type));
        }

        $metadata = $typedMetadata->getForms()[$templateKey] ?? null;

        if (!$metadata instanceof FormMetadata) {
            throw new \RuntimeException(\sprintf('Could not find form metadata "%s" of type "%s".', $templateKey, $type));
        }

        $templateMetadata = $metadata->getTemplate();

        if (!$templateMetadata instanceof TemplateMetadata) {
            throw new \RuntimeException(\sprintf('Could not find template metadata "%s" of type "%s".', $templateKey, $type));
        }

        return $templateMetadata;
    }
}
