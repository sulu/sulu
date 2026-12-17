// @flow
import {set} from 'mobx';
import {ResourceFormStore} from '../../../../containers/Form';
import memoryFormStoreFactory from '../../../../containers/Form/stores/memoryFormStoreFactory';
import ResourceStore from '../../../../stores/ResourceStore';
import Router from '../../../../services/Router';
import ResourceRequester from '../../../../services/ResourceRequester';
import snackbarStore from '../../../../stores/snackbarStore';
import Form from '../../../../views/Form';
import RequestForPublishToolbarAction from '../../toolbarActions/RequestForPublishToolbarAction';

jest.mock('../../../../containers/Form/stores/memoryFormStoreFactory', () => ({
    createFromFormKey: jest.fn(() => ({
        data: {},
        loading: false,
        schema: mockSchema,
    })),
}));

const mockUser = jest.fn(() => ({id: 5}));
let mockSchema = {};

jest.mock('../../../../services/ResourceRequester', () => ({
    post: jest.fn(),
}));

jest.mock('../../../../stores/snackbarStore', () => ({
    add: jest.fn(),
}));

jest.mock('../../../../stores/userStore', () => ({
    get user() {
        return mockUser();
    },
}));

jest.mock('../../../../utils/Translator', () => ({
    translate: jest.fn((key) => key),
}));

jest.mock('../../../../stores/ResourceStore', () => jest.fn(function(resourceKey) {
    this.data = require('mobx').observable({});
    this.reload = jest.fn();
    this.saving = false;
    this.resourceKey = resourceKey;
}));

jest.mock('../../../../containers/Form/stores/ResourceFormStore', () => (
    class {
        resourceStore;
        constructor(resourceStore) {
            this.resourceStore = resourceStore;
        }

        change = jest.fn();
        typesLoading = false;

        get saving() {
            return this.resourceStore.saving;
        }

        get dirty() {
            return this.resourceStore.dirty;
        }

        get data() {
            return this.resourceStore.data;
        }

        get id() {
            return this.resourceStore.id;
        }

        get resourceKey() {
            return this.resourceStore.resourceKey;
        }
    }
));

jest.mock('../../../../services/Router', () => jest.fn());

jest.mock('../../../../views/Form', () => jest.fn(function() {
    this.submit = jest.fn();
    this.submitAndContinue = jest.fn();
    this.handleTransitionError = jest.fn();
}));

function createRequestForPublishToolbarAction(options = {}, id = 'saved-id') {
    const resourceStore = new ResourceStore('test');
    resourceStore.id = id;
    const resourceFormStore = new ResourceFormStore(resourceStore, 'test');
    const router = new Router({});
    const form = new Form({
        locales: [],
        resourceStore,
        route: router.route,
        router,
    });

    return new RequestForPublishToolbarAction(resourceFormStore, form, router, [], options, resourceStore);
}

beforeEach(() => {
    jest.clearAllMocks();
    RequestForPublishToolbarAction.requestIdToOpen = undefined;
    mockSchema = {};
    mockUser.mockReturnValue({id: 5});
});

const createdRequest = {createdBy: {id: 5}, id: 'request-1', place: 'created', status: 'pending'};

function createToolbarActionForDraft(options = {}, id = 'saved-id') {
    const toolbarAction = createRequestForPublishToolbarAction(options, id);
    const data = toolbarAction.resourceFormStore.resourceStore.data;
    set(data, 'workflowTransitionRequestEnabled', true);
    set(data, 'workflowPlace', 'draft');

    return toolbarAction;
}

function getItemConfig(toolbarAction) {
    const toolbarItemConfig = toolbarAction.getToolbarItemConfig();

    if (!toolbarItemConfig) {
        throw new Error('The toolbarItemConfig should be a value!');
    }

    return toolbarItemConfig;
}

function showCreatedRequest(toolbarAction, request = createdRequest) {
    set(toolbarAction.resourceFormStore.resourceStore.data, 'activeWorkflowTransitionRequest', request);
}

