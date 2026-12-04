// @flow
import React, {Fragment} from 'react';
import Icon from '../Icon';
import Tooltip from '../Tooltip';
import {translate} from '../../utils/Translator';
import fieldMarkersStyles from './fieldMarkers.scss';

type Props = {|
    multilingual: boolean,
    required: boolean,
|};

/**
 * @internal
 */
export default class FieldMarkers extends React.Component<Props> {
    static defaultProps = {
        multilingual: true,
        required: false,
    };

    render() {
        const {multilingual, required} = this.props;

        return (
            <Fragment>
                {required &&
                    <span className={fieldMarkersStyles.required}>
                        <Tooltip label={translate('sulu_admin.required_field')}>
                            <span aria-label={translate('sulu_admin.required_field')}>*</span>
                        </Tooltip>
                    </span>
                }
                {!multilingual &&
                    <span className={fieldMarkersStyles.multilingual}>
                        <Tooltip label={translate('sulu_admin.applies_to_all_locales')}>
                            <span
                                aria-label={translate('sulu_admin.applies_to_all_locales')}
                                className={fieldMarkersStyles.multilingualIcon}
                            >
                                <Icon aria-hidden={true} name="su-globe" />
                            </span>
                        </Tooltip>
                    </span>
                }
            </Fragment>
        );
    }
}
