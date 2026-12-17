// @flow
import React from 'react';
import {action, computed, keys, observable, reaction, toJS, when} from 'mobx';
import jexl from 'jexl';
import {translate} from '../../../utils/Translator';
import ResourceRequester from '../../../services/ResourceRequester';
import snackbarStore from '../../../stores/snackbarStore';
import userStore from '../../../stores/userStore';
import FormOverlay from '../../../containers/FormOverlay';
import MemoryFormStoreFactory from '../../../containers/Form/stores/memoryFormStoreFactory';
import {ERROR_CODE_PRE_VALIDATION_FAILED} from '../../../constants';
import AbstractFormToolbarAction from './AbstractFormToolbarAction';
import requestForPublishToolbarActionStyles from './requestForPublishToolbarAction.scss';

// A bundle adds its fields by extending this form. Without fields no overlay opens.
const REQUEST_FORM_KEY = 'workflow_transition_request_details';

// The save creates the request, so a published page is a draft again by the time it runs.
const PLACE_TO_TRANSITION = {
    draft: 'request_for_review_draft',
    published: 'request_for_review_draft',
    unpublished: 'request_for_review',
};

// The Requester rejects with the raw Response, whose body holds the text the server translated.
function readError(error: mixed): Promise<{body: ?Object, text: string}> {
    const fallback = translate('sulu_admin.form_save_server_error');

    if (!error || typeof (error: any).json !== 'function') {
        return Promise.resolve({body: undefined, text: fallback});
    }

    return (error: any).json().then(
        (body) => {
            const text = body?.detail || body?.title || body?.message;

            return {body, text: typeof text === 'string' && text ? text : fallback};
        },
        () => ({body: undefined, text: fallback})
    );
}

export default class RequestForPublishToolbarAction extends AbstractFormToolbarAction {
    @observable open: boolean = false;
    @observable requestId: ?string = undefined;
    @observable submitting: boolean = false;
    @observable errorMessage: ?string = undefined;
    @observable requestFormStore = MemoryFormStoreFactory.createFromFormKey(REQUEST_FORM_KEY);

    // The request the click just created and the next view that shows its content opens once. The create form is
    // replaced by the edit view before the overlay can open. Any other created request is never opened on its own.
    static requestIdToOpen: ?string = undefined;

    pendingRequestDisposer: () => void;
    formLoadDisposer: ?() => void = undefined;

    constructor(...args: Array<any>) {
        super(...args);

        // The create form navigates to the edit view after the save, so only a view that
        // loaded the content can tell that a request waits for its data.
        this.pendingRequestDisposer = reaction(
            () => this.pendingRequestId,
            this.handlePendingRequest,
            {fireImmediately: true}
        );
    }

    destroy() {
        this.pendingRequestDisposer();

        // A view that goes away before it opened the overlay leaves nobody to open it later.
        if (this.formLoadDisposer) {
            this.formLoadDisposer();
            RequestForPublishToolbarAction.requestIdToOpen = undefined;
        }
    }

    /**
     * Only the creator is asked for the data. Others see no banner, because a created request does not
     * lock the content.
     */
    @computed get pendingRequestId(): ?string {
        const data = this.resourceFormStore.data;

        // The key arrives with the loaded content, which mobx only tracks through keys().
        if (!keys(data).includes('activeWorkflowTransitionRequest')) {
            return undefined;
        }

        const request = data.activeWorkflowTransitionRequest;
        const userId = userStore.user?.id;

        if (!request || request.place !== 'created' || userId === undefined || userId === null) {
            return undefined;
        }

        if (!request.createdBy || String(request.createdBy.id) !== String(userId)) {
            return undefined;
        }

        return String(request.id);
    }

    getToolbarItemConfig() {
        const {
            disabled_condition: disabledCondition,
            visible_condition: visibleCondition,
        } = this.options;

        const visibleConditionFulfilled = !visibleCondition || jexl.evalSync(visibleCondition, this.conditionData);

        if (!visibleConditionFulfilled) {
            return;
        }

        const {data, dirty, id} = this.resourceFormStore;

        if (!id) {
            // Until its types are loaded, a form with a template picker looks like one without.
            if (this.resourceFormStore.typesLoading) {
                return;
            }

            // What the create form will save is unpublished.
            return this.buildItemConfig('unpublished', dirty, disabledCondition);
        }

        return this.buildItemConfig(data.workflowPlace, dirty, disabledCondition);
    }

    buildItemConfig(place: mixed, dirty: boolean, disabledCondition: mixed) {
        const transition = typeof place === 'string' ? PLACE_TO_TRANSITION[place] : undefined;

        if (!transition) {
            return;
        }

        const extraDisabled = disabledCondition ? jexl.evalSync(disabledCondition, this.conditionData) : false;

        return {
            label: translate('sulu_content.workflow_transition_request.request_for_publish_action'),
            // A published page without changes has nothing to send to review.
            disabled: (place === 'published' && !dirty) || extraDisabled,
            loading: this.resourceFormStore.saving,
            onClick: () => {
                this.handleClick(transition);
            },
            type: 'button',
        };
    }