// The save of the click returns the content, which carries the request it created.
function createRequestByClick(toolbarAction, request = createdRequest) {
    showCreatedRequest(toolbarAction, request);
    toolbarAction.handleRequestCreated({activeWorkflowTransitionRequest: request});
}

test.each([
    ['unpublished', 'request_for_review'],
    ['draft', 'request_for_review_draft'],
    ['published', 'request_for_review_draft'],
])('Submit the "%s" workflow place with the "%s" transition', (workflowPlace, transition) => {
    const toolbarAction = createRequestForPublishToolbarAction();
    toolbarAction.resourceFormStore.resourceStore.data.workflowTransitionRequestEnabled = true;
    toolbarAction.resourceFormStore.resourceStore.data.workflowPlace = workflowPlace;
    toolbarAction.resourceFormStore.resourceStore.dirty = true;

    const toolbarItemConfig = toolbarAction.getToolbarItemConfig();

    if (!toolbarItemConfig) {
        throw new Error('The toolbarItemConfig should be a value!');
    }

    toolbarItemConfig.onClick();

    expect(toolbarAction.resourceFormStore.change).not.toHaveBeenCalled();
    expect(toolbarAction.form.submitAndContinue).toHaveBeenCalledWith({action: transition}, expect.any(Function));
});

test.each([
    ['review'],
    ['review_draft'],
])('Return no item config for the "%s" workflow place, which has no request transition', (workflowPlace) => {
    const toolbarAction = createRequestForPublishToolbarAction();
    toolbarAction.resourceFormStore.resourceStore.data.workflowTransitionRequestEnabled = true;
    toolbarAction.resourceFormStore.resourceStore.data.workflowPlace = workflowPlace;

    expect(toolbarAction.getToolbarItemConfig()).toBeUndefined();
});

test('Request the review of what the create form will save, which is unpublished and has no place yet', () => {
    const toolbarAction = createRequestForPublishToolbarAction({}, null);

    const toolbarItemConfig = toolbarAction.getToolbarItemConfig();

    if (!toolbarItemConfig) {
        throw new Error('The toolbarItemConfig should be a value!');
    }

    expect(toolbarItemConfig).toEqual(expect.objectContaining({disabled: false}));

    toolbarItemConfig.onClick();

    expect(toolbarAction.form.submitAndContinue)
        .toHaveBeenCalledWith({action: 'request_for_review'}, expect.any(Function));
});

test('Open the overlay with its own width instead of one of the sizes of the overlay', () => {
    const props = createRequestForPublishToolbarAction().getNode(0).props;

    expect(props.contentClassName).toEqual('content');
    expect(props.size).toBeUndefined();
});

test('Return item config with a disabled button for a published page without changes', () => {
    const toolbarAction = createRequestForPublishToolbarAction();
    toolbarAction.resourceFormStore.resourceStore.data.workflowTransitionRequestEnabled = true;
    toolbarAction.resourceFormStore.resourceStore.data.workflowPlace = 'published';
    toolbarAction.resourceFormStore.resourceStore.dirty = false;

    expect(toolbarAction.getToolbarItemConfig()).toEqual(expect.objectContaining({disabled: true}));
});

test('Return item config with an enabled button for a published page with changes', () => {
    const toolbarAction = createRequestForPublishToolbarAction();
    toolbarAction.resourceFormStore.resourceStore.data.workflowTransitionRequestEnabled = true;
    toolbarAction.resourceFormStore.resourceStore.data.workflowPlace = 'published';
    toolbarAction.resourceFormStore.resourceStore.dirty = true;

    expect(toolbarAction.getToolbarItemConfig()).toEqual(expect.objectContaining({disabled: false}));
});

test('Return item config with an enabled button while the form is dirty, because the action saves first', () => {
    const toolbarAction = createRequestForPublishToolbarAction();
    toolbarAction.resourceFormStore.resourceStore.data.workflowTransitionRequestEnabled = true;
    toolbarAction.resourceFormStore.resourceStore.data.workflowPlace = 'draft';
    toolbarAction.resourceFormStore.resourceStore.dirty = true;

    expect(toolbarAction.getToolbarItemConfig()).toEqual(expect.objectContaining({disabled: false}));
});

