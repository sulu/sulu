// @flow
import React from 'react';
import Icon from '../Icon';
import dividerStyles from './divider.scss';

type Props = {
    children?: string,
    description?: string,
    expanded: boolean,
    onCollapse?: () => void,
    onExpand?: () => void,
};

export default class Divider extends React.PureComponent<Props> {
    static defaultProps = {
        expanded: true,
    };

    get collapsible(): boolean {
        const {onCollapse, onExpand} = this.props;

        return !!onCollapse && !!onExpand;
    }

    handleToggleClick = () => {
        const {expanded, onCollapse, onExpand} = this.props;

        if (expanded) {
            if (onCollapse) {
                onCollapse();
            }
        } else if (onExpand) {
            onExpand();
        }
    };

    render() {
        const {children, description, expanded} = this.props;

        if (!this.collapsible) {
            return (
                <>
                    <div className={dividerStyles.divider}>
                        {children}
                    </div>
                    {description &&
                        <div className={dividerStyles.description}>
                            {description}
                        </div>
                    }
                </>
            );
        }

        return (
            <>
                <button
                    aria-expanded={expanded}
                    className={dividerStyles.collapsibleDivider}
                    onClick={this.handleToggleClick}
                    type="button"
                >
                    <Icon
                        aria-hidden={true}
                        className={dividerStyles.toggleIcon}
                        name={expanded ? 'su-angle-up' : 'su-angle-down'}
                    />
                    {children}
                </button>
                {expanded && description &&
                    <div className={dividerStyles.collapsibleDescription}>
                        {description}
                    </div>
                }
            </>
        );
    }
}
