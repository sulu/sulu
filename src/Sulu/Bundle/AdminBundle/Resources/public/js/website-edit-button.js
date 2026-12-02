/**
 * Website edit button. Shows a link to the admin while the admin login cookie is set; the cookie value is the url of
 * the admin endpoint that resolves the current page. Works as a plain script and as an import in a bundle.
 * The UI lives in a closed Shadow DOM so the website styles cannot reach it.
 */
(function () {
    'use strict';

    var COOKIE_NAME = 'sulu_admin_logged_in';
    var HOST_CLASS = 'sulu-website-edit-button';

    var TRANSLATIONS = {
        en: {open: 'Open in admin', close: 'Close'},
        de: {open: 'Im Admin öffnen', close: 'Schließen'},
    };

    var ICON_SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 46 34">' +
        '<path d="' +
        'M45.035 19.197c.452-.678.226-1.47-.451-1.921L33.97 9.93c-.677-.452-1.242-1.356-1.355-2.147l' +
        '-.79-6.78c-.113-.791-.79-1.13-1.468-.904L1.004 9.366a1.316 1.316 0 0 0-.903 1.695l5.645' +
        ' 15.594c.226.678 1.13 1.469 1.807 1.582l26.644 5.424c.79.113 1.693-.226 2.145-.904l8.693' +
        '-13.56Zm-24.16-6.893c-.452.565-1.468 1.017-2.258.79L6.197 10.61c-.79-.113-.79-.452 0' +
        '-.678l20.774-6.554c.79-.226 1.016.113.565.678l-6.661 8.249Zm8.467-7.684c.452-.565.903-.452' +
        ' 1.016.226l2.484 23.052c.113.791-.226.904-.677.226L22.568 15.58c-.451-.565-.451-1.582 0' +
        '-2.147l6.774-8.814Z' +
        'M3.037 12.982c-.226-.678.113-1.13.903-1.017l14.564 3.05c.79.114 1.806.792 2.258 1.357l10.5' +
        ' 13.673c.451.565.225 1.017-.565.791L9.133 26.542c-.79-.113-1.58-.904-1.806-1.582l-4.29' +
        '-11.978Zm30.257.113c-.113-.791.338-1.017 1.016-.565l7.677 5.31c.677.453.79 1.357.452 1.922l' +
        '-6.436 9.944c-.451.678-.79.565-.903-.226l-1.806-16.385Z' +
        '"/>' +
        '</svg>';
    var ICON_URL = 'url("data:image/svg+xml,' + encodeURIComponent(ICON_SVG) + '")';

    if (window.parent !== window || document.querySelector('.' + HOST_CLASS)) {
        return;
    }

    var endpoint = getEndpoint();
    if (!endpoint) {
        return;
    }

    function getEndpoint() {
        var value = null;
        document.cookie.split(';').forEach(function (cookie) {
            var separator = cookie.indexOf('=');
            if (cookie.slice(0, separator).trim() === COOKIE_NAME) {
                value = cookie.slice(separator + 1).trim();
            }
        });

        if (!value) {
            return null;
        }

        try {
            var url = new URL(decodeURIComponent(value), window.location.href);
        } catch (error) {
            return null;
        }

        // Any subdomain can write the cookie, so it must never become a "javascript:" link.
        return url.protocol === 'https:' || url.protocol === 'http:' ? url : null;
    }

    function getTranslations() {
        var language = (document.documentElement.lang || '').split(/[-_]/)[0].toLowerCase();

        return TRANSLATIONS[language] || TRANSLATIONS.en;
    }

    // The Symfony web debug toolbar loads asynchronously and sits bottom right; ":has()" follows it.
    function addToolbarOffset() {
        var style = document.createElement('style');
        style.textContent = 'body:has(.sf-toolbar) .' + HOST_CLASS +
            ' { --sulu-website-edit-button-toolbar-offset: 36px; }';
        document.head.appendChild(style);
    }

    function init() {
        var translations = getTranslations();

        var host = document.createElement('div');
        host.className = HOST_CLASS;
        host.style.cssText = 'position:static;';
        document.body.appendChild(host);
        addToolbarOffset();

        var root = host.attachShadow({mode: 'closed'});

        var style = document.createElement('style');
        style.textContent =
            ':host { all: initial; }' +
            '.wrapper { all: initial; box-sizing: border-box; position: fixed;' +
            ' top: var(--sulu-website-edit-button-top, auto);' +
            ' right: var(--sulu-website-edit-button-right, 16px);' +
            ' bottom: calc(var(--sulu-website-edit-button-bottom, 16px)' +
            ' + var(--sulu-website-edit-button-toolbar-offset, 0px));' +
            ' left: var(--sulu-website-edit-button-left, auto);' +
            ' z-index: 2147483647; display: flex; align-items: stretch;' +
            ' height: var(--sulu-website-edit-button-height, 36px);' +
            ' border-radius: var(--sulu-website-edit-button-border-radius, 3px); overflow: hidden;' +
            ' box-shadow: 0 2px 10px rgba(0, 0, 0, .25); }' +
            '.button, .close { all: initial; box-sizing: border-box; display: flex; align-items: center;' +
            ' background: var(--sulu-website-edit-button-background, #112a46);' +
            ' color: var(--sulu-website-edit-button-color, #fff);' +
            ' font: 12px/1 "Source Sans Pro", "Helvetica Neue", Arial, sans-serif; white-space: nowrap;' +
            ' cursor: pointer; transition: background-color .15s; }' +
            '.button { gap: 8px; padding: var(--sulu-website-edit-button-padding, 0 14px); }' +
            '.close { justify-content: center; width: 28px; font-size: 16px;' +
            ' border-left: 1px solid rgba(255, 255, 255, .2); }' +
            '.button:hover, .close:hover { background: var(--sulu-website-edit-button-hover-background, #52b6ca); }' +
            '.button:focus-visible, .close:focus-visible {' +
            ' outline: 2px solid var(--sulu-website-edit-button-focus-color, #23a3ec); outline-offset: -2px; }' +
            '.icon { width: 19px; height: 14px; flex: none; background: currentColor;' +
            ' -webkit-mask: ' + ICON_URL + ' center / contain no-repeat;' +
            ' mask: ' + ICON_URL + ' center / contain no-repeat; }';
        root.appendChild(style);

        var wrapper = document.createElement('div');
        wrapper.className = 'wrapper';
        wrapper.setAttribute('part', 'wrapper');

        var button = document.createElement('a');
        button.className = 'button';
        button.setAttribute('part', 'button');
        button.setAttribute('target', '_blank');
        button.setAttribute('rel', 'noopener');
        button.setAttribute('title', translations.open);
        // Refreshed on interaction, so client side navigation of a headless frontend edits the page now shown.
        function updateHref() {
            var url = new URL(endpoint.href);
            url.searchParams.set('url', window.location.href);
            button.setAttribute('href', url.href);
        }
        ['pointerenter', 'focus', 'click'].forEach(function (eventName) {
            button.addEventListener(eventName, updateHref);
        });
        updateHref();

        var icon = document.createElement('span');
        icon.className = 'icon';
        icon.setAttribute('part', 'icon');
        icon.setAttribute('aria-hidden', 'true');
        button.appendChild(icon);

        var text = document.createElement('span');
        text.setAttribute('part', 'label');
        text.textContent = translations.open;
        button.appendChild(text);

        // Hides the button until the next page load.
        var close = document.createElement('button');
        close.className = 'close';
        close.setAttribute('part', 'close');
        close.setAttribute('type', 'button');
        close.setAttribute('title', translations.close);
        close.setAttribute('aria-label', translations.close);
        close.textContent = '×';
        close.addEventListener('click', function () {
            host.remove();
        });

        wrapper.appendChild(button);
        wrapper.appendChild(close);
        root.appendChild(wrapper);
    }

    if (document.body) {
        init();
    } else {
        document.addEventListener('DOMContentLoaded', init);
    }
})();
