// @flow
import {render, screen, within} from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import Mousetrap from 'mousetrap';
import React from 'react';
import Popover from '../../Popover';
import SingleSelect from '../../SingleSelect';
import Overlay from '../Overlay';

jest.mock('../../../utils/Translator');

afterEach(() => {
    if (Mousetrap.reset) {
        Mousetrap.reset();
    }
});

function renderOverlay(props = {}) {
    return render(
        <Overlay
            confirmText="Apply"
            onClose={jest.fn()}
            onConfirm={jest.fn()}
            open={true}
            title="My overlay title"
            {...props}
        >
            <p>My overlay content</p>
        </Overlay>
    );
}

test('The component should render in body when open', () => {
    const actions = [
        {title: 'Action 1', onClick: () => {}},
        {title: 'Action 2', onClick: () => {}},
    ];

    renderOverlay({
        actions,
        size: 'small',
    });

    expect(document.body).toMatchSnapshot();
});

test('The component should not render the footer where there is no onConfirm and no actions', () => {
    renderOverlay({
        actions: [],
        onConfirm: undefined,
        size: 'small',
    });

    expect(document.body).toMatchSnapshot();
});

test('The component should render with a disabled confirm button', () => {
    renderOverlay({confirmDisabled: true});

    expect(screen.getByRole('button', {name: 'Apply'})).toBeDisabled();
});

test('The component should render in body with loader instead of confirm button', () => {
    renderOverlay({confirmLoading: true});

    expect(screen.getByRole('button', {name: 'Apply'})).toBeDisabled();
});

test('The component should not render in body when closed', () => {
    renderOverlay({open: false});

    expect(screen.queryByText('My overlay title')).not.toBeInTheDocument();
});

test('The component should request to be closed when the close icon is clicked', async() => {
    const user = userEvent.setup();
    const closeSpy = jest.fn();

    renderOverlay({onClose: closeSpy});

    expect(closeSpy).not.toHaveBeenCalled();
    await user.click(screen.getByRole('button', {name: 'su-times'}));
    expect(closeSpy).toHaveBeenCalled();
});

test('The component should not render a close icon when it is not closable', () => {
    renderOverlay({closable: false});

    expect(screen.getByText('My overlay title')).toBeInTheDocument();
    expect(screen.queryByRole('button', {name: 'su-times'})).not.toBeInTheDocument();
});

test('The component should not close on the esc key when it is not closable', () => {
    const closeSpy = jest.fn();

    renderOverlay({closable: false, onClose: closeSpy});

    Mousetrap.trigger('esc');
    expect(closeSpy).not.toHaveBeenCalled();
});

test('The component should request to be closed when the esc key is pressed', () => {
    const closeSpy = jest.fn();
    renderOverlay({onClose: closeSpy});

    expect(closeSpy).not.toHaveBeenCalled();
    Mousetrap.trigger('esc');
    expect(closeSpy).toHaveBeenCalled();
});

test('The component should bind and unbind the esc key when overlay is opened and closed', () => {
    const closeSpy = jest.fn();
    const {rerender} = renderOverlay({onClose: closeSpy});

    expect(closeSpy).not.toHaveBeenCalled();
    Mousetrap.trigger('esc');
    expect(closeSpy).toHaveBeenCalled();
    closeSpy.mockReset();

    rerender(
        <Overlay
            confirmText="Apply"
            onClose={closeSpy}
            onConfirm={jest.fn()}
            open={false}
            title="My overlay title"
        >
            <p>My overlay content</p>
        </Overlay>
    );
    Mousetrap.trigger('esc');
    expect(closeSpy).not.toHaveBeenCalled();
    closeSpy.mockReset();

    rerender(
        <Overlay
            confirmText="Apply"
            onClose={closeSpy}
            onConfirm={jest.fn()}
            open={true}
            title="My overlay title"
        >
            <p>My overlay content</p>
        </Overlay>
    );
    Mousetrap.trigger('esc');
    expect(closeSpy).toHaveBeenCalled();
});

test('The component should call the callback when the confirm button is clicked', async() => {
    const user = userEvent.setup();
    const onConfirm = jest.fn();

    renderOverlay({
        confirmText: 'Alright mate!',
        onConfirm,
        title: 'My title',
    });

    expect(onConfirm).not.toHaveBeenCalled();
    await user.click(screen.getByRole('button', {name: 'Alright mate!'}));
    expect(onConfirm).toHaveBeenCalled();
});

