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

namespace Sulu\Webspace\Infrastructure\Symfony\HttpKernel;

use Sulu\Bundle\PersistenceBundle\DependencyInjection\PersistenceExtensionTrait;
use Sulu\Bundle\PersistenceBundle\PersistenceBundleTrait;
use Sulu\Page\Infrastructure\Sulu\Admin\PageAdmin;
use Sulu\Webspace\Application\Mapper\WebspaceSettingsContentMapper;
use Sulu\Webspace\Application\Mapper\WebspaceSettingsMapperInterface;
use Sulu\Webspace\Application\MessageHandler\ApplyWorkflowTransitionWebspaceSettingsMessageHandler;
use Sulu\Webspace\Application\MessageHandler\CopyLocaleWebspaceSettingsMessageHandler;
use Sulu\Webspace\Application\MessageHandler\CreateOrModifyWebspaceSettingsMessageHandler;
use Sulu\Webspace\Application\MessageHandler\RestoreWebspaceSettingsVersionMessageHandler;
use Sulu\Webspace\Domain\Event\WebspaceSettingsCreatedEvent;
use Sulu\Webspace\Domain\Event\WebspaceSettingsModifiedEvent;
use Sulu\Webspace\Domain\Event\WebspaceSettingsTranslationCopiedEvent;
use Sulu\Webspace\Domain\Model\WebspaceSettings;
use Sulu\Webspace\Domain\Model\WebspaceSettingsDimensionContent;
use Sulu\Webspace\Domain\Model\WebspaceSettingsDimensionContentInterface;
use Sulu\Webspace\Domain\Model\WebspaceSettingsInterface;
use Sulu\Webspace\Domain\Repository\WebspaceSettingsRepositoryInterface;
use Sulu\Webspace\Infrastructure\Doctrine\Repository\WebspaceSettingsRepository;
use Sulu\Webspace\Infrastructure\Sulu\Activity\WebspaceSettingsWorkflowTransitionRequestSubscriber;
use Sulu\Webspace\Infrastructure\Sulu\Admin\MetadataLoader\WebspaceSettingsFormMetadataLoader;
use Sulu\Webspace\Infrastructure\Sulu\Admin\WebspaceSettingsAdmin;
use Sulu\Webspace\Infrastructure\Sulu\HttpCache\EventSubscriber\WebspaceSettingsCacheInvalidationSubscriber;
use Sulu\Webspace\Infrastructure\Sulu\Reference\WebspaceSettingsReferenceRefresher;
use Sulu\Webspace\Infrastructure\Sulu\RequestWorkflow\WebspaceSettingsSubmitTransitionSubscriber;
use Sulu\Webspace\Infrastructure\Sulu\Search\AdminWebspaceSettingsIndexListener;
use Sulu\Webspace\Infrastructure\Sulu\Search\AdminWebspaceSettingsReindexProvider;
use Sulu\Webspace\Infrastructure\Sulu\Security\WebspaceSettingsSecurityConditionProvider;
use Sulu\Webspace\Infrastructure\Symfony\Twig\Extension\WebspaceSettingsTwigExtension;
use Sulu\Webspace\UserInterface\Controller\Admin\WebspaceSettingsController;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * @codeCoverageIgnore
 */
final class SuluWebspaceBundle extends AbstractBundle
{
    use PersistenceBundleTrait;
    use PersistenceExtensionTrait;

