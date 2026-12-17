// @flow
import React from 'react';
import {render, screen} from '@testing-library/react';
import moment from 'moment-timezone';
import fieldTypeDefaultProps from '../../../../utils/TestHelper/fieldTypeDefaultProps';
import ResourceStore from '../../../../stores/ResourceStore';
import FormInspector from '../../FormInspector';
import ResourceFormStore from '../../stores/ResourceFormStore';
import DatePicker from '../../fields/DatePicker';

let mockDatePickerProps: Object = {};

const mockReact = require('react');

jest.mock('../../../../stores/ResourceStore', () => jest.fn());
jest.mock('../../stores/ResourceFormStore', () => jest.fn());
jest.mock('../../FormInspector', () => jest.fn());
jest.mock('../../../../components/DatePicker', () => jest.fn((props) => {
    mockDatePickerProps = props;

    return mockReact.createElement('input', {'aria-label': 'date', disabled: props.disabled, type: 'text'});
}));

beforeEach(() => {
    mockDatePickerProps = {};
    moment.tz.setDefault('Europe/Vienna');
});

test('Pass error correctly to component', () => {
    const formInspector = new FormInspector(new ResourceFormStore(new ResourceStore('test'), 'snippets'));
    const error = {};
    const fieldTypeOptions = {
        dateFormat: true,
        timeFormat: false,
    };

    render(
        <DatePicker
            {...fieldTypeDefaultProps}
            error={error}
            fieldTypeOptions={fieldTypeOptions}
            formInspector={formInspector}
        />
    );

    expect(mockDatePickerProps.valid).toBe(false);
});

test('Pass options for date picker to component', () => {
    const formInspector = new FormInspector(new ResourceFormStore(new ResourceStore('test'), 'snippets'));
    const fieldTypeOptions = {
        dateFormat: true,
        timeFormat: false,
    };

    render(
        <DatePicker
            {...fieldTypeDefaultProps}
            fieldTypeOptions={fieldTypeOptions}
            formInspector={formInspector}
        />
    );

    expect(mockDatePickerProps.options).toEqual({});
});

test('Pass options for time picker to component', () => {
    const formInspector = new FormInspector(new ResourceFormStore(new ResourceStore('test'), 'snippets'));
    const fieldTypeOptions = {
        dateFormat: false,
        timeFormat: true,
    };

    render(
        <DatePicker
            {...fieldTypeDefaultProps}
            fieldTypeOptions={fieldTypeOptions}
            formInspector={formInspector}
        />
    );

    expect(mockDatePickerProps.options).toEqual({dateFormat: false, timeFormat: true});
});

test('Pass options for date time picker to component', () => {
    const formInspector = new FormInspector(new ResourceFormStore(new ResourceStore('test'), 'snippets'));
    const fieldTypeOptions = {
        dateFormat: true,
        timeFormat: true,
    };

    render(
        <DatePicker
            {...fieldTypeDefaultProps}
            fieldTypeOptions={fieldTypeOptions}
            formInspector={formInspector}
        />
    );

    expect(mockDatePickerProps.options).toEqual({timeFormat: true});
});

test('Pass the minimum date "now" to component', () => {
    const formInspector = new FormInspector(new ResourceFormStore(new ResourceStore('test'), 'snippets'));
    const fieldTypeOptions = {
        dateFormat: true,
        timeFormat: true,
    };

    render(
        <DatePicker
            {...fieldTypeDefaultProps}
            fieldTypeOptions={fieldTypeOptions}
            formInspector={formInspector}
            schemaOptions={{min: {name: 'min', value: 'now'}}}
        />
    );

    const before = Date.now();
    const minimum = mockDatePickerProps.getMinDate();
    expect(minimum.getTime()).toBeGreaterThanOrEqual(before);
    expect(minimum.getTime()).toBeLessThanOrEqual(Date.now());
});

test('Pass no minimum date to component by default', () => {
    const formInspector = new FormInspector(new ResourceFormStore(new ResourceStore('test'), 'snippets'));
    const fieldTypeOptions = {
        dateFormat: true,
        timeFormat: false,
    };

    render(
        <DatePicker
            {...fieldTypeDefaultProps}
            fieldTypeOptions={fieldTypeOptions}
            formInspector={formInspector}
        />
    );

    expect(mockDatePickerProps.getMinDate).toBeUndefined();
});

