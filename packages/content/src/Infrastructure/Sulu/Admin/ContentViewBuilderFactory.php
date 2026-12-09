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

namespace Sulu\Content\Infrastructure\Sulu\Admin;

use Sulu\Bundle\AdminBundle\Admin\View\DropdownToolbarAction;
use Sulu\Bundle\AdminBundle\Admin\View\FormViewBuilderInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ListItemAction;
use Sulu\Bundle\AdminBundle\Admin\View\PreviewFormViewBuilderInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ToolbarAction;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderInterface;
use Sulu\Bundle\PreviewBundle\Preview\Object\PreviewObjectProviderRegistryInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Content\Application\ContentMetadataInspector\ContentMetadataInspectorInterface;
use Sulu\Content\Application\RequestWorkflow\RequestWorkflowResolverInterface;
use Sulu\Content\Application\Security\WorkflowTransitionRequestSecurityContextResolverInterface;
use Sulu\Content\Domain\Model\ContentRichEntityInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\ExcerptInterface;
use Sulu\Content\Domain\Model\SeoInterface;
use Sulu\Content\Domain\Model\ShadowInterface;
use Sulu\Content\Domain\Model\TaxonomyInterface;
use Sulu\Content\Domain\Model\TemplateInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;

/**
 * @final
 */
class ContentViewBuilderFactory implements ContentViewBuilderFactoryInterface
{
    /**
     * Names of the entries of the core in the save dropdown. A provider entry names one in its option `after`, the last one by default.
     * `publish` and `bypass_review_publish` share a position and carry exclusive conditions, so one of them shows.
     */
    public const ENTRY_SAVE_DRAFT = 'save_draft';
    public const ENTRY_REQUEST_FOR_PUBLISH = 'request_for_publish';
    public const ENTRY_PUBLISH = 'publish';
    public const ENTRY_BYPASS_REVIEW_PUBLISH = 'bypass_review_publish';

    private const ENTRIES = [
        self::ENTRY_SAVE_DRAFT,
        self::ENTRY_REQUEST_FOR_PUBLISH,
        self::ENTRY_PUBLISH,
        self::ENTRY_BYPASS_REVIEW_PUBLISH,
    ];

    private const NO_LOCKING_REQUEST_CONDITION = "(!activeWorkflowTransitionRequest || activeWorkflowTransitionRequest.place == 'created')";

    /**
     * Toolbar actions which need a permission of their own, removed one by one for users lacking it,
     * because entities without object security deliver no permissions their visibility conditions could use.
     */
    private const TOOLBAR_ACTION_PERMISSIONS = [
        'sulu_admin.copy' => PermissionTypes::ADD,
        'sulu_admin.delete_draft' => PermissionTypes::LIVE,
        'sulu_admin.set_unpublished' => PermissionTypes::LIVE,
    ];

    /**
     * @param array<string, array{instanceOf: class-string}> $settingsForms
     * @param array<string, array{instanceOf: class-string}> $excerptForms
     * @param array<string, array{instanceOf: class-string}> $seoForms
     * @param iterable<SaveToolbarActionProviderInterface> $saveToolbarActionProviders
     */
    public function __construct(
        private ViewBuilderFactoryInterface $viewBuilderFactory,
        private PreviewObjectProviderRegistryInterface $objectProviderRegistry,
        private ContentMetadataInspectorInterface $contentMetadataInspector,
        private SecurityCheckerInterface $securityChecker,
        private RequestWorkflowResolverInterface $requestWorkflowResolver,
        private WorkflowTransitionRequestSecurityContextResolverInterface $securityContextResolver,
        private array $settingsForms,
        private array $excerptForms = [],
        private array $seoForms = [],
        private iterable $saveToolbarActionProviders = [],
    ) {
    }

