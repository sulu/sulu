// @flow
import {act, fireEvent, render, screen} from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import {observable} from 'mobx';
import ListStore from '../../../../containers/List/stores/ListStore';
import Router from '../../../../services/Router';
import List from '../../../../views/List';
import {ResourceRequester} from '../../../../services';
import RestoreVersionItemAction from '../../itemActions/RestoreVersionItemAction';

jest.mock('../../../../utils/Translator');

jest.mock('../../../../services/ResourceRequester', () => ({
    post: jest.fn(),
}));

jest.mock('../../../../containers/List/stores/ListStore', () => jest.fn(function(resourceKey) {
    this.resourceKey = resourceKey;
}));

jest.mock('../../../../views/List/List', () => jest.fn());

jest.mock('../../../../services/Router', () => jest.fn(function() {
    this.attributes = {};
    this.navigate = jest.fn();
}));

function createItemAction(options = {}) {
    const router = new Router({});
    const listStore = new ListStore(
        'list-resource-key',
        'list-key',
        'settings-key',
        {page: observable.box(1)}
    );
    const list = new List({
        route: router.route,
        router,
    });

    return new RestoreVersionItemAction(listStore, list, router, undefined, undefined, options);
}

function openDialog(itemAction: RestoreVersionItemAction, rerender: (node: React$Node) => void) {
    const onClick = itemAction.getItemActionConfig({version: 1234567}).onClick;
    if (!onClick) {
        throw new Error('The onClick callback should not be undefined in this case');
    }

    onClick(1234567, 1);
    rerender(itemAction.getNode());
}

function finishDialogCloseTransition() {
    const dialogContainer = document.querySelector('.dialogContainer');

    if (!(dialogContainer instanceof HTMLElement)) {
        throw new Error('Expected dialog container');
    }

    fireEvent.transitionEnd(dialogContainer);
}

test('Return disabled item action config without callback if no item is given', () => {
    const itemAction = createItemAction({success_view: 'sulu_page.page_edit_form'});

    expect(itemAction.getItemActionConfig({version: 1234567})).toEqual(expect.objectContaining({
        disabled: false,
        onClick: expect.anything(),
    }));

    expect(itemAction.getItemActionConfig(undefined)).toEqual(expect.objectContaining({
        disabled: true,
        onClick: undefined,
    }));
});

test('Display dialog if onClick callback is fired', () => {
    const itemAction = createItemAction({success_view: 'sulu_page.page_edit_form'});
    const {rerender} = render(itemAction.getNode());

    expect(screen.queryByText('sulu_page.restore_version')).not.toBeInTheDocument();

    openDialog(itemAction, rerender);

    expect(screen.getByText('sulu_page.restore_version')).toBeInTheDocument();
    expect(screen.getByText('sulu_page.restore_version_text')).toBeInTheDocument();
    expect(screen.getByRole('button', {name: 'sulu_admin.ok'})).toBeInTheDocument();
    expect(screen.getByRole('button', {name: 'sulu_admin.cancel'})).toBeInTheDocument();
});

test('Close dialog if it is canceled', async() => {
    const user = userEvent.setup();
    const itemAction = createItemAction({success_view: 'sulu_page.page_edit_form'});
    const {rerender} = render(itemAction.getNode());

    openDialog(itemAction, rerender);

    expect(screen.getByText('sulu_page.restore_version')).toBeInTheDocument();

    await user.click(screen.getByRole('button', {name: 'sulu_admin.cancel'}));
    rerender(itemAction.getNode());
    finishDialogCloseTransition();

    expect(screen.queryByText('sulu_page.restore_version')).not.toBeInTheDocument();
});

test('Send request and navigate to "success_view" if dialog is confirmed', async() => {
    const user = userEvent.setup();
    let resolvePost = () => {};
    const postPromise = new Promise((resolve) => {
        resolvePost = resolve;
    });
    ResourceRequester.post.mockReturnValue(postPromise);

    const itemAction = createItemAction({success_view: 'sulu_page.page_edit_form'});
    itemAction.router.attributes = {id: 'page-id', locale: 'de', webspace: 'sulu'};
    const {rerender} = render(itemAction.getNode());

    openDialog(itemAction, rerender);
    await user.click(screen.getByRole('button', {name: 'sulu_admin.ok'}));

    expect(ResourceRequester.post).toHaveBeenCalledWith(
        'list-resource-key',
        {},
        {action: 'restore', version: 1234567, id: 'page-id', locale: 'de', webspace: 'sulu'}
    );
    rerender(itemAction.getNode());
    expect(screen.getByRole('button', {name: 'sulu_admin.ok'})).toBeDisabled();

    await act(async() => {
        resolvePost();
        await postPromise;
    });
    rerender(itemAction.getNode());
    finishDialogCloseTransition();

    expect(screen.queryByText('sulu_page.restore_version')).not.toBeInTheDocument();
    expect(itemAction.router.navigate).toHaveBeenCalledWith(
        'sulu_page.page_edit_form',
        {id: 'page-id', locale: 'de', webspace: 'sulu'}
    );
});

test('Send the router attribute of "id_router_attribute" as id and keep its name when navigating', async() => {
    const user = userEvent.setup();
    const postPromise = Promise.resolve();
    ResourceRequester.post.mockReturnValue(postPromise);

    const itemAction = createItemAction({id_router_attribute: 'webspace', success_view: 'sulu_webspace.settings'});
    itemAction.router.attributes = {locale: 'de', webspace: 'sulu'};
    const {rerender} = render(itemAction.getNode());

    openDialog(itemAction, rerender);
    await user.click(screen.getByRole('button', {name: 'sulu_admin.ok'}));

    expect(ResourceRequester.post).toHaveBeenCalledWith(
        'list-resource-key',
        {},
        {action: 'restore', version: 1234567, id: 'sulu', locale: 'de', webspace: 'sulu'}
    );

    await act(async() => {
        await postPromise;
    });

    expect(itemAction.router.navigate)
        .toHaveBeenCalledWith('sulu_webspace.settings', {locale: 'de', webspace: 'sulu'});
});

test('Pass the router attributes of "router_attributes_to_success_view" when navigating', async() => {
    const user = userEvent.setup();
    const postPromise = Promise.resolve();
    ResourceRequester.post.mockReturnValue(postPromise);

    const itemAction = createItemAction({
        router_attributes_to_success_view: ['productId'],
        success_view: 'sulu_product.variant',
    });
    itemAction.router.attributes = {id: 'variant-id', locale: 'de', page: 2, productId: 'product-id'};
    const {rerender} = render(itemAction.getNode());

    openDialog(itemAction, rerender);
    await user.click(screen.getByRole('button', {name: 'sulu_admin.ok'}));

    await act(async() => {
        await postPromise;
    });

    expect(itemAction.router.navigate).toHaveBeenCalledWith(
        'sulu_product.variant',
        {id: 'variant-id', locale: 'de', productId: 'product-id'}
    );
});

test('Throw error when dialog is confirmed if given "success_view" option is not a string', () => {
    const itemAction = createItemAction({});
    const onClick = itemAction.getItemActionConfig({version: 1234567}).onClick;
    if (!onClick) {
        throw new Error('The onClick callback should not be undefined in this case');
    }
    onClick(1234567, 1);

    expect(() => itemAction.handleDialogConfirm()).toThrow(/success_view/);
});
