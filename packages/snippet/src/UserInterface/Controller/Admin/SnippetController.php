<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Snippet\UserInterface\Controller\Admin;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormGroup;
use Sulu\Bundle\AdminBundle\Metadata\GroupProviderInterface;
use Sulu\Component\Rest\Exception\EntityNotFoundException;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilder;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilderFactoryInterface;
use Sulu\Component\Rest\ListBuilder\Doctrine\FieldDescriptor\DoctrineFieldDescriptorInterface;
use Sulu\Component\Rest\ListBuilder\Metadata\FieldDescriptorFactoryInterface;
use Sulu\Component\Rest\ListBuilder\PaginatedRepresentation;
use Sulu\Component\Rest\RestHelperInterface;
use Sulu\Component\Security\SecuredControllerInterface;
use Sulu\Content\Application\ContentManager\ContentManagerInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Infrastructure\Sulu\Security\TemplateGroupPermissionChecker;
use Sulu\Messenger\Infrastructure\Symfony\Messenger\FlushMiddleware\EnableFlushStamp;
use Sulu\Snippet\Application\Message\ApplyWorkflowTransitionSnippetMessage;
use Sulu\Snippet\Application\Message\CopyLocaleSnippetMessage;
use Sulu\Snippet\Application\Message\CopySnippetMessage;
use Sulu\Snippet\Application\Message\CreateSnippetMessage;
use Sulu\Snippet\Application\Message\ModifySnippetMessage;
use Sulu\Snippet\Application\Message\RemoveSnippetMessage;
use Sulu\Snippet\Application\Message\RemoveSnippetTranslationMessage;
use Sulu\Snippet\Application\Message\RestoreSnippetVersionMessage;
use Sulu\Snippet\Domain\Exception\SnippetNotFoundException;
use Sulu\Snippet\Domain\Model\SnippetInterface;
use Sulu\Snippet\Domain\Repository\SnippetRepositoryInterface;
use Sulu\Snippet\Infrastructure\Symfony\CompilerPass\SnippetAreaCompilerPass;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\HandleTrait;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @internal this class should not be instated by a project
 *           Use instead a request or response listener to
 *           extend the endpoints behaviours
 *
 * @phpstan-import-type SnippetAreaConfig from SnippetAreaCompilerPass
 */
final class SnippetController implements SecuredControllerInterface
{
    use HandleTrait;

    /**
     * @param SnippetAreaConfig $snippetAreas
     */
    public function __construct(
        private SnippetRepositoryInterface $snippetRepository,
        MessageBusInterface $messageBus,
        private NormalizerInterface $normalizer,
        private GroupProviderInterface $groupProvider,
        private ContentManagerInterface $contentManager,
        private FieldDescriptorFactoryInterface $fieldDescriptorFactory,
        private DoctrineListBuilderFactoryInterface $listBuilderFactory,
        private RestHelperInterface $restHelper,
        private TemplateGroupPermissionChecker $permissionChecker,
        private array $snippetAreas = [],
        private bool $isSingleLocale = false,
    ) {
        $this->messageBus = $messageBus;
    }