    /**
     * The `save` dropdown shows while no request locks the content, the `approval` button once one is active.
     * A created request does not lock it.
     *
     * @template T of DimensionContentInterface
     *
     * @param class-string<ContentRichEntityInterface<T>> $contentRichEntityClass
     *
     * @return array{save: DropdownToolbarAction, approval: ToolbarAction}
     */
    public function getWorkflowTransitionRequestToolbarActions(
        string $contentRichEntityClass,
        string $saveVisibleCondition = '(!_permissions || _permissions.edit)',
        string $publishVisibleCondition = '(!_permissions || _permissions.live)',
        // Opening the overlay takes `edit` or `live` too; the decisions inside are gated on `review`.
        string $reviewVisibleCondition = '(!_permissions || _permissions.review || _permissions.edit || _permissions.live)',
    ): array {
        $noActiveRequest = self::NO_LOCKING_REQUEST_CONDITION;
        $hasActiveRequest = '!!activeWorkflowTransitionRequest';

        // The create form has nothing saved to ask, so it matches its picked template.
        $templates = $this->resolveTemplateKeysWithWorkflow($contentRichEntityClass);
        $workflowEnabled = 'workflowTransitionRequestEnabled';
        if ([] !== $templates) {
            $workflowEnabled = '(' . $workflowEnabled . ' || template in ' . \json_encode($templates, \JSON_THROW_ON_ERROR) . ')';
        }

        $entries = [
            self::ENTRY_SAVE_DRAFT => new ToolbarAction(
                'sulu_admin.save',
                [
                    'label' => 'sulu_admin.save_draft',
                    'options' => ['action' => 'draft'],
                    'visible_condition' => '(' . $saveVisibleCondition . ') && ' . $noActiveRequest,
                ]
            ),
            self::ENTRY_REQUEST_FOR_PUBLISH => new ToolbarAction(
                'sulu_content.request_for_publish',
                [
                    'visible_condition' => '(' . $saveVisibleCondition . ') && ' . $noActiveRequest,
                    'templates' => $templates,
                ]
            ),
            self::ENTRY_PUBLISH => new ToolbarAction(
                'sulu_admin.publish',
                [
                    'visible_condition' => '(' . $publishVisibleCondition . ') && !' . $workflowEnabled . ' && ' . $noActiveRequest,
                ]
            ),
            self::ENTRY_BYPASS_REVIEW_PUBLISH => new ToolbarAction(
                'sulu_admin.publish',
                [
                    'label' => 'sulu_content.workflow_transition_request.bypass_review_publish',
                    'visible_condition' => '(' . $publishVisibleCondition . ') && ' . $workflowEnabled . ' && ' . $noActiveRequest,
                ]
            ),
        ];

        $provided = $this->getProvidedSaveToolbarActions($contentRichEntityClass, $saveVisibleCondition, $publishVisibleCondition);

        $dropdownActions = [];
        foreach ($entries as $name => $entry) {
            $dropdownActions[] = $entry;
            \array_push($dropdownActions, ...($provided[$name] ?? []));
        }

        return [
            'save' => new DropdownToolbarAction(
                'sulu_admin.save',
                'su-save',
                $dropdownActions,
            ),
            'approval' => new ToolbarAction(
                'sulu_content.review_workflow_transition_request',
                [
                    'visible_condition' => '(' . $reviewVisibleCondition . ') && ' . $hasActiveRequest,
                ]
            ),
        ];
    }

    /**
     * @template T of DimensionContentInterface
     *
     * @param class-string<ContentRichEntityInterface<T>> $contentRichEntityClass
     *
     * @return list<string>
     */
    private function resolveTemplateKeysWithWorkflow(string $contentRichEntityClass): array
    {
        $dimensionContentClass = $this->contentMetadataInspector->getDimensionContentClass($contentRichEntityClass);

        if (!\is_subclass_of($dimensionContentClass, TemplateInterface::class)) {
            return [];
        }

        return $this->requestWorkflowResolver->resolveTemplateKeysWithWorkflow(
            $dimensionContentClass::getResourceKey(),
            $dimensionContentClass::getTemplateType(),
        );
    }

