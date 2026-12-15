// @flow
import mockReact from 'react';
import {autorun, configure, observable} from 'mobx';
import {ResourceFormStore} from '../../../../containers/Form';
import ResourceRequester from '../../../../services/ResourceRequester';
import Router from '../../../../services/Router';
import ResourceStore from '../../../../stores/ResourceStore';
import Form from '../../../../views/Form';
import SaveAndCreateToolbarAction from '../../toolbarActions/SaveAndCreateToolbarAction';

jest.mock('../../../../utils/Translator');

jest.mock('../../../../containers/Form/Form', () => class extends mockReact.Component<*> {
    submit = jest.fn();

    render() {
        return null;
    }
});

jest.mock('../../../../containers/Form/stores/ResourceFormStore', () => class {
    resourceStore;
    id = 'content-id';
    dirty = true;
    mockData = {};
    locale = {get: () => 'en'};
    constructor(resourceStore) {
        this.resourceStore = resourceStore;
    }

    get data() {
        return this.mockData;
    }

    get saving() {
        return this.resourceStore.saving;
    }
});

jest.mock('../../../../containers/Form/stores/memoryFormStoreFactory', () => ({
    createFromFormKey: jest.fn(() => ({data: {schedule: '2026-11-25T10:00:00+00:00'}, destroy: jest.fn()})),
}));

jest.mock('../../../../services/ResourceRequester', () => ({post: jest.fn(() => Promise.resolve({}))}));

jest.mock('../../../../services/Router', () => jest.fn());

jest.mock('../../../../views/Form', () => jest.fn(function() {
    this.errors = [];
    this.submitAndContinue = jest.fn((options, continuation) => {
        return Promise.resolve({id: 'content-id'}).then((response) => continuation(response));
    });
    this.showSuccessSnackbar = jest.fn();
    this.submit = jest.fn();
    this.trigger = jest.fn(() => Promise.resolve());
    this.showPreValidationResults = jest.fn();
    this.handleTransitionError = jest.fn();
}));

const OPTIONS = {
    data: {handlerClass: 'Handler'},
    formKey: 'dialog_form',
    idParameter: 'entityId',
    label: 'Publish at',
    parameters: {entityClass: 'Entity'},
    resourceKey: 'tasks',
    title: 'Publish at date',
};

function createAction(options: {[string]: any} = OPTIONS) {
    const locales = [];
    const resourceStore = new ResourceStore('test');
    const formStore = new ResourceFormStore(resourceStore, 'test');
    const router = new Router({});
    const form = new Form({locales, resourceStore, route: router.route, router});

    return new SaveAndCreateToolbarAction(formStore, form, router, locales, options, resourceStore);
}

function getOnClick(saveAndCreateToolbarAction: any) {
    const config = saveAndCreateToolbarAction.getToolbarItemConfig();
    if (!config || !config.onClick) {
        throw new Error('The entry should have an onClick callback.');
    }

    return config.onClick;
}

beforeEach(() => {
    ResourceRequester.post.mockClear();
});

test('Return an item config with the delivered label and a button type', () => {
    expect(createAction().getToolbarItemConfig()).toEqual(expect.objectContaining({
        label: 'Publish at',
        type: 'button',
    }));
});

test('Return nothing while the visible condition is not fulfilled', () => {
    const saveAndCreateToolbarAction = createAction({...OPTIONS, visible_condition: 'false'});

    expect(saveAndCreateToolbarAction.getToolbarItemConfig()).toBeUndefined();
});

test('Return the item config while the visible condition is fulfilled', () => {
    const saveAndCreateToolbarAction = createAction({...OPTIONS, visible_condition: 'true'});

    expect(saveAndCreateToolbarAction.getToolbarItemConfig()).toEqual(expect.objectContaining({type: 'button'}));
});

test('Throw an error if no formKey is passed', () => {
    expect(() => createAction({resourceKey: 'tasks'})).toThrow(/"formKey"/);
});

test('Throw an error if no resourceKey is passed', () => {
    expect(() => createAction({formKey: 'dialog_form'})).toThrow(/"resourceKey"/);
});

test('Use the delivered title for the dialog', () => {
    expect(createAction().getNode().props.title).toEqual('Publish at date');
});