test('Return item config with disabled button if passed disabled_condition is met', () => {
    const toolbarAction = createRequestForPublishToolbarAction({disabled_condition: 'title == nil'});
    toolbarAction.resourceFormStore.resourceStore.data.workflowTransitionRequestEnabled = true;
    toolbarAction.resourceFormStore.resourceStore.data.workflowPlace = 'draft';

    expect(toolbarAction.getToolbarItemConfig()).toEqual(expect.objectContaining({disabled: true}));
});

test('Return no item config if passed visible_condition is not met', () => {
    const toolbarAction = createRequestForPublishToolbarAction({visible_condition: '_permissions.edit'});
    toolbarAction.resourceFormStore.resourceStore.data.workflowTransitionRequestEnabled = true;
    toolbarAction.resourceFormStore.resourceStore.data.workflowPlace = 'draft';
    toolbarAction.resourceFormStore.resourceStore.data._permissions = {edit: false};

    expect(toolbarAction.getToolbarItemConfig()).toBeUndefined();
});

// The visible condition the content view builder sets up for a workflow covering the `covered` template.
const coveredCondition = '(workflowTransitionRequestEnabled || template in ["covered"])';
const coveredDefaultCondition = '(workflowTransitionRequestEnabled || !template || template in ["covered"])';

test('Offer nothing on the create form when no workflow covers the picked template', () => {
    const toolbarAction = createRequestForPublishToolbarAction({visible_condition: coveredCondition}, null);
    toolbarAction.resourceFormStore.resourceStore.data.template = 'not-covered';

    expect(toolbarAction.getToolbarItemConfig()).toBeUndefined();
});

test('Request the review on a create form without a template picker when the default template is covered', () => {
    const toolbarAction = createRequestForPublishToolbarAction({visible_condition: coveredDefaultCondition}, null);

    const toolbarItemConfig = toolbarAction.getToolbarItemConfig();

    if (!toolbarItemConfig) {
        throw new Error('The toolbarItemConfig should be a value!');
    }

    toolbarItemConfig.onClick();

    expect(toolbarAction.form.submitAndContinue)
        .toHaveBeenCalledWith({action: 'request_for_review'}, expect.any(Function));
});

test('Offer nothing on a create form without a template picker when the default template is not covered', () => {
    const toolbarAction = createRequestForPublishToolbarAction({visible_condition: coveredCondition}, null);

    expect(toolbarAction.getToolbarItemConfig()).toBeUndefined();
});

test('Offer nothing on the create form while its template types load', () => {
    const toolbarAction = createRequestForPublishToolbarAction({visible_condition: coveredDefaultCondition}, null);
    // $FlowFixMe
    toolbarAction.resourceFormStore.typesLoading = true;

    expect(toolbarAction.getToolbarItemConfig()).toBeUndefined();
});

test('Go by the picked template on a create form with a template picker, not by the default one', () => {
    const toolbarAction = createRequestForPublishToolbarAction({visible_condition: coveredDefaultCondition}, null);
    toolbarAction.resourceFormStore.resourceStore.data.template = 'not-covered';

    expect(toolbarAction.getToolbarItemConfig()).toBeUndefined();
});

test('Offer nothing for saved content that no workflow covers', () => {
    const toolbarAction = createRequestForPublishToolbarAction({visible_condition: coveredCondition});
    toolbarAction.resourceFormStore.resourceStore.data.template = 'not-covered';
    toolbarAction.resourceFormStore.resourceStore.data.workflowPlace = 'draft';

    expect(toolbarAction.getToolbarItemConfig()).toBeUndefined();
});

