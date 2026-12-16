// @flow
import React from 'react';
import {action, observable} from 'mobx';
import jexl from 'jexl';
import log from 'loglevel';
import {ERROR_CODE_PRE_VALIDATION_FAILED} from '../../../constants';
import Dialog from '../../../components/Dialog';
import {default as FormContainer, memoryFormStoreFactory, ResourceFormStore} from '../../../containers/Form';
import ResourceRequester from '../../../services/ResourceRequester';
import Router from '../../../services/Router';
import ResourceStore from '../../../stores/ResourceStore';
import {translate} from '../../../utils/Translator';
import Form from '../Form';
import AbstractFormToolbarAction from './AbstractFormToolbarAction';
import type {FormStoreInterface} from '../../../containers/Form';
import type {ElementRef} from 'react';

/**
 * Saves the form as a draft and then creates an item of another resource, with the values a dialog form asks for. A
 * bundle uses it to schedule something for the saved content, for example a publish at a date.
 *
 * The content is submitted through the validation of the form. The item is created after the save succeeded, also
 * after a has-changed conflict was confirmed. A failed creation shows an error. The entry is disabled while the form is
 * saving or the request is running, and on published content without changes. It stays enabled on a saved draft, so
 * the creation can be retried.
 *
 * With the option "save" set to false the content is not saved. The entry is then enabled like the publish action,
 * only for saved content without unsaved changes, because the item belongs to what is stored.
 *
 * With the option "publishDateField", the name of a dialog field, a date that is not in the future publishes the
 * content at once instead of creating the item.
 */
export default class SaveAndCreateToolbarAction extends AbstractFormToolbarAction {
    @observable showDialog: boolean = false;
    @observable creating: boolean = false;
    dialogForm: ?FormContainer;
    dialogFormStore: FormStoreInterface;

    constructor(
        resourceFormStore: ResourceFormStore,
        form: Form,
        router: Router,
        locales: ?Array<string>,
        options: {[key: string]: mixed},
        parentResourceStore: ResourceStore
    ) {
        super(resourceFormStore, form, router, locales, options, parentResourceStore);

        const {formKey, resourceKey} = options;

        if (typeof formKey !== 'string') {
            throw new Error('The "formKey" option of the SaveAndCreateToolbarAction must be a string!');
        }

        if (typeof resourceKey !== 'string') {
            throw new Error('The "resourceKey" option of the SaveAndCreateToolbarAction must be a string!');
        }

        // A parameter named "id" would land in the path of the detail URL, which takes no POST.
        if (typeof options.idParameter !== 'string' || options.idParameter === 'id') {
            throw new Error(
                'The "idParameter" option of the SaveAndCreateToolbarAction must be a string other than "id"!'
            );
        }

        if (options.publishDateField !== undefined && typeof options.publishDateField !== 'string') {
            throw new Error('The "publishDateField" option of the SaveAndCreateToolbarAction must be a string!');
        }

        this.dialogFormStore = memoryFormStoreFactory.createFromFormKey(formKey);
    }

    handleConfirm = () => {
        if (!this.dialogForm) {
            throw new Error('The dialog form was not initialized. This should not happen and is likely a bug.');
        }

        this.dialogForm.submit();
    };

    @action handleCancel = () => {
        this.showDialog = false;
    };

    @action handleSubmit = () => {
        const dialogData = {...(this.options.data: any), ...this.dialogFormStore.data};
        this.showDialog = false;

        if (this.isPastDate(dialogData)) {
            return this.publishNow();
        }

        if (this.options.save === false) {
            return this.createItem(dialogData);
        }

        // A new content has no id before its save, so the item is created after the save.
        return this.form.submitAndContinue({action: 'draft'}, () => this.createItem(dialogData));
    };

    isPastDate(dialogData: Object): boolean {
        const {publishDateField} = this.options;

        if (typeof publishDateField !== 'string') {
            return false;
        }

        const value = dialogData[publishDateField];
        const date = new Date(value);

        return !isNaN(date.getTime()) && date.getTime() <= Date.now();
    }

    publishNow() {
        if (this.options.save === false) {
            return this.form.trigger('publish');
        }

        this.form.submit({action: 'publish'});

        return Promise.resolve();
    }

    @action setCreating(creating: boolean) {
        this.creating = creating;
    }

    @action addError(message: string) {
        this.form.errors.push(message);
    }

    createItem(dialogData: Object) {
        const {idParameter, localeParameter = 'locale', parameters = {}, resourceKey} = this.options;
        const {id, locale} = this.resourceFormStore;

        this.setCreating(true);

        return ResourceRequester.post(
            String(resourceKey),
            dialogData,
            {
                ...(parameters: any),
                [String(idParameter)]: id,
                [String(localeParameter)]: locale ? locale.get() : undefined,
            }
        ).then(() => {
            this.setCreating(false);
            this.form.showSuccessSnackbar();
        }).catch((error) => {
            this.setCreating(false);
            log.error('The item could not be created.', error);

            return this.showError(error);
        });
    }

    showError(error: mixed) {
        const fallback = translate('sulu_admin.form_save_server_error');

        if (!error || typeof (error: any).json !== 'function') {
            this.addError(fallback);

            return;
        }

        return (error: any).json().then(
            (data) => {
                // Nothing was saved by this request, so the form must keep what was typed meanwhile.
                if (
                    (error: any).status === 422
                    && data.code === ERROR_CODE_PRE_VALIDATION_FAILED
                    && data.preValidationResults
                ) {
                    return this.form.showPreValidationResults(data.preValidationResults);
                }

                return this.addError(data.detail || data.title || fallback);
            },
            () => this.addError(fallback)
        );
    }

    setDialogFormRef = (dialogForm: ?ElementRef<typeof FormContainer>) => {
        this.dialogForm = dialogForm;
    };

    getNode(index: ?number) {
        const {title} = this.options;

        return (
            <Dialog
                cancelText={translate('sulu_admin.cancel')}
                confirmText={translate('sulu_admin.ok')}
                key={`sulu_admin.save_and_create-${index ?? 0}`}
                onCancel={this.handleCancel}
                onConfirm={this.handleConfirm}
                open={this.showDialog}
                title={typeof title === 'string' ? title : ''}
            >
                <FormContainer
                    onSubmit={this.handleSubmit}
                    ref={this.setDialogFormRef}
                    store={this.dialogFormStore}
                />
            </Dialog>
        );
    }

    getToolbarItemConfig() {
        // The dropdown only shows what it gets, so the action evaluates its own condition.
        const {label, visible_condition: visibleCondition} = this.options;
        if (visibleCondition && !jexl.evalSync(String(visibleCondition), this.conditionData)) {
            return undefined;
        }

        const {data, dirty, saving} = this.resourceFormStore;

        // Without a save the entry is enabled like Publish: only for saved, unpublished changes. The entry that saves
        // needs changes or a draft, so published content offers nothing to schedule, but a failed creation can be
        // retried on the saved draft.
        const unavailable = this.options.save === false
            ? dirty || data.publishedState === undefined || !!data.publishedState
            : !dirty && !!data.publishedState;

        return {
            disabled: saving || this.creating || unavailable,
            label: typeof label === 'string' ? label : '',
            onClick: action(() => {
                this.showDialog = true;
            }),
            type: 'button',
        };
    }

    destroy() {
        this.dialogFormStore.destroy();
    }
}
