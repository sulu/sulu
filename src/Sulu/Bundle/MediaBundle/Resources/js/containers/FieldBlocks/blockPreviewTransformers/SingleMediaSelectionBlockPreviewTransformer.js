// @flow
import React from 'react';
import {MimeTypeIndicator} from '../../../components';
import MediaPreviewStore from '../stores/MediaPreviewStore';
import singleMediaSelectionBlockPreviewTransformerStyles from './singleMediaSelectionBlockPreviewTransformer.scss';
import type {Node} from 'react';
import type {SchemaEntry} from 'sulu-admin-bundle/containers/Form/types';
import type {BlockPreviewTransformer} from 'sulu-admin-bundle/types';

export default class SingleMediaSelectionBlockPreviewTransformer implements BlockPreviewTransformer {
    previewStore: MediaPreviewStore;

    constructor(imageFormatUrl: string) {
        this.previewStore = new MediaPreviewStore(imageFormatUrl);
    }

    transform(value: *, schema?: SchemaEntry, locale?: string): Node {
        const {id} = value;

        if (!id) {
            return null;
        }

        const {url, imageAvailable, mimeType} = this.previewStore.get(id, locale);

        return (
            imageAvailable ?
                <img
                    className={singleMediaSelectionBlockPreviewTransformerStyles.image}
                    key={id}
                    src={url}
                /> :
                mimeType
                    ? <MimeTypeIndicator
                        height={25}
                        iconSize={16}
                        key={id}
                        mimeType={mimeType}
                        width={25}
                    />
                    : null
        );
    }
}
