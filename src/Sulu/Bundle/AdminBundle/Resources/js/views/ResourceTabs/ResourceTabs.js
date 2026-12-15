// @flow
import React from 'react';
import {autorun, computed, observable, toJS, untracked} from 'mobx';
import {observer} from 'mobx-react';
import jexl from 'jexl';
import Loader from '../../components/Loader';
import Tabs from '../../views/Tabs';
import ResourceStore from '../../stores/ResourceStore';
import {Route} from '../../services/Router';
import resourceTabsStyles from './resourceTabs.scss';
import type {AttributeMap} from '../../services/Router';
import type {ViewProps} from '../../containers/ViewRenderer';

type Props = {
    ...ViewProps,
    locales?: Array<string>,
    titleProperty?: string,
};

@observer
class ResourceTabs extends React.Component<Props> {
    resourceStore: ResourceStore;
    reloadResourceStoreOnRouteChangeDisposer: () => void;
    disposeCreateResourceStoreOnRouteChangeDisposer: () => void;
    createResourceStoreDisposer: () => void;

    @computed get router() {
        return this.props.router;
    }

    @computed get route() {
        return this.props.route;
    }

    @computed get idRouterAttribute(): string {
        const {
            route: {
                options: {
                    idRouterAttribute = 'id',
                },
            },
        } = this.props;

        return idRouterAttribute;
    }

