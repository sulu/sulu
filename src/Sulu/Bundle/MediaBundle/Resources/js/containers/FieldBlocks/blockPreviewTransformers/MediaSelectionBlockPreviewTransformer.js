// @flow
import React from 'react';
import {isArrayLike} from 'mobx';
import {MimeTypeIndicator} from '../../../components';
import MediaPreviewStore from '../stores/MediaPreviewStore';
import mediaSelectionBlockPreviewTransformerStyles from './mediaSelectionBlockPreviewTransformer.scss';
import type {Node} from 'react';
import type {SchemaEntry} from 'sulu-admin-bundle/containers/Form/types';
import type {BlockPreviewTransformer} from 'sulu-admin-bundle/types';

const MAX_LENGTH = 8;

export default class MediaSelectionBlockPreviewTransformer implements BlockPreviewTransformer {
    previewStore: MediaPreviewStore;

    constructor(imageFormatUrl: string) {
        this.previewStore = new MediaPreviewStore(imageFormatUrl);
    }

    transform(value: *, schema?: SchemaEntry, locale?: string): Node {
        const {ids} = value;

        if ((!isArrayLike(ids)) || ids.length === 0) {
            return null;
        }

        return ids.slice(0, MAX_LENGTH).map((id) => {
            const {url, mimeType} = this.previewStore.get(id, locale);

            return mimeType
                ? <div className={mediaSelectionBlockPreviewTransformerStyles.mimeTypeIndicator} key={id}>
                    <MimeTypeIndicator height={25} iconSize={16} mimeType={mimeType} width={25} />
                </div>
                : <img className={mediaSelectionBlockPreviewTransformerStyles.image} key={id} src={url} />;
        });
    }
}