    /**
     * @internal this method is not part of the public API and should only be called by the Symfony framework classes
     */
    public function configure(DefinitionConfigurator $definition): void
    {
        /** @var ArrayNodeDefinition $rootNode */
        $rootNode = $definition->rootNode();

        $rootNode
            ->children()
                ->arrayNode('objects')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('webspace_settings')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->scalarNode('model')->defaultValue(WebspaceSettings::class)->end()
                            ->end()
                        ->end()
                        ->arrayNode('webspace_settings_content')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->scalarNode('model')->defaultValue(WebspaceSettingsDimensionContent::class)->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array{
     *     objects: array{
     *         webspace_settings: array{model: class-string},
     *         webspace_settings_content: array{model: class-string},
     *     },
     * } $config
     *
     * @internal this method is not part of the public API and should only be called by the Symfony framework classes
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $this->configurePersistence($config['objects'], $builder);

        $builder->registerForAutoconfiguration(WebspaceSettingsMapperInterface::class)
            ->addTag('sulu_webspace.webspace_settings_mapper');

        $services = $container->services();

        $services->set('sulu_webspace.webspace_settings_repository')
            ->class(WebspaceSettingsRepository::class)
            ->args([
                new Reference('doctrine.orm.entity_manager'),
                new Reference('sulu_content.dimension_content_query_enhancer'),
            ]);

        $services->alias(WebspaceSettingsRepositoryInterface::class, 'sulu_webspace.webspace_settings_repository');

        $services->set('sulu_webspace.webspace_settings_content_mapper')
            ->class(WebspaceSettingsContentMapper::class)
            ->args([
                new Reference('sulu_content.content_persister'),
            ])
            ->tag('sulu_webspace.webspace_settings_mapper');

        $services->set('sulu_webspace.create_or_modify_webspace_settings_handler')
            ->class(CreateOrModifyWebspaceSettingsMessageHandler::class)
            ->args([
                new Reference('sulu_webspace.webspace_settings_repository'),
                new Reference('sulu_core.webspace.webspace_manager'),
                tagged_iterator('sulu_webspace.webspace_settings_mapper'),
                new Reference('sulu_activity.domain_event_collector'),
                new Reference('sulu_content.content_hash_checker'),
            ])
            ->tag('messenger.message_handler');

        $services->set('sulu_webspace.apply_workflow_transition_webspace_settings_handler')
            ->class(ApplyWorkflowTransitionWebspaceSettingsMessageHandler::class)
            ->args([
                new Reference('sulu_webspace.webspace_settings_repository'),
                new Reference('sulu_content.content_workflow'),
                new Reference('sulu_activity.domain_event_collector'),
                new Reference('sulu_content.workflow_transition_request_creator', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ])
            ->tag('messenger.message_handler');

        $services->set('sulu_webspace.copy_locale_webspace_settings_handler')
            ->class(CopyLocaleWebspaceSettingsMessageHandler::class)
            ->args([
                new Reference('sulu_webspace.webspace_settings_repository'),
                new Reference('sulu_content.content_copier'),
                new Reference('sulu_activity.domain_event_collector'),
            ])
            ->tag('messenger.message_handler');

        $services->set('sulu_webspace.restore_webspace_settings_version_handler')
            ->class(RestoreWebspaceSettingsVersionMessageHandler::class)
            ->args([
                new Reference('sulu_webspace.webspace_settings_repository'),
                new Reference('sulu_content.content_copier'),
                new Reference('sulu_activity.domain_event_collector'),
            ])
            ->tag('messenger.message_handler');

        $services->set('sulu_webspace.webspace_settings_admin')
            ->class(WebspaceSettingsAdmin::class)
            ->args([
                new Reference('sulu_admin.view_builder_factory'),
                new Reference('sulu_content.content_view_builder_factory'),
                new Reference('sulu_security.security_checker'),
                new Reference('sulu_core.webspace.webspace_manager'),
                new Reference('sulu_activity.activity_list_view_builder_factory'),
            ])
            ->tag('sulu.context', ['context' => 'admin'])
            ->tag('sulu.admin');

        $services->set('sulu_webspace.webspace_settings_security_condition_provider')
            ->class(WebspaceSettingsSecurityConditionProvider::class)
            ->tag('sulu.context', ['context' => 'admin'])
            ->tag('sulu_content.security_condition_provider', ['resource_key' => WebspaceSettingsInterface::RESOURCE_KEY]);

        $services->set('sulu_webspace.webspace_settings_form_metadata_loader')
            ->class(WebspaceSettingsFormMetadataLoader::class)
            ->args([
                new Reference('sulu_core.webspace.webspace_manager'),
                new Reference('sulu_admin.xml_form_metadata_loader'),
            ])
            ->tag('sulu_admin.form_metadata_loader', ['priority' => 256]);

        $services->set('sulu_webspace.admin_webspace_settings_controller')
            ->class(WebspaceSettingsController::class)
            ->public()
            ->args([
                new Reference('sulu_webspace.webspace_settings_repository'),
                new Reference('sulu_message_bus'),
                new Reference('serializer'),
                new Reference('sulu_content.content_manager'),
                new Reference('sulu_core.list_builder.field_descriptor_factory'),
                new Reference('sulu_core.doctrine_list_builder_factory'),
                new Reference('sulu_core.doctrine_rest_helper'),
                new Reference('sulu_security.security_checker'),
                new Reference('request_stack'),
                new Reference('sulu_core.webspace.webspace_manager'),
            ])
            ->tag('sulu.context', ['context' => 'admin']);

        $services->set('sulu_webspace.webspace_settings_twig_extension')
            ->class(WebspaceSettingsTwigExtension::class)
            ->args([
                new Reference('sulu_webspace.webspace_settings_repository'),
                new Reference('sulu_content.content_aggregator'),
                new Reference('sulu_content.content_resolver'),
                new Reference('sulu_core.webspace.request_analyzer'),
                new Reference('sulu_http_cache.reference_store'),
                new Reference('sulu_core.webspace.webspace_manager'),
            ])
            ->tag('twig.extension')
            ->tag('kernel.reset', ['method' => 'reset']);

        $services->set('sulu_webspace.webspace_settings_cache_invalidation_subscriber')
            ->class(WebspaceSettingsCacheInvalidationSubscriber::class)
            ->args([
                new Reference('sulu_http_cache.cache_manager', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ])
            ->tag('kernel.event_subscriber');

        $services->set('sulu_webspace.webspace_settings_workflow_transition_request_subscriber')
            ->class(WebspaceSettingsWorkflowTransitionRequestSubscriber::class)
            ->args([
                new Reference('sulu_webspace.webspace_settings_repository'),
                new Reference('sulu_activity.domain_event_collector'),
                new Reference('sulu_activity.domain_event_dispatcher'),
            ])
            ->tag('kernel.event_subscriber');

        $services->set('sulu_webspace.webspace_settings_submit_transition_subscriber')
            ->class(WebspaceSettingsSubmitTransitionSubscriber::class)
            ->args([
                new Reference('sulu_content.content_workflow'),
                new Reference('sulu_content.content_metadata_inspector'),
                new Reference('sulu_webspace.webspace_settings_repository'),
            ])
            ->tag('kernel.event_subscriber')
            ->tag('sulu.context', ['context' => 'admin']);

        $services->set('sulu_webspace.webspace_settings_reference_refresher')
            ->class(WebspaceSettingsReferenceRefresher::class)
            ->args([
                new Reference('doctrine.orm.entity_manager'),
                new Reference('sulu_reference.reference_repository'),
                new Reference('sulu_content.content_view_resolver'),
                new Reference('sulu_content.content_merger'),
            ])
            ->tag('sulu_reference.refresher');

        $services->set('sulu_webspace.admin_webspace_settings_index_listener')
            ->class(AdminWebspaceSettingsIndexListener::class)
            ->args([
                new Reference('sulu_message_bus'),
            ])
            ->tag('kernel.event_listener', ['event' => WebspaceSettingsCreatedEvent::class, 'method' => 'onWebspaceSettingsChanged'])
            ->tag('kernel.event_listener', ['event' => WebspaceSettingsModifiedEvent::class, 'method' => 'onWebspaceSettingsChanged'])
            ->tag('kernel.event_listener', ['event' => WebspaceSettingsTranslationCopiedEvent::class, 'method' => 'onWebspaceSettingsChanged']);

        $services->set('sulu_webspace.admin_webspace_settings_reindex_provider')
            ->class(AdminWebspaceSettingsReindexProvider::class)
            ->args([
                new Reference('doctrine.orm.entity_manager'),
                new Reference('sulu_core.webspace.webspace_manager'),
            ])
            ->tag('cmsig_seal.reindex_provider');
    }

    /**
     * @internal this method is not part of the public API and should only be called by the Symfony framework classes
     */
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('sulu_admin')) {
            $builder->prependExtensionConfig(
                'sulu_admin',
                [
                    'lists' => [
                        'directories' => [
                            \dirname(__DIR__, 4) . '/config/lists',
                        ],
                    ],
                    'resources' => [
                        WebspaceSettingsInterface::RESOURCE_KEY => [
                            'routes' => [
                                'detail' => 'sulu_webspace.get_webspace_settings',
                            ],
                            'views' => [
                                'detail' => WebspaceSettingsAdmin::TABS_VIEW,
                            ],
                            'security_context' => 'sulu.webspaces.#webspace#.webspace-settings',
                        ],
                        WebspaceSettingsInterface::RESOURCE_KEY . '_versions' => [
                            'routes' => [
                                'list' => 'sulu_webspace.get_webspace_settings_versions',
                                'detail' => 'sulu_webspace.get_webspace_settings',
                            ],
                        ],
                    ],
                ],
            );
        }

        if ($builder->hasExtension('doctrine')) {
            $builder->prependExtensionConfig(
                'doctrine',
                [
                    'orm' => [
                        'mappings' => [
                            'SuluWebspace' => [
                                'type' => 'xml',
                                'prefix' => 'Sulu\Webspace\Domain\Model',
                                'dir' => \dirname(__DIR__, 4) . '/config/doctrine/Webspace',
                                'alias' => 'SuluWebspace',
                                'is_bundle' => false,
                                'mapping' => true,
                            ],
                        ],
                    ],
                ],
            );
        }

        if ($builder->hasExtension('doctrine_migrations')) {
            $builder->prependExtensionConfig(
                'doctrine_migrations',
                [
                    'migrations_paths' => [
                        'Sulu\\Webspace\\Migrations' => \dirname(__DIR__, 4) . '/migrations',
                    ],
                ],
            );
        }

        if ($builder->hasExtension('sulu_search')) {
            $builder->prependExtensionConfig(
                'sulu_search',
                [
                    'admin' => [
                        'resources' => [
                            WebspaceSettingsInterface::RESOURCE_KEY => [
                                'name' => 'sulu_webspace.webspace_settings_tab',
                                'icon' => 'su-cog',
                                'route' => [
                                    'name' => WebspaceSettingsAdmin::TABS_VIEW,
                                    'resultToRoute' => [
                                        'resourceId' => 'id',
                                        'locale' => 'locale',
                                        'metadata.webspaceKey' => 'webspace',
                                    ],
                                ],
                                'securityContext' => PageAdmin::SECURITY_CONTEXT_GROUP,
                            ],
                        ],
                    ],
                ],
            );
        }
    }

    /**
     * @internal this method is not part of the public API and should only be called by the Symfony framework classes
     */
    public function getPath(): string
    {
        return \dirname(__DIR__, 4); // target the root of the library where config, src, ... is located
    }

    /**
     * @internal this method is not part of the public API and should only be called by the Symfony framework classes
     */
    public function build(ContainerBuilder $container): void
    {
        $this->buildPersistence([
            WebspaceSettingsInterface::class => 'sulu.model.webspace_settings.class',
            WebspaceSettingsDimensionContentInterface::class => 'sulu.model.webspace_settings_content.class',
        ], $container);
    }
}
