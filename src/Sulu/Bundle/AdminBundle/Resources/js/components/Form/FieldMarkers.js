// @flow
import React, {Fragment} from 'react';
import classNames from 'classnames';
import Icon from '../Icon';
import Tooltip from '../Tooltip';
import {translate} from '../../utils/Translator';
import fieldMarkersStyles from './fieldMarkers.scss';

type Props = {|
    disabled: boolean,
    multilingual: boolean,
    required: boolean,
|};

/**
 * @internal
 */
export default class FieldMarkers extends React.Component<Props> {
    static defaultProps = {
        disabled: false,
        multilingual: true,
        required: false,
    };

    render() {
        const {disabled, multilingual, required} = this.props;

        return (
            <Fragment>
                {!multilingual &&
                    <span className={classNames(fieldMarkersStyles.marker, {[fieldMarkersStyles.disabled]: disabled})}>
                        <Tooltip label={translate('sulu_admin.applies_to_all_locales')}>
                            <span
                                aria-label={translate('sulu_admin.applies_to_all_locales')}
                                className={fieldMarkersStyles.markerIcon}
                            >
                                <Icon aria-hidden={true} name="su-globe" />
                            </span>
                        </Tooltip>
                    </span>
                }
                {required &&
                    <Fragment>
                        {' '}
                        <Tooltip label={translate('sulu_admin.required_field')}>
                            <span aria-label={translate('sulu_admin.required_field')}>*</span>
                        </Tooltip>
                    </Fragment>
                }
            </Fragment>
        );
    }
}
