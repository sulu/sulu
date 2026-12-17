// @flow
import React from 'react';
import {act, render, screen, waitFor} from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import {extendObservable as mockExtendObservable} from 'mobx';
import FormOverlay from '../FormOverlay';
import ResourceStore from '../../../stores/ResourceStore';
import MemoryFormStore from '../../../containers/Form/stores/MemoryFormStore';
import ResourceFormStore from '../../../containers/Form/stores/ResourceFormStore';
import Router from '../../../services/Router';

let mockOverlayProps: Object = {};
let mockFormProps: Object = {};
let mockFormInstance: any;

jest.mock('../../../containers/Form', () => {
    const ReactMock = require('react');

    return class FormMock extends ReactMock.Component<*> {
        submit = jest.fn();

        componentDidMount() {
            mockFormInstance = this;
        }

        componentDidUpdate() {
            mockFormInstance = this;
        }

        render() {
            mockFormProps = this.props;

            return ReactMock.createElement(
                'div',
                {'data-testid': 'form'},
                'form container mock',
                ReactMock.createElement(
                    'button',
                    {
                        'aria-label': 'form-submit',
                        onClick: this.props.onSubmit,
                        type: 'button',
                    },
                    'Submit'
                ),
                ReactMock.createElement(
                    'button',
                    {
                        'aria-label': 'form-error',
                        onClick: this.props.onError,
                        type: 'button',
                    },
                    'Error'
                )
            );
        }
    };
});

jest.mock('../../../components/Overlay', () => jest.fn((props) => {
    const ReactMock = require('react');

    mockOverlayProps = props;

    if (!props.open) {
        return null;
    }

    return ReactMock.createElement(
        'section',
        {
            'data-confirm-disabled': props.confirmDisabled ? 'true' : 'false',
            'data-confirm-loading': props.confirmLoading ? 'true' : 'false',
            'data-size': props.size,
            'data-testid': 'overlay',
        },
        ReactMock.createElement('h2', {}, props.title),
        props.children,
        ReactMock.createElement(
            'button',
            {
                'aria-label': 'overlay-confirm',
                disabled: props.confirmDisabled,
                onClick: props.onConfirm,
                type: 'button',
            },
            props.confirmText
        ),
        props.snackbarMessage && ReactMock.createElement(
            'div',
            {'data-testid': 'snackbar'},
            props.snackbarMessage,
            ReactMock.createElement(
                'button',
                {
                    'aria-label': 'snackbar-close',
                    onClick: props.onSnackbarCloseClick,
                    type: 'button',
                },
                'Close snackbar'
            )
        )
    );
}));

jest.mock('../../../components/Snackbar', () => jest.fn((props) => {
    const ReactMock = require('react');

    return ReactMock.createElement(
        'div',
        {},
        props.message,
        ReactMock.createElement(
            'button',
            {'aria-label': 'close: ' + props.message, onClick: props.onCloseClick, type: 'button'},
            'Close'
        )
    );
}));

jest.mock('../../../utils', () => ({
    translate: jest.fn((key) => key),
}));

jest.mock('../../../stores/ResourceStore', () => jest.fn((resourceKey, itemId) => ({
    id: itemId,
})));

jest.mock('../../../containers/Form/stores/ResourceFormStore',
    () => jest.fn(function(resourceStore, formKey, options, metadataOptions) {
        this.id = resourceStore.id;
        this.formKey = formKey;
        this.options = options;
        this.metadataOptions = metadataOptions;
        this.save = jest.fn();

        mockExtendObservable(this, {
            dirty: false,
            saving: false,
        });
    })
);

jest.mock('../../../containers/Form/stores/MemoryFormStore',
    () => jest.fn(function(data, rawSchema, jsonSchema, locale) {
        this.rawSchema = rawSchema;
        this.jsonSchema = jsonSchema;
        this.locale = locale;

        mockExtendObservable(this, {
            data,
            dirty: false,
        });
    })
);

beforeEach(() => {
    jest.clearAllMocks();
    mockOverlayProps = {};
    mockFormProps = {};
    mockFormInstance = undefined;
});

function renderFormOverlay(props: Object = {}) {
    const formStore = props.formStore || new MemoryFormStore({}, {}, undefined, undefined);

    return {
        formStore,
        ...render(
            <FormOverlay
                confirmDisabled={false}
                confirmLoading={false}
                confirmText="confirm-text"
                formStore={formStore}
                onClose={jest.fn()}
                onConfirm={jest.fn()}
                open={true}
                size="small"
                title="overlay-title"
                {...props}
            />
        ),
    };
}

