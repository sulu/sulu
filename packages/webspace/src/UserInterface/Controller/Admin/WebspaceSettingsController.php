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

namespace Sulu\Webspace\UserInterface\Controller\Admin;

use Sulu\Component\Localization\Localization;
use Sulu\Component\Rest\Exception\EntityNotFoundException;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilder;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilderFactoryInterface;
use Sulu\Component\Rest\ListBuilder\Doctrine\FieldDescriptor\DoctrineFieldDescriptorInterface;
use Sulu\Component\Rest\ListBuilder\Metadata\FieldDescriptorFactoryInterface;
use Sulu\Component\Rest\ListBuilder\PaginatedRepresentation;
use Sulu\Component\Rest\RestHelperInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Component\Security\Authorization\SecurityCondition;
use Sulu\Component\Security\SecuredControllerInterface;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Sulu\Content\Application\ContentManager\ContentManagerInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Infrastructure\Doctrine\DimensionContentQueryEnhancer;
use Sulu\Messenger\Infrastructure\Symfony\Messenger\FlushMiddleware\EnableFlushStamp;
use Sulu\Webspace\Application\Message\ApplyWorkflowTransitionWebspaceSettingsMessage;
use Sulu\Webspace\Application\Message\CopyLocaleWebspaceSettingsMessage;
use Sulu\Webspace\Application\Message\CreateOrModifyWebspaceSettingsMessage;
use Sulu\Webspace\Application\Message\RestoreWebspaceSettingsVersionMessage;
use Sulu\Webspace\Domain\Exception\WebspaceSettingsFormNotFoundException;
use Sulu\Webspace\Domain\Exception\WebspaceSettingsNotFoundException;
use Sulu\Webspace\Domain\Model\WebspaceSettingsInterface;
use Sulu\Webspace\Domain\Repository\WebspaceSettingsRepositoryInterface;
use Sulu\Webspace\Infrastructure\Sulu\Admin\WebspaceSettingsAdmin;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\HandleTrait;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * The settings of a webspace are identified by the key of the webspace, every webspace with a settings form
 * has exactly one which is created with its first save.
 *
 * @internal no backwards compatibility promise is given for this class it could be removed or changed at any time
 */
final class WebspaceSettingsController implements SecuredControllerInterface
{
    use HandleTrait;

    private const ACTION_PERMISSIONS = [
        WorkflowInterface::WORKFLOW_TRANSITION_UNPUBLISH => PermissionTypes::LIVE,
        WorkflowInterface::WORKFLOW_TRANSITION_REMOVE_DRAFT => PermissionTypes::LIVE,
    ];

    public function __construct(
        private WebspaceSettingsRepositoryInterface $webspaceSettingsRepository,
        MessageBusInterface $messageBus,
        private NormalizerInterface $normalizer,
        private ContentManagerInterface $contentManager,
        private FieldDescriptorFactoryInterface $fieldDescriptorFactory,
        private DoctrineListBuilderFactoryInterface $listBuilderFactory,
        private RestHelperInterface $restHelper,
        private SecurityCheckerInterface $securityChecker,
        private RequestStack $requestStack,
        private WebspaceManagerInterface $webspaceManager,
    ) {
        $this->messageBus = $messageBus;
    }

    public function getVersionsAction(Request $request, string $id): JsonResponse
    {
        /** @var DoctrineFieldDescriptorInterface[] $fieldDescriptors */
        $fieldDescriptors = $this->fieldDescriptorFactory->getFieldDescriptors('webspace_settings_versions');

        /** @var DoctrineListBuilder $listBuilder */
        $listBuilder = $this->listBuilderFactory->create(WebspaceSettingsInterface::class);
        $listBuilder->setParameter('locale', $this->getLocale($request));
        $listBuilder->setParameter('id', $id);
        $listBuilder->setIdField($fieldDescriptors['id']);
        $listBuilder->sort($fieldDescriptors['version'], 'DESC');
        $this->restHelper->initializeListBuilder($listBuilder, $fieldDescriptors);

        $listRepresentation = new PaginatedRepresentation(
            $listBuilder->execute(),
            'webspace_settings_versions',
            (int) $listBuilder->getCurrentPage(),
            (int) $listBuilder->getLimit(),
            $listBuilder->count(),
        );

        return new JsonResponse($this->normalizer->normalize($listRepresentation->toArray(), 'json'));
    }

