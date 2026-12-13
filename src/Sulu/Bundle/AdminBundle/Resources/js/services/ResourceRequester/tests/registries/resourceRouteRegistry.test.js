// @flow
import SymfonyRouting from 'fos-jsrouting/router';
import {observable} from 'mobx';
import resourceRouteRegistry from '../../registries/resourceRouteRegistry';

test('Set and get endpoints for given key', () => {
    SymfonyRouting.generate.mockImplementation((routeName, {value}) => {
        return routeName + '?value=' + value;
    });

    resourceRouteRegistry.setEndpoints({
        snippets: {
            routes: {
                detail: 'get_snippet',
                list: 'get_snippets',
            },
        },
    });

    expect(resourceRouteRegistry.getUrl('detail', 'snippets', {value: 1})).toEqual('get_snippet?value=1');
    expect(resourceRouteRegistry.getUrl('list', 'snippets', {value: 2})).toEqual('get_snippets?value=2');
});

test('Set and get endpoints for given key with date parameter', () => {
    SymfonyRouting.generate.mockImplementation((routeName, {value}) => {
        return routeName + '?value=' + value;
    });

    resourceRouteRegistry.setEndpoints({
        snippets: {
            routes: {
                detail: 'get_snippet',
                list: 'get_snippets',
            },
        },
    });

    expect(resourceRouteRegistry.getUrl('detail', 'snippets', {value: new Date('2013-12-24 00:00')}))
        .toEqual('get_snippet?value=2013-12-24 00:00');
    expect(resourceRouteRegistry.getUrl('list', 'snippets', {value: new Date('2020-09-07 00:00')}))
        .toEqual('get_snippets?value=2020-09-07 00:00');
});

test('Set and get endpoints for given key with boxed observable parameter', () => {
    SymfonyRouting.generate.mockImplementation((routeName, {value}) => {
        return routeName + '?value=' + value;
    });

    resourceRouteRegistry.setEndpoints({
        snippets: {
            routes: {
                detail: 'get_snippet',
                list: 'get_snippets',
            },
        },
    });

    expect(resourceRouteRegistry.getUrl('detail', 'snippets', {value: observable.box('boxed-value')}))
        .toEqual('get_snippet?value=boxed-value');
    expect(resourceRouteRegistry.getUrl('list', 'snippets', {value: observable.box('boxed-value')}))
        .toEqual('get_snippets?value=boxed-value');
});

test('Set and get endpoints for given key with date array parameter', () => {
    SymfonyRouting.generate.mockImplementation((routeName, {dates}) => {
        return routeName + '?dates=' + dates;
    });

    resourceRouteRegistry.setEndpoints({
        snippets: {
            routes: {
                detail: 'get_snippet',
                list: 'get_snippets',
            },
        },
    });

    expect(resourceRouteRegistry.getUrl(
        'detail',
        'snippets',
        {dates: [new Date('2013-12-24 12:00'), new Date('2020-12-24 00:00')]})
    ).toEqual('get_snippet?dates=2013-12-24 12:00,2020-12-24 00:00');
    expect(resourceRouteRegistry.getUrl(
        'list',
        'snippets',
        {dates: [new Date('2020-09-07 00:00'), new Date('2020-11-05 00:00')]})
    ).toEqual('get_snippets?dates=2020-09-07 00:00,2020-11-05 00:00');
});

test('Set and get endpoints for given key with date in object parameter', () => {
    resourceRouteRegistry.setEndpoints({
        snippets: {
            routes: {
                detail: 'get_snippet',
                list: 'get_snippets',
            },
        },
    });

    resourceRouteRegistry.getUrl('detail', 'snippets', {value: {name: 'test', date: new Date('2020-09-07 00:00')}});
    expect(SymfonyRouting.generate).toHaveBeenCalledWith(
        'get_snippet',
        {'value': {'name': 'test', 'date': '2020-09-07 00:00'}}
    );

    resourceRouteRegistry.getUrl('list', 'snippets', {value: {name: 'test', date: new Date('2020-09-07 00:00')}});
    expect(SymfonyRouting.generate).toHaveBeenCalledWith(
        'get_snippets',
        {'value': {'name': 'test', 'date': '2020-09-07 00:00'}}
    );
});

