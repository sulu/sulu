<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\AdminBundle\Controller;

use FOS\RestBundle\Context\Context;
use FOS\RestBundle\View\View;
use FOS\RestBundle\View\ViewHandlerInterface;
use JMS\Serializer\SerializerInterface;
use Sulu\Bundle\AdminBundle\Admin\AdminPool;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItem;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationRegistry;
use Sulu\Bundle\AdminBundle\Admin\View\ViewRegistry;
use Sulu\Bundle\AdminBundle\FieldType\FieldTypeOptionRegistryInterface;
use Sulu\Bundle\AdminBundle\Metadata\MetadataProviderRegistry;
use Sulu\Bundle\AdminBundle\SmartContent\SmartContentProviderInterface;
use Sulu\Bundle\ContactBundle\Contact\ContactManagerInterface;
use Sulu\Bundle\MarkupBundle\Markup\Link\LinkProviderPoolInterface;
use Sulu\Bundle\SecurityBundle\EventListener\TrustedHostRequestListener;
use Sulu\Component\Localization\Localization;
use Sulu\Component\Localization\Manager\LocalizationManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Translation\TranslatorBagInterface;
use Twig\Environment;

class AdminController
{
    public const TRANSLATION_DOMAIN = 'admin';

    /**
     * @param array<mixed> $resources
     * @param array<string> $locales
     * @param array<string> $translations
     * @param iterable<SmartContentProviderInterface> $smartContentProviders
     * @param array<string> $textEditorContentLocales
     */
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly AdminPool $adminPool,
        private readonly SerializerInterface $serializer,
        private readonly ViewHandlerInterface $viewHandler,
        private readonly Environment $engine,
        private readonly TranslatorBagInterface $translatorBag,
        private readonly MetadataProviderRegistry $metadataProviderRegistry,
        private readonly ViewRegistry $viewRegistry,
        private readonly NavigationRegistry $navigationRegistry,
        private readonly FieldTypeOptionRegistryInterface $fieldTypeOptionRegistry,
        private readonly ContactManagerInterface $contactManager,
        private readonly iterable $smartContentProviders,
        private readonly LinkProviderPoolInterface $linkProviderPool,
        private readonly LocalizationManagerInterface $localizationManager,
        private readonly string $environment,
        private readonly string $suluVersion,
        private readonly ?string $appVersion,
        private readonly array $resources,
        private readonly array $locales,
        private readonly array $translations,
        private readonly string $fallbackLocale,
        private readonly int $collaborationInterval,
        private readonly bool $collaborationEnabled,
        private readonly ?string $passwordPattern = null,
        private readonly ?string $passwordInfoTranslationKey = null,
        private readonly bool $hasSingleSignOnProvider = false,
        private readonly array $textEditorContentLocales = [],
        /** @var string[] */
        private readonly array $trustedHostRequiredRoutes = [],
    ) {
    }

    /**
     * @return Response
     */
    public function indexAction()
    {
        $endpoints = [
            'config' => $this->urlGenerator->generate('sulu_admin.config'),
            'items' => $this->urlGenerator->generate('sulu_admin.get_items'),
            'loginCheck' => $this->urlGenerator->generate('sulu_admin.login_check'),
            'logout' => $this->urlGenerator->generate('sulu_admin.logout'),
            'profileSettings' => $this->urlGenerator->generate('sulu_security.patch_profile_settings'),
            'resetPassword' => $this->urlGenerator->generate('sulu_security.reset_password.reset'),
            'translations' => $this->urlGenerator->generate('sulu_admin.translation'),
            'routing' => $this->urlGenerator->generate('fos_js_routing_js'),
            'has_single_sign_on' => $this->hasSingleSignOnProvider,
        ];

        if (!TrustedHostRequestListener::isRouteBlockedWithoutTrustedHosts($this->trustedHostRequiredRoutes, 'sulu_security.reset_password.email')) {
            $endpoints['forgotPasswordReset'] = $this->urlGenerator->generate('sulu_security.reset_password.email');
        }

        try {
            $endpoints['twoFactorLoginCheck'] = $this->urlGenerator->generate('2fa_login_check_admin');
        } catch (RouteNotFoundException $e) {
            // @ignoreException ignore if no 2fa_login_check_admin exist
        }

        return new Response($this->engine->render(
            '@SuluAdmin/Admin/main.html.twig',
            [
                'translations' => $this->translations,
                'fallback_locale' => $this->fallbackLocale,
                'endpoints' => $endpoints,
                'password_pattern' => $this->passwordPattern,
                'password_info_translation_key' => $this->passwordInfoTranslationKey,
                'sulu_version' => $this->suluVersion,
                'app_version' => $this->appVersion,
                'has_single_sign_on' => $this->hasSingleSignOnProvider,
            ],
        ));
    }

    /**
     * Returns all the configuration for the admin interface.
     */
    public function configAction(): Response
    {
        $user = $this->tokenStorage->getToken()->getUser();
        $locale = $user->getLocale();
        $contact = $this->contactManager->getById($user->getContact()->getId(), $locale);

        $localizations = $this->localizationManager->getLocalizations();

        $config = [
            'sulu_admin' => [
                'fieldTypeOptions' => $this->fieldTypeOptionRegistry->toArray(),
                'internalLinkTypes' => $this->linkProviderPool->getConfiguration(),
                'localizations' => \array_values($localizations),
                'navigation' => \array_map(function(NavigationItem $navigationItem) {
                    return $navigationItem->toArray();
                }, \array_values($this->navigationRegistry->getNavigationItems())),
                'routes' => $this->viewRegistry->getViews(),
                'resources' => $this->resources,
                'smartContent' => \array_map(function(SmartContentProviderInterface $dataProvider) {
                    return $dataProvider->getConfiguration();
                }, \iterator_to_array($this->smartContentProviders)),
                'user' => $user,
                'contact' => $contact,
                'collaborationEnabled' => $this->collaborationEnabled,
                'collaborationInterval' => $this->collaborationInterval * 1000,
                'textEditorContentLocales' => $this->getTextEditorContentLocales($localizations),
            ],
            ...$this->adminPool->getAdminConfigs(),
        ];

        $view = View::create($config);

        $context = new Context();
        $context->setGroups(['frontend', 'partialContact', 'fullView']);
        $context->setAttribute('locale', $locale);

        $view->setContext($context);
        $view->setFormat('json');

        return $this->viewHandler->handle($view);
    }

    public function translationsAction(Request $request): Response
    {
        $catalogue = $this->translatorBag->getCatalogue($request->query->get('locale'));
        $fallbackCatalogue = $catalogue->getFallbackCatalogue();

        $translations = $catalogue->all(static::TRANSLATION_DOMAIN);
        if ($fallbackCatalogue) {
            $translations = \array_replace($fallbackCatalogue->all(static::TRANSLATION_DOMAIN), $translations);
        }

        if (0 === \count($translations)) {
            $translations = new \stdClass();
        }

        return new JsonResponse($translations);
    }

    public function metadataAction(string $type, string $key, Request $request): Response
    {
        $user = $this->tokenStorage->getToken()->getUser();
        $locale = $user->getLocale();

        $metadataOptions = $request->query->all();
        $metadata = $this->metadataProviderRegistry->getMetadataProvider($type)
            ->getMetadata($key, $locale, $metadataOptions);

        $context = new Context();
        $context->addGroup('Default');
        $context->setAttribute('locale', $locale);
        if (true === \filter_var($metadataOptions['onlyKeys'] ?? 'false', \FILTER_VALIDATE_BOOLEAN)) {
            $context->addGroup('admin_form_metadata_keys_only');
        }

        $view = View::create($metadata);
        $view->setFormat('json');
        $view->setContext($context);

        $response = $this->viewHandler->handle($view);

        if (!$metadata->isCacheable()) {
            $response->headers->addCacheControlDirective('no-store', true);
        }

        return $response;
    }

    /**
     * @param array<Localization> $localizations
     *
     * @return array<string>
     */
    private function getTextEditorContentLocales(array $localizations): array
    {
        if ($this->textEditorContentLocales) {
            return \array_values($this->textEditorContentLocales);
        }

        return \array_values(\array_unique(\array_map(
            fn (Localization $localization) => \strtolower($localization->getLanguage()),
            \array_values($localizations)
        )));
    }
}