test('Component should render', () => {
    renderFormOverlay();

    expect(screen.getByText('overlay-title')).toBeInTheDocument();
    expect(screen.getByTestId('form')).toHaveTextContent('form container mock');
    expect(screen.getByText('confirm-text')).toBeInTheDocument();
});

test('Should pass correct props to Overlay component', () => {
    const formStore = new MemoryFormStore({}, {}, undefined, undefined);
    formStore.dirty = true;

    const closeSpy = jest.fn();

    renderFormOverlay({
        confirmDisabled: true,
        confirmLoading: true,
        formStore,
        onClose: closeSpy,
    });

    expect(mockOverlayProps).toEqual(expect.objectContaining({
        confirmDisabled: true,
        confirmLoading: true,
        confirmText: 'confirm-text',
        onClose: closeSpy,
        open: true,
        size: 'small',
        title: 'overlay-title',
    }));
});

test('Should pass correct props to Overlay component when using default values', () => {
    const formStore = new MemoryFormStore({}, {}, undefined, undefined);
    formStore.dirty = true;

    const closeSpy = jest.fn();

    render(
        <FormOverlay
            confirmText="confirm-text"
            formStore={formStore}
            onClose={closeSpy}
            onConfirm={jest.fn()}
            open={true}
            title="overlay-title"
        />
    );

    expect(mockOverlayProps).toEqual(expect.objectContaining({
        confirmDisabled: false,
        confirmLoading: false,
        confirmText: 'confirm-text',
        onClose: closeSpy,
        open: true,
        size: undefined,
        title: 'overlay-title',
    }));
});

test('Should pass the locales to the Form component', () => {
    renderFormOverlay({locales: ['en', 'de']});

    expect(mockFormProps.locales).toEqual(['en', 'de']);
});

test('Should put the class of the content around the form', () => {
    renderFormOverlay({contentClassName: 'wide-content'});

    expect(screen.getByTestId('form').parentElement).toHaveClass('wide-content');
});

test('Should pass correct props to Form component', () => {
    const formStore = new MemoryFormStore({}, {}, undefined, undefined);

    renderFormOverlay({formStore});

    expect(mockFormProps).toEqual(expect.objectContaining({
        store: formStore,
    }));
});

test('Should pass router to Form component', () => {
    const formStore = new MemoryFormStore({}, {}, undefined, undefined);
    const router: Router = ({}: any);

    renderFormOverlay({formStore, router});

    expect(mockFormProps).toEqual(expect.objectContaining({
        router,
    }));
});

test('Should display confirm button as loading if FormStore is saving', async() => {
    const formStore = new ResourceFormStore(new ResourceStore('test'), 'test');

    renderFormOverlay({formStore});

    (formStore: any).saving = false;
    expect(mockOverlayProps.confirmLoading).toEqual(false);

    act(() => {
        (formStore: any).saving = true;
    });

    await waitFor(() => expect(mockOverlayProps.confirmLoading).toEqual(true));
});

test('Should submit Form container when Overlay is confirmed', async() => {
    const user = userEvent.setup();
    renderFormOverlay();

    expect(mockFormInstance.submit).not.toHaveBeenCalled();

    await user.click(screen.getByLabelText('overlay-confirm'));

    expect(mockFormInstance.submit).toHaveBeenCalled();
});

test('Should save ResourceFormStore and call onConfirm callback on submit of Form', async() => {
    const user = userEvent.setup();
    const formStore = new ResourceFormStore(new ResourceStore('test'), 'test');
    const confirmSpy = jest.fn();
    const savePromise = Promise.resolve();
    formStore.save.mockReturnValueOnce(savePromise);

    renderFormOverlay({
        formStore,
        onConfirm: confirmSpy,
    });

    await user.click(screen.getByLabelText('form-submit'));
    await savePromise;

    expect(formStore.save).toHaveBeenCalled();
    expect(confirmSpy).toHaveBeenCalled();
});

test('Should call onConfirm callback directly in case of MemoryFormStore on submit of Form', async() => {
    const user = userEvent.setup();
    const formStore = new MemoryFormStore({}, {}, undefined, undefined);
    const confirmSpy = jest.fn();

    renderFormOverlay({
        formStore,
        onConfirm: confirmSpy,
    });

    await user.click(screen.getByLabelText('form-submit'));

    expect(confirmSpy).toHaveBeenCalled();
});

