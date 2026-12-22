// @flow
import React from 'react';
import {act, render, screen, waitFor} from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import {extendObservable as mockExtendObservable, observable} from 'mobx';
import fieldTypeDefaultProps from 'sulu-admin-bundle/utils/TestHelper/fieldTypeDefaultProps';
import FormInspector from 'sulu-admin-bundle/containers/Form/FormInspector';
import ResourceFormStore from 'sulu-admin-bundle/containers/Form/stores/ResourceFormStore';
import Requester from 'sulu-admin-bundle/services/Requester';
import ResourceStore from 'sulu-admin-bundle/stores/ResourceStore';
import userStore from 'sulu-admin-bundle/stores/userStore';
import ResourceLocator from '../../fields/ResourceLocator';

let mockResourceLocatorProps: Object = {};
let mockResourceLocatorHistoryProps: Object = {};
let mockResourceLocatorOpenUrlProps: Object = {};

const mockReact = require('react');

jest.mock('sulu-admin-bundle/utils/Translator');

jest.mock('sulu-admin-bundle/stores/userStore', () => ({}));

jest.mock('sulu-admin-bundle/stores/ResourceStore', () => jest.fn(function(resourceKey, id, observableOptions = {}) {
    this.resourceKey = resourceKey;
    this.id = id;
    this.locale = observableOptions.locale;

    mockExtendObservable(this, {
        data: {},
    });
}));

jest.mock(
    'sulu-admin-bundle/containers/Form/stores/ResourceFormStore',
    () => jest.fn(function(resourceStore, formKey, options) {
        this.resourceKey = resourceStore.resourceKey;
        this.id = resourceStore.id;
        this.locale = resourceStore.locale;
        this.options = options || {};
        this.resourceStore = resourceStore;
    })
);

jest.mock('sulu-admin-bundle/containers/Form/FormInspector', () => jest.fn(function(formStore) {
    this.id = formStore.id;
    this.locale = formStore.locale;
    this.options = formStore.options;
    this.resourceKey = formStore.resourceKey;
    this.errors = {};
    this.addFinishFieldHandler = jest.fn();
    this.getPathsByTag = jest.fn().mockReturnValue([]);
    this.getValueByPath = jest.fn((path) => formStore.resourceStore.data[path]);
    this.getSchemaEntryByPath = jest.fn().mockReturnValue({});
    this.isFieldModified = jest.fn().mockReturnValue(false);
}));

jest.mock('sulu-admin-bundle/services/Requester', () => ({
    post: jest.fn(),
}));

jest.mock('../../../../components/ResourceLocator', () => jest.fn((props) => {
    mockResourceLocatorProps = props;

    return mockReact.createElement('input', {
        disabled: props.disabled,
        onBlur: props.onBlur,
        onChange: (event) => props.onChange(event.target.value),
        value: props.value || '',
    });
}));

jest.mock('sulu-admin-bundle/components/Button', () => jest.fn((props) => {
    return mockReact.createElement(
        'button',
        {
            disabled: props.disabled,
            onClick: props.onClick,
            type: 'button',
        },
        props.children
    );
}));

jest.mock('../../../ResourceLocatorHistory', () => jest.fn((props) => {
    mockResourceLocatorHistoryProps = props;

    return mockReact.createElement('div');
}));

jest.mock('../../../ResourceLocatorOpenUrl', () => jest.fn((props) => {
    mockResourceLocatorOpenUrlProps = props;

    return mockReact.createElement('div');
}));

beforeEach(() => {
    mockResourceLocatorProps = {};
    mockResourceLocatorHistoryProps = {};
    mockResourceLocatorOpenUrlProps = {};
    Requester.post.mockReset();
    // $FlowFixMe
    userStore.contentLocale = undefined;
});

test('Pass props correctly to ResourceLocator', async() => {
    const formInspector = new FormInspector(
        new ResourceFormStore(
            new ResourceStore(
                'test',
                undefined,
                {'locale': observable.box('en')}
            ),
            'test'
        )
    );

    const {unmount} = render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            disabled={true}
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                defaultMode: 'tree_full_edit',
            }}
            formInspector={formInspector}
            value="/url"
        />
    );

    await waitFor(() => expect(mockResourceLocatorProps.mode).toBe('tree_full_edit'));

    expect(mockResourceLocatorProps.value).toBe('/url');
    expect(screen.getByRole('textbox')).toBeDisabled();
    expect(mockResourceLocatorProps.locale.get()).toBe('en');

    expect(() => unmount()).not.toThrow();
});