    public function cgetAction(Request $request): Response
    {
        // TODO this should be SnippetRepository::findFlatBy / ::countFlatBy methods
        //      but first we would need to avoid that the restHelper requires the request.
        //
        $hasFilterOrSearch = $request->query->has('search')
            || !empty($request->query->all('filter'));

        /** @var DoctrineFieldDescriptorInterface[] $fieldDescriptors */
        $fieldDescriptors = $this->fieldDescriptorFactory->getFieldDescriptors(SnippetInterface::RESOURCE_KEY);

        if ($hasFilterOrSearch || $this->isSingleLocale) {
            foreach ($fieldDescriptors as $name => $fieldDescriptor) {
                $fieldDescriptors[$name] = $this->fieldDescriptorFactory->excludeCaseFieldDescriptor($fieldDescriptor, 'ghostDimensionContent');
            }
            unset($fieldDescriptors['ghostLocale']);
        }

        /** @var DoctrineFieldDescriptorInterface[] $fieldDescriptors */
        /** @var DoctrineListBuilder $listBuilder */
        $listBuilder = $this->listBuilderFactory->create(SnippetInterface::class);
        $this->restHelper->initializeListBuilder($listBuilder, $fieldDescriptors);
        $listBuilder->setIdField($fieldDescriptors['id']); // TODO should be uuid field descriptor
        $listBuilder->addSelectField($fieldDescriptors['locale']);
        $listBuilder->addSelectField($fieldDescriptors['published']);
        $listBuilder->addSelectField($fieldDescriptors['publishedState']);
        $listBuilder->addSelectField($fieldDescriptors['templateKey']);
        $listBuilder->addSelectField($fieldDescriptors['workflowPlace']);

        if (isset($fieldDescriptors['ghostLocale'])) {
            $listBuilder->addSelectField($fieldDescriptors['ghostLocale']);
        }
        $listBuilder->setParameter('locale', $this->getLocale($request));

        $groupsParam = $request->query->getString('groups');
        $groupIdentifiers = \array_filter(\explode(',', $groupsParam));

        $groups = $this->groupProvider->getGroups(SnippetInterface::TEMPLATE_TYPE);
        $this->permissionChecker->restrictToViewableGroups($listBuilder, $fieldDescriptors['templateKey'], $groups, $this->getLocale($request));

        $groupTemplateKeys = [];
        foreach ($groups as $group) {
            if (\in_array($group->identifier, $groupIdentifiers, true)) {
                $groupTemplateKeys = \array_merge($groupTemplateKeys, $group->templates);
            }
        }

        $templateKeysParam = $request->query->getString('templateKeys');
        $requestedTemplateKeys = \array_filter(\explode(',', $templateKeysParam));
        $templateKeys = \array_unique(\array_merge($requestedTemplateKeys, $groupTemplateKeys));

        $areasParam = $request->query->get('areas');
        $areaFilterRequested = null !== $areasParam;
        if ($areaFilterRequested) {
            $areaTemplateKeys = [];
            foreach (\explode(',', (string) $areasParam) as $area) {
                if (!\array_key_exists($area, $this->snippetAreas)) {
                    continue;
                }

                $templateKey = $this->snippetAreas[$area]['template'];
                if (empty($templateKey)) {
                    continue;
                }
                $areaTemplateKeys[] = $templateKey;
            }

            // groups/templateKeys and areas each narrow the same templateKey field, so they are
            // combined into a single set here rather than each issuing their own `in()` call: an
            // areas filter that resolves to no known template key must still make the whole request
            // return nothing, not fall back to whatever groups/templateKeys alone would have matched.
            $templateKeys = [] !== $templateKeys
                ? \array_intersect($templateKeys, $areaTemplateKeys)
                : $areaTemplateKeys;
        }

        $templateFilterRequested = [] !== $groupIdentifiers || [] !== $requestedTemplateKeys || $areaFilterRequested;
        $filterResolvedToNothing = $templateFilterRequested && 0 === \count($templateKeys);

        if (!$filterResolvedToNothing && 0 !== \count($templateKeys)) {
            $listBuilder->in($fieldDescriptors['templateKey'], $templateKeys);
        }

        $listRepresentation = new PaginatedRepresentation(
            $filterResolvedToNothing ? [] : $listBuilder->execute(),
            SnippetInterface::RESOURCE_KEY,
            (int) $listBuilder->getCurrentPage(),
            (int) $listBuilder->getLimit(),
            $filterResolvedToNothing ? 0 : $listBuilder->count(),
        );

        /** @var array{_embedded: array{snippets: mixed[][]}} $list */
        $list = $listRepresentation->toArray();
        foreach ($list['_embedded']['snippets'] as &$item) {
            $item['publishedState'] = WorkflowInterface::WORKFLOW_PLACE_PUBLISHED === ($item['publishedState'] ?? null);
            $templateKey = $item['templateKey'] ?? null;
            // prefixed to avoid colliding with a template property of the same name
            $item['_group'] = $this->resolveGroup($groups, \is_string($templateKey) ? $templateKey : null);
        }

        return new JsonResponse($this->normalizer->normalize(
            $list, // TODO maybe a listener should automatically do that for `sulu_admin` context
            'json',
            ['sulu_admin' => true, 'sulu_admin_snippet' => true, 'sulu_admin_snippet_list' => true],
        ));
    }