    /**
     * Every entry is hidden while a request locks the content. An entry that names a permission also gets the caller's condition for it, because only the caller, like the page admin, knows the permissions of the webspace.
     *
     * @template T of DimensionContentInterface
     *
     * @param class-string<ContentRichEntityInterface<T>> $contentRichEntityClass
     *
     * @return array<string, list<ToolbarAction>> the entries by the name of the core entry they follow, the last one without an `after`
     *
     * @throws \InvalidArgumentException when an entry names a permission other than `edit` or `live`, or an unknown entry in `after`
     */
    private function getProvidedSaveToolbarActions(
        string $contentRichEntityClass,
        string $saveVisibleCondition,
        string $publishVisibleCondition,
    ): array {
        $conditions = [
            PermissionTypes::EDIT => $saveVisibleCondition,
            PermissionTypes::LIVE => $publishVisibleCondition,
        ];

        $toolbarActions = [];
        foreach ($this->saveToolbarActionProviders as $provider) {
            foreach ($provider->getToolbarActions($contentRichEntityClass) as $toolbarAction) {
                $options = $toolbarAction->getOptions();
                $permission = $options['permission'] ?? null;
                $after = $options['after'] ?? self::ENTRY_BYPASS_REVIEW_PUBLISH;
                unset($options['after']);

                if (!\is_string($after) || !\in_array($after, self::ENTRIES, true)) {
                    throw new \InvalidArgumentException(\sprintf(
                        'The entry "%s" of the save toolbar action provider "%s" follows the entry "%s", but only "%s" exist.',
                        $toolbarAction->getType(),
                        $provider::class,
                        \is_string($after) ? $after : \get_debug_type($after),
                        \implode('", "', self::ENTRIES),
                    ));
                }

                if (null !== $permission && (!\is_string($permission) || !isset($conditions[$permission]))) {
                    throw new \InvalidArgumentException(\sprintf(
                        'The entry "%s" of the save toolbar action provider "%s" names the permission "%s", but only "%s" are supported.',
                        $toolbarAction->getType(),
                        $provider::class,
                        \is_string($permission) ? $permission : \get_debug_type($permission),
                        \implode('", "', \array_keys($conditions)),
                    ));
                }

                $own = $options['visible_condition'] ?? null;
                $parts = [];
                if (null !== $permission) {
                    $parts[] = '(' . $conditions[$permission] . ')';
                }
                if (\is_string($own) && '' !== $own) {
                    $parts[] = '(' . $own . ')';
                }

                $parts[] = self::NO_LOCKING_REQUEST_CONDITION;

                $options['visible_condition'] = \implode(' && ', $parts);

                $toolbarActions[$after][] = $toolbarAction->withOptions($options);
            }
        }

        return $toolbarActions;
    }

    public function getDefaultToolbarActions(
        string $contentRichEntityClass
    ): array {
        $dimensionContentClass = $this->contentMetadataInspector->getDimensionContentClass($contentRichEntityClass);

        $toolbarActions = [];

        if (\is_subclass_of($dimensionContentClass, WorkflowInterface::class)) {
            $toolbarActions = $this->getWorkflowTransitionRequestToolbarActions($contentRichEntityClass);
        } else {
            $toolbarActions['save'] = new ToolbarAction(
                'sulu_admin.save'
            );
        }

        if (\is_subclass_of($dimensionContentClass, TemplateInterface::class)) {
            $toolbarActions['type'] = new ToolbarAction(
                'sulu_admin.type',
                [
                    'disabled_condition' => '(_permissions && !_permissions.edit)',
                ],
            );
        }

        $toolbarActions['delete'] = new ToolbarAction(
            'sulu_admin.delete',
            [
                'visible_condition' => '(!_permissions || _permissions.delete) && url != "/"',
            ]
        );

        if (\is_subclass_of($dimensionContentClass, WorkflowInterface::class)) {
            $toolbarActions['edit'] = new DropdownToolbarAction(
                'sulu_admin.edit',
                'su-pen',
                [
                    new ToolbarAction(
                        'sulu_admin.delete_draft',
                        [
                            'visible_condition' => '(!_permissions || _permissions.live)',
                        ]
                    ),
                    new ToolbarAction(
                        'sulu_admin.set_unpublished',
                        [
                            'visible_condition' => '(!_permissions || _permissions.live)',
                        ]
                    ),
                ]
            );
        }

        return $toolbarActions;
    }