test('Render just slash instead of ResourceLocatorComponent if used on the homepage', async() => {
    const formInspector = new FormInspector(new ResourceFormStore(new ResourceStore('test'), 'test'));

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            disabled={true}
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                defaultMode: 'tree_leaf_edit',
            }}
            formInspector={formInspector}
            value="/"
        />
    );

    expect(await screen.findByText('/')).toBeInTheDocument();
    expect(mockResourceLocatorProps).toEqual({});
});

test('Pass correct options to ResourceLocatorHistory if resource already existed', async() => {
    const formInspector = new FormInspector(
        new ResourceFormStore(new ResourceStore('test', 1), 'test', {webspace: 'sulu'})
    );

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                historyResourceKey: 'route-histories',
                defaultMode: 'tree_leaf_edit',
                options: {history: true},
            }}
            formInspector={formInspector}
            schemaOptions={{}}
        />
    );

    await waitFor(() => expect(mockResourceLocatorHistoryProps.resourceKey).toBe('route-histories'));

    expect(mockResourceLocatorHistoryProps.options)
        .toEqual({history: true, webspace: 'sulu', resourceId: 1, resourceKey: 'test'});
    expect(mockResourceLocatorHistoryProps.disabled).toEqual(false);
});

const renderWithOpenUrl = (data: Object) => {
    const resourceStore = new ResourceStore('test', 1, {locale: observable.box('en')});
    // $FlowFixMe
    resourceStore.data = data;

    const formInspector = new FormInspector(new ResourceFormStore(resourceStore, 'test', {webspace: 'sulu'}));

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            fieldTypeOptions={{
                defaultMode: 'tree_leaf_edit',
                generationUrl: '/admin/api/resource-locators',
                routeUrl: '/admin/route-url',
            }}
            formInspector={formInspector}
            schemaOptions={{}}
        />
    );
};

test('Pass resource and webspaces to ResourceLocatorOpenUrl', async() => {
    renderWithOpenUrl({});

    await waitFor(() => expect(mockResourceLocatorOpenUrlProps.url).toBe('/admin/route-url'));

    expect(mockResourceLocatorOpenUrlProps.resourceKey).toBe('test');
    expect(mockResourceLocatorOpenUrlProps.resourceId).toBe(1);
    expect(mockResourceLocatorOpenUrlProps.locale).toBe('en');
    expect(mockResourceLocatorOpenUrlProps.webspaces).toEqual(['sulu']);
    expect(mockResourceLocatorOpenUrlProps.disabled).toBe(false);
});

test('Use the resource_key schemaOption for the generation, the history and the open url button', async() => {
    const formInspector = new FormInspector(
        new ResourceFormStore(new ResourceStore('test', 1, {locale: observable.box('en')}), 'test', {webspace: 'sulu'})
    );
    formInspector.getPathsByTag.mockReturnValue(['/title']);
    formInspector.getValueByPath.mockImplementation((path) => path === '/title' ? 'title-value' : undefined);
    Requester.post.mockReturnValue(Promise.resolve({resourceLocator: '/title-value'}));

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            fieldTypeOptions={{
                defaultMode: 'tree_leaf_edit',
                generationUrl: '/admin/api/resource-locators',
                historyResourceKey: 'route_histories',
                options: {history: true},
                routeUrl: '/admin/route-url',
            }}
            formInspector={formInspector}
            schemaOptions={{resource_key: {name: 'resource_key', value: 'route_owner'}}}
            value="/url"
        />
    );

    await waitFor(() => expect(mockResourceLocatorOpenUrlProps.resourceKey).toBe('route_owner'));
    expect(mockResourceLocatorHistoryProps.options.resourceKey).toBe('route_owner');

    await userEvent.type(screen.getByRole('textbox'), 'x');
    await userEvent.click(screen.getByText('sulu_admin.refresh_url'));

    expect(Requester.post).toHaveBeenCalledWith(
        '/admin/api/resource-locators',
        expect.objectContaining({resourceId: 1, resourceKey: 'route_owner'})
    );
});

test('Disable ResourceLocatorOpenUrl if the content has a workflow but nothing has been published', async() => {
    renderWithOpenUrl({'/workflowPlace': 'unpublished'});

    await waitFor(() => expect(mockResourceLocatorOpenUrlProps.disabled).toBe(true));
});

