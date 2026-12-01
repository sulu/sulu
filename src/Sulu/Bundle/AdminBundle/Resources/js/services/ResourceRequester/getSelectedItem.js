// @flow
import ResourceRequester from '.';

/**
 * Loads an item to show it as selected. Somebody may be allowed to list an item without being allowed to open it, so a
 * forbidden item is taken from the list.
 */
export default function getSelectedItem(resourceKey: string, parameters: Object): Promise<Object> {
    return ResourceRequester.get(resourceKey, parameters).catch((error) => {
        if (error.status !== 403) {
            return Promise.reject(error);
        }

        const {id, ...options} = parameters;
        // a failing list request keeps the 403, because a 404 would clear the selection
        const rejectWithError = () => Promise.reject(error);

        return ResourceRequester.getList(resourceKey, {...options, ids: id, limit: undefined, page: 1}).then(
            (data) => data._embedded[resourceKey].find((item) => item.id === id) || rejectWithError(),
            rejectWithError
        );
    });
}