    handleClick(transition: string) {
        if (this.resourceFormStore.saving) {
            return;
        }

        this.form.submitAndContinue({action: transition}, this.handleRequestCreated);
    }

    handleRequestCreated = (response: Object) => {
        const request = response?.activeWorkflowTransitionRequest;

        if (request?.place !== 'created') {
            return;
        }

        RequestForPublishToolbarAction.requestIdToOpen = String(request.id);

        // The save response is in the store before this runs, so a view that stays opens the overlay here. A create
        // form is replaced by the edit view, which finds the id to open.
        this.handlePendingRequest(this.pendingRequestId);
    };

    handlePendingRequest = (id: ?string) => {
        if (
            !id
            || id !== RequestForPublishToolbarAction.requestIdToOpen
            || this.open
            || this.submitting
        ) {
            return;
        }

        // Changes since the save mean the user went on, so the request is not opened later either.
        if (this.resourceFormStore.dirty) {
            RequestForPublishToolbarAction.requestIdToOpen = undefined;

            return;
        }

        // The create view is replaced by the edit view, which opens the overlay itself.
        if (this.router.route?.options?.editView) {
            return;
        }

        if (this.formLoadDisposer) {
            this.formLoadDisposer();
        }

        this.formLoadDisposer = when(
            () => !this.requestFormStore.loading,
            action(() => {
                this.formLoadDisposer = undefined;

                if (
                    this.pendingRequestId !== id
                    || id !== RequestForPublishToolbarAction.requestIdToOpen
                    || this.open
                ) {
                    return;
                }

                RequestForPublishToolbarAction.requestIdToOpen = undefined;

                if (this.resourceFormStore.dirty) {
                    return;
                }

                this.requestId = id;

                if (Object.keys(this.requestFormStore.schema).length === 0) {
                    this.submit({}, true);

                    return;
                }

                this.open = true;
            })
        );
    };

    @action submit(data: Object, withoutOverlay: boolean = false) {
        const id = this.requestId;

        if (this.submitting || !id) {
            return Promise.resolve();
        }

        this.submitting = true;
        this.errorMessage = undefined;

        return ResourceRequester.post('workflow_transition_requests', data, {id, action: 'submit'})
            .then(action(() => {
                this.submitting = false;
                this.open = false;
                this.requestId = undefined;
                this.resetRequestFormStore();
                // The request is open now and locks the content, which the reload shows.
                this.resourceFormStore.resourceStore.reload();
            }))
            .catch((error) => readError(error).then(action(({body, text}) => {
                this.submitting = false;

                // The submit checks the pre-validators again, so the content can have turned red since
                // the save. The request stays created and the overlay of the form lists the checks.
                if (error?.status === 422 && body?.code === ERROR_CODE_PRE_VALIDATION_FAILED) {
                    this.closeRequest();
                    this.form.handleTransitionError(body);

                    return;
                }

                // The request left created or a newer click deleted it, so another confirm would fail the same way.
                if (error?.status === 409 || error?.status === 404) {
                    this.closeRequest();
                    this.resourceFormStore.resourceStore.reload();
                    snackbarStore.add({
                        text: error.status === 404
                            ? translate('sulu_content.workflow_transition_request.request_replaced')
                            : text,
                        type: 'error',
                    }, 4000);

                    return;
                }

                if (withoutOverlay) {
                    this.requestId = undefined;
                    snackbarStore.add({text, type: 'error'}, 4000);

                    return;
                }

                // The overlay stays open with its values, so the user can fix them and send again.
                this.errorMessage = text;
            })));
    }

    @action closeRequest() {
        this.open = false;
        this.requestId = undefined;
        this.errorMessage = undefined;
        this.resetRequestFormStore();
    }

    @action resetRequestFormStore() {
        this.requestFormStore = MemoryFormStoreFactory.createFromFormKey(REQUEST_FORM_KEY);
    }

    handleConfirm = () => {
        return this.submit(toJS(this.requestFormStore.data));
    };

    @action handleErrorMessageClose = () => {
        this.errorMessage = undefined;
    };

    @action handleClose = () => {
        this.open = false;
        this.requestId = undefined;
        this.errorMessage = undefined;
        this.resetRequestFormStore();
    };

    getNode(index: ?number) {
        return (
            <FormOverlay
                confirmLoading={this.submitting}
                confirmText={translate('sulu_admin.confirm')}
                contentClassName={requestForPublishToolbarActionStyles.content}
                errorMessage={this.errorMessage}
                formStore={this.requestFormStore}
                key={`request-for-publish-${index ?? 0}`}
                onClose={this.handleClose}
                onConfirm={this.handleConfirm}
                onErrorMessageClose={this.handleErrorMessageClose}
                open={this.open}
                title={translate('sulu_content.workflow_transition_request.request_for_publish')}
            />
        );
    }
}