test('Keep ResourceLocatorOpenUrl enabled if a published version exists next to draft changes', async() => {
    renderWithOpenUrl({'/workflowPlace': 'draft', '/published': '2026-10-20T14:05:13+02:00'});

    await waitFor(() => expect(mockResourceLocatorOpenUrlProps.url).toBe('/admin/route-url'));

    expect(mockResourceLocatorOpenUrlProps.disabled).toBe(false);
});

test('Pass locale from userStore to ResourceLocator and ResourceLocatorHistory if form has no locale', async() => {
    const formInspector = new FormInspector(
        new ResourceFormStore(
            new ResourceStore('test', 1, {'locale': undefined}),
            'test',
            {webspace: 'sulu'}
        )
    );

    // $FlowFixMe
    userStore.contentLocale = 'cz';

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            disabled={true}
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                historyResourceKey: 'route-histories',
                defaultMode: 'tree_full_edit',
                options: {history: true},
            }}
            formInspector={formInspector}
        />
    );

    await waitFor(() => expect(mockResourceLocatorProps.mode).toBe('tree_full_edit'));

    expect(mockResourceLocatorProps.locale.get()).toBe('cz');
    expect(mockResourceLocatorHistoryProps.options.locale).toBe('cz');
});

test('Do not add an addFinishFieldHandler for URL generation if used on the homepage', () => {
    const formInspector = new FormInspector(new ResourceFormStore(new ResourceStore('test'), 'test'));

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                defaultMode: 'tree_leaf_edit',
            }}
            formInspector={formInspector}
            value="/"
        />
    );

    expect(formInspector.addFinishFieldHandler).not.toHaveBeenCalled();
});

test('Do not add an addFinishFieldHandler for URL generation if no generationUrl was passed', () => {
    const formInspector = new FormInspector(new ResourceFormStore(new ResourceStore('test'), 'test'));

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            fieldTypeOptions={{
                defaultMode: 'tree_leaf_edit',
            }}
            formInspector={formInspector}
        />
    );

    expect(formInspector.addFinishFieldHandler).not.toHaveBeenCalled();
});

test.each(['tree_leaf_edit', 'tree_full_edit'])('Set mode correctly from fieldTypeOptions', (mode) => {
    const formInspector = new FormInspector(new ResourceFormStore(new ResourceStore('test'), 'test'));

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                defaultMode: mode,
            }}
            formInspector={formInspector}
            value="/test/xxx"
        />
    );

    expect(mockResourceLocatorProps.mode).toBe(mode);
});

test.each(['tree_leaf_edit', 'tree_full_edit'])('Set mode correctly from schemaOptions', (mode) => {
    const formInspector = new FormInspector(new ResourceFormStore(new ResourceStore('test'), 'test'));

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                // invert to be sure that schemaOptions are used
                defaultMode: (mode === 'tree_leaf_edit' ? 'tree_full_edit' : 'tree_leaf_edit'),
            }}
            formInspector={formInspector}
            schemaOptions={{
                mode: {
                    name: 'mode',
                    value: mode,
                },
            }}
            value="/test/xxx"
        />
    );

    expect(mockResourceLocatorProps.mode).toBe(mode);
});

test('Should fire onFinish callback without argument when ResourceLocatorComponent is blurred', async() => {
    const formInspector = new FormInspector(new ResourceFormStore(new ResourceStore('test'), 'test'));
    const finishSpy = jest.fn();

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                defaultMode: 'tree_leaf_edit',
            }}
            formInspector={formInspector}
            onFinish={finishSpy}
        />
    );

    await waitFor(() => expect(mockResourceLocatorProps.mode).toBe('tree_leaf_edit'));

    mockResourceLocatorProps.onBlur('Test');

    expect(finishSpy).toHaveBeenCalledWith();
});

