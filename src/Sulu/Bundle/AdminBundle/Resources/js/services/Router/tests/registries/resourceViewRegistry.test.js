//@flow
import resourceViewRegistry from '../../registries/resourceViewRegistry';
import routeRegistry from '../../registries/routeRegistry';

beforeEach(() => {
    resourceViewRegistry.clear();
    routeRegistry.clear();
});

test('Clear routes from ResourceViewRegistry should empty list', () => {
    resourceViewRegistry.addResourceViews({
        resource: {
            views: {
                list: 'sulu_page.pages_list',
                detail: 'sulu_page.page_edit_form',
            },
        },
    });

    expect(Object.keys(resourceViewRegistry.resourceViews)).toHaveLength(1);

    resourceViewRegistry.clear();
    expect(Object.keys(resourceViewRegistry.resourceViews)).toHaveLength(0);
});

test('Get view from RouteRegistry', () => {
    resourceViewRegistry.addResourceViews({
        pages: {
            views: {
                list: 'sulu_page.pages_list',
                detail: 'sulu_page.page_edit_form',
            },
        },
    });

    const listView = resourceViewRegistry.get('list', 'pages');
    const detailView = resourceViewRegistry.get('detail', 'pages');

    expect(listView).toBe('sulu_page.pages_list');
    expect(detailView).toBe('sulu_page.page_edit_form');
});

test('Get a non-existing resource should throw an exception', () => {
    expect(() => resourceViewRegistry.get('detail', 'not-exist'))
        .toThrow('The resource "not-exist" was not found.');
});

test('Get a non-existing view should throw an exception', () => {
    resourceViewRegistry.addResourceViews({
        pages: {
            views: {
                list: 'sulu_page.pages_list',
                detail: 'sulu_page.page_edit_form',
            },
        },
    });

    expect(() => resourceViewRegistry.get('non-exist', 'pages'))
        .toThrow('The resource view "non-exist" for resource "pages" was not found.');
});

test('Has view from RouteRegistry should return true if exists', () => {
    resourceViewRegistry.addResourceViews({
        pages: {
            views: {
                detail: 'sulu_page.page_edit_form',
            },
        },
    });

    expect(resourceViewRegistry.has('detail', 'pages')).toBe(true);
});

test('Has view from RouteRegistry should return false if not exists', () => {
    expect(resourceViewRegistry.has('detail', 'pages')).toBe(false);
});

test('Has view from RouteRegistry should return false if view name contains a placeholder', () => {
    resourceViewRegistry.addResourceViews({
        snippets: {
            views: {
                detail: 'sulu_snippet.snippet.edit_tabs_{group}',
            },
        },
    });

    expect(resourceViewRegistry.has('detail', 'snippets')).toBe(false);
});

test('Get url of a resource view', () => {
    routeRegistry.addCollection([
        {
            attributeDefaults: {webspace: 'sulu'},
            name: 'sulu_page.page_edit_form',
            path: '/webspaces/:webspace/pages/:locale/:id',
            type: 'sulu_page.page_tabs',
        },
    ]);
    resourceViewRegistry.addResourceViews({pages: {views: {detail: 'sulu_page.page_edit_form'}}});

    expect(resourceViewRegistry.getUrl('detail', 'pages', {id: 3, locale: 'en'}))
        .toBe('#/webspaces/sulu/pages/en/3');
    expect(resourceViewRegistry.getUrl('detail', 'pages', {id: 3, locale: 'en', webspace: 'example'}))
        .toBe('#/webspaces/example/pages/en/3');
    expect(() => resourceViewRegistry.getUrl('detail', 'pages', {id: 3})).toThrow('locale');
});

test('Get url of a resource view with a placeholder in its name', () => {
    routeRegistry.addCollection([
        {
            name: 'sulu_snippet.snippet.edit_tabs_footer',
            path: '/snippets/footer/:locale/:id',
            type: 'sulu_admin.resource_tabs',
        },
    ]);
    resourceViewRegistry.addResourceViews({snippets: {views: {detail: 'sulu_snippet.snippet.edit_tabs_{group}'}}});

    expect(resourceViewRegistry.getUrl('detail', 'snippets', {group: 'footer', id: 3, locale: 'en'}))
        .toBe('#/snippets/footer/en/3');
    expect(() => resourceViewRegistry.getUrl('detail', 'snippets', {id: 3, locale: 'en'}))
        .toThrow('sulu_snippet.snippet.edit_tabs_{group}');
});