test('Save without data on click and open the overlay only once the save returned the created request', () => {
    mockSchema = {message: {}};
    const toolbarAction = createToolbarActionForDraft();

    getItemConfig(toolbarAction).onClick();

    expect(toolbarAction.form.submitAndContinue)
        .toHaveBeenCalledWith({action: 'request_for_review_draft'}, expect.any(Function));
    expect(toolbarAction.resourceFormStore.change).not.toHaveBeenCalled();
    expect(toolbarAction.open).toBe(false);

    showCreatedRequest(toolbarAction);

    expect(toolbarAction.open).toBe(false);

    const continuation = (toolbarAction.form.submitAndContinue: any).mock.calls[0][1];
    continuation({activeWorkflowTransitionRequest: createdRequest});

    expect(toolbarAction.open).toBe(true);
});

test('Show the button as loading while the save runs and ignore a second click', () => {
    const toolbarAction = createToolbarActionForDraft();
    toolbarAction.resourceFormStore.resourceStore.saving = true;

    const toolbarItemConfig = getItemConfig(toolbarAction);
    expect(toolbarItemConfig.loading).toBe(true);

    toolbarItemConfig.onClick();

    expect(toolbarAction.form.submitAndContinue).not.toHaveBeenCalled();
});

test('Submit once when clicked twice while the first save runs', () => {
    const toolbarAction = createToolbarActionForDraft();
    const toolbarItemConfig = getItemConfig(toolbarAction);

    toolbarItemConfig.onClick();
    toolbarAction.resourceFormStore.resourceStore.saving = true;
    toolbarItemConfig.onClick();

    expect(toolbarAction.form.submitAndContinue).toHaveBeenCalledTimes(1);
});

test('Open no overlay when the checks are red, because no request was created', () => {
    mockSchema = {message: {}};
    const toolbarAction = createToolbarActionForDraft();

    getItemConfig(toolbarAction).onClick();

    expect(toolbarAction.open).toBe(false);
    expect(ResourceRequester.post).not.toHaveBeenCalled();
});

test('Submit at once without an overlay when the request form has no fields', () => {
    ResourceRequester.post.mockReturnValue(new Promise(() => {}));
    const toolbarAction = createToolbarActionForDraft();

    createRequestByClick(toolbarAction);

    expect(toolbarAction.open).toBe(false);
    expect(ResourceRequester.post)
        .toHaveBeenCalledWith('workflow_transition_requests', {}, {id: 'request-1', action: 'submit'});
});

test('Tell the user when the submit without an overlay fails', async() => {
    ResourceRequester.post.mockReturnValue(Promise.reject(createResponse(403, {detail: 'Not allowed.'})));
    const toolbarAction = createToolbarActionForDraft();

    createRequestByClick(toolbarAction);
    await new Promise((resolve) => setTimeout(resolve, 0));

    expect(snackbarStore.add).toHaveBeenCalledWith({text: 'Not allowed.', type: 'error'}, 4000);
});

test('Reload, reset and tell the user once when the request was handed over meanwhile without an overlay', async() => {
    ResourceRequester.post.mockReturnValue(Promise.reject(createResponse(409, {detail: 'Already handed over.'})));
    const toolbarAction = createToolbarActionForDraft();

    createRequestByClick(toolbarAction);
    await new Promise((resolve) => setTimeout(resolve, 0));

    expect(toolbarAction.open).toBe(false);
    expect(toolbarAction.requestId).toBeUndefined();
    expect(toolbarAction.resourceFormStore.resourceStore.reload).toHaveBeenCalledTimes(1);
    expect(snackbarStore.add).toHaveBeenCalledTimes(1);
    expect(snackbarStore.add).toHaveBeenCalledWith({text: 'Already handed over.', type: 'error'}, 4000);
});

// The Requester rejects with the raw Response, so the body has to be read from it.
function createResponse(status, body) {
    return {
        json: jest.fn(() => (body instanceof Error ? Promise.reject(body) : Promise.resolve(body))),
        ok: false,
        status,
    };
}

