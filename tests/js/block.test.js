// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * State of the Termin-Assistent in amd/src/block.js without a browser (#6): core modules are replaced
 * by small fakes, the DOM by the few members the module uses.
 *
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const file = path.join(__dirname, '..', '..', 'amd', 'src', 'block.js');

/**
 * Minimal element: attributes, classes, dataset and the properties the module sets.
 *
 * @param {string} tagName Tag name.
 * @param {object} attributes Attributes.
 * @returns {object} Fake element.
 */
function element(tagName, attributes = {}) {
    const classes = new Set();
    const el = {
        tagName, hidden: false, disabled: false, textContent: '', focused: 0, removed: false,
        dataset: {instanceid: '3', courseid: '2'},
        classList: {add: (c) => classes.add(c), remove: (c) => classes.delete(c), contains: (c) => classes.has(c)},
        getAttribute: (name) => attributes[name] ?? null,
        setAttribute: (name, value) => {
            attributes[name] = value;
        },
        removeAttribute: (name) => {
            delete attributes[name];
        },
        focus: () => {
            el.focused++;
        },
        remove: () => {
            el.removed = true;
        },
    };
    return el;
}

/**
 * The module with fakes and a rendered assistant.
 *
 * @param {object} options answer (function returning a promise), confirm (boolean), online (boolean).
 * @returns {object} Fixture.
 */
function fixture({answer = () => Promise.resolve(true), confirm = true, online = true} = {}) {
    const calls = [];
    const page = {reloads: 0, href: '/course/view.php?id=2'};
    const location = {
        reload: () => {
            page.reloads++;
        },
        get href() {
            return page.href;
        },
        set href(url) {
            page.href = url;
        },
    };
    const modules = {
        'core/ajax': {call: ([request]) => {
            calls.push(request.args);
            return [answer()];
        }},
        'core/str': {
            'get_string': (key) => Promise.resolve(key),
            'get_strings': (keys) => Promise.resolve(keys.map((k) => k.key)),
        },
        'core/notification': {
            saveCancelPromise: () => (confirm ? Promise.resolve() : Promise.reject(new Error('cancel'))),
            exception: (error) => {
                throw error;
            },
        },
    };
    let block = null;
    const define = (deps, factory) => {
        block = factory(...deps.map((name) => modules[name]));
    };
    const window = {location, setTimeout, clearTimeout};
    vm.runInThisContext('(function(define, window, navigator) {' + fs.readFileSync(file, 'utf8') + '\n})', {filename: file})(
        define, window, {onLine: online});

    const yes = element('A', {href: '/local/coursectrl/manage.php?courseid=2'});
    const no = element('BUTTON');
    const off = element('BUTTON');
    const error = element('DIV');
    error.hidden = true;
    const splash = element('DIV');
    splash.querySelectorAll = () => [yes, no, off];
    const main = element('DIV');
    main.classList.add('block-coursectrldates-hidden');
    const regions = {'coursectrldates-splash': splash, 'coursectrldates-splash-error': error, 'coursectrldates-main': main};
    const listeners = [];
    const root = element('DIV');
    root.dataset = {ajaxTimeout: '40'};
    root.addEventListener = (type, handler) => listeners.push(handler);
    root.querySelector = (selector) => {
        const region = regions[(selector.match(/data-region="([^"]+)"/) || [])[1]];
        return region && !region.removed ? region : null;
    };
    const actions = {'dismiss-help-and-go': yes, 'defer-help': no, 'disable-help': off};
    const click = (action) => listeners.forEach((handler) => handler({
        preventDefault: () => null,
        target: {closest: (selector) => (selector.includes(`"${action}"`) ? actions[action] : null)},
    }));
    block.init(root);
    return {block, root, click, calls, page, yes, no, off, error, splash, main, listeners};
}

const settle = (ms = 10) => new Promise((resolve) => {
    setTimeout(resolve, ms);
});

test('"Check dates now" stays busy while pending and navigates only after the server confirmed it', async() => {
    let resolve = null;
    const f = fixture({answer: () => new Promise((r) => {
        resolve = r;
    })});
    f.click('dismiss-help-and-go');
    await settle(1);
    assert.equal(f.splash.getAttribute('aria-busy'), 'true');
    assert.equal(f.off.disabled, true);
    assert.equal(f.yes.getAttribute('aria-disabled'), 'true');
    f.click('dismiss-help-and-go');
    assert.equal(f.calls.length, 1, 'A second click while pending sends nothing.');
    assert.equal(f.page.href, '/course/view.php?id=2');
    resolve(true);
    await settle();
    assert.equal(f.page.href, '/local/coursectrl/manage.php?courseid=2');
    assert.deepEqual(f.calls[0], {instanceid: 3, courseid: 2, action: 'dismiss_help'});
});

const failures = [
    ['server error', {answer: () => Promise.reject(new Error('HTTP 500: Internal Server Error'))}, 'action_error_generic'],
    ['HTTP 403', {answer: () => Promise.reject(new Error('HTTP 403: Forbidden'))}, 'action_error_permission'],
    ['Moodle exception', {answer: () => Promise.reject({errorcode: 'nopermissions'})}, 'action_error_permission'],
    ['answer without confirmation', {answer: () => Promise.resolve(false)}, 'action_error_generic'],
    ['no answer', {answer: () => new Promise(() => null)}, 'action_error_timeout'],
    ['offline', {online: false}, 'action_error_network'],
];
for (const [name, options, message] of failures) {
    for (const action of ['dismiss-help-and-go', 'disable-help']) {
        test(`${action} with ${name}: message, no navigation, retry possible`, async() => {
            const f = fixture(options);
            f.click(action);
            await settle(70);
            assert.equal(f.error.hidden, false);
            assert.equal(f.error.textContent, message);
            assert.equal(f.error.focused, 1);
            assert.equal(f.page.reloads, 0);
            assert.equal(f.page.href, '/course/view.php?id=2');
            assert.equal(f.splash.getAttribute('aria-busy'), 'false');
            assert.equal(f.off.disabled, false);
            assert.equal(f.yes.getAttribute('aria-disabled'), null);
            const before = f.calls.length;
            f.click(action);
            await settle(1);
            assert.equal(f.calls.length, options.online === false ? 0 : before + 1);
        });
    }
}

test('"Switch off for this course" needs the confirmation', async() => {
    const cancelled = fixture({confirm: false});
    cancelled.click('disable-help');
    await settle();
    assert.equal(cancelled.calls.length, 0);
    assert.equal(cancelled.page.reloads, 0);
    const confirmed = fixture();
    confirmed.click('disable-help');
    await settle();
    assert.equal(confirmed.calls[0].action, 'disable_help');
    assert.equal(confirmed.page.reloads, 1);
});

test('"Later" only changes the page', () => {
    const f = fixture();
    f.click('defer-help');
    assert.equal(f.splash.removed, true);
    assert.equal(f.main.classList.contains('block-coursectrldates-hidden'), false);
    assert.equal(f.main.focused, 1, 'The focus is not lost with the message');
    assert.equal(f.calls.length, 0);
});

test('a second init of the same block binds nothing again', () => {
    const f = fixture();
    const bound = f.listeners.length;
    f.block.init(f.root);
    f.block.init(null);
    assert.equal(f.listeners.length, bound);
});
