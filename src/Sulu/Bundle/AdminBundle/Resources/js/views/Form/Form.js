// @flow
import React from 'react';
import {action, computed, toJS, observable, isArrayLike} from 'mobx';
import {observer} from 'mobx-react';
import equals from 'fast-deep-equal';
import log from 'loglevel';
import Dialog from '../../components/Dialog';
import {ERROR_CODE_PRE_VALIDATION_FAILED} from '../../constants';
import PublishIndicator from '../../components/PublishIndicator';
import {default as FormContainer, ResourceFormStore, resourceFormStoreFactory} from '../../containers/Form';
import {withToolbar} from '../../containers/Toolbar';
import ResourceStore from '../../stores/ResourceStore';
import CollaborationStore from '../../stores/CollaborationStore';
import getWorkflowDots from '../../utils/getWorkflowDots';
import {translate} from '../../utils/Translator';
import {Route} from '../../services/Router';
import ResourceRequester from '../../services/ResourceRequester';
import PreValidationOverlay from './components/PreValidationOverlay';
import WorkflowTransitionRequestTimeline from './components/WorkflowTransitionRequestTimeline';
import formToolbarActionRegistry from './registries/formToolbarActionRegistry';
import AbstractFormToolbarAction from './toolbarActions/AbstractFormToolbarAction';
import formStyles from './form.scss';
import type {PreValidationResult} from './components/types';
import type {ToolbarErrorType} from '../../containers/Toolbar/types';
import type {AttributeMap, UpdateRouteMethod} from '../../services/Router/types';
import type {ViewProps} from '../../containers/ViewRenderer';
import type {IObservableValue} from 'mobx/lib/mobx';
import type {ElementRef} from 'react';

type Props = {
    ...ViewProps,
    locales: Array<string>,
    resourceStore: ResourceStore,
    title?: string,
};

const FORM_STORE_UPDATE_ROUTE_HOOK_PRIORITY = 2048;

const HAS_CHANGED_ERROR_CODE = 1102;

@observer
class Form extends React.Component<Props> {
    resourceStore: ResourceStore;
    resourceFormStore: ResourceFormStore;
    collaborationStore: ?CollaborationStore;
    form: ?ElementRef<typeof FormContainer>;
    @observable errors: Array<ToolbarErrorType> = [];
    @observable warnings: Array<ToolbarErrorType> = [];
    @observable preValidationResults: Array<PreValidationResult> = [];
    showSuccess: IObservableValue<boolean> = observable.box(false);
    @observable toolbarActions: Array<AbstractFormToolbarAction> = [];
    @observable showDirtyWarning: boolean = false;
    @observable showHasChangedWarning: boolean = false;
    postponedSaveOptions: Object;
    postponedSaveContinuation: ?(response: Object) => mixed;
    submitContinuation: ?(response: Object) => mixed;
    navigateAfterPreValidation: ?() => void;
    postponedUpdateRouteMethod: ?UpdateRouteMethod;
    postponedRoute: ?Route;
    postponedRouteAttributes: ?AttributeMap;
    checkFormStoreDirtyStateBeforeNavigationDisposer: () => void;

    @computed get hasOwnResourceStore() {
        const {resourceStore} = this.props;

        return this.resourceKey && resourceStore.resourceKey !== this.resourceKey;
    }

    @computed.struct get locales() {
        const {
            locales: propsLocales,
            route: {
                options: {
                    locales: routeLocales,
                },
            },
        } = this.props;

        return routeLocales ? routeLocales : propsLocales;
    }

    @computed get id() {
        const {
            router: {
                attributes: {
                    id,
                },
            },
        } = this.props;

        if (id !== undefined && typeof id !== 'string' && typeof id !== 'number') {
            throw new Error('The "id" router attribute must be a string or a number if given!');
        }

        return id;
    }

    @computed get resourceKey() {
        const {
            route: {
                options: {
                    resourceKey,
                },
            },
        } = this.props;

        return resourceKey;
    }

    @computed get formKey() {
        const {
            route: {
                options: {
                    formKey,
                },
            },
        } = this.props;

        if (!formKey) {
            throw new Error('The route does not define the mandatory "formKey" option');
        }

        return formKey;
    }

