// @flow
import ResourceRequester from '..';
import getSelectedItem from '../getSelectedItem';

jest.mock('..', () => ({
    get: jest.fn(),
    getList: jest.fn(),
}));

beforeEach(() => {
    jest.clearAllMocks();
});

test('Should return the loaded item without asking the list', async() => {
    ResourceRequester.get.mockReturnValue(Promise.resolve({id: 'a'}));

    await expect(getSelectedItem('articles', {id: 'a', locale: 'en'})).resolves.toEqual({id: 'a'});

    expect(ResourceRequester.get).toHaveBeenCalledWith('articles', {id: 'a', locale: 'en'});
    expect(ResourceRequester.getList).not.toHaveBeenCalled();
});

test('Should take a forbidden item from the list', async() => {
    ResourceRequester.get.mockReturnValue(Promise.reject({status: 403}));
    ResourceRequester.getList.mockReturnValue(Promise.resolve({_embedded: {articles: [{id: 'b'}, {id: 'a'}]}}));

    await expect(getSelectedItem('articles', {id: 'a', locale: 'en'})).resolves.toEqual({id: 'a'});

    expect(ResourceRequester.getList)
        .toHaveBeenCalledWith('articles', {ids: 'a', limit: undefined, locale: 'en', page: 1});
});

test('Should match the id of a link, which is a string, with the numeric id of the list', async() => {
    ResourceRequester.get.mockReturnValue(Promise.reject({status: 403}));
    ResourceRequester.getList.mockReturnValue(Promise.resolve({_embedded: {media: [{id: 11}, {id: 10}]}}));

    await expect(getSelectedItem('media', {id: '10', locale: 'en'})).resolves.toEqual({id: 10});
});

test('Should keep the error if the list does not contain the forbidden item', async() => {
    const error = {status: 403};
    ResourceRequester.get.mockReturnValue(Promise.reject(error));
    ResourceRequester.getList.mockReturnValue(Promise.resolve({_embedded: {articles: [{id: 'b'}]}}));

    await expect(getSelectedItem('articles', {id: 'a'})).rejects.toBe(error);
});

test('Should keep the error if the list fails', async() => {
    const error = {status: 403};
    ResourceRequester.get.mockReturnValue(Promise.reject(error));
    ResourceRequester.getList.mockReturnValue(Promise.reject({status: 404}));

    await expect(getSelectedItem('articles', {id: 'a'})).rejects.toBe(error);
});

test('Should not ask the list for another error', async() => {
    const error = {status: 404};
    ResourceRequester.get.mockReturnValue(Promise.reject(error));

    await expect(getSelectedItem('articles', {id: 'a'})).rejects.toBe(error);

    expect(ResourceRequester.getList).not.toHaveBeenCalled();
});
