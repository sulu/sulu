// @flow
import React from 'react';
import {render, screen, within} from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import FormInspector from '../../../Form/FormInspector';
import ProductAttributesRenderer from '../ProductAttributesRenderer';

jest.mock('../../../../utils/Translator', () => ({
    translate: jest.fn((key) => key),
}));

// The inner form inspector of the container: value, errors and modified state live in its store.
jest.mock('../../../Form/FormInspector', () => jest.fn(function() {
    this.getValueByPath = jest.fn((dataPath) => dataPath.substring(1).split('/').reduce(
        (value, key) => value === undefined || value === null ? undefined : value[key],
        this.data
    ));
}));

// The container Field is the real form field renderer; stand in with an input that shows what it got.
jest.mock('../../../Form/Field', () => function Field(props) {
    const React = require('react');

    return React.createElement('input', {
        'data-disabled-condition': props.schema.disabledCondition,
        'data-error': props.error ? props.error.keyword : undefined,
        'data-label': props.schema.label,
        'data-multilingual': String(props.schema.multilingual !== false),
        'data-name': props.name,
        'data-path': props.dataPath,
        'data-required': String(!!props.schema.required),
        'data-schema-path': props.schemaPath,
        'data-type': props.schema.type,
        disabled: props.schema.disabledCondition === 'true',
        onBlur: () => props.onFinish(props.dataPath, props.schemaPath),
        onChange: (event) => props.onChange(props.name, event.target.value),
        value: props.value === undefined || props.value === null ? '' : props.value,
    });
});

const SCHEMA = {
    attribute_group_1: {
        items: {
            attribute_7: {label: 'Weight (kg)', options: {}, required: true, type: 'number'},
            attribute_8: {label: 'Colour', options: {}, required: false, type: 'text_line'},
        },
        label: 'Dimensions',
        type: 'section',
    },
    attribute_group_2: {
        items: {
            attribute_9: {label: 'Voltage (V)', options: {}, required: false, type: 'number'},
        },
        label: 'Electrical',
        type: 'section',
    },
};

const DATA = {attribute_7: 12, attribute_9: ''};

// The container decides which rows are shown; the default keeps them all.
const filterItem = () => true;
const filterVoltageOnly = (row) => row.name === 'attribute_9';

// $FlowFixMe
const formInspector: FormInspector = new FormInspector();

function renderComponent({localeSwitchable, ...props}: Object = {}) {
    // $FlowFixMe
    formInspector.data = props.data || DATA;
    // $FlowFixMe
    formInspector.localeSwitchable = !!localeSwitchable;

    return render(
        <ProductAttributesRenderer
            allExpanded={false}
            data={DATA}
            disabled={false}
            errors={{}}
            filterItem={filterItem}
            formInspector={formInspector}
            onChange={jest.fn()}
            onFinish={jest.fn()}
            router={undefined}
            schema={SCHEMA}
            {...props}
        />
    );
}

// Groups start collapsed, so their rows only render once expanded.
async function expandAllGroups() {
    for (const card of screen.getAllByRole('switch')) {
        await userEvent.click(within(card).getByLabelText('su-expand-vertical'));
    }
}

test('renders one card per section with the section label', () => {
    renderComponent();

    expect(screen.getByText('Dimensions')).toBeInTheDocument();
    expect(screen.getByText('Electrical')).toBeInTheDocument();
});

test('renders one row per field with the label, the required marker and the field type', async() => {
    renderComponent();
    await expandAllGroups();

    expect(screen.getByText('Weight (kg)')).toBeInTheDocument();
    expect(screen.getByText('Colour')).toBeInTheDocument();
    expect(screen.getAllByLabelText('sulu_admin.required_field')).toHaveLength(1);
    expect(within(screen.getByText('Weight (kg)')).getByLabelText('sulu_admin.required_field')).toBeInTheDocument();

    const inputs = screen.getAllByRole('textbox');
    expect(inputs).toHaveLength(3);
    expect(inputs[0]).toHaveAttribute('data-name', 'attribute_7');
    expect(inputs[0]).toHaveAttribute('data-type', 'number');
    expect(inputs[0]).toHaveAttribute('data-path', '/attribute_7');
    expect(inputs[0]).toHaveAttribute('data-schema-path', '/attribute_group_1/items/attribute_7');
    expect(inputs[0]).toHaveValue('12');
    // the label is drawn by the row, not by Form.Field
    expect(inputs[0]).not.toHaveAttribute('data-label');
});