    @computed get formStoreOptions() {
        const {
            attributes,
            route: {
                options: {
                    requestParameters = {},
                    routerAttributesToFormRequest = {},
                },
            },
        } = this.props.router;

        const formStoreOptions = requestParameters ? requestParameters : {};
        Object.keys(toJS(routerAttributesToFormRequest)).forEach((key) => {
            const formOptionKey = routerAttributesToFormRequest[key];
            const attributeName = isNaN(key) ? key : toJS(routerAttributesToFormRequest[key]);

            formStoreOptions[formOptionKey] = attributes[attributeName];
        });

        return formStoreOptions;
    }

    @computed get metadataOptions() {
        const {
            attributes,
            route: {
                options: {
                    routerAttributesToFormMetadata = {},
                    metadataRequestParameters = {},
                },
            },
        } = this.props.router;

        const metadataOptions = {...metadataRequestParameters};

        Object.keys(toJS(routerAttributesToFormMetadata)).forEach((key) => {
            const listOptionKey = routerAttributesToFormMetadata[key];
            const attributeName = isNaN(key) ? key : toJS(routerAttributesToFormMetadata[key]);

            metadataOptions[listOptionKey] = attributes[attributeName];
        });

        return metadataOptions;
    }

    constructor(props: Props) {
        super(props);

        const {router} = this.props;

        this.createResourceFormStore();
        this.createCollaborationStore();

        this.checkFormStoreDirtyStateBeforeNavigationDisposer = router.addUpdateRouteHook(
            this.checkFormStoreDirtyStateBeforeNavigation,
            FORM_STORE_UPDATE_ROUTE_HOOK_PRIORITY
        );
    }

    createResourceFormStore = () => {
        const {resourceStore, router} = this.props;
        const {
            route: {
                options: {
                    idQueryParameter,
                },
            },
        } = router;

        if (!resourceStore) {
            throw new Error(
                'The view "Form" needs a resourceStore to work properly.'
                + 'Did you maybe forget to make this view a child of a "ResourceTabs" view?'
            );
        }

        if (this.hasOwnResourceStore) {
            let locale = resourceStore.locale;
            if (!locale && this.locales) {
                locale = observable.box();
            }

            if (idQueryParameter) {
                this.resourceStore = new ResourceStore(
                    this.resourceKey,
                    this.id,
                    {locale},
                    this.formStoreOptions,
                    idQueryParameter
                );
            } else {
                this.resourceStore = new ResourceStore(this.resourceKey, this.id, {locale}, this.formStoreOptions);
            }
        } else {
            this.resourceStore = resourceStore;
        }

        this.resourceFormStore = resourceFormStoreFactory.createFromResourceStore(
            this.resourceStore,
            this.formKey,
            this.formStoreOptions,
            this.metadataOptions
        );

        if (this.resourceStore.locale) {
            router.bind('locale', this.resourceStore.locale);
        }
    };

    createCollaborationStore = () => {
        if (this.resourceKey && this.id) {
            this.collaborationStore = new CollaborationStore(this.resourceKey, this.id);
        }
    };

    @action checkFormStoreDirtyStateBeforeNavigation = (
        route: ?Route,
        attributes: ?AttributeMap,
        updateRouteMethod: ?UpdateRouteMethod
    ) => {
        if (!this.resourceFormStore.dirty) {
            return true;
        }

        const {route: viewRoute, router} = this.props;
        if (router.route !== viewRoute) {
            // If the route of this view does not match the currently active route anymore, then another view has
            // already been loaded, and the warning does not need to be shown anymore. This happens e.g. when this view
            // navigates to a Tab view, which will in turn do a redirect.
            return true;
        }

        if (
            this.showDirtyWarning === true
            && this.postponedRoute === route
            && equals(this.postponedRouteAttributes, attributes)
            && this.postponedUpdateRouteMethod === updateRouteMethod
        ) {
            // If the warning has already been displayed for the exact same route and attributes we can assume that the
            // confirm button in the warning has been clicked, since it calls the same routing action again.
            return true;
        }

        if (!route && !attributes && !updateRouteMethod) {
            // If none of these attributes are set the call comes because the user wants to close the window
            return false;
        }

        this.showDirtyWarning = true;
        this.postponedUpdateRouteMethod = updateRouteMethod;
        this.postponedRoute = route;
        this.postponedRouteAttributes = attributes;

        return false;
    };

