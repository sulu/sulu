// @flow
import React from 'react';
import {render, screen} from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import Field from '../Field';

jest.mock('../../../utils/Translator');

test('Display a field with label', () => {
    const {container} = render(
        <Field label="Test" skin="dark">
            <p>Test</p>
        </Field>
    );
    expect(container).toMatchSnapshot();
});

test('Display a field with label and type', () => {
    const types = [
        {label: 'Work', value: 1},
        {label: 'Private', value: 2},
    ];

    const {container} = render(
        <Field label="Test" type={1} types={types}>
            <p>Test</p>
        </Field>
    );

    expect(container).toMatchSnapshot();
});

test('Display a field without label', () => {
    const {container} = render(
        <Field>
            <p>Test</p>
        </Field>
    );
    expect(container).toMatchSnapshot();
});

test('Display a field with colSpan and after space', () => {
    const {container} = render(
        <Field colSpan={7} spaceAfter={5}>
            <div>Test</div>
        </Field>
    );
    expect(container).toMatchSnapshot();
});

test('Display a field with description', () => {
    const {container} = render(
        <Field description="Testdescription">
            <div>Test</div>
        </Field>
    );
    expect(container).toMatchSnapshot();
});

test('Display a field with a required label', () => {
    const {container} = render(
        <Field label="Testlabel" required={true}>
            <div>Test</div>
        </Field>
    );
    expect(container).toMatchSnapshot();
});

test('Show a tooltip on the asterisk of a required label', async() => {
    const user = userEvent.setup();
    render(
        <Field label="Testlabel" required={true}>
            <div>Test</div>
        </Field>
    );

    expect(screen.queryByText('sulu_admin.required_field')).not.toBeInTheDocument();
    await user.hover(screen.getByLabelText('sulu_admin.required_field'));
    expect(screen.getByText('sulu_admin.required_field')).toBeInTheDocument();
});

test('Show the tooltip of the asterisk on keyboard focus', async() => {
    const user = userEvent.setup();
    render(
        <Field label="Testlabel" required={true}>
            <div>Test</div>
        </Field>
    );

    await user.tab();
    expect(screen.getByLabelText('sulu_admin.required_field')).toHaveFocus();
    expect(screen.getByText('sulu_admin.required_field')).toBeInTheDocument();
});

test('Display a globe marker with a tooltip for a non multilingual field', async() => {
    const user = userEvent.setup();
    render(
        <Field label="Testlabel" multilingual={false}>
            <div>Test</div>
        </Field>
    );

    const marker = screen.getByLabelText('sulu_admin.applies_to_all_locales');
    expect(marker.querySelector('.su-globe')).toBeInTheDocument();
    expect(marker.closest('.marker')).not.toHaveClass('disabled');

    await user.hover(marker);
    expect(screen.getByText('sulu_admin.applies_to_all_locales')).toBeInTheDocument();
});

test('Show the tooltip of the globe marker on keyboard focus', async() => {
    const user = userEvent.setup();
    render(
        <Field label="Testlabel" multilingual={false}>
            <div>Test</div>
        </Field>
    );

    await user.tab();
    expect(screen.getByLabelText('sulu_admin.applies_to_all_locales')).toHaveFocus();
    expect(screen.getByText('sulu_admin.applies_to_all_locales')).toBeInTheDocument();
});

test('Grey out the globe marker of a disabled field', () => {
    render(
        <Field disabled={true} label="Testlabel" multilingual={false}>
            <div>Test</div>
        </Field>
    );

    expect(screen.getByLabelText('sulu_admin.applies_to_all_locales').closest('.marker')).toHaveClass('disabled');
});

test('Do not display a globe marker for a multilingual field', () => {
    render(
        <Field label="Testlabel">
            <div>Test</div>
        </Field>
    );

    expect(screen.queryByLabelText('sulu_admin.applies_to_all_locales')).not.toBeInTheDocument();
});

test('Display a field with an error', () => {
    const {container} = render(
        <Field error="Error! Help!" label="Testlabel">
            <div>Test</div>
        </Field>
    );
    expect(container).toMatchSnapshot();
});

test('Change type of field', async() => {
    const user = userEvent.setup();
    const typeChangeSpy = jest.fn();

    const types = [
        {label: 'Work', value: 1},
        {label: 'Private', value: 2},
    ];

    render(
        <Field label="Test" onTypeChange={typeChangeSpy} type={1} types={types}>
            <p>Test</p>
        </Field>
    );

    const field = screen.queryByText('Work');
    expect(screen.queryByTestId('backdrop')).not.toBeInTheDocument();
    await user.click(field);
    expect(screen.getByTestId('backdrop')).toBeInTheDocument();

    const changeItem = screen.queryByText('Private');
    await user.click(changeItem);
    expect(typeChangeSpy).toHaveBeenCalledWith(2);
    expect(screen.queryByTestId('backdrop')).not.toBeInTheDocument();
});