test('emits the field name and finishes the field with its paths', async() => {
    const onChange = jest.fn();
    const onFinish = jest.fn();
    renderComponent({onChange, onFinish});
    await expandAllGroups();

    const input = screen.getAllByRole('textbox')[1];
    await userEvent.type(input, 'r');
    expect(onChange).toHaveBeenLastCalledWith('attribute_8', 'r');

    await userEvent.tab();
    expect(onFinish).toHaveBeenCalledWith('/attribute_8', '/attribute_group_1/items/attribute_8');
});

test('shows the given errors on their rows', async() => {
    renderComponent({errors: {
        attribute_7: {keyword: 'maximum', parameters: {}},
        attribute_9: {keyword: 'required', parameters: {}},
    }});
    await expandAllGroups();

    expect(screen.getAllByRole('textbox')[0]).toHaveAttribute('data-error', 'maximum');
    expect(screen.getAllByRole('textbox')[1]).not.toHaveAttribute('data-error');
    expect(screen.getAllByRole('textbox')[2]).toHaveAttribute('data-error', 'required');
});

test('keeps only the rows the filterItem callback accepts and drops the groups left empty', async() => {
    renderComponent({filterItem: (row) => row.schema.label === 'Voltage (V)'});
    await expandAllGroups();

    expect(screen.getByText('Voltage (V)')).toBeInTheDocument();
    expect(screen.queryByText('Weight (kg)')).not.toBeInTheDocument();
    expect(screen.queryByText('Dimensions')).not.toBeInTheDocument();
});

test('asks the filterItem callback for every field of every group', () => {
    const filterItemMock = jest.fn(() => true);
    renderComponent({filterItem: filterItemMock});

    expect(filterItemMock.mock.calls.map(([row]) => row.name))
        .toEqual(['attribute_7', 'attribute_8', 'attribute_9']);
    expect(filterItemMock).toHaveBeenCalledWith(
        {name: 'attribute_7', schema: SCHEMA.attribute_group_1.items.attribute_7}
    );
});

test('disables every field when disabled', async() => {
    renderComponent({disabled: true});
    await expandAllGroups();

    screen.getAllByRole('textbox').forEach((input) => {
        expect(input).toBeDisabled();
    });
});

test('renders the toolbar and the expand all toggle', () => {
    renderComponent({toolbar: <span>toolbar-content</span>});

    expect(screen.getByText('toolbar-content')).toBeInTheDocument();
    expect(screen.getByText('sulu_admin.expand_all')).toBeInTheDocument();
});

test('passes the schema disabledCondition through unchanged when not disabled', async() => {
    const schema = {
        attribute_group_1: {
            items: {
                attribute_7: {
                    disabledCondition: 'type == \'x\'',
                    label: 'Weight (kg)',
                    options: {},
                    required: true,
                    type: 'number',
                },
            },
            label: 'Dimensions',
            type: 'section',
        },
    };

    renderComponent({disabled: false, schema});
    await expandAllGroups();

    expect(screen.getByRole('textbox')).toHaveAttribute('data-disabled-condition', 'type == \'x\'');
});

test('forces the disabledCondition to "true" when disabled, overriding the schema value', async() => {
    const schema = {
        attribute_group_1: {
            items: {
                attribute_7: {
                    disabledCondition: 'type == \'x\'',
                    label: 'Weight (kg)',
                    options: {},
                    required: true,
                    type: 'number',
                },
            },
            label: 'Dimensions',
            type: 'section',
        },
    };

    renderComponent({disabled: true, schema});
    await expandAllGroups();

    expect(screen.getByRole('textbox')).toHaveAttribute('data-disabled-condition', 'true');
});