    public function getVersionsAction(Request $request, string $id): JsonResponse
    {
        $locale = $this->getLocale($request);
        $this->permissionChecker->checkView($id, $locale);

        /** @var DoctrineFieldDescriptorInterface[] $fieldDescriptors */
        $fieldDescriptors = $this->fieldDescriptorFactory->getFieldDescriptors('snippets_versions');
        /** @var DoctrineListBuilder $listBuilder */
        $listBuilder = $this->listBuilderFactory->create(SnippetInterface::class);
        $listBuilder->setParameter('locale', $locale);
        $listBuilder->setParameter('id', $id);
        $listBuilder->setIdField($fieldDescriptors['id']); // TODO should be uuid field descriptor
        $listBuilder->sort($fieldDescriptors['version'], 'DESC');
        $this->restHelper->initializeListBuilder($listBuilder, $fieldDescriptors);

        $result = $listBuilder->execute();
        $listRepresentation = new PaginatedRepresentation(
            $result,
            'snippets_versions',
            $listBuilder->getCurrentPage(),
            (int) $listBuilder->getLimit(),
            $listBuilder->count(),
        );

        return new JsonResponse(
            $this->normalizer->normalize(
                $listRepresentation->toArray(),
                'json',
            )
        );
    }

    public function getAction(Request $request, string $id): Response // TODO route should be a uuid?
    {
        return $this->createSnippetResponse($request, $id, true);
    }

    private function createSnippetResponse(Request $request, string $id, bool $checkViewPermission = false): Response
    {
        $dimensionAttributes = [
            'locale' => $request->query->getString('locale', $request->getLocale()),
            'stage' => DimensionContentInterface::STAGE_DRAFT,
        ];

        try {
            $snippet = $this->snippetRepository->getOneBy(
                \array_merge(
                    [
                        'uuid' => $id,
                        'loadGhost' => true,
                    ],
                    $dimensionAttributes,
                ),
                [
                    SnippetRepositoryInterface::GROUP_SELECT_SNIPPET_ADMIN => true,
                ]
            );
        } catch (SnippetNotFoundException $e) {
            $exception = new EntityNotFoundException($e->getModel(), $id, $e);

            return new JsonResponse(
                $exception->toArray(),
                404
            );
        }

        // TODO the `$snippet` should just be serialized
        //      Instead of calling the content resolver service which triggers an additional query.
        $dimensionContent = $this->contentManager->resolve($snippet, $dimensionAttributes);

        $templateKey = $dimensionContent->getTemplateKey();
        $ghostLocale = $dimensionContent->getGhostLocale();
        if (null === $templateKey && null !== $ghostLocale) {
            // $snippet is already managed by the entity manager for the requested locale, so
            // fetching it again for $ghostLocale would return the same, already-loaded
            // dimension contents instead of querying them again. Look up just the template
            // key for the ghosted locale through the list builder instead.
            /** @var DoctrineFieldDescriptorInterface[] $ghostFieldDescriptors */
            $ghostFieldDescriptors = $this->fieldDescriptorFactory->getFieldDescriptors(SnippetInterface::RESOURCE_KEY);
            /** @var DoctrineListBuilder $ghostListBuilder */
            $ghostListBuilder = $this->listBuilderFactory->create(SnippetInterface::class);
            $ghostListBuilder->setIdField($ghostFieldDescriptors['id']);
            $ghostListBuilder->addSelectField($ghostFieldDescriptors['templateKey']);
            $ghostListBuilder->setIds([$id]);
            $ghostListBuilder->setParameter('locale', $ghostLocale);

            /** @var array{templateKey?: string|null}[] $ghostResult */
            $ghostResult = $ghostListBuilder->execute();
            $templateKey = $ghostResult[0]['templateKey'] ?? null;
        }

        if ($checkViewPermission) {
            $this->permissionChecker->checkViewOfTemplate($templateKey, $this->getLocale($request));
        }

        $normalizedContent = $this->contentManager->normalize($dimensionContent);

        // prefixed to avoid colliding with a template property of the same name
        $normalizedContent['_group'] = $this->resolveGroup(
            $this->groupProvider->getGroups(SnippetInterface::TEMPLATE_TYPE),
            $templateKey,
        );

        return new JsonResponse($this->normalizer->normalize(
            $normalizedContent, // TODO this should just be the snippet entity see comment above
            'json',
            ['sulu_admin' => true, 'sulu_admin_snippet' => true, 'sulu_admin_snippet_content' => true],
        ));
    }

