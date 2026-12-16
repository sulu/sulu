// @flow
import {waitFor} from '@testing-library/react';
import {ResourceRequester} from 'sulu-admin-bundle/services';
import MediaPreviewStore from '../../stores/MediaPreviewStore';

jest.mock('sulu-admin-bundle/services', () => ({
    ResourceRequester: {
        get: jest.fn(),
    },
}));

const MEDIA_URL = '/admin/media/redirect/media/:id';
const fetchMock = jest.fn();

beforeEach(() => {
    // eslint-disable-next-line no-undef
    global.fetch = fetchMock;
    fetchMock.mockReset();
    ResourceRequester.get.mockReset();
    ResourceRequester.get.mockResolvedValue({id: 5, mimeType: 'application/pdf'});
});

test('Skip metadata when the thumbnail is available', async() => {
    const store = new MediaPreviewStore(MEDIA_URL);
    const response = Promise.resolve({status: 200});
    fetchMock.mockReturnValue(response);

    const preview = store.get(5);
    await response;

    expect(preview.url).toBe('/admin/media/redirect/media/5?locale=en&format=sulu-50x50');
    expect(fetchMock).toHaveBeenCalledWith(preview.url);
    expect(preview.imageAvailable).toBe(true);
    expect(ResourceRequester.get).not.toHaveBeenCalled();
});

test('Reuse pending and completed requests for the same media item', async() => {
    const store = new MediaPreviewStore(MEDIA_URL);
    fetchMock.mockResolvedValue({status: 404});

    const preview = store.get(5);
    const pendingPreview = store.get(5);

    await waitFor(() => expect(preview.mimeType).toBe('application/pdf'));
    expect(pendingPreview.mimeType).toBe('application/pdf');
    expect(store.get(5).mimeType).toBe('application/pdf');
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(ResourceRequester.get).toHaveBeenCalledTimes(1);
});