function createActionWithOverlay(data = {message: 'Please check'}) {
    memoryFormStoreFactory.createFromFormKey.mockReturnValueOnce({data, loading: false, schema: {message: {}}});

    const toolbarAction = createToolbarActionForDraft();
    createRequestByClick(toolbarAction);

    return toolbarAction;
}

test('Send the data of the overlay to submit and close it after the success', async() => {
    ResourceRequester.post.mockReturnValue(Promise.resolve({place: 'open'}));
    const toolbarAction = createActionWithOverlay();

    await toolbarAction.handleConfirm();

    expect(ResourceRequester.post).toHaveBeenCalledWith(
        'workflow_transition_requests',
        {message: 'Please check'},
        {id: 'request-1', action: 'submit'}
    );
    expect(toolbarAction.open).toBe(false);
    expect(toolbarAction.resourceFormStore.resourceStore.reload).toHaveBeenCalledTimes(1);
    expect(toolbarAction.requestFormStore.data).toEqual({});
});

test('Send no request body key workflowTransitionRequestData with the save', () => {
    const toolbarAction = createToolbarActionForDraft();

    getItemConfig(toolbarAction).onClick();

    expect(toolbarAction.resourceFormStore.change).not.toHaveBeenCalledWith(
        'workflowTransitionRequestData',
        expect.anything()
    );
});

test.each([
    ['400 with a detail', createResponse(400, {code: 1109, detail: 'The date is in the past.', title: 'Bad Request'}),
        'The date is in the past.'],
    ['400 with only a title', createResponse(400, {code: 1109, title: 'Bad Request'}), 'Bad Request'],
    ['400 with only a message', createResponse(400, {message: 'Choose a date.'}), 'Choose a date.'],
    ['400 with an empty body', createResponse(400, {}), 'sulu_admin.form_save_server_error'],
    ['a body that is no JSON', createResponse(400, new SyntaxError('Unexpected token')),
        'sulu_admin.form_save_server_error'],
    ['403 with a detail', createResponse(403, {detail: 'Not allowed.'}), 'Not allowed.'],
    ['a network error', new TypeError('Failed to fetch'), 'sulu_admin.form_save_server_error'],
])('Keep the overlay open with the values and show the text after %s', async(name, error, text) => {
    ResourceRequester.post.mockReturnValue(Promise.reject(error));
    const toolbarAction = createActionWithOverlay();

    await toolbarAction.handleConfirm();

    expect(toolbarAction.open).toBe(true);
    expect(toolbarAction.submitting).toBe(false);
    expect(toolbarAction.errorMessage).toBe(text);
    expect(toolbarAction.requestFormStore.data).toEqual({message: 'Please check'});
    expect(toolbarAction.resourceFormStore.resourceStore.reload).not.toHaveBeenCalled();
});

test('Close the overlay, reload and tell the user once when the request was handed over meanwhile', async() => {
    ResourceRequester.post.mockReturnValue(Promise.reject(createResponse(409, {detail: 'Already handed over.'})));
    const toolbarAction = createActionWithOverlay();

    await toolbarAction.handleConfirm();

    expect(toolbarAction.open).toBe(false);
    expect(toolbarAction.submitting).toBe(false);
    expect(toolbarAction.requestId).toBeUndefined();
    expect(toolbarAction.errorMessage).toBeUndefined();
    expect(toolbarAction.requestFormStore.data).toEqual({});
    expect(toolbarAction.resourceFormStore.resourceStore.reload).toHaveBeenCalledTimes(1);
    expect(snackbarStore.add).toHaveBeenCalledTimes(1);
    expect(snackbarStore.add).toHaveBeenCalledWith({text: 'Already handed over.', type: 'error'}, 4000);
});

