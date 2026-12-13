// @flow
import {render, screen} from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import React from 'react';
import Tooltip from '../Tooltip';
import Icon from '../../Icon';

test('The component should render in unfocused state', () => {
    const {asFragment} = render(
        <Tooltip label="Copy">
            <button aria-label="Copy" type="button">
                <Icon name="su-copy" />
            </button>
        </Tooltip>
    );

    expect(screen.queryByText('Copy')).not.toBeInTheDocument();

    expect(asFragment()).toMatchSnapshot();
});

test('The component should render in focused state', async() => {
    const user = userEvent.setup();
    const {asFragment} = render(
        <Tooltip label="Copy">
            <button aria-label="Copy" type="button">
                <Icon name="su-copy" />
            </button>
        </Tooltip>
    );

    await user.click(screen.getByRole('button'));

    expect(screen.getByText('Copy')).toBeInTheDocument();
    expect(asFragment()).toMatchSnapshot();
});

test('The component should render in hovered state', async() => {
    const user = userEvent.setup();
    const {asFragment} = render(
        <Tooltip label="Copy">
            <button aria-label="Copy" type="button">
                <Icon name="su-copy" />
            </button>
        </Tooltip>
    );

    const button = screen.getByRole('button');
    const tooltipContainer = button.parentElement;

    if (!tooltipContainer) {
        throw new Error('Expected tooltip container');
    }

    await user.hover(tooltipContainer);
    expect(screen.getByText('Copy')).toBeInTheDocument();
    expect(asFragment()).toMatchSnapshot();

    await user.unhover(tooltipContainer);
    expect(screen.queryByText('Copy')).not.toBeInTheDocument();
});

test.each([
    ['above its content', 300, 'top'],
    ['below its content if there is no space above', 5, 'bottom'],
])('The component should render the tooltip %s', async(description, anchorTop, expectedClass) => {
    const user = userEvent.setup();
    render(
        <Tooltip label="Copy">
            <button type="button">Button</button>
        </Tooltip>
    );

    const button = screen.getByRole('button');
    // $FlowFixMe
    button.parentElement.getBoundingClientRect = () => ({top: anchorTop, left: 100, width: 20, height: 20});

    await user.hover(button);
    expect(screen.getByText('Copy')).toHaveClass(expectedClass);
});