test('Throw exception when getting detail url for not existing key', () => {
    expect(() => resourceRouteRegistry.getUrl('detail', 'not-existing')).toThrow(/"not-existing"/);
});

test('Throw exception when getting list url for not existing key', () => {
    expect(() => resourceRouteRegistry.getUrl('list', 'not-existing')).toThrow(/"not-existing"/);
});

test('Throw exception when getting detail url for not existing detail url', () => {
    resourceRouteRegistry.setEndpoints({
        existing: {
            routes: {
                list: 'get_existing',
            },
        },
    });

    expect(() => resourceRouteRegistry.getUrl('detail', 'existing'))
        .toThrow(/no "detail" route for the resourceKey "existing"/);
});

test('Throw exception when getting detail url for not existing list url', () => {
    resourceRouteRegistry.setEndpoints({
        existing: {
            routes: {
                detail: 'get_existings',
            },
        },
    });

    expect(() => resourceRouteRegistry.getUrl('list', 'existing'))
        .toThrow(/no "list" route for the resourceKey "existing"/);
});

test('Should tell whether a url of a given type can be generated for a resourceKey', () => {
    resourceRouteRegistry.setEndpoints({
        snippets: {
            routes: {
                detail: 'get_snippet',
                prefill: 'get_snippet_prefill',
            },
        },
        tags: {
            routes: {
                list: 'get_tags',
            },
        },
    });

    expect(resourceRouteRegistry.hasUrl('detail', 'snippets')).toEqual(true);
    expect(resourceRouteRegistry.hasUrl('prefill', 'snippets')).toEqual(true);
    expect(resourceRouteRegistry.hasUrl('list', 'snippets')).toEqual(false);
    expect(resourceRouteRegistry.hasUrl('prefill', 'tags')).toEqual(false);
    expect(resourceRouteRegistry.hasUrl('prefill', 'unknown')).toEqual(false);
});

test('Put a parameter named like a route placeholder in the path and any other parameter in the query', () => {
    SymfonyRouting.generate.mockImplementation((routeName, parameters) => {
        const {id, ...query} = parameters;
        const queryString = Object.keys(query).map((key) => key + '=' + query[key]).join('&');

        return '/admin/api/tags' + (id !== undefined ? '/' + id : '') + (queryString ? '?' + queryString : '');
    });

    resourceRouteRegistry.setEndpoints({tags: {routes: {detail: 'get_tag'}}});

    expect(resourceRouteRegistry.getUrl('detail', 'tags', {id: 5, locale: 'en'}))
        .toEqual('/admin/api/tags/5?locale=en');
    expect(resourceRouteRegistry.getUrl('detail', 'tags', {entityId: 5, locale: 'en'}))
        .toEqual('/admin/api/tags?entityId=5&locale=en');
});

test('Encode semicolons in the query of the generated url', () => {
    SymfonyRouting.generate.mockReturnValue('/admin/api/contacts.csv?flat=true&delimiter=;&search=Spring;Summer,a');

    resourceRouteRegistry.setEndpoints({
        contacts: {
            routes: {
                list: 'get_contacts',
            },
        },
    });

    expect(resourceRouteRegistry.getUrl('list', 'contacts', {delimiter: ';'}))
        .toEqual('/admin/api/contacts.csv?flat=true&delimiter=%3B&search=Spring%3BSummer,a');
});

test('Keep semicolons in the path of the generated url', () => {
    SymfonyRouting.generate.mockReturnValue('/admin/api/a;b/contacts?delimiter=;');

    resourceRouteRegistry.setEndpoints({
        contacts: {
            routes: {
                list: 'get_contacts',
            },
        },
    });

    expect(resourceRouteRegistry.getUrl('list', 'contacts'))
        .toEqual('/admin/api/a;b/contacts?delimiter=%3B');
});

test('Return a url without query unchanged', () => {
    SymfonyRouting.generate.mockReturnValue('/admin/api/contacts');

    resourceRouteRegistry.setEndpoints({
        contacts: {
            routes: {
                list: 'get_contacts',
            },
        },
    });

    expect(resourceRouteRegistry.getUrl('list', 'contacts')).toEqual('/admin/api/contacts');
});