    public function getAction(Request $request, string $id): Response
    {
        $settingsForm = $this->webspaceManager->findWebspaceByKey($id)?->getSettingsForm();

        if (null === $settingsForm) {
            return $this->createNotFoundResponse($id);
        }

        $dimensionAttributes = [
            'locale' => $this->getLocale($request),
            'stage' => DimensionContentInterface::STAGE_DRAFT,
        ];

        $webspaceSettings = $this->webspaceSettingsRepository->findOneBy(
            ['webspaceKey' => $id, 'loadGhost' => true, ...$dimensionAttributes],
            [
                WebspaceSettingsRepositoryInterface::SELECT_WEBSPACE_SETTINGS_CONTENT => [
                    DimensionContentQueryEnhancer::GROUP_SELECT_CONTENT_ADMIN => true,
                ],
            ],
        );

        if (null === $webspaceSettings) {
            // the settings are created with their first save, until then the form starts empty; `availableLocales`
            // is left out, because an empty list would make the admin offer to copy from another locale
            return new JsonResponse([
                'id' => $id,
                'webspace' => $id,
                'template' => $settingsForm,
                'locale' => $dimensionAttributes['locale'],
                'workflowPlace' => WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED,
            ]);
        }

        $normalizedContent = $this->contentManager->normalize(
            $this->contentManager->resolve($webspaceSettings, $dimensionAttributes),
        );

        $normalizedContent['webspace'] = $id;

        return new JsonResponse($this->normalizer->normalize(
            $normalizedContent,
            'json',
            ['sulu_admin' => true, 'sulu_admin_webspace_settings' => true, 'sulu_admin_webspace_settings_content' => true],
        ));
    }

    public function putAction(Request $request, string $id): Response
    {
        $this->checkActionPermission($request);

        $message = new CreateOrModifyWebspaceSettingsMessage(['webspaceKey' => $id], $this->getData($request));

        try {
            /** @see \Sulu\Webspace\Application\MessageHandler\CreateOrModifyWebspaceSettingsMessageHandler */
            $this->handle(new Envelope($message, [new EnableFlushStamp()]));
        } catch (WebspaceSettingsFormNotFoundException) {
            return $this->createNotFoundResponse($id);
        }

        $this->handleAction($request, $id);

        return $this->getAction($request, $id);
    }

    public function postTriggerAction(Request $request, string $id): Response
    {
        $this->checkActionPermission($request);

        try {
            $this->handleAction($request, $id);
        } catch (WebspaceSettingsNotFoundException) {
            // the settings are created with the first save, until then there is nothing to apply an action to
            return $this->createNotFoundResponse($id);
        }

        return $this->getAction($request, $id);
    }

    public function getSecurityContext(): string
    {
        return WebspaceSettingsAdmin::getSecurityContext($this->getWebspaceKey());
    }

    public function getLocale(Request $request): string
    {
        return $request->query->getString('locale', $request->getLocale());
    }

    private function getWebspaceKey(): string
    {
        $id = $this->requestStack->getCurrentRequest()?->attributes->get('id');

        return \is_string($id) ? $id : '';
    }