test('collapsing a card hides its rows', async() => {
    renderComponent();
    await expandAllGroups();

    // $FlowFixMe
    const card = screen.getByText('Dimensions').closest('section');
    await userEvent.click(within(card).getByLabelText('su-collapse-vertical'));

    expect(screen.queryByText('Colour')).not.toBeInTheDocument();
    expect(screen.getByText('Voltage (V)')).toBeInTheDocument();
});

test('expands every card when allExpanded is set', () => {
    renderComponent({allExpanded: true});

    expect(screen.getByText('Weight (kg)')).toBeInTheDocument();
    expect(screen.getByText('Voltage (V)')).toBeInTheDocument();
});

test('keeps a card expanded when a card before it is filtered out', async() => {
    const {rerender} = renderComponent();

    await userEvent.click(within(screen.getAllByRole('switch')[1]).getByLabelText('su-expand-vertical'));
    expect(screen.getByText('Voltage (V)')).toBeInTheDocument();

    rerender(
        <ProductAttributesRenderer
            allExpanded={false}
            data={DATA}
            disabled={false}
            errors={{}}
            filterItem={filterVoltageOnly}
            formInspector={formInspector}
            onChange={jest.fn()}
            onFinish={jest.fn()}
            router={undefined}
            schema={SCHEMA}
        />
    );

    expect(screen.queryByText('Dimensions')).not.toBeInTheDocument();
    expect(screen.getByText('Voltage (V)')).toBeInTheDocument();
});

test('shows the empty list placeholder when no row is left', () => {
    renderComponent({filterItem: () => false});

    expect(screen.getByLabelText('su-battery-low')).toBeInTheDocument();
});

test('shows no placeholder while there are rows', () => {
    renderComponent();

    expect(screen.queryByLabelText('su-battery-low')).not.toBeInTheDocument();
});

const RANGE_SCHEMA = {
    attribute_group_1: {
        items: {
            attribute_5: {
                items: {
                    from: {label: 'From', options: {}, required: false, type: 'number'},
                    to: {options: {}, required: false, type: 'number'},
                },
                label: 'Length (mm)',
                type: 'section',
            },
        },
        label: 'Dimensions',
        type: 'section',
    },
};

test('renders a section row as one row with a field per item', async() => {
    renderComponent({data: {attribute_5: {from: 1, to: 9}}, schema: RANGE_SCHEMA});
    await expandAllGroups();

    expect(screen.getByText('Length (mm)')).toBeInTheDocument();

    const inputs = screen.getAllByRole('textbox');
    expect(inputs).toHaveLength(2);
    expect(inputs[0]).toHaveAttribute('data-name', 'from');
    expect(inputs[0]).toHaveAttribute('data-path', '/attribute_5/from');
    expect(inputs[0]).toHaveAttribute('data-schema-path', '/attribute_group_1/items/attribute_5/items/from');
    expect(inputs[0]).toHaveAttribute('data-label', 'From');
    expect(inputs[0]).toHaveValue('1');
    expect(inputs[1]).toHaveAttribute('data-path', '/attribute_5/to');
    expect(inputs[1]).toHaveValue('9');
});

test('marks a section row as required once when one of its items is', async() => {
    renderComponent({
        data: {},
        schema: {
            attribute_group_1: {
                items: {
                    attribute_5: {
                        items: {
                            from: {label: 'From', options: {}, required: true, type: 'number'},
                            to: {label: 'To', options: {}, required: true, type: 'number'},
                        },
                        label: 'Length (mm)',
                        type: 'section',
                    },
                },
                label: 'Dimensions',
                type: 'section',
            },
        },
    });
    await expandAllGroups();

    expect(screen.getByText('Length (mm)')).toBeInTheDocument();
    expect(screen.getAllByLabelText('sulu_admin.required_field')).toHaveLength(1);
    expect(screen.getAllByRole('textbox')[0]).toHaveAttribute('data-required', 'false');
});