    @action componentDidMount() {
        const {resourceStore: parentResourceStore, router} = this.props;
        const {
            route: {
                options: {
                    toolbarActions: rawToolbarActions,
                },
            },
        } = router;

        if (!isArrayLike(rawToolbarActions)) {
            throw new Error('The view "Form" needs some defined toolbarActions to work properly!');
        }

        const toolbarActions = toJS(rawToolbarActions);

        toolbarActions.forEach((toolbarAction) => {
            if (typeof toolbarAction !== 'object') {
                throw new Error(
                    'The value of a toolbarAction entry must be an object, but ' + typeof toolbarAction + ' was given!'
                );
            }
        });

        this.toolbarActions = toolbarActions
            .map((toolbarAction): AbstractFormToolbarAction => new (formToolbarActionRegistry.get(toolbarAction.type))(
                this.resourceFormStore,
                this,
                router,
                this.locales,
                toolbarAction.options,
                parentResourceStore
            ));
    }

    componentDidUpdate(prevProps: Props) {
        if (!equals(this.props.locales, prevProps.locales)) {
            this.toolbarActions.forEach((toolbarAction) => {
                toolbarAction.setLocales(this.locales);
            });
        }
    }

    componentWillUnmount() {
        this.checkFormStoreDirtyStateBeforeNavigationDisposer();

        this.resourceFormStore.destroy();

        if (this.collaborationStore) {
            this.collaborationStore.destroy();
        }

        if (this.hasOwnResourceStore) {
            this.resourceStore.destroy();
        }

        this.toolbarActions.forEach((toolbarAction) => toolbarAction.destroy());
    }

    @action handleWarningCloseClick = () => {
        this.warnings.pop();
    };

    @action showSuccessSnackbar = () => {
        this.showSuccess.set(true);
    };

    @action submit = (options: ?string | {[string]: any}) => {
        if (typeof options === 'string') {
            log.warn(
                'Passing a string to the "submit" method is deprecated since 2.2 and will be removed. ' +
                'Pass an object with an "action" property instead.'
            );
        }

        if (!this.form) {
            throw new Error('The form ref has not been set! This should not happen and is likely a bug.');
        }
        this.form.submit(options);
    };

    /**
     * Submits the form through its validation and runs the continuation after the save, also after a forced one.
     */
    submitAndContinue = (options: {[string]: any}, continuation: (response: Object) => mixed) => {
        if (!this.form) {
            throw new Error('The form ref has not been set! This should not happen and is likely a bug.');
        }

        this.submitContinuation = continuation;

        try {
            return this.form.submit(options);
        } finally {
            // An invalid form never reaches handleSubmit, so the continuation must not wait for the next save.
            this.submitContinuation = undefined;
        }
    };

    handleSubmit = (options: ?string | {[string]: any}) => {
        if (typeof options === 'string') {
            log.warn(
                'Passing a string to the "submit" method is deprecated since 2.2 and will be removed. ' +
                'Pass an object with an "action" property instead.'
            );

            options = {action: options};
        }

        const continuation = this.submitContinuation;
        this.submitContinuation = undefined;

        return this.save(options, continuation);
    };

    handleSuccess = () => {
        this.showSuccessSnackbar();
    };