test('Should automatically request new URL when part field is finished on add form', async() => {
    const resourceStore = new ResourceStore('tests', undefined, {locale: observable.box('en')});
    const formInspector = new FormInspector(
        new ResourceFormStore(
            resourceStore,
            'test'
        )
    );
    const changeSpy = jest.fn();

    formInspector.getPathsByTag.mockReturnValue(['/title', '/subtitle']);
    resourceStore.data = {
        '/title': 'title-value',
        '/subtitle': 'subtitle-value',
    };

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            dataPath="/block/0/url"
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                defaultMode: 'tree_leaf_edit',
            }}
            formInspector={formInspector}
            onChange={changeSpy}
            schemaPath="/url"
        />
    );

    const finishFieldHandler = formInspector.addFinishFieldHandler.mock.calls[0][0];

    formInspector.getSchemaEntryByPath.mockReturnValue({
        tags: [
            {name: 'sulu.rlp.part'},
        ],
    });

    const resourceLocatorPromise = Promise.resolve({
        resourceLocator: '/test',
    });
    Requester.post.mockReturnValue(resourceLocatorPromise);

    finishFieldHandler('/block/0/title', '/title');

    expect(formInspector.getSchemaEntryByPath).toHaveBeenCalledWith('/title');
    expect(formInspector.getPathsByTag).toHaveBeenCalledWith('sulu.rlp.part');
    expect(Requester.post).toHaveBeenCalledWith(
        '/admin/api/resource-locators',
        {
            locale: 'en',
            resourceKey: 'tests',
            parts: {title: 'title-value', subtitle: 'subtitle-value'},
        }
    );

    await resourceLocatorPromise;
    expect(changeSpy).toHaveBeenCalledWith('/test');
});

test('Should request URL with parameters from FormInspector options, fieldTypeOptions and schemaOptions', async() => {
    const resourceStore = new ResourceStore('test', undefined, {locale: observable.box('en')});
    const formInspector = new FormInspector(
        new ResourceFormStore(
            resourceStore,
            'test',
            {webspace: 'example'}
        )
    );
    const changeSpy = jest.fn();

    formInspector.getPathsByTag.mockReturnValue(['/title', '/subtitle']);
    resourceStore.data = {
        '/title': 'title-value',
        '/subtitle': 'subtitle-value',
        '/propertyName': 'property-value',
    };

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            dataPath="/block/0/url"
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                defaultMode: 'tree_leaf_edit',
                resourceStorePropertiesToRequest: {
                    propertyName: 'requestParamKey',
                },
            }}
            formInspector={formInspector}
            onChange={changeSpy}
            schemaOptions={{
                route_schema: {name: 'route_schema', value: '/events/{implode("-", object)}'},
            }}
            schemaPath="/url"
        />
    );

    const finishFieldHandler = formInspector.addFinishFieldHandler.mock.calls[0][0];

    formInspector.getSchemaEntryByPath.mockReturnValue({
        tags: [
            {name: 'sulu.rlp.part'},
        ],
    });

    const resourceLocatorPromise = Promise.resolve({
        resourceLocator: '/test',
    });
    Requester.post.mockReturnValue(resourceLocatorPromise);

    finishFieldHandler('/block/0/title', '/title');

    expect(formInspector.getSchemaEntryByPath).toHaveBeenCalledWith('/title');
    expect(formInspector.getPathsByTag).toHaveBeenCalledWith('sulu.rlp.part');
    expect(Requester.post).toHaveBeenCalledWith(
        '/admin/api/resource-locators',
        {
            locale: 'en',
            parts: {title: 'title-value', subtitle: 'subtitle-value'},
            resourceKey: 'test',
            routeSchema: '/events/{implode("-", object)}',
            webspace: 'example',
            requestParamKey: 'property-value',
        }
    );

    await resourceLocatorPromise;
    expect(changeSpy).toHaveBeenCalledWith('/test');
});

test('Should not request new URL when part field is finished on edit form', () => {
    const resourceStore = new ResourceStore('test', 5, {locale: observable.box('en')});
    const formInspector = new FormInspector(
        new ResourceFormStore(
            resourceStore,
            'test'
        )
    );

    formInspector.getPathsByTag.mockReturnValue(['/title', '/subtitle']);
    resourceStore.data = {
        '/title': 'title-value',
        '/subtitle': 'subtitle-value',
    };

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            dataPath="/block/0/url"
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                defaultMode: 'tree_leaf_edit',
            }}
            formInspector={formInspector}
            schemaPath="/url"
            value="/url"
        />
    );

    const finishFieldHandler = formInspector.addFinishFieldHandler.mock.calls[0][0];

    formInspector.getSchemaEntryByPath.mockReturnValue({
        tags: [
            {name: 'sulu.rlp.part'},
        ],
    });

    finishFieldHandler('/block/0/title', '/title');
    expect(Requester.post).not.toHaveBeenCalled();
});