test('Close the overlay, reload and tell the user once when a newer click deleted the request', async() => {
    ResourceRequester.post.mockReturnValue(Promise.reject(createResponse(404, {detail: 'Not Found'})));
    const toolbarAction = createActionWithOverlay();

    await toolbarAction.handleConfirm();

    expect(toolbarAction.open).toBe(false);
    expect(toolbarAction.submitting).toBe(false);
    expect(toolbarAction.requestId).toBeUndefined();
    expect(toolbarAction.requestFormStore.data).toEqual({});
    expect(toolbarAction.resourceFormStore.resourceStore.reload).toHaveBeenCalledTimes(1);
    expect(snackbarStore.add).toHaveBeenCalledTimes(1);
    expect(snackbarStore.add).toHaveBeenCalledWith({
        text: 'sulu_content.workflow_transition_request.request_replaced',
        type: 'error',
    }, 4000);
});

test('Hand the checks of a refused submit to the form and close the overlay', async() => {
    const body = {code: 1108, preValidationResults: [{key: 'seo_required', messages: [], passed: false}]};
    ResourceRequester.post.mockReturnValue(Promise.reject(createResponse(422, body)));
    const toolbarAction = createActionWithOverlay();

    await toolbarAction.handleConfirm();

    expect(toolbarAction.form.handleTransitionError).toHaveBeenCalledWith(body);
    expect(toolbarAction.open).toBe(false);
    expect(toolbarAction.submitting).toBe(false);
    expect(toolbarAction.requestId).toBeUndefined();
    expect(toolbarAction.requestFormStore.data).toEqual({});
    expect(snackbarStore.add).not.toHaveBeenCalled();
});

test('Keep the overlay open with the server text on a 422 that is no pre-validation failure', async() => {
    ResourceRequester.post.mockReturnValue(Promise.reject(createResponse(422, {code: 1, detail: 'Invalid.'})));
    const toolbarAction = createActionWithOverlay();

    await toolbarAction.handleConfirm();

    expect(toolbarAction.form.handleTransitionError).not.toHaveBeenCalled();
    expect(toolbarAction.open).toBe(true);
    expect(toolbarAction.errorMessage).toBe('Invalid.');
});

test('Do not open the overlay again for the request after a 409 and the reload', async() => {
    ResourceRequester.post.mockReturnValue(Promise.reject(createResponse(409, {detail: 'Already handed over.'})));
    const toolbarAction = createActionWithOverlay();

    await toolbarAction.handleConfirm();
    showCreatedRequest(toolbarAction, null);
    showCreatedRequest(toolbarAction, {...createdRequest, place: 'open'});
    showCreatedRequest(toolbarAction, {...createdRequest});

    expect(toolbarAction.open).toBe(false);
});

test('Allow a second confirm after a failed one', async() => {
    ResourceRequester.post.mockReturnValueOnce(Promise.reject(createResponse(400, {detail: 'Refused.'})));
    ResourceRequester.post.mockReturnValueOnce(Promise.resolve({}));
    const toolbarAction = createActionWithOverlay();

    await toolbarAction.handleConfirm();
    await toolbarAction.handleConfirm();

    expect(ResourceRequester.post).toHaveBeenCalledTimes(2);
    expect(toolbarAction.open).toBe(false);
});

test('Ignore a second confirm while the first one runs', () => {
    ResourceRequester.post.mockReturnValue(new Promise(() => {}));
    const toolbarAction = createActionWithOverlay();

    toolbarAction.handleConfirm();
    toolbarAction.handleConfirm();

    expect(toolbarAction.submitting).toBe(true);
    expect(ResourceRequester.post).toHaveBeenCalledTimes(1);
});

test('Leave the request alone when the overlay is closed, because it does not lock the content', () => {
    const toolbarAction = createActionWithOverlay();

    toolbarAction.handleClose();

    expect(toolbarAction.open).toBe(false);
    expect(ResourceRequester.post).not.toHaveBeenCalled();
    expect(toolbarAction.resourceFormStore.resourceStore.reload).not.toHaveBeenCalled();
    expect(toolbarAction.requestFormStore.data).toEqual({});
});

test('Do not open the overlay again after it was closed and the content reloaded', () => {
    const toolbarAction = createActionWithOverlay();

    toolbarAction.handleClose();
    // A reload can pass through a state without the request before it brings it back.
    showCreatedRequest(toolbarAction, null);
    showCreatedRequest(toolbarAction, {...createdRequest});

    expect(toolbarAction.open).toBe(false);
});

