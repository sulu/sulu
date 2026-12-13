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

namespace Sulu\Webspace\Tests\Functional\Infrastructure\Sulu\Admin;

use Sulu\Bundle\AdminBundle\Admin\View\ListItemAction;
use Sulu\Bundle\AdminBundle\Admin\View\ToolbarAction;
use Sulu\Bundle\AdminBundle\Admin\View\ViewRegistry;
use Sulu\Bundle\AdminBundle\Exception\ViewNotFoundException;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Sulu\Page\Infrastructure\Sulu\Admin\PageAdmin;
use Sulu\Webspace\Infrastructure\Sulu\Admin\WebspaceSettingsAdmin;

class WebspaceSettingsAdminTest extends SuluTestCase
{
    public function testSecurityContextsOnlyForWebspacesWithSettingsForm(): void
    {
        /** @var WebspaceSettingsAdmin $admin */
        $admin = self::getContainer()->get('sulu_webspace.webspace_settings_admin');

        $this->assertSame(
            [
                'Sulu' => [
                    'Webspaces' => [
                        'sulu.webspaces.sulu-io.webspace-settings' => ['view', 'edit', 'live', 'review'],
                    ],
                ],
            ],
            $admin->getSecurityContexts(),
        );
    }

    public function testTabsViewIsAWebspaceTabShownForWebspacesWithSettingsForm(): void
    {
        $tabsView = $this->getViewRegistry()->findViewByName(WebspaceSettingsAdmin::TABS_VIEW);

        $this->assertSame(PageAdmin::WEBSPACE_TABS_VIEW, $tabsView->getParent());
        $this->assertSame(4096, $tabsView->getOption('tabOrder'));
        $this->assertSame('!__webspace || __webspace.key == "sulu-io"', $tabsView->getOption('tabCondition'));
        $this->assertSame('sulu_page.page_tabs', $tabsView->getType());
        $this->assertSame('webspace', $tabsView->getOption('idRouterAttribute'));
    }

    public function testFormViewIsTheFirstTabAndPassesTheWebspaceToTheMetadata(): void
    {
        $contentView = $this->getViewRegistry()->findViewByName(WebspaceSettingsAdmin::CONTENT_VIEW);

        $this->assertSame(WebspaceSettingsAdmin::TABS_VIEW, $contentView->getParent());
        $this->assertSame(['webspace'], $contentView->getOption('routerAttributesToFormMetadata'));
        $this->assertSame('webspace_settings', $contentView->getOption('formKey'));
    }

    public function testVersionsAndActivityAreTabsNextToTheForm(): void
    {
        $this->assertSame(
            WebspaceSettingsAdmin::TABS_VIEW,
            $this->getViewRegistry()->findViewByName(WebspaceSettingsAdmin::VERSIONS_VIEW)->getParent(),
        );
        $this->assertSame(
            WebspaceSettingsAdmin::TABS_VIEW,
            $this->getViewRegistry()->findViewByName(WebspaceSettingsAdmin::ACTIVITY_VIEW)->getParent(),
        );
    }

    public function testVersionsAndActivityIdentifyTheSettingsByTheWebspace(): void
    {
        $versionsView = $this->getViewRegistry()->findViewByName(WebspaceSettingsAdmin::VERSIONS_VIEW);
        $this->assertSame(['webspace' => 'id'], $versionsView->getOption('routerAttributesToListRequest'));

        /** @var ListItemAction[] $itemActions */
        $itemActions = $versionsView->getOption('itemActions');
        $this->assertSame('webspace', $itemActions[0]->getOptions()['id_router_attribute']);

        $activityView = $this->getViewRegistry()->findViewByName(WebspaceSettingsAdmin::ACTIVITY_VIEW);
        $this->assertSame(['webspace' => 'resourceId'], $activityView->getOption('routerAttributesToListRequest'));
    }

    public function testChildTabsInheritAConditionWhichMatchesWithoutAWebspace(): void
    {
        foreach ([WebspaceSettingsAdmin::CONTENT_VIEW, WebspaceSettingsAdmin::VERSIONS_VIEW, WebspaceSettingsAdmin::ACTIVITY_VIEW] as $viewName) {
            $this->assertSame('!__webspace || __webspace.key == "sulu-io"', $this->getViewRegistry()->findViewByName($viewName)->getOption('tabCondition'), $viewName);
        }
    }

