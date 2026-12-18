// @flow
import React from 'react';
import {Observer} from 'mobx-react';
import {render, screen} from '@testing-library/react';
import {ResourceRequester} from 'sulu-admin-bundle/services';
import SingleMediaSelectionBlockPreviewTransformer
    from '../../blockPreviewTransformers/SingleMediaSelectionBlockPreviewTransformer';

jest.mock('sulu-admin-bundle/services', () => ({
    ResourceRequester: {
        get: jest.fn(),
    },
}));

jest.mock('sulu-admin-bundle/stores/userStore', () => ({
    contentLocale: 'en',
}));

const SCHEMA = {type: 'single_media_selection'};
const MEDIA_URL = '/admin/media/redirect/media/:id';

const fetchMock = jest.fn();

beforeEach(() => {
    // eslint-disable-next-line no-undef
    global.fetch = fetchMock;
    fetchMock.mockReset();
    fetchMock.mockResolvedValue({status: 200});
    ResourceRequester.get.mockReset();
});

test('Render a thumbnail for the selected media item', () => {
    const transformer = new SingleMediaSelectionBlockPreviewTransformer(MEDIA_URL);

    expect(transformer.transform({id: 5}, SCHEMA, 'en')).toMatchSnapshot();
});

test('Update the thumbnail when the form locale changes for the same media item', () => {
    const transformer = new SingleMediaSelectionBlockPreviewTransformer(MEDIA_URL);
    const value = {id: 5};
    const {rerender} = render(transformer.transform(value, SCHEMA, 'en'));
    expect(screen.getByRole('img')).toHaveAttribute('src', '/admin/media/redirect/media/5?locale=en&format=sulu-50x50');

    rerender(transformer.transform(value, SCHEMA, 'de'));

    const url = '/admin/media/redirect/media/5?locale=de&format=sulu-50x50';
    expect(screen.getByRole('img')).toHaveAttribute('src', url);
    expect(fetchMock).toHaveBeenCalledWith(url);
    expect(fetchMock).toHaveBeenCalledTimes(2);
});

test('Render nothing for an empty selection', () => {
    const transformer = new SingleMediaSelectionBlockPreviewTransformer(MEDIA_URL);

    expect(transformer.transform({})).toMatchSnapshot();
});

test('Render nothing for an invalid selection', () => {
    const transformer = new SingleMediaSelectionBlockPreviewTransformer(MEDIA_URL);

    expect(transformer.transform('')).toMatchSnapshot();
});

test('Render the MIME type indicator when the thumbnail is unavailable', async() => {
    const transformer = new SingleMediaSelectionBlockPreviewTransformer(MEDIA_URL);
    fetchMock.mockResolvedValue({status: 404});
    ResourceRequester.get.mockResolvedValue({id: 123, mimeType: 'application/vnd.ms-excel'});

    const value = {id: 123};
    const {container} = render(<Observer>{() => transformer.transform(value, SCHEMA, 'de')}</Observer>);

    const url = '/admin/media/redirect/media/123?locale=de&format=sulu-50x50';
    expect(screen.getByRole('img')).toHaveAttribute('src', url);
    expect(fetchMock).toHaveBeenCalledWith(url);
    expect(await screen.findByLabelText('fa-file-excel-o')).toBeInTheDocument();
    // eslint-disable-next-line testing-library/no-container
    expect(container.querySelector('.mimeTypeIndicator')).toMatchSnapshot();
    expect(ResourceRequester.get).toHaveBeenCalledWith('media', {id: 123, locale: 'de'});
});