test('Give the dialogs of several entries different keys', () => {
    const first: any = createAction();
    const second: any = createAction();

    expect(first.getNode(0).key).not.toEqual(second.getNode(1).key);
    expect(first.getNode().key).toEqual(first.getNode(0).key);
});

test('Open the dialog when the entry is clicked and close it on cancel', () => {
    const saveAndCreateToolbarAction = createAction();

    expect(saveAndCreateToolbarAction.getNode().props.open).toEqual(false);

    getOnClick(saveAndCreateToolbarAction)();
    expect(saveAndCreateToolbarAction.getNode().props.open).toEqual(true);

    (saveAndCreateToolbarAction: any).getNode().props.onCancel();
    expect(saveAndCreateToolbarAction.getNode().props.open).toEqual(false);
});

test('Submit the dialog form when the dialog is confirmed', () => {
    const saveAndCreateToolbarAction = createAction();
    const submit = jest.fn();
    (saveAndCreateToolbarAction: any).dialogForm = {submit};

    saveAndCreateToolbarAction.getNode().props.onConfirm();

    expect(submit).toHaveBeenCalledWith();
});

test('Submit the form as a draft and create the item with the data of the dialog and the id of the content', () => {
    const saveAndCreateToolbarAction = createAction();

    return saveAndCreateToolbarAction.handleSubmit().then(() => {
        expect(saveAndCreateToolbarAction.form.submitAndContinue)
            .toHaveBeenCalledWith({action: 'draft'}, expect.any(Function));
        expect(ResourceRequester.post).toHaveBeenCalledWith(
            'tasks',
            {handlerClass: 'Handler', schedule: '2026-11-25T10:00:00+00:00'},
            {entityClass: 'Entity', entityId: 'content-id', locale: 'en'}
        );
        expect(saveAndCreateToolbarAction.form.showSuccessSnackbar).toHaveBeenCalledWith();
    });
});

test('Name the parameters of the content as the options say', () => {
    const saveAndCreateToolbarAction = createAction({...OPTIONS, idParameter: 'contentId', localeParameter: 'lang'});

    return saveAndCreateToolbarAction.handleSubmit().then(() => {
        expect(ResourceRequester.post).toHaveBeenCalledWith(
            'tasks',
            expect.anything(),
            {entityClass: 'Entity', contentId: 'content-id', lang: 'en'}
        );
    });
});

test('Throw an error if no idParameter is passed', () => {
    const {idParameter, ...options} = OPTIONS;

    expect(() => createAction(options)).toThrow(/"idParameter"/);
});

test('Throw an error if the idParameter would end up in the path of the detail URL', () => {
    expect(() => createAction({...OPTIONS, idParameter: 'id'})).toThrow(/"idParameter"/);
});

test('Create nothing while the continuation has not run, as with an invalid form or a pending conflict', () => {
    const saveAndCreateToolbarAction = createAction();
    (saveAndCreateToolbarAction.form: any).submitAndContinue.mockReturnValue(Promise.resolve(undefined));

    return saveAndCreateToolbarAction.handleSubmit().then(() => {
        expect(ResourceRequester.post).not.toHaveBeenCalled();
    });
});

test('Show the error of the server and no success snackbar when the creation failed', () => {
    const saveAndCreateToolbarAction = createAction();
    ResourceRequester.post.mockReturnValueOnce(Promise.reject({json: () => Promise.resolve({detail: 'Not allowed'})}));

    return saveAndCreateToolbarAction.handleSubmit().then(() => {
        expect(saveAndCreateToolbarAction.form.errors).toEqual(['Not allowed']);
        expect(saveAndCreateToolbarAction.form.showSuccessSnackbar).not.toHaveBeenCalled();
        expect(saveAndCreateToolbarAction.creating).toEqual(false);
    });
});

test('Show a generic error when the failure carries no response', () => {
    const saveAndCreateToolbarAction = createAction();
    ResourceRequester.post.mockReturnValueOnce(Promise.reject(new Error('network')));

    return saveAndCreateToolbarAction.handleSubmit().then(() => {
        expect(saveAndCreateToolbarAction.form.errors).toEqual(['sulu_admin.form_save_server_error']);
    });
});

