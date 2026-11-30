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
import AbstractFormToolbarAction from './AbstractFormToolbarAction';

// A bundle adds its fields by extending this form. Without fields no overlay opens.
const REQUEST_FORM_KEY = 'workflow_transition_request_details';

// The save creates the request, so a published page is a draft again by the time it runs.
const PLACE_TO_TRANSITION = {
    draft: 'request_for_review_draft',
    published: 'request_for_review_draft',
    unpublished: 'request_for_review',
};

// The Requester rejects with the raw Response, whose body holds the text the server translated.
function readErrorText(error: mixed): Promise<string> {
    const fallback = translate('sulu_admin.form_save_server_error');

    if (!error || typeof (error: any).json !== 'function') {
        return Promise.resolve(fallback);
    }

    return (error: any).json().then(
        (data) => {
            const text = data?.detail || data?.title || data?.message;

            return typeof text === 'string' && text ? text : fallback;
        },
        () => fallback
    );
}

export default class RequestForPublishToolbarAction extends AbstractFormToolbarAction {
    @observable open: boolean = false;
    @observable requestId: ?string = undefined;
    @observable finalizing: boolean = false;
    @observable errorMessage: ?string = undefined;
    @observable requestFormStore = MemoryFormStoreFactory.createFromFormKey(REQUEST_FORM_KEY);

    // Closing the overlay leaves the request created, so the reload that follows must not open it again.
    dismissedRequestId: ?string = undefined;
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

        if (this.formLoadDisposer) {
            this.formLoadDisposer();
        }
    }

    /** Only the creator is asked for the data, others see the request as pending in the banner. */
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
            templates,
            visible_condition: visibleCondition,
        } = this.options;

        const visibleConditionFulfilled = !visibleCondition || jexl.evalSync(visibleCondition, this.conditionData);

        if (!visibleConditionFulfilled) {
            return;
        }

        const {data, dirty, id} = this.resourceFormStore;

        if (!id) {
            // Nothing is saved yet, so the picked template answers, against the list the action carries.
            if (!Array.isArray(templates) || !templates.includes(data.template)) {
                return;
            }

            // What the create form will save is unpublished.
            return this.buildItemConfig('unpublished', dirty, disabledCondition);
        }

        // Saved content carries the answer, normalized off the template it was saved with.
        if (!data.workflowTransitionRequestEnabled) {
            return;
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
            label: translate('sulu_content.workflow_transition_request.request_for_publish'),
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
        // A second click while the first save runs would create a second request.
        if (this.resourceFormStore.saving) {
            return;
        }

        // The save creates the request. The overlay follows from the saved content, which also
        // covers the create form that navigates to the edit view.
        this.form.submit({action: transition});
    }

    handlePendingRequest = (id: ?string) => {
        if (!id || id === this.dismissedRequestId || this.open || this.finalizing) {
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

                if (this.pendingRequestId !== id || id === this.dismissedRequestId || this.open) {
                    return;
                }

                this.requestId = id;

                if (Object.keys(this.requestFormStore.schema).length === 0) {
                    this.finalize({}, true);

                    return;
                }

                this.open = true;
            })
        );
    };

    @action finalize(data: Object, withoutOverlay: boolean = false) {
        const id = this.requestId;

        if (this.finalizing || !id) {
            return Promise.resolve();
        }

        this.finalizing = true;
        this.errorMessage = undefined;

        return ResourceRequester.post('workflow_transition_requests', data, {id, action: 'finalize'})
            .then(action(() => {
                this.finalizing = false;
                this.open = false;
                this.requestId = undefined;
                this.dismissedRequestId = id;
                this.resetRequestFormStore();
                // The banner reads the request from the content, which still says created.
                this.resourceFormStore.resourceStore.reload();
            }))
            .catch((error) => readErrorText(error).then(action((text) => {
                this.finalizing = false;

                // The request left created in the meantime, so another confirm would fail the same way.
                if (error?.status === 409 && !withoutOverlay) {
                    this.open = false;
                    this.requestId = undefined;
                    this.dismissedRequestId = id;
                    this.resetRequestFormStore();
                    this.resourceFormStore.resourceStore.reload();
                    snackbarStore.add({text, type: 'error'}, 4000);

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

    @action resetRequestFormStore() {
        this.requestFormStore = MemoryFormStoreFactory.createFromFormKey(REQUEST_FORM_KEY);
    }

    handleConfirm = () => {
        return this.finalize(toJS(this.requestFormStore.data));
    };

    @action handleErrorMessageClose = () => {
        this.errorMessage = undefined;
    };

    @action handleClose = () => {
        this.dismissedRequestId = this.requestId;
        this.open = false;
        this.requestId = undefined;
        this.errorMessage = undefined;
        this.resetRequestFormStore();
        // The request stays created and locks the content, so the form has to show that state.
        this.resourceFormStore.resourceStore.reload();
    };

    getNode(index: ?number) {
        return (
            <FormOverlay
                confirmLoading={this.finalizing}
                confirmText={translate('sulu_admin.confirm')}
                errorMessage={this.errorMessage}
                formStore={this.requestFormStore}
                key={`request-for-publish-${index ?? 0}`}
                onClose={this.handleClose}
                onConfirm={this.handleConfirm}
                onErrorMessageClose={this.handleErrorMessageClose}
                open={this.open}
                size="small"
                title={translate('sulu_content.workflow_transition_request.request_for_publish')}
            />
        );
    }
}
