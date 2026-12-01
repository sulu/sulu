// @flow
import React from 'react';
import Divider from '../Divider';
import Grid from '../Grid';
import Field from './Field';
import gridStyles from './grid.scss';
import type {ColSpan} from '../Grid';
import type {ChildrenArray, Element} from 'react';

type Props = {|
    children: ?ChildrenArray<?Element<typeof Field | typeof Section>>,
    colSpan: ColSpan,
    description?: string,
    expanded: boolean,
    label?: string,
    onCollapse?: () => void,
    onExpand?: () => void,
|};

export default class Section extends React.Component<Props> {
    static defaultProps = {
        colSpan: 12,
        expanded: true,
    };

    render() {
        const {children, colSpan, description, expanded, label, onCollapse, onExpand} = this.props;

        const fields = expanded ? React.Children.toArray(children) : [];
        if (label || description || colSpan === 12) {
            fields.unshift(
                <Grid.Item className={gridStyles.dividerContainer} colSpan={12} key={fields.length}>
                    <Divider
                        description={description}
                        expanded={expanded}
                        onCollapse={onCollapse}
                        onExpand={onExpand}
                    >
                        {label}
                    </Divider>
                </Grid.Item>
            );
        }

        return (
            <Grid.Section className={gridStyles.gridSection} colSpan={colSpan}>
                {(((fields): any): ChildrenArray<Element<typeof Grid.Item | typeof Grid.Section>>)}
            </Grid.Section>
        );
    }
}