test('Disable the entry while the creation is running', () => {
    const saveAndCreateToolbarAction = createAction();
    let resolvePost;
    ResourceRequester.post.mockReturnValueOnce(new Promise((resolve) => {
        resolvePost = resolve;
    }));

    expect(saveAndCreateToolbarAction.getToolbarItemConfig()).toEqual(expect.objectContaining({disabled: false}));

    const promise = saveAndCreateToolbarAction.handleSubmit();

    return Promise.resolve().then(() => {
        expect(saveAndCreateToolbarAction.getToolbarItemConfig()).toEqual(expect.objectContaining({disabled: true}));
        resolvePost({});

        return promise;
    }).then(() => {
        expect(saveAndCreateToolbarAction.getToolbarItemConfig()).toEqual(expect.objectContaining({disabled: false}));
    });
});

test('Destroy the store of the dialog form when being destroyed', () => {
    const saveAndCreateToolbarAction = createAction();
    saveAndCreateToolbarAction.destroy();

    expect(saveAndCreateToolbarAction.dialogFormStore.destroy).toHaveBeenCalledWith();
});

test('Keep the entry that saves enabled on a saved draft, so a failed creation can be retried', () => {
    const saveAndCreateToolbarAction: any = createAction();

    expect(saveAndCreateToolbarAction.getToolbarItemConfig()).toEqual(expect.objectContaining({disabled: false}));

    saveAndCreateToolbarAction.resourceFormStore.dirty = false;
    saveAndCreateToolbarAction.resourceFormStore.mockData = {publishedState: false};
    expect(saveAndCreateToolbarAction.getToolbarItemConfig()).toEqual(expect.objectContaining({disabled: false}));
});

test('Disable the entry that saves on published content without changes, like Publish', () => {
    const saveAndCreateToolbarAction: any = createAction();
    const store = saveAndCreateToolbarAction.resourceFormStore;
    const isDisabled = () => saveAndCreateToolbarAction.getToolbarItemConfig().disabled;

    store.dirty = false;
    store.mockData = {publishedState: true};
    expect(isDisabled()).toEqual(true);

    store.dirty = true;
    expect(isDisabled()).toEqual(false);

    // Content without a publishing workflow has nothing to compare against.
    store.dirty = false;
    store.mockData = {};
    expect(isDisabled()).toEqual(false);
});

test('Disable the entry that saves while the form is saving', () => {
    const saveAndCreateToolbarAction: any = createAction();
    saveAndCreateToolbarAction.resourceFormStore.resourceStore.saving = true;

    expect(saveAndCreateToolbarAction.getToolbarItemConfig()).toEqual(expect.objectContaining({disabled: true}));
});

test('Enable the entry without save only for saved, unpublished changes, like Publish', () => {
    const saveAndCreateToolbarAction: any = createAction({...OPTIONS, save: false});
    const store = saveAndCreateToolbarAction.resourceFormStore;
    const isDisabled = () => saveAndCreateToolbarAction.getToolbarItemConfig().disabled;

    store.dirty = false;
    store.mockData = {publishedState: false};
    expect(isDisabled()).toEqual(false);

    store.dirty = true;
    expect(isDisabled()).toEqual(true);

    store.dirty = false;
    store.mockData = {publishedState: true};
    expect(isDisabled()).toEqual(true);

    store.mockData = {};
    expect(isDisabled()).toEqual(true);
});

test('Create the item without a save when the option save is false', () => {
    const saveAndCreateToolbarAction = createAction({...OPTIONS, save: false});

    return saveAndCreateToolbarAction.handleSubmit().then(() => {
        expect(saveAndCreateToolbarAction.form.submitAndContinue).not.toHaveBeenCalled();
        expect(saveAndCreateToolbarAction.form.submit).not.toHaveBeenCalled();
        expect(ResourceRequester.post).toHaveBeenCalledWith(
            'tasks',
            {handlerClass: 'Handler', schedule: '2026-11-25T10:00:00+00:00'},
            {entityClass: 'Entity', entityId: 'content-id', locale: 'en'}
        );
    });
});

