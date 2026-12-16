// @flow
import React from 'react';
import {Observer} from 'mobx-react';
import {render, screen} from '@testing-library/react';
import {ResourceRequester} from 'sulu-admin-bundle/services';
import MediaSelectionBlockPreviewTransformer
    from '../../blockPreviewTransformers/MediaSelectionBlockPreviewTransformer';

jest.mock('sulu-admin-bundle/services', () => ({
    ResourceRequester: {
        get: jest.fn(),
    },
}));

jest.mock('sulu-admin-bundle/stores/userStore', () => ({
    contentLocale: 'de',
}));

const SCHEMA = {type: 'media_selection'};
const MEDIA_URL = '/admin/media/redirect/media/:id';

const fetchMock = jest.fn();

beforeEach(() => {
    // eslint-disable-next-line no-undef
    global.fetch = fetchMock;
    fetchMock.mockReset();
    fetchMock.mockResolvedValue({status: 200});
    ResourceRequester.get.mockReset();
});

test('Render thumbnails for the selected media', () => {
    const transformer = new MediaSelectionBlockPreviewTransformer(MEDIA_URL);

    expect(transformer.transform({ids: [3, 7]}, SCHEMA, 'en')).toMatchSnapshot();
});

test('Render at most eight thumbnails', () => {
    const transformer = new MediaSelectionBlockPreviewTransformer(MEDIA_URL);

    const value = {ids: [3, 7, 9, 11, 13, 2, 1, 4, 5]};
    expect(transformer.transform(value, SCHEMA, 'en')).toMatchSnapshot();
});

test('Render nothing for an empty selection', () => {
    const transformer = new MediaSelectionBlockPreviewTransformer(MEDIA_URL);
    expect(transformer.transform({ids: []})).toMatchSnapshot();
});

test('Render nothing for an invalid selection', () => {
    const transformer = new MediaSelectionBlockPreviewTransformer(MEDIA_URL);
    expect(transformer.transform('')).toMatchSnapshot();
});

test('Render the MIME type indicator when the thumbnail is unavailable', async() => {
    const transformer = new MediaSelectionBlockPreviewTransformer(MEDIA_URL);
    fetchMock.mockResolvedValue({status: 404});
    ResourceRequester.get.mockResolvedValue({mimeType: 'application/vnd.ms-excel'});

    render(<Observer>{() => transformer.transform({ids: [1, 2, 3]})}</Observer>);

    const url = '/admin/media/redirect/media/1?locale=de&format=sulu-50x50';
    expect(screen.getAllByRole('img')[0]).toHaveAttribute('src', url);
    expect(fetchMock).toHaveBeenCalledWith(url);
    expect(await screen.findAllByLabelText('fa-file-excel-o')).toHaveLength(3);
    for (const id of [1, 2, 3]) {
        expect(ResourceRequester.get).toHaveBeenCalledWith('media', {id, locale: 'de'});
    }
});
