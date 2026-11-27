// @flow
import React from 'react';
import {action, autorun, isArrayLike, observable} from 'mobx';
import {observer} from 'mobx-react';
import {ListStore} from 'sulu-admin-bundle/containers';
import {Overlay} from 'sulu-admin-bundle/components';
import {translate} from 'sulu-admin-bundle/utils';
import MediaCollection from '../MediaCollection';
import CollectionStore from '../../stores/CollectionStore';
import mediaSelectionOverlayStyles from './mediaSelectionOverlay.scss';
import type {IObservableValue} from 'mobx/lib/mobx';

const MEDIA_RESOURCE_KEY = 'media';
const COLLECTIONS_RESOURCE_KEY = 'collections';
const USER_SETTINGS_KEY = 'media_selection_overlay';

type Props = {|
    collectionId: IObservableValue<?string | number>,
    collectionListStore: ListStore,
    confirmLoading: boolean,
    locale: IObservableValue<string>,
    mediaListStore: ListStore,
    onClose: () => void,
    onConfirm: (selectedMedia: Array<Object>) => void,
    open: boolean,
|};

@observer
class MediaSelectionOverlay extends React.Component<Props> {
    static defaultProps = {
        confirmLoading: false,
    };

    @observable collectionStore: CollectionStore;
    @observable showMediaUploadOverlay: boolean = false;
    updateCollectionStoreDisposer: () => void;

    static createCollectionListStore(
        collectionId: IObservableValue<?string | number>,
        locale: IObservableValue<string>
    ) {
        return new ListStore(
            COLLECTIONS_RESOURCE_KEY,
            COLLECTIONS_RESOURCE_KEY,
            USER_SETTINGS_KEY,
            {
                page: observable.box(1),
                locale,
                parentId: collectionId,
            }
        );
    }

    static createMediaListStore(
        collectionId: IObservableValue<?string | number>,
        excludedIds: IObservableValue<?Array<number>>,
        locale: IObservableValue<string>,
        types: ?Array<string>,
        classifications: ?Array<string>
    ) {
        const options = {};

        options.limit = 50;
        options.fields = [
            'id',
            'type',
            'name',
            'size',
            'title',
            'mimeType',
            'subVersion',
            'thumbnails',
        ];

        // $FlowFixMe: flow does not recognize that isArrayLike(value) means that value is an array
        if (isArrayLike(types) && types.length > 0) {
            // $FlowFixMe: flow does not recognize that isArrayLike(value) means that value is an array
            options.types = types.join(',');
        }

        // $FlowFixMe: flow does not recognize that isArrayLike(value) means that value is an array
        if (isArrayLike(classifications) && classifications.length > 0) {
            // $FlowFixMe: flow does not recognize that isArrayLike(value) means that value is an array
            options.classifications = classifications.join(',');
        }

        return new ListStore(
            MEDIA_RESOURCE_KEY,
            MEDIA_RESOURCE_KEY,
            USER_SETTINGS_KEY,
            {
                page: observable.box(1),
                collection: collectionId,
                excludedIds,
                locale,
            },
            options
        );
    }

    constructor(props: Props) {
        super(props);

        this.updateCollectionStoreDisposer = autorun(() => this.updateCollectionStore(this.props.collectionId.get()));
    }

    componentDidUpdate(prevProps: Props) {
        const {mediaListStore, open} = this.props;

        if (prevProps.open === true && open === false) {
            mediaListStore.clearSelection();
        }
    }

    componentWillUnmount() {
        if (this.collectionStore) {
            this.collectionStore.destroy();
        }

        if (this.updateCollectionStoreDisposer) {
            this.updateCollectionStoreDisposer();
        }
    }

    @action updateCollectionStore(collectionId: ?string | number) {
        if (this.collectionStore) {
            this.collectionStore.destroy();
        }

        this.collectionStore = new CollectionStore(collectionId, this.props.locale);
    }

    @action handleCollectionNavigate = (collectionId: ?string | number) => {
        this.props.collectionId.set(collectionId);

        this.props.collectionListStore.clear();
        // the search for collections would otherwise filter the children of the newly opened collection
        this.props.collectionListStore.search(undefined);
        this.props.collectionListStore.setPage(1);

        this.props.mediaListStore.clear();
        this.props.mediaListStore.setPage(1);
    };

    @action handleUploadOverlayOpen = () => {
        this.showMediaUploadOverlay = true;
    };

    @action handleUploadOverlayClose = () => {
        this.showMediaUploadOverlay = false;
    };

    handleClose = () => {
        this.props.onClose();
    };

    handleSelectionReset = () => {
        this.props.mediaListStore.clearSelection();
    };

    handleConfirm = () => {
        this.props.onConfirm(this.props.mediaListStore.selections);
    };

    render() {
        const {
            collectionListStore,
            confirmLoading,
            mediaListStore,
            open,
            locale,
        } = this.props;

        const overlayActions = [{
            title: translate('sulu_media.reset_selection'),
            onClick: this.handleSelectionReset,
        }];

        return (
            <Overlay
                actions={overlayActions}
                confirmDisabled={!mediaListStore.selections.length}
                confirmLoading={confirmLoading}
                confirmText={translate('sulu_admin.confirm')}
                onClose={this.handleClose}
                onConfirm={this.handleConfirm}
                open={open}
                title={translate('sulu_media.select_media_plural')}
            >
                <div className={mediaSelectionOverlayStyles.overlay}>
                    <MediaCollection
                        collectionListStore={collectionListStore}
                        collectionStore={this.collectionStore}
                        locale={locale}
                        mediaListAdapters={['media_card_selection', 'table']}
                        mediaListStore={mediaListStore}
                        onCollectionNavigate={this.handleCollectionNavigate}
                        onUploadOverlayClose={this.handleUploadOverlayClose}
                        onUploadOverlayOpen={this.handleUploadOverlayOpen}
                        overlayType="dialog"
                        uploadOverlayOpen={this.showMediaUploadOverlay}
                    />
                </div>
            </Overlay>
        );
    }
}

export default MediaSelectionOverlay;
