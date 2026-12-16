// @flow
import {waitFor} from '@testing-library/react';
import {ResourceRequester} from 'sulu-admin-bundle/services';
import MediaPreviewStore from '../../stores/MediaPreviewStore';

jest.mock('sulu-admin-bundle/services', () => ({
    ResourceRequester: {
        get: jest.fn(),
    },
}));

jest.mock('sulu-admin-bundle/stores/userStore', () => ({
    get contentLocale() {
        return mockContentLocale;
    },
}));

const MEDIA_URL = '/admin/media/redirect/media/:id';
const fetchMock = jest.fn();
let mockContentLocale: string;

beforeEach(() => {
    mockContentLocale = 'de';
    // eslint-disable-next-line no-undef
    global.fetch = fetchMock;
    fetchMock.mockReset();
    ResourceRequester.get.mockReset();
    ResourceRequester.get.mockResolvedValue({id: 5, mimeType: 'application/pdf'});
});

test('Use the content locale for the thumbnail and skip metadata when it is available', async() => {
    const store = new MediaPreviewStore(MEDIA_URL);
    const response = Promise.resolve({status: 200});
    fetchMock.mockReturnValue(response);

    const preview = store.get(5);
    await response;

    expect(preview.url).toBe('/admin/media/redirect/media/5?locale=de&format=sulu-50x50');
    expect(fetchMock).toHaveBeenCalledWith(preview.url);
    expect(preview.imageAvailable).toBe(true);
    expect(ResourceRequester.get).not.toHaveBeenCalled();
});

test('Prefer the form locale for both the thumbnail and the fallback after a 404', async() => {
    const store = new MediaPreviewStore(MEDIA_URL);
    fetchMock.mockResolvedValue({status: 404});

    const preview = store.get(5, 'en');

    await waitFor(() => expect(preview.mimeType).toBe('application/pdf'));
    expect(preview.imageAvailable).toBe(false);
    expect(fetchMock).toHaveBeenCalledWith('/admin/media/redirect/media/5?locale=en&format=sulu-50x50');
    expect(ResourceRequester.get).toHaveBeenCalledWith('media', {id: 5, locale: 'en'});
});

test('Keep a late thumbnail fallback in its original form locale after switching languages', async() => {
    const store = new MediaPreviewStore(MEDIA_URL);
    mockContentLocale = 'en';
    const englishResponse = Promise.resolve({status: 200});
    const germanResponse = englishResponse.then(() => ({status: 404}));
    fetchMock.mockReturnValueOnce(germanResponse);
    fetchMock.mockReturnValueOnce(englishResponse);

    const germanPreview = store.get(5, 'de');
    const englishPreview = store.get(5, 'en');
    await englishResponse;

    expect(fetchMock).toHaveBeenCalledWith('/admin/media/redirect/media/5?locale=de&format=sulu-50x50');
    expect(fetchMock).toHaveBeenCalledWith('/admin/media/redirect/media/5?locale=en&format=sulu-50x50');
    expect(ResourceRequester.get).not.toHaveBeenCalled();

    await waitFor(() => expect(germanPreview.mimeType).toBe('application/pdf'));
    expect(ResourceRequester.get).toHaveBeenCalledTimes(1);
    expect(ResourceRequester.get).toHaveBeenCalledWith('media', {id: 5, locale: 'de'});
    expect(germanPreview.imageAvailable).toBe(false);
    expect(englishPreview.imageAvailable).toBe(true);
    expect(englishPreview.mimeType).toBeNull();
});

test('Keep the original locale for a failed request when the content locale changes', async() => {
    const store = new MediaPreviewStore(MEDIA_URL);
    fetchMock.mockRejectedValueOnce(new Error('Network error'));
    fetchMock.mockResolvedValue({status: 200});

    const germanPreview = store.get(5);
    mockContentLocale = 'en';
    const englishPreview = store.get(5);

    await waitFor(() => expect(germanPreview.mimeType).toBe('application/pdf'));
    expect(fetchMock).toHaveBeenCalledWith('/admin/media/redirect/media/5?locale=de&format=sulu-50x50');
    expect(fetchMock).toHaveBeenCalledWith('/admin/media/redirect/media/5?locale=en&format=sulu-50x50');
    expect(ResourceRequester.get).toHaveBeenCalledTimes(1);
    expect(ResourceRequester.get).toHaveBeenCalledWith('media', {id: 5, locale: 'de'});
    expect(englishPreview.imageAvailable).toBe(true);
    expect(englishPreview.mimeType).toBeNull();
});

test('Reuse pending and completed requests for the same media and locale', async() => {
    const store = new MediaPreviewStore(MEDIA_URL);
    fetchMock.mockResolvedValue({status: 404});

    const preview = store.get(5);
    const pendingPreview = store.get(5, 'de');

    await waitFor(() => expect(preview.mimeType).toBe('application/pdf'));
    expect(pendingPreview.mimeType).toBe('application/pdf');
    expect(store.get(5, 'de').mimeType).toBe('application/pdf');
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(ResourceRequester.get).toHaveBeenCalledTimes(1);
});