function createSecondTabAction(toolbarAction) {
    const resourceStore = toolbarAction.resourceFormStore.resourceStore;
    const resourceFormStore = new ResourceFormStore(resourceStore, 'test');
    const router = new Router({});
    const form = new Form({locales: [], resourceStore, route: router.route, router});

    return new RequestForPublishToolbarAction(resourceFormStore, form, router, [], {}, resourceStore);
}

test('Keep the overlay closed on another form tab of the same content after it was closed', () => {
    mockSchema = {message: {}};
    const toolbarAction = createActionWithOverlay();
    toolbarAction.handleClose();

    const secondTabAction = createSecondTabAction(toolbarAction);

    expect(secondTabAction.open).toBe(false);
    toolbarAction.destroy();
    secondTabAction.destroy();
});

test('Open the overlay for another request of the same content after the first one was closed', () => {
    mockSchema = {message: {}};
    const toolbarAction = createActionWithOverlay();
    toolbarAction.handleClose();

    createRequestByClick(toolbarAction, {...createdRequest, id: 'request-2'});

    expect(toolbarAction.open).toBe(true);
});

test('Open the overlay of a request on another content after one was closed', () => {
    mockSchema = {message: {}};
    const toolbarAction = createActionWithOverlay();
    toolbarAction.handleClose();

    const otherAction = createToolbarActionForDraft({}, 'other-id');
    createRequestByClick(otherAction);

    expect(otherAction.open).toBe(true);
});

test('Open the overlay on the edit view for the creator of a request handed over by the click', () => {
    mockSchema = {message: {}};
    const toolbarAction = createToolbarActionForDraft();
    createRequestByClick(toolbarAction);

    expect(toolbarAction.open).toBe(true);
});

test('Open the overlay when the edit view loads the content of the request the create form handed over', () => {
    mockSchema = {message: {}};
    RequestForPublishToolbarAction.requestIdToOpen = 'request-1';
    const resourceStore = new ResourceStore('test');
    resourceStore.id = 'saved-id';
    set(resourceStore.data, 'activeWorkflowTransitionRequest', createdRequest);
    const resourceFormStore = new ResourceFormStore(resourceStore, 'test');
    const router = new Router({});
    const form = new Form({locales: [], resourceStore, route: router.route, router});

    const toolbarAction = new RequestForPublishToolbarAction(resourceFormStore, form, router, [], {}, resourceStore);

    expect(toolbarAction.open).toBe(true);
});

test('Do not open the overlay for a user who did not create the request', () => {
    mockSchema = {message: {}};
    mockUser.mockReturnValue({id: 6});
    const toolbarAction = createToolbarActionForDraft();
    createRequestByClick(toolbarAction);

    expect(toolbarAction.open).toBe(false);
    expect(ResourceRequester.post).not.toHaveBeenCalled();
});

test('Do not open the overlay when the request carries no creator', () => {
    mockSchema = {message: {}};
    const toolbarAction = createToolbarActionForDraft();
    createRequestByClick(toolbarAction, {id: 'request-1', place: 'created', status: 'pending'});

    expect(toolbarAction.open).toBe(false);
});

test('Do not open the overlay while the user has unsaved changes', () => {
    mockSchema = {message: {}};
    const toolbarAction = createToolbarActionForDraft();
    toolbarAction.resourceFormStore.resourceStore.dirty = true;
    createRequestByClick(toolbarAction);

    expect(toolbarAction.open).toBe(false);
});

test('Do not open the overlay for an open request', () => {
    mockSchema = {message: {}};
    const toolbarAction = createToolbarActionForDraft();
    createRequestByClick(toolbarAction, {...createdRequest, place: 'open'});

    expect(toolbarAction.open).toBe(false);
    expect(RequestForPublishToolbarAction.requestIdToOpen).toBeUndefined();
});

