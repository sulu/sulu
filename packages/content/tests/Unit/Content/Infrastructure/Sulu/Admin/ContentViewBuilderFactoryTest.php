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

namespace Sulu\Content\Tests\Unit\Content\Infrastructure\Sulu\Admin;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Sulu\Bundle\AdminBundle\Admin\View\DropdownToolbarAction;
use Sulu\Bundle\AdminBundle\Admin\View\FormViewBuilderInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ListItemAction;
use Sulu\Bundle\AdminBundle\Admin\View\PreviewFormViewBuilderInterface;
use Sulu\Bundle\AdminBundle\Admin\View\SaveWithFormDialogToolbarAction;
use Sulu\Bundle\AdminBundle\Admin\View\ToolbarAction;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactory;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderInterface;
use Sulu\Bundle\AdminBundle\Metadata\MetadataProviderRegistry;
use Sulu\Bundle\PreviewBundle\Preview\Object\PreviewObjectProviderRegistry;
use Sulu\Bundle\PreviewBundle\Preview\Object\PreviewObjectProviderRegistryInterface;
use Sulu\Bundle\PreviewBundle\Preview\Provider\PreviewDefaultsProviderInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Content\Application\ContentAggregator\ContentAggregatorInterface;
use Sulu\Content\Application\ContentDataMapper\ContentDataMapperInterface;
use Sulu\Content\Application\ContentMetadataInspector\ContentMetadataInspectorInterface;
use Sulu\Content\Application\RequestWorkflow\RequestWorkflowResolverInterface;
use Sulu\Content\Application\Security\WorkflowTransitionRequestSecurityContextResolverInterface;
use Sulu\Content\Domain\Model\AuthorInterface;
use Sulu\Content\Domain\Model\ContentRichEntityInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\DimensionContentTrait;
use Sulu\Content\Domain\Model\ExcerptInterface;
use Sulu\Content\Domain\Model\ExcerptTrait;
use Sulu\Content\Domain\Model\SeoInterface;
use Sulu\Content\Domain\Model\SeoTrait;
use Sulu\Content\Domain\Model\TemplateInterface;
use Sulu\Content\Domain\Model\TemplateTrait;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Domain\Model\WorkflowTrait;
use Sulu\Content\Infrastructure\Sulu\Admin\ContentViewBuilderFactory;
use Sulu\Content\Infrastructure\Sulu\Admin\ContentViewBuilderFactoryInterface;
use Sulu\Content\Infrastructure\Sulu\Admin\SaveToolbarActionProviderInterface;
use Sulu\Content\Infrastructure\Sulu\Preview\ContentObjectProvider;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\Example;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\ExampleDimensionContent;
use Symfony\Component\DependencyInjection\Container;

class ContentViewBuilderFactoryTest extends TestCase
{
    use ProphecyTrait;

    /**
     * @param array<string, array{instanceOf: class-string}> $settingsForms
     * @param iterable<SaveToolbarActionProviderInterface> $saveToolbarActionProviders
     * @param list<string> $workflowTemplateKeys
     */
    protected function createContentViewBuilder(
        ContentMetadataInspectorInterface $contentMetadataInspector,
        SecurityCheckerInterface $securityChecker,
        ?PreviewObjectProviderRegistryInterface $previewObjectProviderRegistry = null,
        array $settingsForms = [],
        bool $hasSecurityContext = true,
        iterable $saveToolbarActionProviders = [],
        array $workflowTemplateKeys = [],
        ?string $defaultTemplateWithWorkflow = null,
    ): ContentViewBuilderFactoryInterface {
        if (null === $previewObjectProviderRegistry) {
            $previewObjectProviderRegistry = $this->createPreviewObjectProviderRegistry([]);
        }

        $requestWorkflowResolver = $this->prophesize(RequestWorkflowResolverInterface::class);
        $requestWorkflowResolver->resolveTemplateKeysWithWorkflow(Argument::cetera())->willReturn($workflowTemplateKeys);
        $requestWorkflowResolver->resolveDefaultTemplateWithWorkflow(Argument::cetera())->willReturn($defaultTemplateWithWorkflow);

        $securityContextResolver = $this->prophesize(WorkflowTransitionRequestSecurityContextResolverInterface::class);
        $securityContextResolver->has(Argument::any())->willReturn($hasSecurityContext);

        return new ContentViewBuilderFactory(
            new ViewBuilderFactory(),
            $previewObjectProviderRegistry,
            $contentMetadataInspector,
            $securityChecker,
            $requestWorkflowResolver->reveal(),
            $securityContextResolver->reveal(),
            $settingsForms,
            [],
            [],
            $saveToolbarActionProviders,
        );
    }

    /**
     * @param array<string, PreviewDefaultsProviderInterface> $providers
     */
    protected function createPreviewObjectProviderRegistry(array $providers): PreviewObjectProviderRegistryInterface
    {
        return new PreviewObjectProviderRegistry($providers);
    }