    public function createViews(
        string $contentRichEntityClass,
        string $editParentView,
        ?string $addParentView = null,
        ?string $securityContext = null,
        ?array $toolbarActions = null
    ): array {
        $dimensionContentClass = $this->contentMetadataInspector->getDimensionContentClass($contentRichEntityClass);

        $resourceKey = $dimensionContentClass::getResourceKey();
        $previewEnabled = $this->objectProviderRegistry->hasPreviewObjectProvider($resourceKey);

        $toolbarActions = $toolbarActions ?: $this->getDefaultToolbarActions($contentRichEntityClass);

        if (!$this->hasPermission($securityContext, PermissionTypes::LIVE)) {
            $toolbarActions = $this->removePublishingFromSaveAction($toolbarActions);
        }

        $toolbarActions = $this->removeToolbarActionsWithoutPermission($toolbarActions, $securityContext);

        $addToolbarActions = $toolbarActions;

        $settingsToolbarActions = [];
        $seoAndExcerptToolbarActions = [];
        if (isset($toolbarActions['save'])) {
            $seoAndExcerptToolbarActions = ['save' => $toolbarActions['save']];
            $settingsToolbarActions = ['save' => $toolbarActions['save']];
        }
        if (isset($toolbarActions['approval'])) {
            $seoAndExcerptToolbarActions['approval'] = $toolbarActions['approval'];
            $settingsToolbarActions['approval'] = $toolbarActions['approval'];
        }
        if (isset($toolbarActions['edit'])) {
            $seoAndExcerptToolbarActions['edit'] = $toolbarActions['edit'];
            $settingsToolbarActions['edit'] = $toolbarActions['edit'];
        }

        if (!$this->hasPermission($securityContext, PermissionTypes::EDIT)) {
            unset($toolbarActions['save'], $seoAndExcerptToolbarActions['save'], $settingsToolbarActions['save']);
        }

        if (!$this->hasPermission($securityContext, PermissionTypes::DELETE)) {
            unset($toolbarActions['delete'], $addToolbarActions['delete']);
        }

        $views = [];

        if ($this->hasPermission($securityContext, PermissionTypes::ADD)) {
            if ($addParentView) {
                if (\is_subclass_of($dimensionContentClass, TemplateInterface::class)) {
                    /** @var FormViewBuilderInterface|PreviewFormViewBuilderInterface $templateFormView */
                    $templateFormView = $this->createTemplateFormView(
                        $addParentView,
                        false,
                        $resourceKey,
                        $dimensionContentClass::getTemplateType(),
                        $addToolbarActions
                    );

                    $templateFormView->setEditView($editParentView);

                    $views[] = $templateFormView;
                }
            }
        }

        if ($this->hasPermission($securityContext, PermissionTypes::EDIT)) {
            if (\is_subclass_of($dimensionContentClass, TemplateInterface::class)) {
                $views[] = $this->createTemplateFormView(
                    $editParentView,
                    $previewEnabled,
                    $resourceKey,
                    $dimensionContentClass::getTemplateType(),
                    $toolbarActions
                );
            }

            if (\is_subclass_of($dimensionContentClass, SeoInterface::class)) {
                $views[] = $this->createSeoFormView(
                    $editParentView,
                    $previewEnabled,
                    $resourceKey,
                    $seoAndExcerptToolbarActions,
                    $dimensionContentClass
                );
            }

            if (\is_subclass_of($dimensionContentClass, ExcerptInterface::class)
                || \is_subclass_of($dimensionContentClass, TaxonomyInterface::class)
            ) {
                $views[] = $this->createExcerptFormView(
                    $editParentView,
                    $previewEnabled,
                    $resourceKey,
                    $seoAndExcerptToolbarActions,
                    $dimensionContentClass
                );
            }

            if (\is_subclass_of($dimensionContentClass, ShadowInterface::class)) {
                foreach ($views as $view) {
                    if ($view instanceof FormViewBuilderInterface || $view instanceof PreviewFormViewBuilderInterface) {
                        $view->setTabCondition('shadowOn != true');
                    }
                }
            }

            $views[] = $this->createSettingsFormView(
                $editParentView,
                $previewEnabled,
                $resourceKey,
                $settingsToolbarActions,
                $dimensionContentClass
            );

            $views = \array_merge(
                $views,
                $this->createInsightsFormViews(
                    $editParentView,
                    $resourceKey,
                )
            );
        }

        return $views;
    }

