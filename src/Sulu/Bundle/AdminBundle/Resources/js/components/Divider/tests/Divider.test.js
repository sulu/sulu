// @flow
import {render, screen} from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import React from 'react';
import Divider from '../Divider';

test('Render an empty Divider', () => {
    const {container} = render(<Divider />);
    expect(container).toMatchSnapshot();
});

test('Render a Divider with text', () => {
    const {container} = render(<Divider>Test</Divider>);
    expect(container).toMatchSnapshot();
});

test('Render a Divider with text and description', () => {
    const {container} = render(<Divider description="Description">Test</Divider>);
    expect(container).toMatchSnapshot();
});

test('Render a collapsible Divider with text and description', () => {
    const {container} = render(
        <Divider description="Description" expanded={true} onCollapse={jest.fn()} onExpand={jest.fn()}>
            Test
        </Divider>
    );
    expect(container).toMatchSnapshot();
});

test('Render a collapsed Divider without its description', () => {
    render(
        <Divider description="Description" expanded={false} onCollapse={jest.fn()} onExpand={jest.fn()}>
            Test
        </Divider>
    );

    expect(screen.getByRole('button', {name: 'Test'})).toHaveAttribute('aria-expanded', 'false');
    expect(screen.queryByText('Description')).not.toBeInTheDocument();
});

test('Call onCollapse when an expanded Divider is clicked', async() => {
    const collapseSpy = jest.fn();
    const expandSpy = jest.fn();

    render(<Divider expanded={true} onCollapse={collapseSpy} onExpand={expandSpy}>Test</Divider>);
    await userEvent.click(screen.getByRole('button', {name: 'Test'}));

    expect(collapseSpy).toHaveBeenCalledWith();
    expect(expandSpy).not.toHaveBeenCalled();
});

test('Call onExpand when a collapsed Divider is clicked', async() => {
    const collapseSpy = jest.fn();
    const expandSpy = jest.fn();

    render(<Divider expanded={false} onCollapse={collapseSpy} onExpand={expandSpy}>Test</Divider>);
    await userEvent.click(screen.getByRole('button', {name: 'Test'}));

    expect(expandSpy).toHaveBeenCalledWith();
    expect(collapseSpy).not.toHaveBeenCalled();
});
