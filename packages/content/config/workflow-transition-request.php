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

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Sulu\Content\Application\ContentNormalizer\Normalizer\WorkflowTransitionRequestNormalizer;
use Sulu\Content\Application\ContentWorkflow\Subscriber\ContentReviewLockSubscriber;
use Sulu\Content\Application\ContentWorkflow\Subscriber\RequestWorkflowPreValidationSubscriber;
use Sulu\Content\Application\ContentWorkflow\Subscriber\WorkflowTransitionAuthorizationSubscriber;
use Sulu\Content\Application\ContentWorkflow\Subscriber\WorkflowTransitionRequestCancelTransitionSubscriber;
use Sulu\Content\Application\ContentWorkflow\Subscriber\WorkflowTransitionRequestPublishTransitionSubscriber;
use Sulu\Content\Application\ContentWorkflow\Subscriber\WorkflowTransitionRequestTransitionSubscriber;
use Sulu\Content\Application\MessageHandler\ApproveWorkflowTransitionRequestMessageHandler;
use Sulu\Content\Application\MessageHandler\ExecuteWorkflowTransitionRequestActionMessageHandler;
use Sulu\Content\Application\MessageHandler\RejectWorkflowTransitionRequestMessageHandler;
use Sulu\Content\Application\MessageHandler\RetryWorkflowTransitionRequestValidationMessageHandler;
use Sulu\Content\Application\MessageHandler\SubmitWorkflowTransitionRequestMessageHandler;
use Sulu\Content\Application\MessageHandler\ValidateWorkflowTransitionRequestFailureListener;
use Sulu\Content\Application\MessageHandler\ValidateWorkflowTransitionRequestMessageHandler;
use Sulu\Content\Application\MessageHandler\WorkerState;
use Sulu\Content\Application\RequestWorkflow\PreValidator\ExcerptRequiredPreValidator;
use Sulu\Content\Application\RequestWorkflow\PreValidator\PreValidationChecker;
use Sulu\Content\Application\RequestWorkflow\PreValidator\PreValidationCheckerInterface;
use Sulu\Content\Application\RequestWorkflow\PreValidator\PublishRequiredPreValidator;
use Sulu\Content\Application\RequestWorkflow\PreValidator\SeoRequiredPreValidator;
use Sulu\Content\Application\RequestWorkflow\RequestWorkflowRegistry;
use Sulu\Content\Application\RequestWorkflow\RequestWorkflowRegistryInterface;
use Sulu\Content\Application\RequestWorkflow\RequestWorkflowResolver;
use Sulu\Content\Application\RequestWorkflow\RequestWorkflowResolverInterface;
use Sulu\Content\Application\RequestWorkflow\WorkflowTransitionRequestStatusResolver;
use Sulu\Content\Application\RequestWorkflow\WorkflowTransitionRequestStatusResolverInterface;
use Sulu\Content\Application\Security\WorkflowTransitionAdminAuthorizer;
use Sulu\Content\Application\Security\WorkflowTransitionAdminAuthorizerInterface;
use Sulu\Content\Application\Security\WorkflowTransitionRequestSecurityContextResolverInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\Action\WorkflowTransitionRequestActionRegistry;
use Sulu\Content\Application\WorkflowTransitionRequest\Action\WorkflowTransitionRequestActionRegistryInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\ActiveWorkflowTransitionRequestProvider;
use Sulu\Content\Application\WorkflowTransitionRequest\ActiveWorkflowTransitionRequestProviderInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\WorkflowTransitionRequestCreator;
use Sulu\Content\Application\WorkflowTransitionRequest\WorkflowTransitionRequestReviewBypassChecker;
use Sulu\Content\Application\WorkflowTransitionRequest\WorkflowTransitionRequestReviewBypassCheckerInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\WorkflowTransitionRequestSubmitter;
use Sulu\Content\Application\WorkflowTransitionRequest\WorkflowTransitionRequestViewFactory;
use Sulu\Content\Application\WorkflowTransitionRequest\WorkflowTransitionRequestViewFactoryInterface;
use Sulu\Content\Domain\Repository\WorkflowTransitionRequestRepositoryInterface;
use Sulu\Content\Infrastructure\Doctrine\EventListener\CascadeDeleteWorkflowTransitionRequestListener;
use Sulu\Content\Infrastructure\Doctrine\Repository\WorkflowTransitionRequestRepository;
use Sulu\Content\Infrastructure\Sulu\Security\WorkflowTransitionRequestSecurityContextResolver;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerStartedEvent;
use Symfony\Component\Messenger\Event\WorkerStoppedEvent;