test('Publish with the save of the form instead of creating the item for a past date', () => {
    const saveAndCreateToolbarAction = createAction({...OPTIONS, publishDateField: 'schedule'});

    saveAndCreateToolbarAction.handleSubmit();

    expect(saveAndCreateToolbarAction.form.submit).toHaveBeenCalledWith({action: 'publish'});
    expect(saveAndCreateToolbarAction.form.submitAndContinue).not.toHaveBeenCalled();
    expect(ResourceRequester.post).not.toHaveBeenCalled();
});

test('Publish with the transition of the form without a save for a past date and save false', () => {
    const saveAndCreateToolbarAction = createAction({...OPTIONS, save: false, publishDateField: 'schedule'});

    return Promise.resolve(saveAndCreateToolbarAction.handleSubmit()).then(() => {
        expect(saveAndCreateToolbarAction.form.trigger).toHaveBeenCalledWith('publish');
        expect(saveAndCreateToolbarAction.form.submit).not.toHaveBeenCalled();
        expect(ResourceRequester.post).not.toHaveBeenCalled();
    });
});

test('Create the item for a future date although the option publishDateField is set', () => {
    const saveAndCreateToolbarAction: any = createAction({...OPTIONS, publishDateField: 'schedule'});
    saveAndCreateToolbarAction.dialogFormStore.data = {schedule: '2999-01-01T10:00:00+00:00'};

    return saveAndCreateToolbarAction.handleSubmit().then(() => {
        expect(ResourceRequester.post).toHaveBeenCalled();
        expect(saveAndCreateToolbarAction.form.submit).not.toHaveBeenCalled();
    });
});

test('Throw an error if the option publishDateField is not a string', () => {
    expect(() => createAction({...OPTIONS, publishDateField: true})).toThrow(/"publishDateField"/);
});

test('Show the checks of the pre-validators without the reload of the form instead of showing an error', () => {
    const saveAndCreateToolbarAction = createAction({...OPTIONS, save: false});
    const body = {code: 1108, preValidationResults: [{key: 'seo_required', passed: false, messages: []}]};
    ResourceRequester.post.mockReturnValueOnce(Promise.reject({status: 422, json: () => Promise.resolve(body)}));

    return saveAndCreateToolbarAction.handleSubmit().then(() => {
        expect(saveAndCreateToolbarAction.form.showPreValidationResults)
            .toHaveBeenCalledWith(body.preValidationResults);
        expect(saveAndCreateToolbarAction.form.handleTransitionError).not.toHaveBeenCalled();
        expect(saveAndCreateToolbarAction.form.errors).toEqual([]);
        expect(saveAndCreateToolbarAction.form.showSuccessSnackbar).not.toHaveBeenCalled();
    });
});

test('Show the error for another 422 answer', () => {
    const saveAndCreateToolbarAction = createAction();
    ResourceRequester.post.mockReturnValueOnce(
        Promise.reject({status: 422, json: () => Promise.resolve({code: 5, detail: 'Invalid'})})
    );

    return saveAndCreateToolbarAction.handleSubmit().then(() => {
        expect(saveAndCreateToolbarAction.form.showPreValidationResults).not.toHaveBeenCalled();
        expect(saveAndCreateToolbarAction.form.errors).toEqual(['Invalid']);
    });
});

test.each([
    ['a refusal with a message', {status: 422, json: () => Promise.resolve({detail: 'Invalid'})}, 'Invalid'],
    ['a body that is no JSON', {status: 500, json: () => Promise.reject()}, 'sulu_admin.form_save_server_error'],
    ['no response', new Error('Network'), 'sulu_admin.form_save_server_error'],
])('Show the error for %s while actions are enforced like in the admin', (name, error, message) => {
    configure({enforceActions: 'observed'});
    const saveAndCreateToolbarAction: any = createAction({...OPTIONS, save: false});
    saveAndCreateToolbarAction.form.errors = observable([]);
    const dispose = autorun(() => saveAndCreateToolbarAction.form.errors.length);
    ResourceRequester.post.mockReturnValueOnce(Promise.reject(error));

    return saveAndCreateToolbarAction.handleSubmit()
        .then(() => {
            expect(saveAndCreateToolbarAction.form.errors.slice()).toEqual([message]);
        })
        .finally(() => {
            dispose();
            configure({enforceActions: 'never'});
        });
});
