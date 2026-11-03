// @flow
import React from 'react';
import classNames from 'classnames';
import {action, computed, observable} from 'mobx';
import {observer} from 'mobx-react';
import Overlay from '../../components/Overlay';
import Snackbar from '../../components/Snackbar';
import {translate} from '../../utils';
import Form from '../Form';
import Router from '../../services/Router';
import formOverlayStyles from './formOverlay.scss';
import type {FormStoreInterface} from '../Form/types';
import type {ResourceFormStore} from '../Form';
import type {Size} from '../../components/Overlay/types';
import type {ElementRef} from 'react';

type Props = {|
    confirmDisabled: boolean,
    confirmLoading: boolean,
    confirmText: string,
    /** Styles the box around the form, for example to set a width the sizes of the overlay do not offer. */
    contentClassName?: string,
    /** An error of the caller's own confirm step, shown above the fields while the overlay stays open. */
    errorMessage?: ?string,
    formStore: FormStoreInterface | ResourceFormStore,
    locales?: ?Array<string>,
    onClose: () => void,
    onConfirm: () => mixed,
    onErrorMessageClose?: () => void,
    onFieldFinish?: (dataPath: string, schemaPath: string) => void,
    open: boolean,
    router?: Router,
    size?: Size,
    title: string,
|};

@observer
class FormOverlay extends React.Component<Props> {
    static defaultProps = {
        confirmDisabled: false,
        confirmLoading: false,
    };

    formRef: ?ElementRef<typeof Form>;

    @observable formErrors: Array<string> = [];

    @computed get confirmLoading() {
        const {confirmLoading, formStore} = this.props;

        // disable confirm button while saving if formstore is instance of ResourceFormStore
        const formStoreSaving = (typeof formStore.saving === 'boolean') && formStore.saving;

        return confirmLoading || formStoreSaving;
    }

    @action componentDidUpdate(prevProps: Props) {
        const {errorMessage, open} = this.props;

        if (prevProps.open === false && open === true) {
            this.formErrors = [];
        }

        // The server text is the newer answer, so the older client lines must not stand beside it.
        if (!prevProps.errorMessage && errorMessage) {
            this.formErrors = [];
        }
    }

    handleOverlayConfirm = () => {
        if (!this.formRef) {
            throw new Error('The Form ref has not been set! This should not happen and is likely a bug.');
        }

        // calling formRef.submit() will trigger either handleFormSubmit() or handleFormError()
        this.formRef.submit();
    };

    handleFormSubmit = () => {
        const {
            formStore,
            onConfirm,
        } = this.props;

        // save data before calling onConfirm callback if formstore is instance of ResourceFormStore
        if (typeof formStore.save === 'function') {
            // $FlowFixMe
            formStore.save()
                .then(() => {
                    onConfirm();
                })
                .catch(action((error) => {
                    if (Array.isArray(error.violations)) {
                        // the messages are shown at their fields, so only the ones without a field are listed
                        const formMessages = error.violations
                            .filter(({propertyPath}) => !propertyPath)
                            .map(({title}) => title);
                        this.formErrors.push(
                            ...(formMessages.length
                                ? formMessages
                                : [translate('sulu_admin.form_contains_invalid_values')])
                        );

                        return;
                    }

                    this.formErrors.push(error.detail || error.title || translate('sulu_admin.form_save_server_error'));
                }));
        } else {
            onConfirm();
        }
    };

    handleFormError = () => {
        const {errorMessage, onErrorMessageClose} = this.props;

        // A new invalid submit outdates the server text of the one before.
        if (errorMessage && onErrorMessageClose) {
            onErrorMessageClose();
        }

        this.formErrors.push(translate('sulu_admin.form_contains_invalid_values'));
    };

    @action handleErrorSnackbarClose = () => {
        this.formErrors.pop();
    };

    handleErrorMessageClose = () => {
        const {onErrorMessageClose} = this.props;

        if (onErrorMessageClose) {
            onErrorMessageClose();
        }
    };

    handleFieldFinish = (dataPath: string, schemaPath: string) => {
        const {onFieldFinish} = this.props;

        if (onFieldFinish) {
            onFieldFinish(dataPath, schemaPath);
        }
    };

    setFormRef = (formRef: ?ElementRef<typeof Form>) => {
        this.formRef = formRef;
    };

    render() {
        const {
            confirmDisabled,
            confirmText,
            contentClassName,
            errorMessage,
            formStore,
            locales,
            onClose,
            open,
            router,
            size,
            title,
        } = this.props;

        const formError = this.formErrors[this.formErrors.length - 1];

        return (
            <Overlay
                confirmDisabled={confirmDisabled}
                confirmLoading={this.confirmLoading}
                confirmText={confirmText}
                onClose={onClose}
                onConfirm={this.handleOverlayConfirm}
                open={open}
                size={size}
                title={title}
            >
                {/* The overlay's own snackbar floats over the title and the close icon, so errors stay in the body. */}
                {/* They stick to the top of the scrolling body, so a scrolled form still shows them. */}
                {(formError || errorMessage) &&
                    <div className={formOverlayStyles.errors}>
                        {formError &&
                            <div role="alert">
                                <Snackbar
                                    message={formError}
                                    onCloseClick={this.handleErrorSnackbarClose}
                                    type="error"
                                />
                            </div>
                        }
                        {errorMessage &&
                            <div role="alert">
                                <Snackbar
                                    message={errorMessage}
                                    onCloseClick={this.handleErrorMessageClose}
                                    type="error"
                                />
                            </div>
                        }
                    </div>
                }
                <div className={classNames(formOverlayStyles.form, contentClassName)}>
                    <Form
                        locales={locales}
                        onError={this.handleFormError}
                        onFieldFinish={this.handleFieldFinish}
                        onSubmit={this.handleFormSubmit}
                        ref={this.setFormRef}
                        router={router}
                        store={formStore}
                    />
                </div>
            </Overlay>
        );
    }
}

export default FormOverlay;