test('Should display alert with generic message if an error happens while saving ResourceFormStore', async() => {
    const user = userEvent.setup();
    const formStore = new ResourceFormStore(new ResourceStore('test'), 'test');
    const confirmSpy = jest.fn();
    formStore.save.mockImplementationOnce(() => Promise.reject('error'));

    renderFormOverlay({
        formStore,
        onConfirm: confirmSpy,
    });

    await user.click(screen.getByLabelText('form-submit'));

    expect(formStore.save).toHaveBeenCalled();
    expect(confirmSpy).not.toHaveBeenCalled();
    expect(await screen.findByRole('alert')).toHaveTextContent('sulu_admin.form_save_server_error');
});

test('Should display alert with message from server if an error happens while saving ResourceFormStore', async() => {
    const user = userEvent.setup();
    const formStore = new ResourceFormStore(new ResourceStore('test'), 'test');
    const confirmSpy = jest.fn();
    formStore.save.mockImplementationOnce(() => Promise.reject({
        code: 100,
        detail: 'URL is already assigned to another page.',
    }));

    renderFormOverlay({
        formStore,
        onConfirm: confirmSpy,
    });

    await user.click(screen.getByLabelText('form-submit'));

    expect(formStore.save).toHaveBeenCalled();
    expect(confirmSpy).not.toHaveBeenCalled();
    expect(await screen.findByRole('alert')).toHaveTextContent('URL is already assigned to another page.');
});

test('Should display alert with generic message if the server returns field errors while saving', async() => {
    const user = userEvent.setup();
    const formStore = new ResourceFormStore(new ResourceStore('test'), 'test');
    const confirmSpy = jest.fn();
    formStore.save.mockImplementationOnce(() => Promise.reject({
        code: 1109,
        detail: 'The name is taken.',
        violations: [{propertyPath: 'name', title: 'The name is taken.'}],
    }));

    renderFormOverlay({
        formStore,
        onConfirm: confirmSpy,
    });

    await user.click(screen.getByLabelText('form-submit'));

    expect(confirmSpy).not.toHaveBeenCalled();
    expect(await screen.findByRole('alert')).toHaveTextContent('sulu_admin.form_contains_invalid_values');
});

test('Should display alert with the messages of the server that belong to no field', async() => {
    const user = userEvent.setup();
    const formStore = new ResourceFormStore(new ResourceStore('test'), 'test');
    formStore.save.mockImplementationOnce(() => Promise.reject({
        code: 1109,
        violations: [{propertyPath: '', title: 'You cannot submit more than 5 entries.'}],
    }));

    renderFormOverlay({formStore, onConfirm: jest.fn()});

    await user.click(screen.getByLabelText('form-submit'));

    expect(await screen.findByRole('alert')).toHaveTextContent('You cannot submit more than 5 entries.');
});

test('Should display alert if a form is not valid', async() => {
    const user = userEvent.setup();
    const formStore = new ResourceFormStore(new ResourceStore('test'), 'test');
    const confirmSpy = jest.fn();

    renderFormOverlay({
        formStore,
        onConfirm: confirmSpy,
    });

    await user.click(screen.getByLabelText('form-error'));

    expect(screen.getByRole('alert')).toHaveTextContent('sulu_admin.form_contains_invalid_values');
});

test('Should keep the alerts in a sticky container beside the fields', async() => {
    const user = userEvent.setup();
    const formStore = new ResourceFormStore(new ResourceStore('test'), 'test');

    renderFormOverlay({errorMessage: 'Server text', formStore});
    await user.click(screen.getByLabelText('form-error'));

    const alerts = screen.getAllByRole('alert');
    const container = alerts[0].parentElement;

    expect(alerts).toHaveLength(2);
    expect(container).toHaveClass('errors');
    expect(alerts[1].parentElement).toBe(container);
    expect(container).not.toContainElement(screen.getByTestId('form'));
});

test('Should hide alert when its close icon is clicked', async() => {
    const user = userEvent.setup();
    const formStore = new ResourceFormStore(new ResourceStore('test'), 'test');
    const confirmSpy = jest.fn();

    renderFormOverlay({
        formStore,
        onConfirm: confirmSpy,
    });

    await user.click(screen.getByLabelText('form-error'));
    expect(screen.getByRole('alert')).toBeInTheDocument();

    await user.click(screen.getByLabelText('close: sulu_admin.form_contains_invalid_values'));

    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
});