    public function postAction(Request $request): Response
    {
        $data = $this->getData($request);
        $this->permissionChecker->checkCreate($request, $this->getLocale($request), $this->getTemplateKey($data));

        $message = new CreateSnippetMessage($data);

        /** @see \Sulu\Snippet\Application\MessageHandler\CreateSnippetMessageHandler */
        /** @var SnippetInterface $snippet */
        $snippet = $this->handle(new Envelope($message, [new EnableFlushStamp()]));
        $uuid = $snippet->getUuid();

        $this->handleAction($request, $uuid);

        $response = $this->createSnippetResponse($request, $uuid);

        return $response->setStatusCode(201);
    }

    public function putAction(Request $request, string $id): Response // TODO route should be a uuid?
    {
        $data = $this->getData($request);
        $this->permissionChecker->checkModify(
            $request,
            $id,
            $this->getLocale($request),
            $this->getTemplateKey($data),
            true === ($data['shadowOn'] ?? false),
        );

        $message = new ModifySnippetMessage(['uuid' => $id], $data);
        /** @see \Sulu\Snippet\Application\MessageHandler\ModifySnippetMessageHandler */
        $this->handle(new Envelope($message, [new EnableFlushStamp()]));

        $this->handleAction($request, $id);

        return $this->createSnippetResponse($request, $id);
    }

    public function postTriggerAction(Request $request, string $id): Response
    {
        $this->permissionChecker->checkTrigger($request, $id, $this->getLocale($request));

        $result = $this->handleAction($request, $id);

        return $this->createSnippetResponse($request, $result?->getUuid() ?? $id);
    }