test('The component should render with a warning', () => {
    renderOverlay({
        confirmText: 'Alright mate!',
        snackbarMessage: 'Something really strange happened',
        snackbarType: 'warning',
        title: 'My title',
    });

    expect(screen.getByRole('button', {name: /sulu_admin.warning/i})).toBeInTheDocument();
    expect(screen.getByText(/Something really strange happened/i)).toBeInTheDocument();
    expect(screen.queryByRole('button', {name: /sulu_admin.error/i})).not.toBeInTheDocument();
});

test('The component should render with an error', () => {
    renderOverlay({
        confirmText: 'Alright mate!',
        snackbarMessage: 'Money transfer unsuccessful',
        snackbarType: 'error',
        title: 'My title',
    });

    expect(screen.getByRole('button', {name: /sulu_admin.error/i})).toBeInTheDocument();
    expect(screen.getByText(/Money transfer unsuccessful/i)).toBeInTheDocument();
    expect(screen.queryByRole('button', {name: /sulu_admin.warning/i})).not.toBeInTheDocument();
});

test('The component should render with an error if type is unknown', () => {
    renderOverlay({
        confirmText: 'Alright mate!',
        snackbarMessage: 'Money transfer unsuccessful',
        title: 'My title',
    });

    expect(screen.getByRole('button', {name: /sulu_admin.error/i})).toBeInTheDocument();
    expect(screen.getByText(/Money transfer unsuccessful/i)).toBeInTheDocument();
    expect(screen.queryByRole('button', {name: /sulu_admin.warning/i})).not.toBeInTheDocument();
});

test('The component should call the callback when the snackbar close button is clicked', async() => {
    const user = userEvent.setup();
    const onSnackbarCloseClick = jest.fn();

    renderOverlay({
        confirmText: 'Alright mate!',
        onSnackbarCloseClick,
        snackbarMessage: 'Money transfer unsuccessful',
        snackbarType: 'error',
        title: 'My title',
    });

    expect(onSnackbarCloseClick).not.toHaveBeenCalled();
    await user.click(within(screen.getByRole('button', {name: /sulu_admin.error/i}))
        .getByRole('button', {name: 'su-times'}));
    expect(onSnackbarCloseClick).toHaveBeenCalled();
});

test('The component should call the callback when the snackbar is clicked', async() => {
    const user = userEvent.setup();
    const onSnackbarClick = jest.fn();

    renderOverlay({
        confirmText: 'Alright mate!',
        onSnackbarClick,
        snackbarMessage: 'Something really strange happened',
        snackbarType: 'warning',
        title: 'My title',
    });

    expect(onSnackbarClick).not.toHaveBeenCalled();
    await user.click(screen.getByRole('button', {name: /sulu_admin.warning/i}));
    expect(onSnackbarClick).toHaveBeenCalled();
});

test('The component should render the toolbar instead of the header', () => {
    renderOverlay({
        toolbar: <div data-testid="overlay-toolbar">toolbar content</div>,
    });

    expect(screen.getByTestId('overlay-toolbar')).toBeInTheDocument();
    expect(screen.queryByRole('heading', {name: 'My overlay title'})).not.toBeInTheDocument();
});

test('The component should use the title as accessible name of the dialog when a toolbar is passed', () => {
    renderOverlay({
        toolbar: <div>toolbar content</div>,
    });

    expect(screen.getByRole('dialog', {name: 'My overlay title'})).toBeInTheDocument();
});

test('The component should render no dialog role and keep the header when no toolbar is passed', () => {
    renderOverlay();

    expect(screen.queryByTestId('overlay-toolbar')).not.toBeInTheDocument();
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(screen.getByRole('heading', {name: 'My overlay title'})).toBeInTheDocument();
});

test('The component should close from the close button of the toolbar', async() => {
    const user = userEvent.setup();
    const onClose = jest.fn();

    renderOverlay({
        onClose,
        toolbar: <div>toolbar content</div>,
    });

    await user.click(screen.getByLabelText('su-times', {selector: 'button > span'}));

    expect(onClose).toHaveBeenCalledTimes(1);
});

