// @flow
import React from 'react';
import {action, computed, observable} from 'mobx';
import {observer} from 'mobx-react';
import jexl from 'jexl';
import Form from '../../components/Form';
import conditionDataProviderRegistry from './registries/conditionDataProviderRegistry';
import FormInspector from './FormInspector';
import Field from './Field';
import type {ChildrenArray, Element} from 'react';
import type {SchemaEntry} from './types';

type Props = {|
    children: false | ChildrenArray<?Element<typeof Field | typeof Section>>,
    data: Object,
    dataPath: string,
    formInspector: FormInspector,
    name: string,
    schema: SchemaEntry,
|};

@observer
class Section extends React.Component<Props> {
    @observable expanded: boolean;

    constructor(props: Props) {
        super(props);

        this.expanded = props.schema.collapsable !== 'close';
    }

    @computed get conditionData() {
        const {data, dataPath, formInspector} = this.props;

        return conditionDataProviderRegistry.getAll().reduce(
            function(data, conditionDataProvider) {
                return {...data, ...conditionDataProvider(data, dataPath, formInspector)};
            },
            {...data}
        );
    }

    @computed get visible() {
        const {schema} = this.props;

        if (!schema.visibleCondition) {
            return true;
        }

        return jexl.evalSync(schema.visibleCondition, this.conditionData);
    }

    @action handleCollapse = () => {
        this.expanded = false;
    };

    @action handleExpand = () => {
        this.expanded = true;
    };

    render() {
        if (!this.visible) {
            return null;
        }

        const {children, name, schema} = this.props;
        const {collapsable, colSpan, description, label} = schema;

        return (
            <Form.Section
                colSpan={colSpan}
                description={description}
                expanded={this.expanded}
                key={name}
                label={label}
                onCollapse={collapsable ? this.handleCollapse : undefined}
                onExpand={collapsable ? this.handleExpand : undefined}
            >
                {children}
            </Form.Section>
        );
    }
}

export default Section;