    public function deleteAction(Request $request, string $id): Response // TODO route should be a uuid
    {
        $deleteLocale = $request->query->getBoolean('deleteLocale', false);
        $locale = $this->getLocale($request);

        $this->permissionChecker->checkDelete($id, $locale, $deleteLocale);

        if ($deleteLocale) {
            $message = new RemoveSnippetTranslationMessage(['uuid' => $id], $locale);
            /** @see \Sulu\Snippet\Application\MessageHandler\RemoveSnippetTranslationMessageHandler */
            $this->handle(new Envelope($message, [new EnableFlushStamp()]));

            return new Response('', 204);
        }

        $message = new RemoveSnippetMessage(['uuid' => $id], $locale);
        /** @see \Sulu\Snippet\Application\MessageHandler\RemoveSnippetMessageHandler */
        $this->handle(new Envelope($message, [new EnableFlushStamp()]));

        return new Response('', 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function getWorkflowTransitionRequestData(Request $request): array
    {
        /** @var array<string, mixed> */
        return $request->request->all(ContentWorkflowInterface::WORKFLOW_TRANSITION_REQUEST_DATA_REQUEST_KEY);
    }

    /**
     * @return array<string, mixed>
     */
    private function getData(Request $request): array
    {
        $data = \array_replace(
            $request->request->all(),
            [
                'locale' => $this->getLocale($request),
            ]
        );

        if ($request->query->getBoolean('force', false)) {
            unset($data['_hash']);
        }

        // read here as well, so a malformed value is refused with a 400 before anything is saved
        $this->getWorkflowTransitionRequestData($request);
        unset($data[ContentWorkflowInterface::WORKFLOW_TRANSITION_REQUEST_DATA_REQUEST_KEY]);

        return $data;
    }

    public function getLocale(Request $request): string
    {
        return $request->query->getString('locale', $request->getLocale());
    }

    /**
     * @param array<string, FormGroup> $groups
     */
    private function resolveGroup(array $groups, ?string $templateKey): string
    {
        if (null !== $templateKey) {
            foreach ($groups as $group) {
                if (\in_array($templateKey, $group->templates, true)) {
                    return $group->identifier;
                }
            }
        }

        return GroupProviderInterface::DEFAULT_GROUP;
    }

    private function handleAction(Request $request, string $uuid): ?SnippetInterface // @phpstan-ignore-line
    {
        $action = $request->query->get('action');

        if (!$action || 'draft' === $action) {
            return null;
        }

        if ('copy_locale' === $action) {
            $srcLocale = (string) ($request->query->get('src') ?: $request->query->get('locale'));
            $destLocales = \array_filter(\array_map('trim', \explode(',', (string) $request->query->get('dest'))));

            $result = null;
            foreach ($destLocales as $destLocale) {
                $message = new CopyLocaleSnippetMessage(
                    ['uuid' => $uuid],
                    $srcLocale,
                    $destLocale,
                );

                /** @see \Sulu\Snippet\Application\MessageHandler\CopyLocaleSnippetMessageHandler */
                /** @var SnippetInterface|null */
                $result = $this->handle(new Envelope($message, [new EnableFlushStamp()]));
            }

            return $result;
        } elseif ('copy' === $action) {
            $message = new CopySnippetMessage(
                ['uuid' => $uuid],
                $this->getLocale($request),
            );

            /** @see \Sulu\Snippet\Application\MessageHandler\CopySnippetMessageHandler */
            /** @var SnippetInterface|null */
            return $this->handle(new Envelope($message, [new EnableFlushStamp()]));
        } elseif ('restore' === $action) {
            $version = \intval($request->query->get('version'));
            if (!$version) {
                throw new \InvalidArgumentException('The "version" query parameter is required for restoring a version.');
            }

            $message = new RestoreSnippetVersionMessage(
                ['uuid' => $uuid],
                $version,
                $this->getLocale($request),
                $request->query->all(),
            );

            /** @see \Sulu\Snippet\Application\MessageHandler\RestoreSnippetVersionMessageHandler */
            /** @var SnippetInterface|null */
            return $this->handle(new Envelope($message, [new EnableFlushStamp()]));
        } else {
            $workflowTransitionRequestData = $this->getWorkflowTransitionRequestData($request);

            $message = new ApplyWorkflowTransitionSnippetMessage(
                ['uuid' => $uuid],
                $this->getLocale($request),
                $action,
                $workflowTransitionRequestData,
            );

            /** @see \Sulu\Snippet\Application\MessageHandler\ApplyWorkflowTransitionSnippetMessageHandler */
            /** @var null */
            return $this->handle(new Envelope($message, [new EnableFlushStamp()]));
        }
    }

    /**
     * @return string|null
     *
     * @phpstan-ignore return.type
     */
    public function getSecurityContext()
    {
        // the context depends on the group of the snippet, so every action checks it itself
        return null;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function getTemplateKey(array $data): ?string
    {
        $templateKey = $data['template'] ?? null;

        return \is_string($templateKey) ? $templateKey : null;
    }
}
