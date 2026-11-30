// @flow
import React from 'react';
import {action, computed, observable} from 'mobx';
import jexl from 'jexl';
import {translate} from '../../../utils/Translator';
import ResourceRequester from '../../../services/ResourceRequester';
import userStore from '../../../stores/userStore';
import WorkflowTransitionRequestReviewOverlay from '../components/WorkflowTransitionRequestReviewOverlay';
import AbstractFormToolbarAction from './AbstractFormToolbarAction';
import type {ApprovalStatus} from '../components/types';

export default class ReviewWorkflowTransitionRequestToolbarAction extends AbstractFormToolbarAction {
    @observable open: boolean = false;

    /** The server's answer, carried on the request: articles and snippets have no `_permissions`. */
    @computed get permissions(): {[string]: boolean} {
        return this.resourceFormStore.data.activeWorkflowTransitionRequest?.permissions || {};
    }

    /** Deciding takes `review` and somebody else's request; the overlay is open to editors for the retry. */
    @computed get canAct(): boolean {
        if (!this.permissions.review) {
            return false;
        }

        const creatorId = this.resourceFormStore.data.activeWorkflowTransitionRequest?.createdBy?.id;

        return String(creatorId) !== String(userStore.user?.id);
    }

    /** One answer for both publish buttons: `live` publishes whenever, `edit` only an approved request. */
    @computed get canPublish(): boolean {
        return !!this.permissions.publish;
    }

    /** Re-running a failed check is how the content gets fixed, so it takes the edit permission. */
    @computed get canRetry(): boolean {
        return !!this.permissions.retry;
    }

    @computed get userDecision(): ?ApprovalStatus {
        const userId = userStore.user?.id;
        if (userId === undefined || userId === null) {
            return undefined;
        }

        const approvals = this.resourceFormStore.data.activeWorkflowTransitionRequest?.approvals || [];
        // A deleted reviewer leaves the row without a user, which must not match a missing one.
        const ownRow = approvals.find(
            (approval) => approval.reviewer && String(approval.reviewer.id) === String(userId)
        );

        return ownRow ? ownRow.status : undefined;
    }

    /** Resolving the request is the whole point of the lock, so this action survives it. */
    get enabledWhileLocked(): boolean {
        return true;
    }

    @action handleOpen = () => {
        this.open = true;
    };

    @action handleClose = () => {
        this.open = false;
    };

    handleApprove = async(comment: ?string) => {
        const request = this.resourceFormStore.data.activeWorkflowTransitionRequest;
        if (!request) {
            return;
        }

        await ResourceRequester.post(
            'workflow_transition_requests',
            {comment: comment || null},
            {id: request.id, action: 'approve'}
        );
        // The decision is stored on the request, which the form only sees through the resource.
        this.resourceFormStore.resourceStore.reload();
    };

    handleReject = async(comment: string) => {
        const request = this.resourceFormStore.data.activeWorkflowTransitionRequest;
        if (!request) {
            return;
        }

        await ResourceRequester.post(
            'workflow_transition_requests',
            {comment},
            {id: request.id, action: 'reject'}
        );
        this.resourceFormStore.resourceStore.reload();
    };

    handleAction = async(key: string) => {
        const request = this.resourceFormStore.data.activeWorkflowTransitionRequest;
        if (!request) {
            return;
        }

        await ResourceRequester.post(
            'workflow_transition_requests',
            {},
            {id: request.id, action: key}
        );
        this.resourceFormStore.resourceStore.reload();
    };

    handleRetry = async(validatorKey: string) => {
        const request = this.resourceFormStore.data.activeWorkflowTransitionRequest;
        if (!request) {
            return;
        }

        await ResourceRequester.post(
            'workflow_transition_requests',
            {},
            {id: request.id, action: 'retry', validator: validatorKey}
        );
        this.resourceFormStore.resourceStore.reload();
    };

    handlePublish = () => {
        this.handleClose();
        this.form.trigger('publish');
    };

    getNode(index: ?number) {
        const request = this.resourceFormStore.data.activeWorkflowTransitionRequest;
        if (!request) {
            return null;
        }

        return (
            <WorkflowTransitionRequestReviewOverlay
                canAct={this.canAct}
                canPublish={this.canPublish}
                canRetry={this.canRetry}
                key={`workflow-transition-request-review-${index ?? 0}`}
                onAction={this.handleAction}
                onApprove={this.handleApprove}
                onClose={this.handleClose}
                onPublish={this.handlePublish}
                onReject={this.handleReject}
                onRetry={this.handleRetry}
                open={this.open}
                request={request}
                userDecision={this.userDecision}
            />
        );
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

        const request = this.resourceFormStore.data.activeWorkflowTransitionRequest;

        // A created request waits for the requester's data, so there is nothing to decide yet.
        if (!request || request.place === 'created') {
            return;
        }

        const disabled = disabledCondition ? jexl.evalSync(disabledCondition, this.conditionData) : false;

        return {
            // A crowded toolbar drops the labels and keeps only icons, which left this button empty.
            icon: 'su-list-check',
            label: translate('sulu_content.workflow_transition_request.review_action'),
            disabled,
            onClick: this.handleOpen,
            type: 'button',
        };
    }
}