test('Should clear old errors if Overlay is opened a second time', async() => {
    const user = userEvent.setup();
    const formStore = new ResourceFormStore(new ResourceStore('test'), 'test');
    const confirmSpy = jest.fn();

    const {rerender} = renderFormOverlay({
        formStore,
        onConfirm: confirmSpy,
    });

    await user.click(screen.getByLabelText('form-error'));
    expect(screen.getByRole('alert')).toBeInTheDocument();

    rerender(
        <FormOverlay
            confirmDisabled={false}
            confirmLoading={false}
            confirmText="confirm-text"
            formStore={formStore}
            onClose={jest.fn()}
            onConfirm={confirmSpy}
            open={false}
            size="small"
            title="overlay-title"
        />
    );

    rerender(
        <FormOverlay
            confirmDisabled={false}
            confirmLoading={false}
            confirmText="confirm-text"
            formStore={formStore}
            onClose={jest.fn()}
            onConfirm={confirmSpy}
            open={true}
            size="small"
            title="overlay-title"
        />
    );

    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
});

test('Should display the error message of the caller in the body and not in the overlay snackbar', () => {
    renderFormOverlay({errorMessage: 'The request data was refused.'});

    expect(screen.getByRole('alert')).toHaveTextContent('The request data was refused.');
    expect(screen.getByTestId('overlay')).toContainElement(screen.getByRole('alert'));
    expect(screen.queryByTestId('snackbar')).not.toBeInTheDocument();
});

test('Should not display an alert without an error message', () => {
    renderFormOverlay();

    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
    expect(screen.queryByTestId('snackbar')).not.toBeInTheDocument();
});

test('Should tell the caller when the error message is closed', async() => {
    const user = userEvent.setup();
    const closeSpy = jest.fn();

    renderFormOverlay({errorMessage: 'The request data was refused.', onErrorMessageClose: closeSpy});

    await user.click(screen.getByLabelText('close: The request data was refused.'));

    expect(closeSpy).toHaveBeenCalledTimes(1);
});

test('Should display form errors in the body and not in the overlay snackbar', async() => {
    const user = userEvent.setup();
    renderFormOverlay();

    await user.click(screen.getByLabelText('form-error'));

    expect(screen.getByRole('alert')).toHaveTextContent('sulu_admin.form_contains_invalid_values');
    expect(screen.getByTestId('overlay')).toContainElement(screen.getByRole('alert'));
    expect(screen.queryByTestId('snackbar')).not.toBeInTheDocument();
    expect(mockOverlayProps.snackbarMessage).toBeUndefined();
});

test('Should show the latest form error and the previous one after closing it', async() => {
    const user = userEvent.setup();
    const formStore = new ResourceFormStore(new ResourceStore('test'), 'test');
    formStore.save.mockImplementationOnce(() => Promise.reject({detail: 'first error'}));

    renderFormOverlay({formStore});

    await user.click(screen.getByLabelText('form-submit'));
    expect(await screen.findByRole('alert')).toHaveTextContent('first error');

    await user.click(screen.getByLabelText('form-error'));
    expect(screen.getAllByRole('alert')).toHaveLength(1);
    expect(screen.getByRole('alert')).toHaveTextContent('sulu_admin.form_contains_invalid_values');

    await user.click(screen.getByLabelText('close: sulu_admin.form_contains_invalid_values'));
    expect(screen.getByRole('alert')).toHaveTextContent('first error');
});

test('Should show only the error message of the caller once it arrives after a form error', async() => {
    const user = userEvent.setup();
    const {rerender, formStore} = renderFormOverlay();

    await user.click(screen.getByLabelText('form-error'));
    expect(screen.getByRole('alert')).toHaveTextContent('sulu_admin.form_contains_invalid_values');

    rerender(
        <FormOverlay
            confirmDisabled={false}
            confirmLoading={false}
            confirmText="confirm-text"
            errorMessage="The request data was refused."
            formStore={formStore}
            onClose={jest.fn()}
            onConfirm={jest.fn()}
            open={true}
            size="small"
            title="overlay-title"
        />
    );

    const alerts = screen.getAllByRole('alert');
    expect(alerts).toHaveLength(1);
    expect(alerts[0]).toHaveTextContent('The request data was refused.');
});

test('Should ask the caller to drop its error message when the form is invalid again', async() => {
    const user = userEvent.setup();
    const closeSpy = jest.fn();
    renderFormOverlay({errorMessage: 'The request data was refused.', onErrorMessageClose: closeSpy});

    await user.click(screen.getByLabelText('form-error'));

    expect(closeSpy).toHaveBeenCalledTimes(1);
});
