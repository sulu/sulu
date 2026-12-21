// @flow
import {action, observable} from 'mobx';
import {ResourceRequester} from 'sulu-admin-bundle/services';
import userStore from 'sulu-admin-bundle/stores/userStore';

type Preview = {
    imageAvailable: boolean,
    mimeType: ?string,
    url: string,
};

export default class MediaPreviewStore {
    imageFormatUrl: string;
    previews: Map<string, Preview> = new Map();

    constructor(imageFormatUrl: string) {
        this.imageFormatUrl = imageFormatUrl;
    }

    get(id: number, locale: string = userStore.contentLocale): Preview {
        const url = this.imageFormatUrl.replace(':id', String(id))
            + '?locale=' + encodeURIComponent(locale) + '&format=sulu-50x50';
        const cachedPreview = this.previews.get(url);
        if (cachedPreview) {
            return cachedPreview;
        }

        const preview: Preview = observable({url, imageAvailable: true, mimeType: null});
        this.previews.set(url, preview);

        const loadMedia = action(() => {
            preview.imageAvailable = false;
            ResourceRequester.get('media', {id, locale})
                .then(action((media) => {
                    preview.mimeType = media.mimeType;
                }))
                .catch(() => undefined);
        });

        fetch(url).then((response) => {
            if (response.status !== 200) {
                loadMedia();
            }
        }, loadMedia);

        return preview;
    }
}
