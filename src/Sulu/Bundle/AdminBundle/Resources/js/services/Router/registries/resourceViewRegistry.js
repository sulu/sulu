// @flow
import {compile} from 'path-to-regexp';
import routeRegistry from './routeRegistry';
import type {ResourceViewsMap} from '../types';

class ResourceViewRegistry {
    resourceViews: ResourceViewsMap;

    constructor() {
        this.clear();
    }

    clear() {
        this.resourceViews = {};
    }

    addResourceViews(resourceViews: ResourceViewsMap) {
        Object.keys(resourceViews).forEach((resourceKey) => {
            if (this.resourceViews[resourceKey]) {
                throw new Error('The resource views for "' + resourceKey + '" has already be configured.');
            }

            this.resourceViews[resourceKey] = resourceViews[resourceKey];
        });
    }

    has(view: string, resourceKey: string): boolean {
        if (!this.resourceViews[resourceKey]) {
            return false;
        }

        const viewName = this.resourceViews?.[resourceKey]?.views?.[view];

        // placeholders like "{group}" are only resolved by getUrl, which knows the attributes
        return viewName !== undefined && !viewName.includes('{');
    }

    get(view: string, resourceKey: string): string {
        if (typeof this.resourceViews[resourceKey] !== 'object') {
            throw new Error('The resource "' + resourceKey + '" was not found.');
        }

        if (typeof this.resourceViews[resourceKey].views[view] !== 'string') {
            throw new Error('The resource view "' + view + '" for resource "' + resourceKey + '" was not found.');
        }

        return this.resourceViews[resourceKey].views[view];
    }

    getUrl(view: string, resourceKey: string, attributes: Object = {}): string {
        const viewName = this.get(view, resourceKey).replace(
            /{(\w+)}/g,
            (placeholder, attribute) => attributes[attribute] || placeholder
        );
        const {attributeDefaults, path} = routeRegistry.get(viewName);

        return '#' + compile(path)({...attributeDefaults, ...attributes});
    }
}

export default new ResourceViewRegistry();