    save = (options: Object, continuation: ?(response: Object) => mixed) => {
        const {resourceStore, router} = this.props;

        const {
            attributes,
            route: {
                options: {
                    editView,
                    routerAttributesToEditView,
                },
            },
        } = router;

        if (editView) {
            resourceStore.destroy();
        }

        const saveOptions = {...options};

        const editViewParameters = {};

        if (routerAttributesToEditView) {
            Object.keys(toJS(routerAttributesToEditView)).forEach((key) => {
                const formOptionKey = routerAttributesToEditView[key];
                const attributeName = isNaN(key) ? key : routerAttributesToEditView[key];

                editViewParameters[formOptionKey] = attributes[attributeName];
            });
        }

        return this.resourceFormStore.save(saveOptions)
            .then((response) => {
                this.showSuccessSnackbar();
                this.clearErrors();

                const navigateToEditView = editView
                    ? () => router.navigate(
                        editView,
                        {
                            id: resourceStore.id,
                            locale: resourceStore.locale,
                            ...editViewParameters,
                        }
                    )
                    : undefined;

                if (!continuation) {
                    navigateToEditView?.();

                    return response;
                }

                return Promise.resolve(continuation(response)).then(() => {
                    // The form is gone after the navigation, so a refusal the continuation reports to it
                    // must be read first.
                    if (navigateToEditView && this.preValidationResults.length > 0) {
                        this.navigateAfterPreValidation = navigateToEditView;
                    } else if (this.errors.length === 0) {
                        navigateToEditView?.();
                    }

                    return response;
                });
            })
            .catch(action((error) => {
                if (error.code === HAS_CHANGED_ERROR_CODE) {
                    this.showHasChangedWarning = true;
                    this.postponedSaveOptions = options;
                    this.postponedSaveContinuation = continuation;

                    return;
                }

                this.handleTransitionError(error);

                // A refused request turned the create into an edit, so the view follows once the
                // overlay is closed: the tabs it asks to fill are on the edit form.
                if (editView && resourceStore.id && error.code === ERROR_CODE_PRE_VALIDATION_FAILED) {
                    this.navigateAfterPreValidation = () => router.navigate(
                        editView,
                        {
                            id: resourceStore.id,
                            locale: resourceStore.locale,
                            ...editViewParameters,
                        }
                    );
                }
            }));
    };

    // A transition on locked content carries no form: the workflow refuses a write while a review
    // is open, so what goes live is what the reviewers saw.
    trigger = (transition: string) => {
        const {id, locale, options, resourceKey} = this.resourceFormStore;

        return ResourceRequester.post(resourceKey, undefined, {...options, action: transition, id, locale})
            .then(action((response) => {
                this.resourceFormStore.changeMultiple(response, {isServerValue: true});
                this.resourceFormStore.dirty = false;
                this.showSuccessSnackbar();
                this.clearErrors();

                return response;
            }))
            .catch((error) => {
                // The Requester rejects with the raw response, whose body carries the code and the checks.
                if (error && typeof error.json === 'function') {
                    return error.json().then(this.handleTransitionError, () => this.handleTransitionError({}));
                }

                return this.handleTransitionError(error);
            });
    };

    @action showPreValidationResults = (preValidationResults: Array<PreValidationResult>) => {
        this.preValidationResults = preValidationResults;
    };

    handleTransitionError = action((error: Object) => {
        const {resourceStore} = this.props;

        // Every pre-validator travels as its own row, so the overlay lists them instead of one
        // snackbar line.
        if (error.code === ERROR_CODE_PRE_VALIDATION_FAILED && error.preValidationResults) {
            this.showPreValidationResults(error.preValidationResults);

            // A create has to take over the id the error carries, or the retry posts the
            // same content again and creates a second resource.
            if (!resourceStore.id && error.id) {
                resourceStore.set('id', error.id);
            }

            // The content is written before the transition is applied, so the store has to catch
            // up: a stale `_hash` trips the has-changed dialog on the next save. A no-op without an id.
            resourceStore.reload();

            // What the author typed is on the server, so leaving the form dirty would ask them to
            // discard stored changes.
            this.resourceFormStore.dirty = false;

            return;
        }

        if (Array.isArray(error.violations)) {
            // a transition does not save through the store, so the store learns about the errors here
            this.resourceFormStore.setServerErrors(error.violations);

            // the messages are shown at their fields, so the toolbar only gets the ones without a field
            const formMessages = error.violations.filter(({propertyPath}) => !propertyPath).map(({title}) => title);
            this.errors.push(
                ...(formMessages.length ? formMessages : [translate('sulu_admin.form_contains_invalid_values')])
            );

            return;
        }

        this.errors.push(error.detail || error.title || translate('sulu_admin.form_save_server_error'));
    });