    public function testHasNoSeoExcerptSettingOrInsightsTabs(): void
    {
        foreach (['seo', 'excerpt', 'settings', 'insights'] as $tab) {
            try {
                $this->getViewRegistry()->findViewByName(WebspaceSettingsAdmin::TABS_VIEW . '.' . $tab);
                $this->fail(\sprintf('The tab "%s" should not exist.', $tab));
            } catch (ViewNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testFormViewToolbarHasNoDeleteAndNoTypeAction(): void
    {
        $contentView = $this->getViewRegistry()->findViewByName(WebspaceSettingsAdmin::CONTENT_VIEW);

        /** @var ToolbarAction[] $toolbarActions */
        $toolbarActions = $contentView->getOption('toolbarActions');
        $types = \array_map(static fn (ToolbarAction $toolbarAction) => $toolbarAction->getType(), $toolbarActions);

        $this->assertNotContains('sulu_admin.delete', $types);
        $this->assertNotContains('sulu_admin.type', $types);
        $this->assertContains('sulu_admin.dropdown', $types);
        $this->assertContains('sulu_content.review_workflow_transition_request', $types);
    }

    public function testEditDropdownKeepsTheLiveConditionsAndHasTextsForSettings(): void
    {
        $contentView = $this->getViewRegistry()->findViewByName(WebspaceSettingsAdmin::CONTENT_VIEW);

        /** @var ToolbarAction[] $toolbarActions */
        $toolbarActions = $contentView->getOption('toolbarActions');
        $editAction = \array_values(\array_filter(
            $toolbarActions,
            static fn (ToolbarAction $toolbarAction) => 'sulu_admin.dropdown' === $toolbarAction->getType()
                && 'sulu_admin.edit' === $toolbarAction->getOptions()['label'],
        ))[0];

        /** @var ToolbarAction[] $editActions */
        $editActions = $editAction->getOptions()['toolbarActions'];
        $editOptions = [];
        foreach ($editActions as $toolbarAction) {
            $editOptions[$toolbarAction->getType()] = $toolbarAction->getOptions();
        }

        $this->assertSame(['sulu_admin.copy_locale', 'sulu_admin.delete_draft', 'sulu_admin.set_unpublished'], \array_keys($editOptions));
        $this->assertSame('(!_permissions || _permissions.live)', $editOptions['sulu_admin.delete_draft']['visible_condition']);
        $this->assertSame('sulu_webspace.webspace_settings_delete_draft_warning_text', $editOptions['sulu_admin.delete_draft']['warning_text']);
        $this->assertSame('(!_permissions || _permissions.live)', $editOptions['sulu_admin.set_unpublished']['visible_condition']);
        $this->assertSame('sulu_webspace.webspace_settings_unpublish_warning_text', $editOptions['sulu_admin.set_unpublished']['warning_text']);
    }

    public function testFormMetadataOfTheWebspaceHasOnlyTheFieldsOfTheSettingsForm(): void
    {
        $client = $this->createAuthenticatedClient();
        $client->request('GET', '/admin/metadata/form/webspace_settings?locale=en&webspace=sulu-io');

        $response = $client->getResponse();
        $this->assertHttpStatusCode(200, $response);

        /** @var array{defaultType: string, types: array<string, array{form: array<string, mixed>}>} $metadata */
        $metadata = \json_decode((string) $response->getContent(), true);

        $this->assertSame(['webspace_settings_sulu_io'], \array_keys($metadata['types']));
        $this->assertSame('webspace_settings_sulu_io', $metadata['defaultType']);
        $this->assertSame(
            ['companyName', 'email', 'privacyPage', 'copyright'],
            \array_keys($metadata['types']['webspace_settings_sulu_io']['form']),
        );
    }

    private function getViewRegistry(): ViewRegistry
    {
        return self::getContainer()->get('sulu_admin.view_registry');
    }
}