    /**
     * @return array<string, mixed>
     */
    private function getData(Request $request): array
    {
        $data = \array_replace($request->request->all(), ['locale' => $this->getLocale($request)]);

        if ($request->query->getBoolean('force')) {
            unset($data['_hash']);
        }

        // read here as well, so a malformed value is refused with a 400 before anything is saved
        $this->getWorkflowTransitionRequestData($request);
        unset($data[ContentWorkflowInterface::WORKFLOW_TRANSITION_REQUEST_DATA_REQUEST_KEY]);

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function getWorkflowTransitionRequestData(Request $request): array
    {
        /** @var array<string, mixed> */
        return $request->request->all(ContentWorkflowInterface::WORKFLOW_TRANSITION_REQUEST_DATA_REQUEST_KEY);
    }

    private function handleAction(Request $request, string $webspaceKey): void
    {
        $action = $request->query->getString('action');

        if ('' === $action || 'draft' === $action) {
            return;
        }

        if ('copy_locale' === $action) {
            $srcLocale = $request->query->getString('src') ?: $this->getLocale($request);
            $destLocales = \array_filter(\array_map('trim', \explode(',', $request->query->getString('dest'))));
            $webspaceLocales = \array_map(
                static fn (Localization $localization) => $localization->getLocale(),
                $this->webspaceManager->findWebspaceByKey($webspaceKey)?->getAllLocalizations() ?? [],
            );

            if ([] === $destLocales || [] !== \array_diff($destLocales, $webspaceLocales)) {
                throw new BadRequestHttpException(\sprintf(
                    'The "dest" query parameter must list locales of the webspace "%s", "%s" given.',
                    $webspaceKey,
                    $request->query->getString('dest'),
                ));
            }

            foreach ($destLocales as $destLocale) {
                $message = new CopyLocaleWebspaceSettingsMessage(['webspaceKey' => $webspaceKey], $srcLocale, $destLocale);

                /** @see \Sulu\Webspace\Application\MessageHandler\CopyLocaleWebspaceSettingsMessageHandler */
                $this->handle(new Envelope($message, [new EnableFlushStamp()]));
            }

            return;
        } elseif ('restore' === $action) {
            $version = $request->query->getInt('version');
            if (!$version) {
                throw new BadRequestHttpException('The "version" query parameter is required for restoring a version.');
            }

            $message = new RestoreWebspaceSettingsVersionMessage(
                ['webspaceKey' => $webspaceKey],
                $version,
                $this->getLocale($request),
            );

            /** @see \Sulu\Webspace\Application\MessageHandler\RestoreWebspaceSettingsVersionMessageHandler */
            $this->handle(new Envelope($message, [new EnableFlushStamp()]));

            return;
        }

        $message = new ApplyWorkflowTransitionWebspaceSettingsMessage(
            ['webspaceKey' => $webspaceKey],
            $this->getLocale($request),
            $action,
            $this->getWorkflowTransitionRequestData($request),
        );

        /** @see \Sulu\Webspace\Application\MessageHandler\ApplyWorkflowTransitionWebspaceSettingsMessageHandler */
        $this->handle(new Envelope($message, [new EnableFlushStamp()]));
    }

    private function createNotFoundResponse(string $id): JsonResponse
    {
        return new JsonResponse(
            (new EntityNotFoundException(WebspaceSettingsInterface::class, $id))->toArray(),
            Response::HTTP_NOT_FOUND,
        );
    }

    private function checkActionPermission(Request $request): void
    {
        if ('copy_locale' === $request->query->getString('action')) {
            // the security listener checks only the request locale, a role can be limited to other ones
            $this->checkCopyLocalePermission($request);
        }

        $permission = self::ACTION_PERMISSIONS[$request->query->getString('action')] ?? null;

        if (null === $permission) {
            return;
        }

        $this->securityChecker->checkPermission(
            new SecurityCondition($this->getSecurityContext(), $this->getLocale($request)),
            $permission,
        );
    }

    private function checkCopyLocalePermission(Request $request): void
    {
        $locales = [
            $request->query->getString('src') ?: $this->getLocale($request),
            ...\array_map('trim', \explode(',', $request->query->getString('dest'))),
        ];

        foreach (\array_unique(\array_filter($locales)) as $locale) {
            $this->securityChecker->checkPermission(
                new SecurityCondition($this->getSecurityContext(), $locale),
                PermissionTypes::EDIT,
            );
        }
    }
}