    navigateBack = () => {
        const {router} = this.props;
        const {
            attributes,
            route: {
                options: {
                    backView,
                    routerAttributesToBackView,
                },
            },
        } = router;

        if (!backView) {
            return;
        }

        const backViewParameters = {};

        if (routerAttributesToBackView) {
            Object.keys(toJS(routerAttributesToBackView)).forEach((key) => {
                const formOptionKey = routerAttributesToBackView[key];
                const attributeName = isNaN(key) ? key : routerAttributesToBackView[key];

                backViewParameters[formOptionKey] = attributes[attributeName];
            });
        }

        if (this.resourceStore.locale) {
            backViewParameters.locale = this.resourceStore.locale.get();
        }

        router.restore(backView, backViewParameters);
    };

    handleError = () => {
        this.errors.push(translate('sulu_admin.form_contains_invalid_values'));
    };

    @action handlePreValidationClose = () => {
        this.preValidationResults = [];

        const navigate = this.navigateAfterPreValidation;
        this.navigateAfterPreValidation = undefined;
        navigate?.();
    };

    @action clearErrors = () => {
        this.errors.splice(0, this.errors.length);
    };

    handleMissingTypeCancel = () => {
        this.navigateBack();
    };

    @action handleDirtyWarningCancelClick = () => {
        this.showDirtyWarning = false;
        this.postponedUpdateRouteMethod = undefined;
        this.postponedRoute = undefined;
        this.postponedRouteAttributes = undefined;
    };

    @action handleDirtyWarningConfirmClick = () => {
        if (!this.postponedUpdateRouteMethod || !this.postponedRoute || !this.postponedRouteAttributes) {
            throw new Error('Some routing information is missing. This should not happen and is likely a bug.');
        }

        this.postponedUpdateRouteMethod(this.postponedRoute.name, this.postponedRouteAttributes);
        this.postponedUpdateRouteMethod = undefined;
        this.postponedRoute = undefined;
        this.postponedRouteAttributes = undefined;
        this.showDirtyWarning = false;
    };

    @action handleHasChangedWarningCancelClick = () => {
        this.showHasChangedWarning = false;
        this.postponedSaveOptions = undefined;
        this.postponedSaveContinuation = undefined;
    };

    @action handleHasChangedWarningConfirmClick = () => {
        this.save({...this.postponedSaveOptions, force: true}, this.postponedSaveContinuation);
        this.showHasChangedWarning = false;
        this.postponedSaveOptions = undefined;
        this.postponedSaveContinuation = undefined;
    };

    setFormRef = (form: ?ElementRef<typeof FormContainer>) => {
        this.form = form;
    };

    handleWorkflowTransitionRequestCancel = () => {
        const cancelTransition = this.resourceFormStore.data.workflowPlace === 'review_draft'
            ? 'cancel_review_draft'
            : 'cancel_review';

        this.trigger(cancelTransition);
    };

    render() {
        const {
            route: {
                options: {
                    titleVisible = false,
                },
            },
            router,
            title,
        } = this.props;

        return (
            <div className={formStyles.form}>
                {titleVisible && title && <h1>{title}</h1>}
                <FormContainer
                    locales={this.locales}
                    onError={this.handleError}
                    onMissingTypeCancel={this.handleMissingTypeCancel}
                    onSubmit={this.handleSubmit}
                    onSuccess={this.handleSuccess}
                    ref={this.setFormRef}
                    router={router}
                    store={this.resourceFormStore}
                />
                {this.toolbarActions.map((toolbarAction, index) => toolbarAction.getNode(index))}
                <Dialog
                    cancelText={translate('sulu_admin.cancel')}
                    confirmText={translate('sulu_admin.confirm')}
                    onCancel={this.handleDirtyWarningCancelClick}
                    onConfirm={this.handleDirtyWarningConfirmClick}
                    open={this.showDirtyWarning}
                    title={translate('sulu_admin.dirty_warning_dialog_title')}
                >
                    {translate('sulu_admin.dirty_warning_dialog_text')}
                </Dialog>
                <Dialog
                    cancelText={translate('sulu_admin.cancel')}
                    confirmText={translate('sulu_admin.confirm')}
                    onCancel={this.handleHasChangedWarningCancelClick}
                    onConfirm={this.handleHasChangedWarningConfirmClick}
                    open={this.showHasChangedWarning}
                    title={translate('sulu_admin.has_changed_warning_dialog_title')}
                >
                    {translate('sulu_admin.has_changed_warning_dialog_text')}
                </Dialog>
                <PreValidationOverlay
                    onClose={this.handlePreValidationClose}
                    open={this.preValidationResults.length > 0}
                    results={this.preValidationResults}
                />
            </div>
        );
    }
}