    /**
     * @param array<string, ToolbarAction> $toolbarActions
     */
    private function createTemplateFormView(
        string $parentView,
        bool $previewEnabled,
        string $resourceKey,
        string $formKey,
        array $toolbarActions
    ): ViewBuilderInterface {
        return $this->createFormViewBuilder($parentView . '.content', '/content', $previewEnabled)
            ->setResourceKey($resourceKey)
            ->setFormKey($formKey)
            ->setTabTitle('sulu_content.content')
            ->addToolbarActions(\array_values($toolbarActions))
            ->setTabOrder(20)
            ->setParent($parentView);
    }

    /**
     * @param array<string, ToolbarAction> $toolbarActions
     */
    private function createSeoFormView(
        string $parentView,
        bool $previewEnabled,
        string $resourceKey,
        array $toolbarActions,
        string $dimensionContentClass
    ): ViewBuilderInterface {
        $forms = [];
        foreach ($this->seoForms as $key => $tag) {
            if (\is_subclass_of($dimensionContentClass, $tag['instanceOf']) || $dimensionContentClass === $tag['instanceOf']) {
                $forms[] = $key;
            }
        }

        return $this->createFormViewBuilder($parentView . '.seo', '/seo', $previewEnabled)
            ->addMetadataRequestParameters(['forms' => $forms])
            ->setResourceKey($resourceKey)
            ->setFormKey('content_seo')
            ->setTabTitle('sulu_content.seo')
            ->setTitleVisible(true)
            ->addToolbarActions(\array_values($toolbarActions))
            ->setTabOrder(30)
            ->setParent($parentView);
    }

    /**
     * @param array<string, ToolbarAction> $toolbarActions
     */
    private function createExcerptFormView(
        string $parentView,
        bool $previewEnabled,
        string $resourceKey,
        array $toolbarActions,
        string $dimensionContentClass
    ): ViewBuilderInterface {
        $forms = [];
        foreach ($this->excerptForms as $key => $tag) {
            if (\is_subclass_of($dimensionContentClass, $tag['instanceOf']) || $dimensionContentClass === $tag['instanceOf']) {
                $forms[] = $key;
            }
        }

        $hasExcerpt = \is_subclass_of($dimensionContentClass, ExcerptInterface::class);
        $tabTitle = $hasExcerpt ? 'sulu_content.excerpt' : 'sulu_content.taxonomies';

        return $this->createFormViewBuilder($parentView . '.excerpt', '/excerpt', $previewEnabled)
            ->addMetadataRequestParameters(['forms' => $forms])
            ->setResourceKey($resourceKey)
            ->setFormKey('content_excerpt')
            ->setTabTitle($tabTitle)
            ->setTitleVisible(true)
            ->addToolbarActions(\array_values($toolbarActions))
            ->setTabOrder(40)
            ->setParent($parentView);
    }

    /**
     * @param array<string, ToolbarAction> $toolbarActions
     */
    private function createSettingsFormView(
        string $parentView,
        bool $previewEnabled,
        string $resourceKey,
        array $toolbarActions,
        string $dimensionContentClass
    ): ViewBuilderInterface {
        $forms = [];
        foreach ($this->settingsForms as $key => $tag) {
            if (\is_subclass_of($dimensionContentClass, $tag['instanceOf']) || $dimensionContentClass === $tag['instanceOf']) {
                $forms[] = $key;
            }
        }

        return $this->createFormViewBuilder($parentView . '.settings', '/settings', $previewEnabled)
            ->addMetadataRequestParameters(['forms' => $forms])
            ->setResourceKey($resourceKey)
            ->setFormKey('content_settings')
            ->setTabTitle('sulu_content.settings')
            ->setTitleVisible(true)
            ->addToolbarActions(\array_values($toolbarActions))
            ->setTabOrder(50)
            ->setParent($parentView);
    }