test('Throw an error if the min param has another value than now', () => {
    const formInspector = new FormInspector(new ResourceFormStore(new ResourceStore('test'), 'snippets'));
    const fieldTypeOptions = {
        dateFormat: true,
        timeFormat: false,
    };
    jest.spyOn(console, 'error').mockImplementation(() => {});

    expect(() => render(
        <DatePicker
            {...fieldTypeDefaultProps}
            fieldTypeOptions={fieldTypeOptions}
            formInspector={formInspector}
            schemaOptions={{min: {name: 'min', value: '2030-01-01'}}}
        />
    )).toThrow('only supports the value "now"');
});

test('Pass invalid value correctly to component', () => {
    const formInspector = new FormInspector(new ResourceFormStore(new ResourceStore('test'), 'snippets'));
    const fieldTypeOptions = {
        dateFormat: true,
        timeFormat: false,
    };

    render(
        <DatePicker
            {...fieldTypeDefaultProps}
            fieldTypeOptions={fieldTypeOptions}
            formInspector={formInspector}
            value="test"
        />
    );

    expect(mockDatePickerProps.value).toBe(undefined);
});

test('Pass disabled correctly to component', () => {
    const formInspector = new FormInspector(new ResourceFormStore(new ResourceStore('test'), 'snippets'));
    const fieldTypeOptions = {
        dateFormat: true,
        timeFormat: false,
    };

    render(
        <DatePicker
            {...fieldTypeDefaultProps}
            disabled={true}
            fieldTypeOptions={fieldTypeOptions}
            formInspector={formInspector}
            value="test"
        />
    );

    expect(screen.getByLabelText('date')).toBeDisabled();
});

test('Convert value and pass it correctly to component', () => {
    const formInspector = new FormInspector(new ResourceFormStore(new ResourceStore('test'), 'snippets'));
    const fieldTypeOptions = {
        dateFormat: true,
        timeFormat: false,
    };

    render(
        <DatePicker
            {...fieldTypeDefaultProps}
            fieldTypeOptions={fieldTypeOptions}
            formInspector={formInspector}
            value="2018-12-03"
        />
    );

    expect(mockDatePickerProps.value).toBeInstanceOf(Date);
});

test('Should call onFinish callback on every onChange with correctly converted date value', () => {
    const formInspector = new FormInspector(new ResourceFormStore(new ResourceStore('test'), 'snippets'));
    const fieldTypeOptions = {
        dateFormat: true,
        timeFormat: false,
    };

    const finishSpy = jest.fn();
    const changeSpy = jest.fn();

    render(
        <DatePicker
            {...fieldTypeDefaultProps}
            fieldTypeOptions={fieldTypeOptions}
            formInspector={formInspector}
            onChange={changeSpy}
            onFinish={finishSpy}
        />
    );

    mockDatePickerProps.onChange(new Date(Date.UTC(2018, 4, 15)));

    expect(finishSpy).toHaveBeenCalled();
    expect(changeSpy).toHaveBeenCalledWith('2018-05-15');
});

test('Should call onFinish callback on every onChange with correctly converted time value', () => {
    const formInspector = new FormInspector(new ResourceFormStore(new ResourceStore('test'), 'snippets'));
    const fieldTypeOptions = {
        dateFormat: false,
        timeFormat: true,
    };

    const finishSpy = jest.fn();
    const changeSpy = jest.fn();

    render(
        <DatePicker
            {...fieldTypeDefaultProps}
            fieldTypeOptions={fieldTypeOptions}
            formInspector={formInspector}
            onChange={changeSpy}
            onFinish={finishSpy}
        />
    );

    mockDatePickerProps.onChange(new Date(Date.UTC(2018, 4, 15)));

    expect(finishSpy).toHaveBeenCalled();
    expect(changeSpy).toHaveBeenCalledWith('02:00:00');
});

test('Should call onFinish callback on every onChange with correctly converted date time value', () => {
    const formInspector = new FormInspector(new ResourceFormStore(new ResourceStore('test'), 'snippets'));
    const fieldTypeOptions = {
        dateFormat: true,
        timeFormat: true,
    };

    const finishSpy = jest.fn();
    const changeSpy = jest.fn();

    render(
        <DatePicker
            {...fieldTypeDefaultProps}
            fieldTypeOptions={fieldTypeOptions}
            formInspector={formInspector}
            onChange={changeSpy}
            onFinish={finishSpy}
        />
    );

    mockDatePickerProps.onChange(new Date(Date.UTC(2018, 4, 15, 6, 30, 0)));

    expect(finishSpy).toHaveBeenCalled();
    expect(changeSpy).toHaveBeenCalledWith('2018-05-15T08:30:00');
});