export default withToolbar(Form, function() {
    const {router} = this.props;
    const {
        route: {
            options: {
                backView,
            },
        },
    } = router;
    const {errors, resourceStore, showSuccess} = this;

    const backButton = backView
        ? {
            onClick: this.navigateBack,
        }
        : undefined;
    const locale = this.locales
        ? {
            value: resourceStore.locale.get(),
            onChange: (locale) => {
                router.navigate(router.route.name, {...router.attributes, locale});
            },
            options: this.locales.map((locale) => ({
                value: locale,
                label: locale,
            })),
        }
        : undefined;

    const items = this.toolbarActions
        .map((toolbarAction) => toolbarAction.getLockAwareToolbarItemConfig())
        .filter((item) => item != null);

    const icons = [];
    const formData = this.resourceFormStore.data;

    if (formData.hasOwnProperty('publishedState') || formData.hasOwnProperty('published')
        || formData.hasOwnProperty('workflowPlace')
    ) {
        const {publishedState, published, workflowPlace} = formData;
        const activeWorkflowTransitionRequest = formData.activeWorkflowTransitionRequest;

        const indicator = (
            <PublishIndicator
                {...getWorkflowDots(
                    workflowPlace,
                    publishedState === undefined ? false : !publishedState,
                    published === undefined ? false : !!published
                )}
            />
        );

        icons.push(
            activeWorkflowTransitionRequest
                ? (
                    <WorkflowTransitionRequestTimeline
                        key="publish"
                        request={activeWorkflowTransitionRequest}
                    >
                        {indicator}
                    </WorkflowTransitionRequestTimeline>
                )
                : React.cloneElement(indicator, {key: 'publish'})
        );
    }

    const warnings = [];
    if (this.collaborationStore && this.collaborationStore.collaborations.length > 0) {
        warnings.push([
            translate('sulu_admin.form_used_by'),
            this.collaborationStore.collaborations.map((collaboration) => collaboration.fullName).join(', '),
        ].join(' '));
    }
    warnings.push(...this.warnings);

    if (this.resourceFormStore.locked) {
        const activeWorkflowTransitionRequest = formData.activeWorkflowTransitionRequest;
        const status = activeWorkflowTransitionRequest && activeWorkflowTransitionRequest.status;

        const statusMessage = activeWorkflowTransitionRequest?.statusMessage;
        let message;
        if (statusMessage) {
            message = translate(statusMessage.message, statusMessage.parameters);
        } else if (status === 'approved') {
            message = translate('sulu_content.workflow_transition_request.banner_approved');
        } else {
            message = translate('sulu_content.workflow_transition_request.banner_pending');
        }

        // Cancelling takes the edit permission, which the request answers for content without
        // object security.
        const canCancel = !!activeWorkflowTransitionRequest?.permissions?.cancel;

        warnings.push({
            actions: canCancel
                ? [{
                    label: translate('sulu_content.workflow_transition_request.cancel_request_action'),
                    onClick: this.handleWorkflowTransitionRequestCancel,
                }]
                : [],
            message,
            title: translate(status === 'approved'
                ? 'sulu_content.workflow_transition_request.banner_title_approved'
                : 'sulu_content.workflow_transition_request.banner_title'),
        });
    }

    // Only the last warning renders and closing pops from this.warnings, so the close action goes
    // once another source appended one.
    const displayedWarningClosable = this.warnings.length > 0
        && warnings[warnings.length - 1] === this.warnings[this.warnings.length - 1];

    return {
        backButton,
        errors,
        locale,
        items,
        icons,
        showSuccess,
        warnings,
        onWarningCloseClick: displayedWarningClosable ? this.handleWarningCloseClick : undefined,
    };
});