    /**
     * @return array<ViewBuilderInterface>
     */
    private function createInsightsFormViews(
        string $parentView,
        string $resourceKey,
        ?string $versionsResourceKey = null,
        ?string $versionsListKey = null,
    ): array {
        $insightsResourceTabViewName = $parentView . '.insights';

        if (null === $versionsResourceKey) {
            $versionsResourceKey = $resourceKey . '_versions';
        }

        if (null === $versionsListKey) {
            $versionsListKey = $resourceKey . '_versions';
        }

        $views = [
            $this->viewBuilderFactory
                ->createResourceTabViewBuilder($insightsResourceTabViewName, '/insights')
                ->setResourceKey($resourceKey)
                ->setTitleProperty('')
                ->setTabOrder(6144)
                ->setTabTitle('sulu_admin.insights')
                ->addRouterAttributesToBackView(['webspace'])
                ->setParent($parentView),

            $this->viewBuilderFactory
                ->createListViewBuilder($insightsResourceTabViewName . '.versions', '/versions')
                ->setTabTitle('sulu_admin.versions')
                ->setResourceKey($versionsResourceKey)
                ->setListKey($versionsListKey)
                ->addListAdapters(['table'])
                ->addAdapterOptions([
                    'table' => [
                        'skin' => 'flat',
                    ],
                ])
                ->disableTabGap()
                ->disableSearching()
                ->disableSelection()
                ->disableColumnOptions()
                ->disableFiltering()
                ->addRouterAttributesToListRequest(['id', 'webspace'])
                ->addItemActions([
                    new ListItemAction('restore_version', ['success_view' => $parentView]),
                ])
                ->setParent($insightsResourceTabViewName),
        ];

        // The list endpoint authorizes against the resource's security context, so without one the tab
        // could only ever answer with an error.
        if ($this->securityContextResolver->has($resourceKey)) {
            $views[] = $this->createWorkflowTransitionRequestsView($insightsResourceTabViewName, $resourceKey);
        }

        return $views;
    }

    private function createWorkflowTransitionRequestsView(
        string $insightsResourceTabViewName,
        string $resourceKey,
    ): ViewBuilderInterface {
        return $this->viewBuilderFactory
            ->createListViewBuilder(
                $insightsResourceTabViewName . '.workflow_transition_requests',
                '/workflow-transition-requests'
            )
            ->setTabTitle('sulu_content.workflow_transition_request.requests_for_publishing')
            // The versions tab sets no order, so ResourceTabs treats it as 0 and any higher value sorts this one after it.
            ->setTabOrder(6145)
            // Set only while a request workflow covers the content's template.
            ->setTabCondition('workflowTransitionRequestEnabled')
            ->setResourceKey('workflow_transition_requests')
            ->setListKey('workflow_transition_requests')
            ->addListAdapters(['table'])
            ->addAdapterOptions([
                'table' => [
                    'skin' => 'flat',
                ],
            ])
            ->disableTabGap()
            ->disableSearching()
            ->disableSelection()
            ->disableColumnOptions()
            ->disableFiltering()
            ->addRequestParameters(['resourceKey' => $resourceKey])
            ->addRouterAttributesToListRequest(['id' => 'resourceId', 'locale'])
            ->addItemActions([
                new ListItemAction('review_workflow_transition_request'),
            ])
            ->setParent($insightsResourceTabViewName);
    }

    /**
     * @return PreviewFormViewBuilderInterface|FormViewBuilderInterface
     */
    private function createFormViewBuilder(string $name, string $path, bool $previewEnabled): ViewBuilderInterface
    {
        if ($previewEnabled) {
            return $this->viewBuilderFactory->createPreviewFormViewBuilder($name, $path);
        }

        return $this->viewBuilderFactory->createFormViewBuilder($name, $path);
    }