test('Should automatically request new URL when part field is finished on edit form with no existing URL', () => {
    const resourceStore = new ResourceStore('tests', 5, {locale: observable.box('en')});
    const formInspector = new FormInspector(
        new ResourceFormStore(
            resourceStore,
            'test'
        )
    );
    const changeSpy = jest.fn();

    formInspector.getPathsByTag.mockReturnValue(['/title']);
    resourceStore.data = {
        '/title': 'title-value',
    };

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            dataPath="/block/0/url"
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                defaultMode: 'tree_leaf_edit',
            }}
            formInspector={formInspector}
            onChange={changeSpy}
            schemaPath="/url"
            value={null}
        />
    );

    const finishFieldHandler = formInspector.addFinishFieldHandler.mock.calls[0][0];

    formInspector.getSchemaEntryByPath.mockReturnValue({
        tags: [
            {name: 'sulu.rlp.part'},
        ],
    });

    const resourceLocatorPromise = Promise.resolve({
        resourceLocator: '/test',
    });
    Requester.post.mockReturnValue(resourceLocatorPromise);

    finishFieldHandler('/block/0/title', '/title');

    expect(Requester.post).toHaveBeenCalledWith(
        '/admin/api/resource-locators',
        {
            locale: 'en',
            resourceKey: 'tests',
            resourceId: 5,
            routeSchema: undefined,
            parts: {title: 'title-value'},
        }
    );

    return resourceLocatorPromise.then(() => {
        expect(changeSpy).toHaveBeenCalledWith('/test');
    });
});

test('Should not request new URL when part field is finished if all parts are empty', () => {
    const resourceStore = new ResourceStore('tests', undefined, {locale: observable.box('en')});
    const formInspector = new FormInspector(
        new ResourceFormStore(
            resourceStore,
            'test'
        )
    );

    formInspector.getPathsByTag.mockReturnValue(['/title', '/subtitle']);
    resourceStore.data = {
        '/title': 'title-value',
        '/subtitle': 'subtitle-value',
    };

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            dataPath="/block/0/url"
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                defaultMode: 'tree_leaf_edit',
            }}
            formInspector={formInspector}
            schemaPath="/url"
        />
    );

    const finishFieldHandler = formInspector.addFinishFieldHandler.mock.calls[0][0];

    formInspector.getSchemaEntryByPath.mockReturnValue({
        tags: [
            {name: 'sulu.rlp.part'},
        ],
    });

    resourceStore.data = {
        '/title': '',
        '/subtitle': undefined,
    };

    finishFieldHandler('/block/0/title', '/title');

    expect(formInspector.getSchemaEntryByPath).toHaveBeenCalledWith('/title');
    expect(formInspector.getPathsByTag).toHaveBeenCalledWith('sulu.rlp.part');
    expect(Requester.post).not.toHaveBeenCalled();
});

test('Should not request new URL when part field is finished if input was already changed manually', async() => {
    const resourceStore = new ResourceStore('tests', undefined, {locale: observable.box('en')});
    const formInspector = new FormInspector(
        new ResourceFormStore(
            resourceStore,
            'test'
        )
    );

    formInspector.getPathsByTag.mockReturnValue(['/title', '/subtitle']);
    resourceStore.data = {
        '/title': 'title-value',
        '/subtitle': 'subtitle-value',
    };

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            dataPath="/block/0/url"
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                defaultMode: 'tree_leaf_edit',
            }}
            formInspector={formInspector}
            schemaPath="/url"
        />
    );

    await waitFor(() => expect(mockResourceLocatorProps.mode).toBe('tree_leaf_edit'));

    const finishFieldHandler = formInspector.addFinishFieldHandler.mock.calls[0][0];

    formInspector.getSchemaEntryByPath.mockReturnValue({
        tags: [
            {name: 'sulu.rlp.part'},
        ],
    });

    mockResourceLocatorProps.onChange('manual-change');

    finishFieldHandler('/block/0/title', '/title');

    expect(formInspector.getSchemaEntryByPath).toHaveBeenCalledWith('/title');
    expect(formInspector.getPathsByTag).toHaveBeenCalledWith('sulu.rlp.part');
    expect(Requester.post).not.toHaveBeenCalled();
});

