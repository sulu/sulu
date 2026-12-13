<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\MediaBundle\DependencyInjection;

use Sulu\Bundle\MediaBundle\Entity\Media;
use Sulu\Bundle\MediaBundle\Entity\MediaRepository;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * @internal is not part of the public API and should only be called by the Symfony framework classes
 */
final class Configuration implements ConfigurationInterface
{
    public const STORAGE_GOOGLE_CLOUD = 'google_cloud';

    public const STORAGE_S3 = 's3';

    public const STORAGE_AZURE_BLOB = 'azure_blob';

    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('sulu_media');
        $rootNode = $treeBuilder->getRootNode();
        $rootNode->children()
            ->scalarNode('adapter')
                ->defaultValue('auto')
            ->end()
            ->arrayNode('content_locales')
                ->info('Locales selectable as content locale of a media file; defaults to the configured content locales when left empty.')
                ->prototype('scalar')->end()
            ->end()
            ->booleanNode('validity')
                ->info('Shows the optional "Validity From" and "Validity To" fields in the media details of the admin. The dates are informational only, they do not affect how long a media is available, and the API accepts and returns them regardless of this option.')
                ->defaultFalse()
            ->end()
            ->arrayNode('classifications')
                ->info('Classifications a media can be assigned to, with the translation key of their title as value.')
                ->useAttributeAsKey('name')
                ->normalizeKeys(false)
                ->scalarPrototype()->cannotBeEmpty()->end()
                ->validate()
                    ->ifTrue(static function(array $classifications): bool {
                        foreach (\array_keys($classifications) as $key) {
                            if (!\preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,190}$/', (string) $key)) {
                                return true;
                            }
                        }

                        return false;
                    })
                    ->thenInvalid('The keys of "sulu_media.classifications" must start with a letter and consist of up to 191 letters, digits, "_" or "-".')
                ->end()
            ->end()
            ->arrayNode('image_format_files')
                ->prototype('scalar')->end()
            ->end()
            ->arrayNode('system_collections')
                ->useAttributeAsKey('key')
                ->prototype('array')
                    ->children()
                        ->arrayNode('meta_title')
                            ->prototype('scalar')->end()
                        ->end()
                        ->arrayNode('collections')
                            ->useAttributeAsKey('key')
                                ->prototype('array')
                                ->children()
                                    ->arrayNode('meta_title')
                                        ->prototype('scalar')->end()
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end()
            ->arrayNode('ghost_script')
                ->addDefaultsIfNotSet()
                ->children()
                     ->scalarNode('path')->defaultValue('gs')->end()
                ->end()
            ->end()
            ->arrayNode('upload')
                ->addDefaultsIfNotSet()
                ->children()
                    ->integerNode('max_filesize')
                        ->defaultValue(256)
                        ->min(0)
                    ->end()
                    ->arrayNode('blocked_file_types')
                        ->prototype('scalar')->end()
                        ->defaultValue([])
                    ->end()
                ->end()
            ->end()
            ->arrayNode('format_manager')
                ->addDefaultsIfNotSet()
                ->children()
                    ->arrayNode('parallel_image_generation')
                        ->addDefaultsIfNotSet()
                        ->children()
                            ->integerNode('limit')
                                ->info('Maximum number of images generated at the same time by HTTP requests, null means no limit. Requires symfony/semaphore and the framework "semaphore" configuration.')
                                ->min(1)
                                ->defaultNull()
                            ->end()
                        ->end()
                    ->end()
                    ->arrayNode('response_headers')
                        ->prototype('scalar')->end()->defaultValue([
                            'Cache-Control' => 'public, immutable, max-age=31536000',
                        ])
                    ->end()
                    ->arrayNode('default_imagine_options')
                        ->prototype('scalar')->end()
                    ->end()
                    ->arrayNode('mime_types')
                        ->prototype('scalar')->end()
                    ->end()
                    ->arrayNode('types')
                        ->prototype('array')
                            ->children()
                                ->scalarNode('type')->cannotBeEmpty()->isRequired()->end()
                                ->arrayNode('mimeTypes')->requiresAtLeastOneElement()
                                    ->prototype('scalar')->end()
                                ->end()
                            ->end()
                        ->end()->defaultValue([
                            [
                                'type' => 'document',
                                'mimeTypes' => ['*'],
                            ],
                            [
                                'type' => 'image',
                                'mimeTypes' => ['image/*'],
                            ],
                            [
                                'type' => 'video',
                                'mimeTypes' => ['video/*'],
                            ],
                            [
                                'type' => 'audio',
                                'mimeTypes' => ['audio/*'],
                            ],
                        ])
                    ->end()
                ->end()
            ->end()
            ->arrayNode('format_cache')
                ->addDefaultsIfNotSet()
                ->children()
                    ->scalarNode('path')->defaultValue('%kernel.project_dir%/public/uploads/media')->end()
                    ->booleanNode('save_image')->defaultValue(true)->end()
                    ->scalarNode('segments')->defaultValue(10)->end()
                ->end()
            ->end()
            ->arrayNode('disposition_type')
                ->addDefaultsIfNotSet()
                ->children()
                    ->enumNode('default')->values(['inline', 'attachment'])->defaultValue('attachment')->end()
                    ->arrayNode('mime_types_inline')
                        ->prototype('scalar')->end()
                    ->end()
                    ->arrayNode('mime_types_attachment')
                        ->prototype('scalar')->end()
                    ->end()
                ->end()
            ->end()
            ->arrayNode('routing')
                ->addDefaultsIfNotSet()
                ->children()
                    ->scalarNode('media_proxy_path')->defaultValue('/uploads/media/{slug}')->end()
                    ->scalarNode('media_download_path')->defaultValue('/media/{id}/download/{slug}')->end()
                    ->scalarNode('media_download_path_admin')->defaultValue('/admin/media/{id}/download/{slug}')->end()
                ->end()
            ->end()
            ->arrayNode('ffmpeg')
                ->children()
                    ->scalarNode('ffmpeg_binary')
                        ->isRequired()
                    ->end()
                    ->scalarNode('ffprobe_binary')
                        ->isRequired()
                    ->end()
                    ->scalarNode('binary_timeout')->defaultValue(60)->end()
                    ->scalarNode('threads_count')->defaultValue(4)->end()
                ->end()
            ->end();

        $this->addObjectsSection($rootNode);
        $this->addStorageSection($rootNode);

        return $treeBuilder;
    }

    private function addStorageSection(ArrayNodeDefinition $node): void
    {
        $node->children()
                ->arrayNode('storage')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('flysystem_service')
                            ->info('Service to use for storing media.')
                            ->defaultValue('default.storage')
                        ->end()
                        ->integerNode('segments')
                            ->defaultValue(10)
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Adds `objects` section.
     */
    private function addObjectsSection(ArrayNodeDefinition $node): void
    {
        $node
            ->children()
                ->arrayNode('objects')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('media')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->scalarNode('model')
                                    ->defaultValue(Media::class)
                                ->end()
                                ->scalarNode('repository')
                                    ->defaultValue(MediaRepository::class)
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }
}