    @computed get id() {
        const {
            router: {
                attributes: {
                    [this.idRouterAttribute]: id,
                },
            },
        } = this.props;

        if (id !== undefined && typeof id !== 'string' && typeof id !== 'number') {
            throw new Error(
                'The "' + this.idRouterAttribute + '" router attribute must be a string or a number if given!'
            );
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

        if (!resourceKey) {
            throw new Error('The route does not define the mandatory "resourceKey" option');
        }

        return resourceKey;
    }

    getTabRoute(route: ?Route): ?Route {
        let tabRoute = route;
        while (tabRoute && !this.route.children.includes(tabRoute)) {
            tabRoute = tabRoute.parent;
        }

        // Before the tabs redirect to a tab, the resource is loaded for the tab they will open
        return tabRoute || this.tabRouteWithHighestPriority;
    }

    getResourceRequestOptions(route: ?Route, attributes: AttributeMap): {[string]: mixed} {
        const tabRoute = this.getTabRoute(route);
        if (!tabRoute) {
            return {};
        }

        const {
            resourceKey,
            routerAttributesToFormRequest: tabRouterAttributesToFormRequest = {},
        } = tabRoute.options;

        // A tab with a resourceKey of its own loads its resource itself, so the attributes of that tab are not used
        const hasOwnResourceKey = resourceKey && resourceKey !== this.resourceKey;

        const resourceRequestOptions = {};
        [
            this.route.options.routerAttributesToFormRequest,
            hasOwnResourceKey ? undefined : tabRouterAttributesToFormRequest,
        ].forEach((routerAttributesToFormRequest = {}) => {
            Object.keys(toJS(routerAttributesToFormRequest)).forEach((key) => {
                const formOptionKey = routerAttributesToFormRequest[key];
                const attributeName = isNaN(key) ? key : formOptionKey;

                resourceRequestOptions[formOptionKey] = attributes[attributeName];
            });
        });

        return resourceRequestOptions;
    }

    constructor(props: Props) {
        super(props);

        this.createResourceStoreDisposer = autorun(this.createResourceStore);

        this.disposeCreateResourceStoreOnRouteChangeDisposer = this.router.addUpdateRouteHook(
            this.disposeCreateResourceStoreOnRouteChange
        );

        this.reloadResourceStoreOnRouteChangeDisposer = this.router.addUpdateRouteHook(
            this.reloadResourceStoreOnRouteChange
        );
    }

    createResourceStore = () => {
        const options = {};
        if (this.locales) {
            options.locale = observable.box();
            this.router.bind('locale', options.locale);
        }

        if (this.resourceStore) {
            this.resourceStore.destroy();
        }

        this.resourceStore = new ResourceStore(
            this.resourceKey,
            this.id,
            options,
            untracked(() => this.getResourceRequestOptions(this.router.route, this.router.attributes))
        );
    };

    disposeCreateResourceStoreOnRouteChange = (route: ?Route) => {
        // This only works for the first level of childs
        if (!this.route.children.includes(route) && this.route !== route) {
            // Avoid loading data for the old resourceKey with the new ID when switching to a different form
            this.createResourceStoreDisposer();
        }

        return true;
    };

    reloadResourceStoreOnRouteChange = (route: ?Route, attributes: ?AttributeMap) => {
        if (attributes && this.id !== attributes[this.idRouterAttribute]) {
            // No reload necessary, because if the ID changes the resourceStore itself will reload
            return true;
        }

        if (this.router.route === this.route || this.router.route === route) {
            // The tab the tabs redirect to might be another one than the resource was loaded for
            this.updateLoadOptions(route, attributes);

            return true;
        }

        // This only works for the first level of childs
        if (this.route.children.includes(route) || this.route === route) {
            this.updateLoadOptions(route, attributes);
            this.resourceStore.reload();
        }

        return true;
    };

    updateLoadOptions(route: ?Route, attributes: ?AttributeMap) {
        this.resourceStore.loadOptions = this.getResourceRequestOptions(route, attributes || this.router.attributes);
    }

    componentWillUnmount() {
        this.resourceStore.destroy();
        this.reloadResourceStoreOnRouteChangeDisposer();
        this.createResourceStoreDisposer();
        this.disposeCreateResourceStoreOnRouteChangeDisposer();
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

    @computed get title() {
        const {
            route: {
                options: {
                    titleProperty: routeTitleProperty,
                },
            },
            titleProperty,
        } = this.props;

        if (!this.resourceStore.initialized && this.resourceStore.loading) {
            return undefined;
        }

        return this.resourceStore.data[titleProperty || routeTitleProperty];
    }

    @computed get sortedTabRoutes(): Array<Object> {
        const {route} = this.props;

        return route.children.concat()
            .sort((childRoute1, childRoute2) => {
                const {tabOrder: tabOrder1 = 0} = childRoute1.options;
                const {tabOrder: tabOrder2 = 0} = childRoute2.options;

                return tabOrder1 - tabOrder2;
            });
    }

    @computed get tabRouteWithHighestPriority(): ?Route {
        return this.sortedTabRoutes.reduce((prioritizedRoute, route) => {
            const {tabPriority: highestTabPriority = 0} = prioritizedRoute ? prioritizedRoute.options : {};
            const {tabPriority = 0} = route.options;

            return prioritizedRoute && highestTabPriority >= tabPriority ? prioritizedRoute : route;
        }, undefined);
    }

    @computed get visibleTabRoutes(): Array<Object> {
        const data = toJS(this.resourceStore.data);

        return this.sortedTabRoutes
            .filter((childRoute) => {
                const {
                    options: {
                        tabCondition,
                    },
                } = childRoute;

                return !tabCondition || jexl.evalSync(tabCondition, data);
            });
    }

    render() {
        const {children} = this.props;

        const childComponent = children
            ? children({locales: this.locales, resourceStore: this.resourceStore, title: this.title})
            : null;

        const selectedRouteIndex = childComponent
            ? this.visibleTabRoutes.findIndex((childRoute) => childRoute === childComponent.props.route)
            : undefined;

        return this.resourceStore.initialized
            ? (
                <Tabs {...this.props} routeChildren={this.visibleTabRoutes} selectedIndex={selectedRouteIndex}>
                    {() => childComponent}
                </Tabs>
            )
            : (
                <div className={resourceTabsStyles.loader}>
                    <Loader />
                </div>
            );
    }
}

export default ResourceTabs;