test('Leave the opening to the edit view on the create form, which navigates away after the save', () => {
    mockSchema = {message: {}};
    const toolbarAction = createToolbarActionForDraft();
    (toolbarAction.router: any).route = {options: {editView: 'sulu_page.edit_form'}};
    createRequestByClick(toolbarAction);

    expect(toolbarAction.open).toBe(false);
    expect(RequestForPublishToolbarAction.requestIdToOpen).toBe('request-1');
});

function createEditViewActionLoading(request) {
    const resourceStore = new ResourceStore('test');
    resourceStore.id = 'saved-id';
    set(resourceStore.data, 'activeWorkflowTransitionRequest', request);
    const resourceFormStore = new ResourceFormStore(resourceStore, 'test');
    const router = new Router({});
    const form = new Form({locales: [], resourceStore, route: router.route, router});

    return new RequestForPublishToolbarAction(resourceFormStore, form, router, [], {}, resourceStore);
}

test('Do not open a created request the click did not just create, as after a reload', () => {
    mockSchema = {message: {}};

    const toolbarAction = createEditViewActionLoading(createdRequest);

    expect(toolbarAction.open).toBe(false);
    expect(ResourceRequester.post).not.toHaveBeenCalled();
});

test('Do not open the overlay again on the next view after the request was opened once', () => {
    mockSchema = {message: {}};
    const toolbarAction = createToolbarActionForDraft();
    createRequestByClick(toolbarAction);
    toolbarAction.handleClose();

    const nextViewAction = createEditViewActionLoading(createdRequest);

    expect(nextViewAction.open).toBe(false);
});

test('Open the request of the create form on the edit view that follows', () => {
    mockSchema = {message: {}};
    const createFormAction = createToolbarActionForDraft();
    (createFormAction.router: any).route = {options: {editView: 'sulu_page.edit_form'}};
    createRequestByClick(createFormAction);
    expect(createFormAction.open).toBe(false);

    const editViewAction = createEditViewActionLoading(createdRequest);

    expect(editViewAction.open).toBe(true);
    expect(RequestForPublishToolbarAction.requestIdToOpen).toBeUndefined();
});

test('Remember nothing when the save returned no created request', () => {
    const toolbarAction = createToolbarActionForDraft();

    toolbarAction.handleRequestCreated({});

    expect(RequestForPublishToolbarAction.requestIdToOpen).toBeUndefined();
});

test('Forget the request of the click when the user changed the form right after the save', () => {
    mockSchema = {message: {}};
    const toolbarAction = createToolbarActionForDraft();
    toolbarAction.resourceFormStore.resourceStore.dirty = true;
    createRequestByClick(toolbarAction);

    expect(RequestForPublishToolbarAction.requestIdToOpen).toBeUndefined();

    toolbarAction.resourceFormStore.resourceStore.dirty = false;
    const nextViewAction = createEditViewActionLoading(createdRequest);

    expect(nextViewAction.open).toBe(false);
});

test('Forget the request of the click when the view is destroyed while the request form loads', () => {
    mockSchema = {message: {}};
    memoryFormStoreFactory.createFromFormKey.mockReturnValueOnce({data: {}, loading: true, schema: {message: {}}});
    const toolbarAction = createToolbarActionForDraft();
    createRequestByClick(toolbarAction);

    expect(RequestForPublishToolbarAction.requestIdToOpen).toBe('request-1');

    toolbarAction.destroy();

    expect(RequestForPublishToolbarAction.requestIdToOpen).toBeUndefined();
    expect(createEditViewActionLoading(createdRequest).open).toBe(false);
});

test('Keep the request of the click when the create form is destroyed for the edit view', () => {
    mockSchema = {message: {}};
    const createFormAction = createToolbarActionForDraft();
    (createFormAction.router: any).route = {options: {editView: 'sulu_page.edit_form'}};
    createRequestByClick(createFormAction);

    createFormAction.destroy();

    expect(RequestForPublishToolbarAction.requestIdToOpen).toBe('request-1');
    expect(createEditViewActionLoading(createdRequest).open).toBe(true);
});