    private function hasPermission(?string $securityContext, string $permissionType): bool
    {
        if (!$securityContext) {
            return true;
        }

        return $this->securityChecker->hasPermission($securityContext, $permissionType);
    }

    /**
     * @param array<string, ToolbarAction> $toolbarActions
     *
     * @return array<string, ToolbarAction>
     */
    private function removeToolbarActionsWithoutPermission(array $toolbarActions, ?string $securityContext): array
    {
        foreach ($toolbarActions as $key => $toolbarAction) {
            if (!$toolbarAction instanceof DropdownToolbarAction) {
                if (!$this->isToolbarActionPermitted($toolbarAction, $securityContext)) {
                    unset($toolbarActions[$key]);
                }

                continue;
            }

            /** @var array{label: string, icon: string, toolbarActions: ToolbarAction[]} $options */
            $options = $toolbarAction->getOptions();
            $permittedToolbarActions = \array_values(\array_filter(
                $options['toolbarActions'],
                fn (ToolbarAction $childToolbarAction): bool => $this->isToolbarActionPermitted($childToolbarAction, $securityContext),
            ));

            if (\count($permittedToolbarActions) === \count($options['toolbarActions'])) {
                continue;
            }

            if ([] === $permittedToolbarActions) {
                unset($toolbarActions[$key]);

                continue;
            }

            $toolbarActions[$key] = new DropdownToolbarAction($options['label'], $options['icon'], $permittedToolbarActions);
        }

        return $toolbarActions;
    }

    private function isToolbarActionPermitted(ToolbarAction $toolbarAction, ?string $securityContext): bool
    {
        // An entry of a provider names its own permission, because the core does not know its type.
        $permission = self::TOOLBAR_ACTION_PERMISSIONS[$toolbarAction->getType()]
            ?? $toolbarAction->getOptions()['permission']
            ?? null;

        return !\is_string($permission) || $this->hasPermission($securityContext, $permission);
    }

    /**
     * The publishing options of the save action are only guarded by the permissions of the entity,
     * which entities without object security do not deliver, so they are removed here.
     *
     * @param array<string, ToolbarAction> $toolbarActions
     *
     * @return array<string, ToolbarAction>
     */
    private function removePublishingFromSaveAction(array $toolbarActions): array
    {
        $saveAction = $toolbarActions['save'] ?? null;

        if (!$saveAction instanceof ToolbarAction) {
            return $toolbarActions;
        }

        if ('sulu_admin.save_with_publishing' === $saveAction->getType()) {
            $toolbarActions['save'] = new ToolbarAction(
                $saveAction->getType(),
                \array_merge($saveAction->getOptions(), ['publish_visible_condition' => 'false']),
            );

            return $toolbarActions;
        }

        // The request workflow replaces that action with a dropdown, whose publish entries carry the
        // same condition and so need the same removal.
        if ($saveAction instanceof DropdownToolbarAction) {
            $toolbarActions['save'] = $this->withoutPublishingEntries($saveAction);
        }

        return $toolbarActions;
    }

    private function withoutPublishingEntries(DropdownToolbarAction $saveAction): DropdownToolbarAction
    {
        $options = $saveAction->getOptions();
        $label = $options['label'] ?? null;
        $icon = $options['icon'] ?? null;

        /** @var ToolbarAction[] $entries */
        $entries = $options['toolbarActions'] ?? [];

        return new DropdownToolbarAction(
            \is_string($label) ? $label : 'sulu_admin.save',
            \is_string($icon) ? $icon : 'su-save',
            \array_values(\array_filter($entries, static function(ToolbarAction $entry) {
                if ('sulu_admin.publish' === $entry->getType()) {
                    return false;
                }

                $entryOptions = $entry->getOptions()['options'] ?? null;

                return !\is_array($entryOptions) || 'publish' !== ($entryOptions['action'] ?? null);
            })),
        );
    }
}