test('Should not request new URL when field without the "sulu.rlp.part" tag is finished', () => {
    const resourceStore = new ResourceStore('tests', undefined, {locale: observable.box('en')});
    const formInspector = new FormInspector(
        new ResourceFormStore(
            resourceStore,
            'test'
        )
    );

    formInspector.getPathsByTag.mockReturnValue(['/title', '/subtitle']);
    resourceStore.data = {
        '/title': 'title-value',
        '/subtitle': 'subtitle-value',
    };

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            dataPath="/block/0/url"
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                defaultMode: 'tree_leaf_edit',
            }}
            formInspector={formInspector}
            schemaPath="/url"
        />
    );

    const finishFieldHandler = formInspector.addFinishFieldHandler.mock.calls[0][0];

    formInspector.getSchemaEntryByPath.mockReturnValue({
        tags: [
            {name: 'other-tag'},
        ],
    });

    finishFieldHandler('/block/0/title', '/title');

    expect(formInspector.getSchemaEntryByPath).toHaveBeenCalledWith('/title');
    expect(Requester.post).not.toHaveBeenCalled();
});

test('Should not request new URL when field without any tags has finished editing', () => {
    const resourceStore = new ResourceStore('tests', undefined, {locale: observable.box('en')});
    const formInspector = new FormInspector(
        new ResourceFormStore(
            resourceStore,
            'test'
        )
    );

    formInspector.getPathsByTag.mockReturnValue(['/title', '/subtitle']);
    resourceStore.data = {
        '/title': 'title-value',
        '/subtitle': 'subtitle-value',
    };

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            dataPath="/block/0/url"
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                defaultMode: 'tree_leaf_edit',
            }}
            formInspector={formInspector}
            schemaPath="/url"
        />
    );

    const finishFieldHandler = formInspector.addFinishFieldHandler.mock.calls[0][0];

    formInspector.getSchemaEntryByPath.mockReturnValue({});

    finishFieldHandler('/block/0/title', '/title');

    expect(formInspector.getSchemaEntryByPath).toHaveBeenCalledWith('/title');
    expect(Requester.post).not.toHaveBeenCalled();
});

test('Should enable refresh button when value of part field changes on edit form', async() => {
    const resourceStore = new ResourceStore('tests', 5);
    const formInspector = new FormInspector(
        new ResourceFormStore(
            resourceStore,
            'test'
        )
    );

    formInspector.getPathsByTag.mockReturnValue(['/title', '/subtitle']);
    resourceStore.data = {
        '/title': 'title-value',
        '/subtitle': 'subtitle-value',
    };

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            dataPath="/block/0/url"
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                defaultMode: 'tree_leaf_edit',
            }}
            formInspector={formInspector}
            schemaPath="/url"
            value="/existing-url"
        />
    );

    await waitFor(() => expect(screen.getByRole('button')).toBeDisabled());

    resourceStore.data['/title'] = 'new-title-value';

    await waitFor(() => expect(screen.getByRole('button')).toBeEnabled());
});

test('Should enable refresh button when input is changed manually on edit form', async() => {
    const user = userEvent.setup();
    const resourceStore = new ResourceStore('tests', 5);
    const formInspector = new FormInspector(
        new ResourceFormStore(
            resourceStore,
            'test'
        )
    );

    formInspector.getPathsByTag.mockReturnValue(['/title', '/subtitle']);
    resourceStore.data = {
        '/title': 'title-value',
        '/subtitle': 'subtitle-value',
    };

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            dataPath="/block/0/url"
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                defaultMode: 'tree_leaf_edit',
            }}
            formInspector={formInspector}
            schemaPath="/url"
        />
    );

    await waitFor(() => expect(screen.getByRole('button')).toBeDisabled());

    await user.type(screen.getByRole('textbox'), 'manual-change');

    await waitFor(() => expect(screen.getByRole('button')).toBeEnabled());
});

test('Should not enable refresh button when value of part field changes on add form', async() => {
    const resourceStore = new ResourceStore('tests', undefined);
    const formInspector = new FormInspector(
        new ResourceFormStore(
            resourceStore,
            'test'
        )
    );

    formInspector.getPathsByTag.mockReturnValue(['/title', '/subtitle']);
    resourceStore.data = {
        '/title': 'title-value',
        '/subtitle': 'subtitle-value',
    };

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            dataPath="/block/0/url"
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                defaultMode: 'tree_leaf_edit',
            }}
            formInspector={formInspector}
            schemaPath="/url"
        />
    );

    await waitFor(() => expect(screen.getByRole('button')).toBeDisabled());

    act(() => {
        resourceStore.data['/title'] = 'new-title-value';
    });

    expect(screen.getByRole('button')).toBeDisabled();
});