    /**
     * @template B of DimensionContentInterface
     * @template T of ContentRichEntityInterface<B>
     *
     * @param class-string<T> $entityClass
     *
     * @return ContentObjectProvider<B, T>
     */
    protected function createContentObjectProvider(
        MetadataProviderRegistry $metadataProviderRegistry,
        EntityManagerInterface $entityManager,
        ContentAggregatorInterface $contentAggregator,
        ContentDataMapperInterface $contentDataMapper,
        string $entityClass
    ): ContentObjectProvider {
        return new ContentObjectProvider(
            $metadataProviderRegistry,
            $entityManager,
            $contentAggregator,
            $contentDataMapper,
            $entityClass
        );
    }

    public function testCreateViews(): void
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);

        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMetadataInspector->getDimensionContentClass(Example::class)
            ->willReturn(ExampleDimensionContent::class);

        $settingsForms = [
            'content_settings_author' => [
                'instanceOf' => AuthorInterface::class,
                'priority' => 128,
            ],
        ];
        $contentViewBuilder = $this->createContentViewBuilder($contentMetadataInspector->reveal(), $securityChecker->reveal(), null, $settingsForms);

        $views = $contentViewBuilder->createViews(Example::class, 'edit_parent_key');

        $this->assertCount(7, $views);

        $this->assertInstanceOf(FormViewBuilderInterface::class, $views[0]);
        $this->assertSame('edit_parent_key.content', $views[0]->getName());
        $this->assertSame(Example::TEMPLATE_TYPE, $views[0]->getView()->getOption('formKey'));

        $this->assertInstanceOf(FormViewBuilderInterface::class, $views[1]);
        $this->assertSame('edit_parent_key.seo', $views[1]->getName());
        $this->assertSame('content_seo', $views[1]->getView()->getOption('formKey'));

        $this->assertInstanceOf(FormViewBuilderInterface::class, $views[2]);
        $this->assertSame('edit_parent_key.excerpt', $views[2]->getName());
        $this->assertSame('content_excerpt', $views[2]->getView()->getOption('formKey'));

        $views = $contentViewBuilder->createViews(Example::class, 'edit_parent_key', 'add_parent_key');

        $this->assertCount(8, $views);

        $this->assertInstanceOf(FormViewBuilderInterface::class, $views[0]);
        $this->assertSame('add_parent_key.content', $views[0]->getName());
        $this->assertSame(Example::TEMPLATE_TYPE, $views[0]->getView()->getOption('formKey'));
        $this->assertSame('shadowOn != true', $views[0]->getView()->getOption('tabCondition'));

        $this->assertInstanceOf(FormViewBuilderInterface::class, $views[1]);
        $this->assertSame('edit_parent_key.content', $views[1]->getName());
        $this->assertSame(Example::TEMPLATE_TYPE, $views[1]->getView()->getOption('formKey'));
        $this->assertSame('shadowOn != true', $views[1]->getView()->getOption('tabCondition'));

        $this->assertInstanceOf(FormViewBuilderInterface::class, $views[2]);
        $this->assertSame('edit_parent_key.seo', $views[2]->getName());
        $this->assertSame('content_seo', $views[2]->getView()->getOption('formKey'));
        $this->assertSame('shadowOn != true', $views[2]->getView()->getOption('tabCondition'));

        $this->assertInstanceOf(FormViewBuilderInterface::class, $views[3]);
        $this->assertSame('edit_parent_key.excerpt', $views[3]->getName());
        $this->assertSame('content_excerpt', $views[3]->getView()->getOption('formKey'));
        $this->assertSame('shadowOn != true', $views[3]->getView()->getOption('tabCondition'));

        $this->assertInstanceOf(FormViewBuilderInterface::class, $views[4]);
        $this->assertSame('edit_parent_key.settings', $views[4]->getName());
        $this->assertSame('content_settings', $views[4]->getView()->getOption('formKey'));
        $this->assertNull($views[4]->getView()->getOption('tabCondition'));
    }

    public function testCreateViewsListsTheRequestsForPublishingUnderInsights(): void
    {
        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMetadataInspector->getDimensionContentClass(Example::class)
            ->willReturn(ExampleDimensionContent::class);

        $views = $this->createContentViewBuilder(
            $contentMetadataInspector->reveal(),
            $this->prophesize(SecurityCheckerInterface::class)->reveal(),
        )->createViews(Example::class, 'edit_parent_key');

        $view = $this->findView($views, 'edit_parent_key.insights.workflow_transition_requests')->getView();

        $this->assertSame('workflow_transition_requests', $view->getOption('resourceKey'));
        $this->assertSame('workflow_transition_requests', $view->getOption('listKey'));
        $this->assertSame(['resourceKey' => ExampleDimensionContent::getResourceKey()], $view->getOption('requestParameters'));
        $this->assertSame(['id' => 'resourceId', 'locale'], $view->getOption('routerAttributesToListRequest'));
        $this->assertSame('workflowTransitionRequestEnabled', $view->getOption('tabCondition'));
        $this->assertSame(6145, $view->getOption('tabOrder'));

        /** @var ListItemAction[] $itemActions */
        $itemActions = $view->getOption('itemActions');
        $this->assertSame(
            ['review_workflow_transition_request'],
            \array_map(static fn (ListItemAction $itemAction) => $itemAction->getType(), $itemActions),
        );
    }

    /**
     * The list endpoint authorizes against the resource's security context, so a resource declaring
     * none gets no tab rather than one that only errors.
     */
    public function testCreateViewsOmitsTheRequestsForPublishingWithoutASecurityContext(): void
    {
        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMetadataInspector->getDimensionContentClass(Example::class)
            ->willReturn(ExampleDimensionContent::class);

        $views = $this->createContentViewBuilder(
            $contentMetadataInspector->reveal(),
            $this->prophesize(SecurityCheckerInterface::class)->reveal(),
            hasSecurityContext: false,
        )->createViews(Example::class, 'edit_parent_key');

        $names = \array_map(static fn (ViewBuilderInterface $view) => $view->getName(), $views);

        $this->assertNotContains('edit_parent_key.insights.workflow_transition_requests', $names);
        $this->assertContains('edit_parent_key.insights.versions', $names);
    }

    /**
     * @return list<ToolbarAction>
     */
    private function getEntriesOfTheSaveDropdown(DropdownToolbarAction $save): array
    {
        $toolbarActions = $save->getOptions()['toolbarActions'];
        $this->assertIsArray($toolbarActions);

        $entries = [];
        foreach ($toolbarActions as $toolbarAction) {
            $this->assertInstanceOf(ToolbarAction::class, $toolbarAction);
            $entries[] = $toolbarAction;
        }

        return $entries;
    }

    /**
     * @param ViewBuilderInterface[] $views
     */
    private function findView(array $views, string $name): ViewBuilderInterface
    {
        foreach ($views as $view) {
            if ($name === $view->getName()) {
                return $view;
            }
        }

        $this->fail(\sprintf('No view named "%s".', $name));
    }

    public function testCreateViewsWithPreview(): void
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);

        $entityManager = $this->prophesize(EntityManagerInterface::class);
        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMetadataInspector->getDimensionContentClass(Example::class)
            ->willReturn(ExampleDimensionContent::class);

        $contentAggregator = $this->prophesize(ContentAggregatorInterface::class);
        $contentDataMapper = $this->prophesize(ContentDataMapperInterface::class);

        $contentObjectProvider = $this->createContentObjectProvider(
            new MetadataProviderRegistry(new Container()),
            $entityManager->reveal(),
            $contentAggregator->reveal(),
            $contentDataMapper->reveal(),
            Example::class
        );

        $previewObjectProviders = ['examples' => $contentObjectProvider];
        $previewObjectProviderRegistry = $this->createPreviewObjectProviderRegistry($previewObjectProviders);
        $contentViewBuilder = $this->createContentViewBuilder(
            $contentMetadataInspector->reveal(),
            $securityChecker->reveal(),
            $previewObjectProviderRegistry
        );

        $views = $contentViewBuilder->createViews(Example::class, 'edit_parent_key');

        $this->assertCount(7, $views);
        $this->assertInstanceOf(PreviewFormViewBuilderInterface::class, $views[0]);
        $this->assertInstanceOf(PreviewFormViewBuilderInterface::class, $views[1]);
        $this->assertInstanceOf(PreviewFormViewBuilderInterface::class, $views[2]);
        $this->assertInstanceOf(PreviewFormViewBuilderInterface::class, $views[3]);
    }

    /**
     * @return mixed[]
     */
    public static function getSecurityContextData(): array
    {
        return [
            [
                [
                    PermissionTypes::ADD => true,
                    PermissionTypes::EDIT => true,
                    PermissionTypes::LIVE => true,
                    PermissionTypes::DELETE => true,
                ],
                [
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.type', 'sulu_admin.delete', 'sulu_admin.dropdown'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.type', 'sulu_admin.delete', 'sulu_admin.dropdown'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.dropdown'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.dropdown'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.dropdown'],
                    [],
                    [],
                    [],
                ],
            ],
            [
                [
                    PermissionTypes::ADD => false,
                    PermissionTypes::EDIT => true,
                    PermissionTypes::LIVE => true,
                    PermissionTypes::DELETE => true,
                ],
                [
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.type', 'sulu_admin.delete', 'sulu_admin.dropdown'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.dropdown'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.dropdown'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.dropdown'],
                    [],
                    [],
                    [],
                ],
            ],
            [
                [
                    PermissionTypes::ADD => false,
                    PermissionTypes::EDIT => true,
                    PermissionTypes::LIVE => false,
                    PermissionTypes::DELETE => false,
                ],
                [
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.type'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request'],
                    [],
                    [],
                    [],
                ],
            ],
            [
                [
                    PermissionTypes::ADD => true,
                    PermissionTypes::EDIT => false,
                    PermissionTypes::LIVE => true,
                    PermissionTypes::DELETE => true,
                ],
                [
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.type', 'sulu_admin.delete', 'sulu_admin.dropdown'],
                ],
            ],
            [
                [
                    PermissionTypes::ADD => true,
                    PermissionTypes::EDIT => true,
                    PermissionTypes::LIVE => false,
                    PermissionTypes::DELETE => true,
                ],
                [
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.type', 'sulu_admin.delete'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.type', 'sulu_admin.delete'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request'],
                    [],
                    [],
                    [],
                ],
            ],
            [
                [
                    PermissionTypes::ADD => true,
                    PermissionTypes::EDIT => true,
                    PermissionTypes::LIVE => true,
                    PermissionTypes::DELETE => false,
                ],
                [
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.type', 'sulu_admin.dropdown'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.type', 'sulu_admin.dropdown'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.dropdown'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.dropdown'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.dropdown'],
                    [],
                    [],
                    [],
                ],
            ],
        ];
    }

    /**
     * @param mixed[] $permissions
     * @param mixed[] $expectedToolbarActions
     */
    #[DataProvider('getSecurityContextData')]
    public function testCreateViewsWithSecurityContext(array $permissions, array $expectedToolbarActions): void
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);

        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMetadataInspector->getDimensionContentClass(Example::class)
            ->willReturn(ExampleDimensionContent::class);

        $contentViewBuilder = $this->createContentViewBuilder($contentMetadataInspector->reveal(), $securityChecker->reveal());

        foreach ($permissions as $permissionType => $permission) {
            $securityChecker->hasPermission('test_context', $permissionType)->willReturn($permission);
        }

        $views = $contentViewBuilder->createViews(
            Example::class,
            'edit_parent_key',
            'add_parent_key',
            'test_context'
        );

        $this->assertCount(\count($expectedToolbarActions), $views);

        foreach ($views as $index => $viewBuilder) {
            /** @var ToolbarAction[] $toolbarActions */
            $toolbarActions = $viewBuilder->getView()->getOption('toolbarActions') ?? [];
            $toolbarActionTypes = \array_map(function($toolbarAction) {
                return $toolbarAction->getType();
            }, $toolbarActions);

            $this->assertSame($expectedToolbarActions[$index], $toolbarActionTypes);
        }
    }

    /**
     * The request workflow replaces the save action with a dropdown. Its publish entries are guarded
     * by `_permissions`, which content without object security never delivers, so they go the way
     * the old action's publish options do.
     */
    public function testCreateViewsWithoutLivePermissionDropsThePublishingEntriesOfTheSaveDropdown(): void
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);

        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMetadataInspector->getDimensionContentClass(Example::class)
            ->willReturn(ExampleDimensionContent::class);

        $contentViewBuilder = $this->createContentViewBuilder($contentMetadataInspector->reveal(), $securityChecker->reveal());

        $securityChecker->hasPermission('test_context', PermissionTypes::ADD)->willReturn(true);
        $securityChecker->hasPermission('test_context', PermissionTypes::EDIT)->willReturn(true);
        $securityChecker->hasPermission('test_context', PermissionTypes::DELETE)->willReturn(true);
        $securityChecker->hasPermission('test_context', PermissionTypes::LIVE)->willReturn(false);

        $views = $contentViewBuilder->createViews(
            Example::class,
            'edit_parent_key',
            'add_parent_key',
            'test_context',
            $contentViewBuilder->getWorkflowTransitionRequestToolbarActions(Example::class),
        );

        $this->assertSame(
            [['sulu_admin.save', 'sulu_content.request_for_publish']],
            $this->getSaveDropdownEntries($views),
            'Every view carrying the save dropdown drops its publish entries.',
        );
    }

    public function testTheRequestForPublishEntryCarriesTheDefaultTemplate(): void
    {
        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMetadataInspector->getDimensionContentClass(Example::class)
            ->willReturn(ExampleDimensionContent::class);

        $contentViewBuilder = $this->createContentViewBuilder(
            $contentMetadataInspector->reveal(),
            $this->prophesize(SecurityCheckerInterface::class)->reveal(),
            workflowTemplateKeys: ['default'],
            defaultTemplateWithWorkflow: 'default',
        );

        $save = $contentViewBuilder->getWorkflowTransitionRequestToolbarActions(Example::class)['save'];
        /** @var list<ToolbarAction> $entries */
        $entries = $save->getOptions()['toolbarActions'];
        $defaultTemplates = [];
        foreach ($entries as $entry) {
            if ('sulu_content.request_for_publish' === $entry->getType()) {
                $defaultTemplates[] = $entry->getOptions()['default_template'];
            }
        }

        $this->assertSame(['default'], $defaultTemplates);
    }

    public function testAFormWithoutTemplateCountsAsCoveredWhenTheDefaultTemplateIs(): void
    {
        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMetadataInspector->getDimensionContentClass(Example::class)
            ->willReturn(ExampleDimensionContent::class);

        $contentViewBuilder = $this->createContentViewBuilder(
            $contentMetadataInspector->reveal(),
            $this->prophesize(SecurityCheckerInterface::class)->reveal(),
            workflowTemplateKeys: ['default'],
            defaultTemplateWithWorkflow: 'default',
        );

        /** @var array<string, ToolbarAction> $entries */
        $entries = $contentViewBuilder->getWorkflowTransitionRequestToolbarActions(Example::class)['save']->getOptions()['toolbarActions'];

        $publishCondition = $entries['publish']->getOptions()['visible_condition'];
        $bypassCondition = $entries['bypass_review_publish']->getOptions()['visible_condition'];
        $this->assertIsString($publishCondition);
        $this->assertIsString($bypassCondition);
        $this->assertStringContainsString('!(workflowTransitionRequestEnabled || template in ["default"] || !template)', $publishCondition);
        $this->assertStringContainsString('&& (workflowTransitionRequestEnabled || template in ["default"] || !template)', $bypassCondition);
    }

    public function testTheSaveDropdownShowsOnePublishEntryDependingOnTheWorkflow(): void
    {
        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMetadataInspector->getDimensionContentClass(Example::class)
            ->willReturn(ExampleDimensionContent::class);

        $contentViewBuilder = $this->createContentViewBuilder(
            $contentMetadataInspector->reveal(),
            $this->prophesize(SecurityCheckerInterface::class)->reveal(),
            workflowTemplateKeys: ['default', 'news'],
        );

        $actions = $contentViewBuilder->getWorkflowTransitionRequestToolbarActions(Example::class, 'saveCondition', 'liveCondition', 'reviewCondition');

        /** @var array<string, ToolbarAction> $entries */
        $entries = $actions['save']->getOptions()['toolbarActions'];

        $this->assertSame(
            ['save_draft', 'request_for_publish', 'publish', 'bypass_review_publish'],
            \array_keys($entries),
            'A project reads the entries by key.',
        );
        $this->assertSame('sulu_admin.save_draft', $entries['save_draft']->getOptions()['label']);
        $this->assertSame('sulu_admin.publish', $entries['publish']->getType());
        $publishCondition = $entries['publish']->getOptions()['visible_condition'];
        $bypassCondition = $entries['bypass_review_publish']->getOptions()['visible_condition'];
        $this->assertIsString($publishCondition);
        $this->assertIsString($bypassCondition);
        $this->assertSame('sulu_admin.publish', $entries['bypass_review_publish']->getType());
        $this->assertSame('sulu_content.workflow_transition_request.bypass_review_publish', $entries['bypass_review_publish']->getOptions()['label']);
        $this->assertStringContainsString('!(workflowTransitionRequestEnabled || template in ["default","news"])', $publishCondition);
        $this->assertStringContainsString('(workflowTransitionRequestEnabled || template in ["default","news"])', $bypassCondition);
        $this->assertStringNotContainsString('!(workflowTransitionRequestEnabled', $bypassCondition);
        $this->assertSame('(reviewCondition) && !!activeWorkflowTransitionRequest', $actions['approval']->getOptions()['visible_condition']);
    }

    public function testTheSaveDropdownGetsTheEntriesOfProvidersBehindTheOnesOfTheCore(): void
    {
        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMetadataInspector->getDimensionContentClass(Example::class)
            ->willReturn(ExampleDimensionContent::class);

        $provider = $this->prophesize(SaveToolbarActionProviderInterface::class);
        $provider->getToolbarActions(Example::class)->willReturn([new ToolbarAction('app.publish_at')]);
        $silentProvider = $this->prophesize(SaveToolbarActionProviderInterface::class);
        $silentProvider->getToolbarActions(Example::class)->willReturn([]);

        $contentViewBuilder = $this->createContentViewBuilder(
            $contentMetadataInspector->reveal(),
            $this->prophesize(SecurityCheckerInterface::class)->reveal(),
            saveToolbarActionProviders: [$silentProvider->reveal(), $provider->reveal()],
        );

        $save = $contentViewBuilder->getWorkflowTransitionRequestToolbarActions(Example::class)['save'];

        $entries = $this->getEntriesOfTheSaveDropdown($save);

        $this->assertSame(
            ['sulu_admin.save', 'sulu_content.request_for_publish', 'sulu_admin.publish', 'sulu_admin.publish', 'app.publish_at'],
            \array_map(static fn (ToolbarAction $toolbarAction) => $toolbarAction->getType(), $entries),
        );
    }

    public function testAnEntryOfAProviderGetsTheConditionOfTheCallerForItsPermission(): void
    {
        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMetadataInspector->getDimensionContentClass(Example::class)
            ->willReturn(ExampleDimensionContent::class);

        $provider = $this->prophesize(SaveToolbarActionProviderInterface::class);
        $provider->getToolbarActions(Example::class)->willReturn([
            new ToolbarAction('app.publish_at', ['permission' => PermissionTypes::LIVE, 'visible_condition' => '!active']),
            new ToolbarAction('app.save_as', ['permission' => PermissionTypes::EDIT]),
            new ToolbarAction('app.other'),
            new ToolbarAction('app.own', ['visible_condition' => 'own']),
        ]);

        $contentViewBuilder = $this->createContentViewBuilder(
            $contentMetadataInspector->reveal(),
            $this->prophesize(SecurityCheckerInterface::class)->reveal(),
            saveToolbarActionProviders: [$provider->reveal()],
        );

        $save = $contentViewBuilder->getWorkflowTransitionRequestToolbarActions(
            Example::class,
            'saveCondition',
            'liveCondition',
        )['save'];

        $allEntries = $this->getEntriesOfTheSaveDropdown($save);
        $entries = \array_slice($allEntries, 4);

        $this->assertSame("(liveCondition) && (!active) && (!activeWorkflowTransitionRequest || activeWorkflowTransitionRequest.place == 'created')", $entries[0]->getOptions()['visible_condition']);
        $this->assertSame(PermissionTypes::LIVE, $entries[0]->getOptions()['permission']);
        $this->assertSame("(saveCondition) && (!activeWorkflowTransitionRequest || activeWorkflowTransitionRequest.place == 'created')", $entries[1]->getOptions()['visible_condition']);
        $this->assertSame(
            ['visible_condition' => "(!activeWorkflowTransitionRequest || activeWorkflowTransitionRequest.place == 'created')"],
            $entries[2]->getOptions(),
            'An entry without a permission is still hidden while a request locks the content.',
        );
        $this->assertSame("(own) && (!activeWorkflowTransitionRequest || activeWorkflowTransitionRequest.place == 'created')", $entries[3]->getOptions()['visible_condition']);
    }

    public function testAnEntryOfAProviderKeepsItsClass(): void
    {
        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMetadataInspector->getDimensionContentClass(Example::class)
            ->willReturn(ExampleDimensionContent::class);

        $provider = $this->prophesize(SaveToolbarActionProviderInterface::class);
        $provider->getToolbarActions(Example::class)->willReturn([
            new SaveWithFormDialogToolbarAction('app.title', 'app_form'),
        ]);

        $contentViewBuilder = $this->createContentViewBuilder(
            $contentMetadataInspector->reveal(),
            $this->prophesize(SecurityCheckerInterface::class)->reveal(),
            saveToolbarActionProviders: [$provider->reveal()],
        );

        $save = $contentViewBuilder->getWorkflowTransitionRequestToolbarActions(Example::class)['save'];

        $allEntries = $this->getEntriesOfTheSaveDropdown($save);
        $entry = $allEntries[4];

        $this->assertInstanceOf(SaveWithFormDialogToolbarAction::class, $entry);
        $this->assertSame('app_form', $entry->getOptions()['formKey']);
        $this->assertSame('app.title', $entry->getOptions()['title']);
        $this->assertSame("(!activeWorkflowTransitionRequest || activeWorkflowTransitionRequest.place == 'created')", $entry->getOptions()['visible_condition']);
    }

    public function testAnEntryOfAProviderWithAnUnsupportedPermissionThrows(): void
    {
        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMetadataInspector->getDimensionContentClass(Example::class)
            ->willReturn(ExampleDimensionContent::class);

        $provider = $this->prophesize(SaveToolbarActionProviderInterface::class);
        $provider->getToolbarActions(Example::class)->willReturn([
            new ToolbarAction('app.delete_all', ['permission' => PermissionTypes::DELETE]),
        ]);

        $contentViewBuilder = $this->createContentViewBuilder(
            $contentMetadataInspector->reveal(),
            $this->prophesize(SecurityCheckerInterface::class)->reveal(),
            saveToolbarActionProviders: [$provider->reveal()],
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('names the permission "delete", but only "edit", "live" are supported');

        $contentViewBuilder->getWorkflowTransitionRequestToolbarActions(Example::class);
    }

    public function testCreateViewsDropsAnEntryOfAProviderWhoseNamedPermissionTheUserLacks(): void
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);
        $securityChecker->hasPermission('test_context', PermissionTypes::ADD)->willReturn(true);
        $securityChecker->hasPermission('test_context', PermissionTypes::EDIT)->willReturn(true);
        $securityChecker->hasPermission('test_context', PermissionTypes::DELETE)->willReturn(true);
        $securityChecker->hasPermission('test_context', PermissionTypes::LIVE)->willReturn(false);

        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMetadataInspector->getDimensionContentClass(Example::class)
            ->willReturn(ExampleDimensionContent::class);

        $provider = $this->prophesize(SaveToolbarActionProviderInterface::class);
        $provider->getToolbarActions(Example::class)->willReturn([
            new ToolbarAction('app.publish_at', ['permission' => PermissionTypes::LIVE]),
        ]);

        $contentViewBuilder = $this->createContentViewBuilder(
            $contentMetadataInspector->reveal(),
            $securityChecker->reveal(),
            saveToolbarActionProviders: [$provider->reveal()],
        );

        $views = $contentViewBuilder->createViews(
            Example::class,
            'edit_parent_key',
            'add_parent_key',
            'test_context',
            $contentViewBuilder->getWorkflowTransitionRequestToolbarActions(Example::class),
        );

        $this->assertSame(
            [['sulu_admin.save', 'sulu_content.request_for_publish']],
            $this->getSaveDropdownEntries($views),
        );
    }

    public function testCreateViewsKeepsAnEntryOfAProviderWhoseNamedPermissionTheUserHas(): void
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);
        $securityChecker->hasPermission('test_context', PermissionTypes::ADD)->willReturn(true);
        $securityChecker->hasPermission('test_context', PermissionTypes::EDIT)->willReturn(true);
        $securityChecker->hasPermission('test_context', PermissionTypes::DELETE)->willReturn(true);
        $securityChecker->hasPermission('test_context', PermissionTypes::LIVE)->willReturn(true);

        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMetadataInspector->getDimensionContentClass(Example::class)
            ->willReturn(ExampleDimensionContent::class);

        $provider = $this->prophesize(SaveToolbarActionProviderInterface::class);
        $provider->getToolbarActions(Example::class)->willReturn([
            new ToolbarAction('app.publish_at', ['permission' => PermissionTypes::LIVE]),
        ]);

        $contentViewBuilder = $this->createContentViewBuilder(
            $contentMetadataInspector->reveal(),
            $securityChecker->reveal(),
            saveToolbarActionProviders: [$provider->reveal()],
        );

        $views = $contentViewBuilder->createViews(
            Example::class,
            'edit_parent_key',
            'add_parent_key',
            'test_context',
            $contentViewBuilder->getWorkflowTransitionRequestToolbarActions(Example::class),
        );

        $this->assertSame(
            [['sulu_admin.save', 'sulu_content.request_for_publish', 'sulu_admin.publish', 'sulu_admin.publish', 'app.publish_at']],
            $this->getSaveDropdownEntries($views),
        );
    }

    public function testCreateViewsWithLivePermissionKeepsThePublishingEntriesOfTheSaveDropdown(): void
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);

        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMetadataInspector->getDimensionContentClass(Example::class)
            ->willReturn(ExampleDimensionContent::class);

        $contentViewBuilder = $this->createContentViewBuilder($contentMetadataInspector->reveal(), $securityChecker->reveal());

        $securityChecker->hasPermission('test_context', PermissionTypes::ADD)->willReturn(true);
        $securityChecker->hasPermission('test_context', PermissionTypes::EDIT)->willReturn(true);
        $securityChecker->hasPermission('test_context', PermissionTypes::DELETE)->willReturn(true);
        $securityChecker->hasPermission('test_context', PermissionTypes::LIVE)->willReturn(true);

        $views = $contentViewBuilder->createViews(
            Example::class,
            'edit_parent_key',
            'add_parent_key',
            'test_context',
            $contentViewBuilder->getWorkflowTransitionRequestToolbarActions(Example::class),
        );

        $this->assertSame(
            [['sulu_admin.save', 'sulu_content.request_for_publish', 'sulu_admin.publish', 'sulu_admin.publish']],
            $this->getSaveDropdownEntries($views),
        );
    }

    /**
     * @return iterable<string, array{array<string, bool>, string[], int}>
     */
    public static function getEditDropdownPermissionData(): iterable
    {
        yield 'all permissions' => [
            [PermissionTypes::ADD => true, PermissionTypes::EDIT => true, PermissionTypes::LIVE => true, PermissionTypes::DELETE => true],
            ['sulu_admin.copy', 'sulu_admin.copy_locale', 'sulu_admin.delete_draft', 'sulu_admin.set_unpublished'],
            5,
        ];

        yield 'without live' => [
            [PermissionTypes::ADD => true, PermissionTypes::EDIT => true, PermissionTypes::LIVE => false, PermissionTypes::DELETE => true],
            ['sulu_admin.copy', 'sulu_admin.copy_locale'],
            5,
        ];

        yield 'without add' => [
            [PermissionTypes::ADD => false, PermissionTypes::EDIT => true, PermissionTypes::LIVE => true, PermissionTypes::DELETE => true],
            ['sulu_admin.copy_locale', 'sulu_admin.delete_draft', 'sulu_admin.set_unpublished'],
            4,
        ];

        yield 'without add and live' => [
            [PermissionTypes::ADD => false, PermissionTypes::EDIT => true, PermissionTypes::LIVE => false, PermissionTypes::DELETE => true],
            ['sulu_admin.copy_locale'],
            4,
        ];
    }

    /**
     * @param array<string, bool> $permissions
     * @param string[] $expectedEditActions
     */
    #[DataProvider('getEditDropdownPermissionData')]
    public function testCreateViewsKeepsOnlyEditActionsTheUserMayUse(
        array $permissions,
        array $expectedEditActions,
        int $expectedViewsWithEditDropdown,
    ): void {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);

        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMetadataInspector->getDimensionContentClass(Example::class)
            ->willReturn(ExampleDimensionContent::class);

        $contentViewBuilder = $this->createContentViewBuilder($contentMetadataInspector->reveal(), $securityChecker->reveal());

        foreach ($permissions as $permissionType => $permission) {
            $securityChecker->hasPermission('test_context', $permissionType)->willReturn($permission);
        }

        $toolbarActions = $contentViewBuilder->getDefaultToolbarActions(Example::class);
        $toolbarActions['edit'] = new DropdownToolbarAction('sulu_admin.edit', 'su-pen', [
            new ToolbarAction('sulu_admin.copy'),
            new ToolbarAction('sulu_admin.copy_locale'),
            new ToolbarAction('sulu_admin.delete_draft'),
            new ToolbarAction('sulu_admin.set_unpublished'),
        ]);

        $views = $contentViewBuilder->createViews(
            Example::class,
            'edit_parent_key',
            'add_parent_key',
            'test_context',
            $toolbarActions,
        );

        $this->assertSame(
            \array_fill(0, $expectedViewsWithEditDropdown, $expectedEditActions),
            $this->getDropdownActionTypes($views),
        );
    }

    /**
     * @param ViewBuilderInterface[] $views
     *
     * @return string[][]
     */
    private function getDropdownActionTypes(array $views): array
    {
        $dropdowns = [];

        foreach ($views as $viewBuilder) {
            /** @var ToolbarAction[] $toolbarActions */
            $toolbarActions = $viewBuilder->getView()->getOption('toolbarActions') ?? [];

            foreach ($toolbarActions as $toolbarAction) {
                if (!$toolbarAction instanceof DropdownToolbarAction
                    || 'sulu_admin.edit' !== $toolbarAction->getOptions()['label']
                ) {
                    continue;
                }

                /** @var ToolbarAction[] $children */
                $children = $toolbarAction->getOptions()['toolbarActions'];
                $dropdowns[] = \array_values(\array_map(fn (ToolbarAction $child) => $child->getType(), $children));
            }
        }

        return $dropdowns;
    }

    /**
     * @param ViewBuilderInterface[] $views
     *
     * @return array<int, string[]> the distinct entry types the save dropdowns of the views carry
     */
    private function getSaveDropdownEntries(array $views): array
    {
        $entries = [];

        foreach ($views as $viewBuilder) {
            /** @var ToolbarAction[] $toolbarActions */
            $toolbarActions = $viewBuilder->getView()->getOption('toolbarActions') ?? [];

            foreach ($toolbarActions as $toolbarAction) {
                if ('sulu_admin.dropdown' !== $toolbarAction->getType()
                    || 'sulu_admin.save' !== ($toolbarAction->getOptions()['label'] ?? null)
                ) {
                    continue;
                }

                /** @var ToolbarAction[] $dropdownEntries */
                $dropdownEntries = $toolbarAction->getOptions()['toolbarActions'] ?? [];

                $entries[] = \array_values(\array_map(
                    static fn (ToolbarAction $entry) => $entry->getType(),
                    $dropdownEntries,
                ));
            }
        }

        return \array_values(\array_unique($entries, \SORT_REGULAR));
    }

    /**
     * @return mixed[]
     */
    public static function getContentRichEntityClassData(): array
    {
        return [
            [
                new class() implements DimensionContentInterface, SeoInterface, ExcerptInterface {
                    use DimensionContentTrait;
                    use ExcerptTrait;
                    use SeoTrait;

                    public static function getResourceKey(): string
                    {
                        return 'mock-resource-key';
                    }

                    /**
                     * @return never
                     */
                    public function getResource(): ContentRichEntityInterface
                    {
                        throw new \RuntimeException('Should not be called while executing tests.');
                    }
                },
                [
                    ['sulu_admin.save'],
                    ['sulu_admin.save'],
                    ['sulu_admin.save'],
                    [],
                    [],
                    [],
                ],
            ],
            [
                new class() implements DimensionContentInterface, TemplateInterface, SeoInterface, ExcerptInterface {
                    use DimensionContentTrait;
                    use ExcerptTrait;
                    use SeoTrait;
                    use TemplateTrait;

                    /**
                     * @return never
                     */
                    public function getResource(): ContentRichEntityInterface
                    {
                        throw new \RuntimeException('Should not be called while executing tests.');
                    }

                    public static function getTemplateType(): string
                    {
                        return 'mock-template-type';
                    }

                    public static function getResourceKey(): string
                    {
                        return 'mock-resource-key';
                    }
                },
                [
                    ['sulu_admin.save', 'sulu_admin.type', 'sulu_admin.delete'],
                    ['sulu_admin.save', 'sulu_admin.type', 'sulu_admin.delete'],
                    ['sulu_admin.save'],
                    ['sulu_admin.save'],
                    ['sulu_admin.save'],
                    [],
                    [],
                    [],
                ],
            ],
            [
                new class() implements DimensionContentInterface, TemplateInterface, WorkflowInterface, SeoInterface, ExcerptInterface {
                    use DimensionContentTrait;
                    use ExcerptTrait;
                    use SeoTrait;
                    use TemplateTrait;
                    use WorkflowTrait;

                    /**
                     * @return never
                     */
                    public function getResource(): ContentRichEntityInterface
                    {
                        throw new \RuntimeException('Should not be called while executing tests.');
                    }

                    public static function getTemplateType(): string
                    {
                        return 'mock-template-type';
                    }

                    public static function getResourceKey(): string
                    {
                        return 'mock-resource-key';
                    }
                },
                [
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.type', 'sulu_admin.delete', 'sulu_admin.dropdown'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.type', 'sulu_admin.delete', 'sulu_admin.dropdown'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.dropdown'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.dropdown'],
                    ['sulu_admin.dropdown', 'sulu_content.review_workflow_transition_request', 'sulu_admin.dropdown'],
                    [],
                    [],
                    [],
                ],
            ],
        ];
    }

    /**
     * @template T of DimensionContentInterface
     *
     * @param T $dimensionContentObject
     * @param mixed[] $expectedToolbarActions
     */
    #[DataProvider('getContentRichEntityClassData')]
    public function testCreateViewsWithContentRichEntityClass(DimensionContentInterface $dimensionContentObject, array $expectedToolbarActions): void
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);

        $contentMetadataInspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $contentMetadataInspector->getDimensionContentClass(Example::class)
            ->willReturn($dimensionContentObject::class);

        $contentViewBuilder = $this->createContentViewBuilder($contentMetadataInspector->reveal(), $securityChecker->reveal());

        $views = $contentViewBuilder->createViews(
            Example::class,
            'edit_parent_key',
            'add_parent_key'
        );

        $this->assertCount(\count($expectedToolbarActions), $views);

        foreach ($views as $index => $viewBuilder) {
            /** @var ToolbarAction[] $toolbarActions */
            $toolbarActions = $viewBuilder->getView()->getOption('toolbarActions') ?? [];
            $toolbarActionTypes = \array_map(function($toolbarAction) {
                return $toolbarAction->getType();
            }, $toolbarActions);

            $this->assertSame($expectedToolbarActions[$index], $toolbarActionTypes);
        }
    }
}
