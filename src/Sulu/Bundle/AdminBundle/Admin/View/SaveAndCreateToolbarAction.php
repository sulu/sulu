<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\AdminBundle\Admin\View;

class SaveAndCreateToolbarAction extends ToolbarAction
{
    /**
     * @param string $label Translation key of the label, translated on the server
     * @param string $title Translation key of the dialog title, translated on the server
     * @param array<string, mixed>|null $data
     * @param array<string, mixed>|null $parameters
     * @param bool $save Whether the form is saved before the item is created. Without it the action is enabled
     *                   like the publish action of the form: only for saved content without unsaved changes.
     * @param string|null $after Name of the entry of the save dropdown to follow, one of the `ENTRY_*` constants of
     *                           the ContentViewBuilderFactory. Without it the entry follows the publish entry.
     * @param string|null $publishDateField Name of a field of the dialog form. When its date is not in the future,
     *                                       the action publishes the content at once instead of creating the item.
     */
    public function __construct(
        string $label,
        string $title,
        string $formKey,
        string $resourceKey,
        string $idParameter,
        ?array $data = null,
        ?array $parameters = null,
        ?string $localeParameter = null,
        ?string $visibleCondition = null,
        ?string $permission = null,
        ?string $after = null,
        bool $save = true,
        ?string $publishDateField = null,
    ) {
        $options = [
            'label' => $label,
            'title' => $title,
            'formKey' => $formKey,
            'resourceKey' => $resourceKey,
            'idParameter' => $idParameter,
            'data' => $data,
            'parameters' => $parameters,
            'localeParameter' => $localeParameter,
            'visible_condition' => $visibleCondition,
            'permission' => $permission,
            'after' => $after,
            'save' => $save ? null : false,
            'publishDateField' => $publishDateField,
        ];

        parent::__construct(
            'sulu_admin.save_and_create',
            \array_filter($options, static fn ($option) => null !== $option)
        );
    }
}