test('The component should show a check and announce the message when a close success message is passed', () => {
    renderOverlay({
        closeSuccessMessage: 'Changes saved',
        toolbar: <div>toolbar content</div>,
    });

    expect(screen.getByLabelText('su-check')).toBeInTheDocument();
    expect(screen.queryByLabelText('su-times', {selector: 'button > span'})).not.toBeInTheDocument();
    expect(screen.getByRole('status')).toHaveTextContent('Changes saved');
});

test('The component should render the close button of the toolbar with the light skin', () => {
    renderOverlay({
        toolbar: <div>toolbar content</div>,
    });

    const closeIcon = screen.getByLabelText('su-times', {selector: 'button > span'});

    expect(closeIcon.parentElement).toHaveClass('light');
});

test('The component should render the snackbar between the toolbar and the content', () => {
    renderOverlay({
        snackbarMessage: 'Something went wrong',
        toolbar: <div data-testid="overlay-toolbar">toolbar content</div>,
    });

    const toolbar = screen.getByTestId('overlay-toolbar');
    const snackbar = screen.getByRole('button', {name: /sulu_admin.error/i});
    const content = screen.getByText('My overlay content');

    expect(toolbar.compareDocumentPosition(snackbar) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    expect(snackbar.compareDocumentPosition(content) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
});

test('The overlay below gets the esc key back when the overlay on top of it is closed', () => {
    const onCloseBelow = jest.fn();
    const onCloseAbove = jest.fn();

    render(<Overlay onClose={onCloseBelow} open={true} title="Below">Below</Overlay>);
    const {unmount} = render(<Overlay onClose={onCloseAbove} open={true} title="Above">Above</Overlay>);

    Mousetrap.trigger('esc');
    expect(onCloseAbove).toHaveBeenCalledTimes(1);
    expect(onCloseBelow).not.toHaveBeenCalled();

    unmount();

    Mousetrap.trigger('esc');
    expect(onCloseBelow).toHaveBeenCalledTimes(1);
});

test('The overlay gets the esc key back after a popover inside of it is closed', () => {
    const onClose = jest.fn();
    const onPopoverClose = jest.fn();
    const anchorElement: any = document.createElement('button');
    const renderOverlayWithPopover = (popoverOpen) => (
        <Overlay onClose={onClose} open={true} title="Overlay">
            <Popover anchorElement={anchorElement} onClose={onPopoverClose} open={popoverOpen}>
                {(setPopoverRef, styles) => <div ref={setPopoverRef} style={styles}>Item</div>}
            </Popover>
        </Overlay>
    );

    const {rerender} = render(renderOverlayWithPopover(false));
    rerender(renderOverlayWithPopover(true));

    Mousetrap.trigger('esc');
    expect(onPopoverClose).toHaveBeenCalledTimes(1);
    expect(onClose).not.toHaveBeenCalled();

    rerender(renderOverlayWithPopover(false));

    Mousetrap.trigger('esc');
    expect(onClose).toHaveBeenCalledTimes(1);
});

test('The overlay stays open when a select inside of it closes itself on the esc key', async() => {
    const onClose = jest.fn();
    render(
        <Overlay onClose={onClose} open={true} title="Overlay">
            <SingleSelect onChange={jest.fn()} value={undefined}>
                <SingleSelect.Option value="1">Option 1</SingleSelect.Option>
            </SingleSelect>
        </Overlay>
    );
    // dispatched without act(), which would delay the rerender until the event has reached the document as well
    const pressEscape = (element: any) => element.dispatchEvent(
        new KeyboardEvent('keydown', {key: 'Escape', keyCode: 27, which: 27, bubbles: true, cancelable: true})
    );

    await userEvent.click(screen.getByRole('button', {name: /sulu_admin.please_choose/}));
    expect(screen.getByRole('button', {name: 'Option 1'})).toBeInTheDocument();

    pressEscape(screen.getByRole('button', {name: 'Option 1'}));
    expect(screen.queryByRole('button', {name: 'Option 1'})).not.toBeInTheDocument();
    expect(onClose).not.toHaveBeenCalled();

    pressEscape(document.body);
    expect(onClose).toHaveBeenCalledTimes(1);
});