test('Should enable refresh button when input is changed manually on add form', async() => {
    const user = userEvent.setup();
    const resourceStore = new ResourceStore('tests', undefined);
    const formInspector = new FormInspector(
        new ResourceFormStore(
            resourceStore,
            'test'
        )
    );

    formInspector.getPathsByTag.mockReturnValue(['/title', '/subtitle']);
    resourceStore.data = {
        '/title': 'title-value',
        '/subtitle': 'subtitle-value',
    };

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            dataPath="/block/0/url"
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                defaultMode: 'tree_leaf_edit',
            }}
            formInspector={formInspector}
            schemaPath="/url"
        />
    );

    await waitFor(() => expect(screen.getByRole('button')).toBeDisabled());

    await user.type(screen.getByRole('textbox'), 'manual-change');

    await waitFor(() => expect(screen.getByRole('button')).toBeEnabled());
});

test('Should not enable refresh button when value of part field changes if all parts are empty', async() => {
    const user = userEvent.setup();
    const resourceStore = new ResourceStore('tests', 5);
    const formInspector = new FormInspector(
        new ResourceFormStore(
            resourceStore,
            'test'
        )
    );

    formInspector.getPathsByTag.mockReturnValue(['/title', '/subtitle']);
    resourceStore.data = {
        '/title': 'title-value',
        '/subtitle': 'subtitle-value',
    };

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            dataPath="/block/0/url"
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                defaultMode: 'tree_leaf_edit',
            }}
            formInspector={formInspector}
            schemaPath="/url"
        />
    );

    await waitFor(() => expect(screen.getByRole('button')).toBeDisabled());

    act(() => {
        resourceStore.data['/title'] = '';
        resourceStore.data['/subtitle'] = undefined;
    });

    expect(screen.getByRole('button')).toBeDisabled();

    await user.type(screen.getByRole('textbox'), 'manual-change');

    expect(screen.getByRole('button')).toBeDisabled();
});

test('Should request new URL with correct options and disable button when refresh button is clicked', async() => {
    const user = userEvent.setup();
    const resourceStore = new ResourceStore('test', 5, {locale: observable.box('en')});
    const formInspector = new FormInspector(
        new ResourceFormStore(
            resourceStore,
            'test',
            {webspace: 'example'}
        )
    );
    const changeSpy = jest.fn();

    formInspector.getPathsByTag.mockReturnValue(['/title', '/subtitle']);
    resourceStore.data = {
        '/title': 'title-value',
        '/subtitle': 'subtitle-value',
        '/propertyName': 'property-value',
    };

    render(
        <ResourceLocator
            {...fieldTypeDefaultProps}
            dataPath="/block/0/url"
            fieldTypeOptions={{
                generationUrl: '/admin/api/resource-locators',
                defaultMode: 'tree_leaf_edit',
                resourceStorePropertiesToRequest: {
                    propertyName: 'requestParamKey',
                },
            }}
            formInspector={formInspector}
            onChange={changeSpy}
            schemaPath="/url"
        />
    );
    const resourceLocatorPromise = Promise.resolve({
        resourceLocator: '/test',
    });
    Requester.post.mockReturnValue(resourceLocatorPromise);

    await waitFor(() => expect(screen.getByRole('button')).toBeDisabled());

    await user.type(screen.getByRole('textbox'), 'manual-change');
    await waitFor(() => expect(screen.getByRole('button')).toBeEnabled());

    await user.click(screen.getByRole('button'));

    expect(screen.getByRole('button')).toBeDisabled();
    expect(formInspector.getPathsByTag).toHaveBeenCalledWith('sulu.rlp.part');
    expect(Requester.post).toHaveBeenCalledWith(
        '/admin/api/resource-locators',
        {
            resourceId: 5,
            locale: 'en',
            parts: {title: 'title-value', subtitle: 'subtitle-value'},
            resourceKey: 'test',
            webspace: 'example',
            requestParamKey: 'property-value',
        }
    );

    await resourceLocatorPromise;
    expect(changeSpy).toHaveBeenCalledWith('/test');
});
