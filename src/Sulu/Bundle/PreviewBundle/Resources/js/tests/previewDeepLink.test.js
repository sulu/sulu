// @flow
// jsdom returns stale computed styles inside a shadow root, so toHaveStyle cannot be used here.
/* eslint-disable jest-dom/prefer-to-have-style */

let root: any;
let anchor: any;
let observedElements: Set<Element>;
let notifyResize: () => void;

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

    observedElements = new Set();
    window.ResizeObserver = jest.fn(function(callback) {
        notifyResize = callback;
        this.observe = (element) => observedElements.add(element);
        this.disconnect = () => observedElements.clear();
    });

    anchor = document.createElement('section');
    anchor.setAttribute('data-sulu-preview-id', 'block-1');
    (document.body: any).appendChild(anchor);

    jest.isolateModules(() => {
        require('../../public/js/preview-deep-link');
    });
});

afterEach(() => {
    jest.useRealTimers();
    jest.restoreAllMocks();
    delete window.ResizeObserver;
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

test('Should adjust the overlay when the size of the block or one of its ancestors changes', () => {
    const container = document.createElement('main');
    (document.body: any).appendChild(container);
    container.appendChild(anchor);

    setRect(100, 800, 200, 100);
    anchor.dispatchEvent(new MouseEvent('mouseover', {bubbles: true}));

    const outline = root.querySelector('.outline');
    const initialHeight = parseFloat(outline.style.height);
    expect([...observedElements]).toEqual([anchor, container, document.body, document.documentElement]);

    setRect(100, 800, 350, 100);
    notifyResize();

    expect(parseFloat(outline.style.height)).toEqual(initialHeight + 150);
});

test('Should only observe the block the overlay is shown for', () => {
    jest.useFakeTimers();

    const otherAnchor = document.createElement('section');
    otherAnchor.setAttribute('data-sulu-preview-id', 'block-2');
    (document.body: any).appendChild(otherAnchor);
    (document: any).elementFromPoint = jest.fn().mockReturnValue(otherAnchor);

    setRect(100, 800, 200, 100);
    anchor.dispatchEvent(new MouseEvent('mouseover', {bubbles: true}));
    expect(observedElements.has(anchor)).toEqual(true);

    otherAnchor.dispatchEvent(new MouseEvent('mouseover', {bubbles: true, clientX: 500}));
    jest.runAllTimers();
    expect(observedElements.has(anchor)).toEqual(false);
    expect(observedElements.has(otherAnchor)).toEqual(true);

    otherAnchor.dispatchEvent(new MouseEvent('mouseout', {bubbles: true}));
    (document: any).elementFromPoint.mockReturnValue(null);
    jest.runAllTimers();
    expect(observedElements.size).toEqual(0);

    delete (document: any).elementFromPoint;
});