return static function(ContainerConfigurator $container) {
    $services = $container->services();

    $services->set('sulu_content.workflow_transition_request_repository', WorkflowTransitionRequestRepository::class)
        ->args([new Reference('doctrine.orm.entity_manager')])
        ->tag('sulu.context', ['context' => 'admin']);

    $services->alias(WorkflowTransitionRequestRepositoryInterface::class, 'sulu_content.workflow_transition_request_repository');

    $services->set('sulu_content.active_workflow_transition_request_provider', ActiveWorkflowTransitionRequestProvider::class)
        ->args([new Reference('sulu_content.workflow_transition_request_repository')])
        ->tag('sulu.context', ['context' => 'admin']);

    $services->alias(ActiveWorkflowTransitionRequestProviderInterface::class, 'sulu_content.active_workflow_transition_request_provider');

    $services->set('sulu_content.request_workflow_pre_validator.seo_required', SeoRequiredPreValidator::class)
        ->tag('sulu_content.request_workflow_pre_validator')
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_content.request_workflow_pre_validator.excerpt_required', ExcerptRequiredPreValidator::class)
        ->tag('sulu_content.request_workflow_pre_validator')
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_content.request_workflow_pre_validator.publish_required', PublishRequiredPreValidator::class)
        ->args([
            new Reference('sulu_admin.metadata_provider_registry'),
            new Reference('sulu_admin.global_block_metadata_provider'),
        ])
        ->tag('sulu_content.request_workflow_pre_validator')
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_content.request_workflow_registry', RequestWorkflowRegistry::class)
        ->args([
            '%sulu_content.request_workflows%',
            tagged_locator('sulu_content.request_workflow_validator', indexAttribute: 'key', defaultIndexMethod: 'getKey'),
            tagged_locator('sulu_content.request_workflow_pre_validator', indexAttribute: 'key', defaultIndexMethod: 'getKey'),
        ])
        ->tag('sulu.context', ['context' => 'admin']);

    $services->alias(RequestWorkflowRegistryInterface::class, 'sulu_content.request_workflow_registry');

    $services->set('sulu_content.request_workflow_resolver', RequestWorkflowResolver::class)
        ->args([
            new Reference('sulu_content.request_workflow_registry'),
            new Reference('sulu_admin.metadata_provider_registry'),
        ])
        ->tag('sulu.context', ['context' => 'admin']);

    $services->alias(RequestWorkflowResolverInterface::class, 'sulu_content.request_workflow_resolver');

    $services->set('sulu_content.workflow_transition_request_status_resolver', WorkflowTransitionRequestStatusResolver::class)
        ->args([new Reference('sulu_content.request_workflow_registry')])
        ->tag('sulu.context', ['context' => 'admin']);

    $services->alias(WorkflowTransitionRequestStatusResolverInterface::class, 'sulu_content.workflow_transition_request_status_resolver');
    $services->set('sulu_content.workflow_transition_request_action_registry', WorkflowTransitionRequestActionRegistry::class)
        ->args([
            tagged_locator('sulu_content.workflow_transition_request_action', indexAttribute: 'key', defaultIndexMethod: 'getKey'),
        ])
        ->tag('sulu.context', ['context' => 'admin']);

    $services->alias(WorkflowTransitionRequestActionRegistryInterface::class, 'sulu_content.workflow_transition_request_action_registry');

    $services->set('sulu_content.workflow_transition_request_review_bypass_checker', WorkflowTransitionRequestReviewBypassChecker::class)
        ->args([
            new Reference('sulu_content.workflow_transition_request_status_resolver'),
            new Reference('sulu_content.workflow_transition_request_action_registry'),
        ])
        ->tag('sulu.context', ['context' => 'admin']);

    $services->alias(WorkflowTransitionRequestReviewBypassCheckerInterface::class, 'sulu_content.workflow_transition_request_review_bypass_checker');

    $services->set('sulu_content.workflow_transition_request_view_factory', WorkflowTransitionRequestViewFactory::class)
        ->args([
            new Reference('sulu_content.request_workflow_registry'),
            new Reference('sulu_content.workflow_transition_request_status_resolver'),
            new Reference('sulu_content.workflow_transition_admin_authorizer'),
            new Reference('sulu_content.workflow_transition_request_action_registry'),
            new Reference('sulu_security.security_checker'),
            new Reference('sulu_content.workflow_transition_request_security_context_resolver'),
        ])
        ->tag('sulu.context', ['context' => 'admin']);

    $services->alias(WorkflowTransitionRequestViewFactoryInterface::class, 'sulu_content.workflow_transition_request_view_factory');

    $services->set('sulu_content.workflow_transition_request_transition_subscriber', WorkflowTransitionRequestTransitionSubscriber::class)
        ->args([
            new Reference('sulu_content.active_workflow_transition_request_provider'),
        ])
        ->tag('kernel.event_subscriber')
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_content.pre_validation_checker', PreValidationChecker::class)
        ->args([
            new Reference('security.token_storage'),
            new Reference('sulu_content.request_workflow_resolver'),
            new Reference('sulu_content.content_merger'),
        ])
        ->tag('sulu.context', ['context' => 'admin']);

    $services->alias(PreValidationCheckerInterface::class, 'sulu_content.pre_validation_checker');

    $services->set('sulu_content.workflow_transition_request_creator', WorkflowTransitionRequestCreator::class)
        ->args([
            new Reference('sulu_content.workflow_transition_request_repository'),
            new Reference('sulu_content.active_workflow_transition_request_provider'),
            new Reference('security.token_storage'),
            new Reference('sulu_content.request_workflow_resolver'),
            new Reference('sulu_content.pre_validation_checker'),
            new Reference('sulu_content.content_metadata_inspector'),
        ])
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_content.request_workflow_pre_validation_subscriber', RequestWorkflowPreValidationSubscriber::class)
        ->args([
            new Reference('sulu_content.pre_validation_checker'),
        ])
        ->tag('kernel.event_subscriber')
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_content.workflow_transition_request_cancel_transition_subscriber', WorkflowTransitionRequestCancelTransitionSubscriber::class)
        ->args([
            new Reference('sulu_content.active_workflow_transition_request_provider'),
            new Reference('event_dispatcher'),
        ])
        ->tag('kernel.event_subscriber')
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_content.workflow_transition_request_publish_transition_subscriber', WorkflowTransitionRequestPublishTransitionSubscriber::class)
        ->args([
            new Reference('sulu_content.active_workflow_transition_request_provider'),
            new Reference('event_dispatcher'),
            new Reference('sulu_content.workflow_transition_request_review_bypass_checker'),
            new Reference('sulu_content.workflow_transition_request_repository'),
        ])
        ->tag('kernel.event_subscriber')
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_content.approve_workflow_transition_request_handler', ApproveWorkflowTransitionRequestMessageHandler::class)
        ->args([
            new Reference('sulu_content.workflow_transition_request_repository'),
            new Reference('sulu_content.workflow_transition_admin_authorizer'),
            new Reference('event_dispatcher'),
            new Reference('security.token_storage', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ])
        ->tag('messenger.message_handler')
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_content.reject_workflow_transition_request_handler', RejectWorkflowTransitionRequestMessageHandler::class)
        ->args([
            new Reference('sulu_content.workflow_transition_request_repository'),
            new Reference('sulu_content.workflow_transition_admin_authorizer'),
            new Reference('event_dispatcher'),
            new Reference('security.token_storage', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ])
        ->tag('messenger.message_handler')
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_content.retry_workflow_transition_request_validation_handler', RetryWorkflowTransitionRequestValidationMessageHandler::class)
        ->args([
            new Reference('sulu_content.workflow_transition_request_repository'),
            new Reference('sulu_message_bus'),
            new Reference('event_dispatcher'),
            new Reference('sulu_content.workflow_transition_admin_authorizer'),
        ])
        ->tag('messenger.message_handler')
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_content.workflow_transition_request_submitter', WorkflowTransitionRequestSubmitter::class)
        ->args([
            new Reference('sulu_content.request_workflow_registry'),
            new Reference('event_dispatcher'),
            new Reference('sulu_message_bus'),
            new Reference('sulu_content.workflow_transition_request_repository'),
        ])
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_content.submit_workflow_transition_request_handler', SubmitWorkflowTransitionRequestMessageHandler::class)
        ->args([
            new Reference('sulu_content.workflow_transition_request_repository'),
            new Reference('sulu_content.workflow_transition_admin_authorizer'),
            new Reference('sulu_content.workflow_transition_request_submitter'),
            new Reference('security.token_storage', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ])
        ->tag('messenger.message_handler')
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_content.execute_workflow_transition_request_action_handler', ExecuteWorkflowTransitionRequestActionMessageHandler::class)
        ->args([
            new Reference('sulu_content.workflow_transition_request_repository'),
            new Reference('sulu_content.workflow_transition_request_action_registry'),
            new Reference('sulu_content.workflow_transition_admin_authorizer'),
        ])
        ->tag('messenger.message_handler')
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_content.validate_workflow_transition_request_handler', ValidateWorkflowTransitionRequestMessageHandler::class)
        ->args([
            new Reference('sulu_content.workflow_transition_request_repository'),
            new Reference('sulu_content.request_workflow_registry'),
            new Reference('logger'),
            new Reference('sulu_content.worker_state'),
            new Reference('event_dispatcher'),
        ])
        ->tag('messenger.message_handler')
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_content.worker_state', WorkerState::class)
        ->tag('kernel.event_listener', ['event' => WorkerStartedEvent::class, 'method' => 'onWorkerStarted'])
        ->tag('kernel.event_listener', ['event' => WorkerStoppedEvent::class, 'method' => 'onWorkerStopped'])
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_content.validate_workflow_transition_request_failure_listener', ValidateWorkflowTransitionRequestFailureListener::class)
        ->args([
            new Reference('sulu_content.workflow_transition_request_repository'),
            new Reference('event_dispatcher'),
        ])
        ->tag('kernel.event_listener', ['event' => WorkerMessageFailedEvent::class])
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_content.workflow_transition_request_normalizer', WorkflowTransitionRequestNormalizer::class)
        ->args([
            new Reference('sulu_content.active_workflow_transition_request_provider'),
            new Reference('sulu_content.request_workflow_resolver'),
            new Reference('sulu_content.workflow_transition_request_view_factory'),
        ])
        ->tag('sulu_content.normalizer', ['priority' => 0])
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_content.content_review_lock_subscriber', ContentReviewLockSubscriber::class)
        ->args([
            new Reference('request_stack'),
            new Reference('sulu_content.active_workflow_transition_request_provider'),
        ])
        ->tag('kernel.event_subscriber')
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_content.workflow_transition_request_security_context_resolver', WorkflowTransitionRequestSecurityContextResolver::class)
        ->args([
            '%sulu_admin.resources%',
            tagged_locator('sulu_content.security_condition_provider', 'resource_key'),
        ])
        ->tag('sulu.context', ['context' => 'admin']);

    $services->alias(WorkflowTransitionRequestSecurityContextResolverInterface::class, 'sulu_content.workflow_transition_request_security_context_resolver');

    $services->set('sulu_content.workflow_transition_admin_authorizer', WorkflowTransitionAdminAuthorizer::class)
        ->args([
            new Reference('sulu_content.workflow_transition_request_security_context_resolver'),
            new Reference('sulu_security.security_checker'),
            new Reference('sulu_content.active_workflow_transition_request_provider'),
            new Reference('security.token_storage'),
            new Reference('sulu_content.workflow_transition_request_status_resolver'),
            new Reference('sulu_content.workflow_transition_request_action_registry'),
            '%sulu.context%',
            new Reference('sulu_security.access_control_manager'),
        ])
        ->tag('sulu.context', ['context' => 'admin']);

    $services->alias(WorkflowTransitionAdminAuthorizerInterface::class, 'sulu_content.workflow_transition_admin_authorizer');

    $services->set('sulu_content.workflow_transition_authorization_subscriber', WorkflowTransitionAuthorizationSubscriber::class)
        ->args([
            new Reference('sulu_content.workflow_transition_admin_authorizer'),
            new Reference('sulu_content.request_workflow_resolver'),
            new Reference('sulu_content.workflow_transition_request_security_context_resolver'),
        ])
        ->tag('kernel.event_subscriber')
        ->tag('sulu.context', ['context' => 'admin']);

    // No context tag: there is no database FK from the request to the content, so this listener is
    // the only cleanup, and an orphaned row would hold its unique active_key forever.
    $services->set('sulu_content.workflow_transition_request_cascade_delete_listener', CascadeDeleteWorkflowTransitionRequestListener::class)
        ->tag('doctrine.event_listener', ['event' => 'onFlush']);
};
