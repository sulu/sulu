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

namespace Sulu\Notifier\Infrastructure\Symfony\HttpKernel;

use Sulu\Bundle\ActivityBundle\Domain\Event\DomainEvent;
use Sulu\Notifier\Application\Factory\DefaultNotificationDataFactory;
use Sulu\Notifier\Application\Factory\EventNotificationFactoryInterface;
use Sulu\Notifier\Application\Factory\NotificationDataFactoryInterface;
use Sulu\Notifier\Application\Notifier\EventNotifier;
use Sulu\Notifier\Application\Renderer\EmailNotificationRenderer;
use Sulu\Notifier\Application\Renderer\NotificationRendererInterface;
use Sulu\Notifier\Application\Renderer\PlaintextNotificationRenderer;
use Sulu\Notifier\Application\Renderer\SlackNotificationRenderer;
use Sulu\Notifier\Application\Subscriber\EventNotificationSubscriber;
use Sulu\Notifier\Infrastructure\Sulu\Activity\DomainEventNotificationDataFactory;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Notifier\Bridge\Slack\SlackOptions;
use Symfony\Component\Notifier\NotifierInterface;
use Twig\Environment;

/**
 * @codeCoverageIgnore
 */
final class SuluNotifierBundle extends AbstractBundle
{
    public function __construct()
    {
        if (!\interface_exists(NotifierInterface::class)) {
            throw new \LogicException('The "symfony/notifier" package is required to use the SuluNotifierBundle. Try running "composer require symfony/notifier".');
        }

        $this->name = 'SuluNotifierBundle';
        $this->extensionAlias = 'sulu_notifier';
    }

    /**
     * @internal this method is not part of the public API and should only be called by the Symfony framework classes
     */
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode() // @phpstan-ignore-line
            ->children()
                ->arrayNode('channels')
                    ->useAttributeAsKey('name')
                    ->arrayPrototype()
                        ->scalarPrototype()
                            ->validate()
                                ->ifTrue(static fn ($value): bool => !\is_string($value) || !\class_exists($value))
                                ->thenInvalid('Event class %s does not exist or is not autoloadable.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('mailer')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('envelope')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->arrayNode('recipients')
                                    ->info('Addresses that receive the notifications of the "email" channel.')
                                    ->scalarPrototype()
                                        ->validate()
                                            ->ifTrue(static fn ($value): bool => !\is_string($value) || false === \filter_var($value, \FILTER_VALIDATE_EMAIL))
                                            ->thenInvalid('%s is not a valid email address.')
                                        ->end()
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array<string, mixed> $config
     *
     * @internal this method is not part of the public API and should only be called by the Symfony framework classes
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array<string, list<class-string>> $channels */
        $channels = $config['channels'] ?? [];

        $eventChannelMap = [];
        foreach ($channels as $channelName => $eventClasses) {
            foreach ($eventClasses as $eventClass) {
                $eventChannelMap[$eventClass] ??= [];
                if (!\in_array($channelName, $eventChannelMap[$eventClass], true)) {
                    $eventChannelMap[$eventClass][] = $channelName;
                }
            }
        }

        /** @var array{envelope?: array{recipients?: array<array-key, string>}} $mailerConfig */
        $mailerConfig = $config['mailer'] ?? [];
        $emailRecipients = $mailerConfig['envelope']['recipients'] ?? [];

        $builder->setParameter('sulu_notifier.event_channel_map', $eventChannelMap);
        $builder->setParameter('sulu_notifier.email_recipients', \array_values($emailRecipients));

        $builder->registerForAutoconfiguration(EventNotificationFactoryInterface::class)
            ->addTag('sulu_notifier.notification_factory');
        $builder->registerForAutoconfiguration(NotificationDataFactoryInterface::class)
            ->addTag('sulu_notifier.notification_data_factory');
        $builder->registerForAutoconfiguration(NotificationRendererInterface::class)
            ->addTag('sulu_notifier.notification_renderer');

        $services = $container->services();

        if (\class_exists(DomainEvent::class)) {
            $services->set('sulu_notifier.data_factory.domain_event', DomainEventNotificationDataFactory::class)
                ->args([
                    service('translator'),
                    param('kernel.default_locale'),
                    service('sulu_admin.resource_view_url_generator')->nullOnInvalid(),
                    service('logger'),
                ])
                ->tag('sulu_notifier.notification_data_factory', ['priority' => -100]);
        }

        $services->set('sulu_notifier.data_factory.default', DefaultNotificationDataFactory::class)
            ->args([service('translator'), param('kernel.default_locale')])
            ->tag('sulu_notifier.notification_data_factory', ['priority' => -1000]);

        if (\class_exists(SlackOptions::class)) {
            $services->set('sulu_notifier.renderer.slack', SlackNotificationRenderer::class)
                ->args([service('translator'), param('kernel.default_locale')])
                ->tag('sulu_notifier.notification_renderer', ['priority' => -500]);
        }

        /** @var array<string, class-string> $bundles */
        $bundles = $builder->hasParameter('kernel.bundles') ? $builder->getParameter('kernel.bundles') : [];

        // The html of the email comes from a Twig template, so the renderer needs the TwigBundle.
        if (\class_exists(Environment::class) && isset($bundles['TwigBundle'])) {
            $services->set('sulu_notifier.renderer.email', EmailNotificationRenderer::class)
                ->args([service('translator'), param('kernel.default_locale'), service('twig')])
                ->tag('sulu_notifier.notification_renderer', ['priority' => -500]);
        }

        $services->set('sulu_notifier.renderer.plaintext', PlaintextNotificationRenderer::class)
            ->tag('sulu_notifier.notification_renderer', ['priority' => -1000]);

        $services->set('sulu_notifier.event_notifier', EventNotifier::class)
            ->args([
                tagged_iterator('sulu_notifier.notification_factory'),
                tagged_iterator('sulu_notifier.notification_data_factory'),
                tagged_iterator('sulu_notifier.notification_renderer'),
                service('notifier'),
                param('sulu_notifier.event_channel_map'),
                service('logger'),
                param('sulu_notifier.email_recipients'),
            ]);

        $eventSubscriber = $services->set('sulu_notifier.event_subscriber', EventNotificationSubscriber::class)
            ->args([service('sulu_notifier.event_notifier')])
            ->tag('kernel.event_subscriber');

        // DomainEvent subclasses are already covered by the kernel.event_subscriber
        // tag above (EventNotificationSubscriber::getSubscribedEvents()); every other
        // configured event class needs its own explicit listener registration.
        foreach (\array_keys($eventChannelMap) as $eventClass) {
            if (\is_subclass_of($eventClass, DomainEvent::class) || DomainEvent::class === $eventClass) {
                continue;
            }

            $eventSubscriber->tag('kernel.event_listener', [
                'event' => $eventClass,
                'method' => 'onEvent',
                'priority' => -512,
            ]);
        }
    }

    /**
     * @internal this method is not part of the public API and should only be called by the Symfony framework classes
     */
    public function getPath(): string
    {
        return \dirname(__DIR__, 4);
    }
}
