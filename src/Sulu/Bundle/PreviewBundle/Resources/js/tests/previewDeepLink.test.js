// @flow
// jsdom returns stale computed styles inside a shadow root, so toHaveStyle cannot be used here.
/* eslint-disable jest-dom/prefer-to-have-style */

let root: any;
let anchor: any;

const setRect = (top: number, right: number, bottom: number, left: number) => {
    anchor.getBoundingClientRect = () => ({top, right, bottom, left, width: right - left, height: bottom - top});
};

beforeEach(() => {
    jest.spyOn((window: any), 'parent', 'get').mockReturnValue({postMessage: jest.fn()});
    jest.spyOn((document.documentElement: any), 'clientWidth', 'get').mockReturnValue(1000);

    const attachShadow = Element.prototype.attachShadow;
    jest.spyOn((Element.prototype: any), 'attachShadow').mockImplementation(function(init) {
        root = attachShadow.call(this, init);

        return root;
    });

    anchor = document.createElement('section');
    anchor.setAttribute('data-sulu-preview-id', 'block-1');
    (document.body: any).appendChild(anchor);

    jest.isolateModules(() => {
        require('../../public/js/preview-deep-link');
    });
});

afterEach(() => {
    jest.restoreAllMocks();
    (document.body: any).innerHTML = '';
});

test.each([
    ['above', [-500, 800, -45, 100]],
    ['left of', [100, -45, 400, -700]],
    ['right of', [100, 1700, 400, 1045]],
])('Should hide the overlay when the block is scrolled %s the viewport', (direction, [top, right, bottom, left]) => {
    setRect(100, 800, 400, 100);
    anchor.dispatchEvent(new MouseEvent('mouseover', {bubbles: true}));

    const outline = root.querySelector('.outline');
    const button = root.querySelector('.button');
    expect(outline.style.display).toEqual('block');

    setRect(top, right, bottom, left);
    window.dispatchEvent(new Event('scroll'));

    expect(outline.style.display).toEqual('none');
    expect(button.style.display).toEqual('none');
});