test('renders the items of a section row empty when the row has no value', async() => {
    renderComponent({data: {}, schema: RANGE_SCHEMA});
    await expandAllGroups();

    screen.getAllByRole('textbox').forEach((input) => {
        expect(input).toHaveValue('');
    });
});

test('emits the whole object of a section row when one of its items changes', async() => {
    const onChange = jest.fn();
    renderComponent({data: {attribute_5: {from: 1, to: 9}}, onChange, schema: RANGE_SCHEMA});
    await expandAllGroups();

    await userEvent.type(screen.getAllByRole('textbox')[1], '5');

    expect(onChange).toHaveBeenLastCalledWith('attribute_5', {from: 1, to: '95'});
});

test('emits an object with the single item when a section row has no value yet', async() => {
    const onChange = jest.fn();
    renderComponent({data: {}, onChange, schema: RANGE_SCHEMA});
    await expandAllGroups();

    await userEvent.type(screen.getAllByRole('textbox')[0], '3');

    expect(onChange).toHaveBeenLastCalledWith('attribute_5', {from: '3'});
});

test('finishes an item of a section row with its own paths', async() => {
    const onFinish = jest.fn();
    renderComponent({data: {}, onFinish, schema: RANGE_SCHEMA});
    await expandAllGroups();

    await userEvent.click(screen.getAllByRole('textbox')[1]);
    await userEvent.tab();

    expect(onFinish).toHaveBeenCalledWith(
        '/attribute_5/to',
        '/attribute_group_1/items/attribute_5/items/to'
    );
});

test('shows the error of an item of a section row on that item only', async() => {
    renderComponent({
        data: {},
        errors: {attribute_5: {to: {keyword: 'maximum', parameters: {}}}},
        schema: RANGE_SCHEMA,
    });
    await expandAllGroups();

    expect(screen.getAllByRole('textbox')[0]).not.toHaveAttribute('data-error');
    expect(screen.getAllByRole('textbox')[1]).toHaveAttribute('data-error', 'maximum');
});

test('disables the items of a section row when disabled', async() => {
    renderComponent({data: {}, disabled: true, schema: RANGE_SCHEMA});
    await expandAllGroups();

    screen.getAllByRole('textbox').forEach((input) => {
        expect(input).toBeDisabled();
    });
});

const MULTILINGUAL_SCHEMA = {
    attribute_group_1: {
        items: {
            attribute_5: {
                items: {
                    from: {label: 'From', multilingual: false, options: {}, type: 'number'},
                    to: {label: 'To', multilingual: false, options: {}, type: 'number'},
                },
                label: 'Length (mm)',
                type: 'section',
            },
            attribute_7: {label: 'Weight (kg)', multilingual: false, options: {}, required: true, type: 'number'},
            attribute_8: {label: 'Colour', multilingual: true, options: {}, type: 'text_line'},
        },
        label: 'Dimensions',
        type: 'section',
    },
};

test('marks the rows of non multilingual attributes with one globe each', async() => {
    renderComponent({data: {}, localeSwitchable: true, schema: MULTILINGUAL_SCHEMA});
    await expandAllGroups();

    const label = 'sulu_admin.applies_to_all_locales';
    expect(screen.getAllByLabelText(label)).toHaveLength(2);
    expect(within(screen.getByText('Length (mm)')).getByLabelText(label)).toBeInTheDocument();
    expect(within(screen.getByText('Weight (kg)')).getByLabelText(label)).toBeInTheDocument();
    expect(within(screen.getByText('Colour')).queryByLabelText(label)).not.toBeInTheDocument();

    // the items of a section do not repeat the marker of their row
    expect(screen.getAllByRole('textbox')[0]).toHaveAttribute('data-multilingual', 'true');
    expect(screen.getAllByRole('textbox')[1]).toHaveAttribute('data-multilingual', 'true');
});

test('shows no globe when the form has no language switcher', async() => {
    renderComponent({data: {}, localeSwitchable: false, schema: MULTILINGUAL_SCHEMA});
    await expandAllGroups();

    expect(screen.queryByLabelText('sulu_admin.applies_to_all_locales')).not.toBeInTheDocument();
});
