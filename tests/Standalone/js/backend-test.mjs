// Live update of the footnote numbers in the backend element list, with a mocked DOM.
// Usage: node tests/Standalone/js/backend-test.mjs
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';

const scriptFile = fileURLToPath(new URL('../../../public/js/backend-footnotes.js', import.meta.url));

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

// The script catches refresh errors and logs them; the test must see them
const errors = [];
console.error = (...args) => errors.push(args.join(' '));

const classList = () => ({ set: new Set(), adds: 0, add(c) { this.set.add(c); this.adds++; }, remove(c) { this.set.delete(c); } });

// Box of a content element in the parent view: div.tl_content > div.inside
const box = () => ({
    offsetWidth: 1,
    classList: classList(),
    listeners: {},
    addEventListener(type, fn) { this.listeners[type] = fn; },
    removeEventListener(type) { delete this.listeners[type]; },
});
const element = (inside) => ({ querySelector: (s) => (s === ':scope > .inside' ? inside : null) });

const box10 = box();
const box11 = box();
const element10 = element(box10);
const element11 = element(box11);

const sup = (alias, scope, ce, label, element) => ({
    dataset: { fnAlias: alias, fnScope: scope, fnCe: String(ce) },
    textContent: label,
    offsetWidth: 1,
    classList: classList(),
    closest: (s) => (s === 'sup.fn-reference' ? true : (s === '.tl_content' ? element : null)),
    addEventListener() {},
    removeEventListener() {},
});

const sups = [
    sup(':a', 'tl_page.5', 10, '[1]', element10),
    sup(':b', 'tl_page.5', 11, '[2]', element11),
    sup(':a', 'tl_page.5', 11, '[1]', element11),
    // Not inside an element box (other view)
    sup(':gone', 'tl_page.5', 11, '[3]', null),
];

let observerCallback = null;
let observed = null;
let takenRecords = 0;
globalThis.MutationObserver = class { constructor(cb) { observerCallback = cb; } observe(root, opts) { observed = { root, opts }; } disconnect() {} takeRecords() { takenRecords++; return []; } };

// Footnote list previews (data-fn-list); setting outerHTML replaces the element, here the hash is taken over
const box447 = box();
const box448 = box();
const list = (id, hash, inside) => ({
    id, attrs: { 'data-fn-list-hash': hash }, replaced: 0,
    getAttribute(n) { return this.attrs[n]; },
    closest: (s) => (s === '.tl_content' ? element(inside) : null),
    set outerHTML(html) { this.replaced++; this.attrs['data-fn-list-hash'] = html.match(/data-fn-list-hash="([^"]*)"/)[1]; },
});
const lists = { 447: list(447, 'old', box447), 448: list(448, 'same', box448) };
globalThis.Node = { TEXT_NODE: 3 };
globalThis.CSS = { escape: (s) => s };
// The editor library is loaded before the script; AddEditor handlers are collected here
const editorHandlers = {};
globalThis.window = { tinymce: { on: (name, fn) => { editorHandlers[name] = fn; } }, location: { hash: '' } };

// Configuration elements next to the fields (EditorMarkerCallback), by textarea ID
const markers = {};
const docListeners = {};
// Fieldsets of an edit form, by ID (link from the badge of the backend module to the page settings)
const fieldsets = {};
globalThis.document = {
    readyState: 'complete',
    currentScript: { src: 'https://example.org/bundles/x/js/backend-footnotes.js?v=1&numbers=%2Fcontao%2Ffootnotes%2Fnumbers' },
    getElementById: (id) => fieldsets[id] ?? (id === 'main' ? { id: 'main' } : null),
    body: {},
    querySelector: (selector) => {
        const id = selector.match(/^\[data-footnotes-for="(.+)"\]$/)?.[1];

        if (id !== undefined) {
            return markers[id] ? { getAttribute: () => markers[id] } : null;
        }

        return sups[0];
    },
    querySelectorAll: (selector) => {
        const listId = selector.match(/^\[data-fn-list="(\d+)"\]$/)?.[1];

        if (listId) {
            return lists[listId] ? [lists[listId]] : [];
        }

        const m = selector.match(/\[data-fn-scope="([^"]+)"\]/);
        return m ? sups.filter((s) => s.dataset.fnScope === m[1]) : sups;
    },
    addEventListener: (t, fn) => { (docListeners[t] ??= []).push(fn); },
};

const requests = [];
globalThis.fetch = async (url) => {
    requests.push(url);
    // Element 10 was hidden → :b becomes 1, :a has no number; :gone is missing
    return { ok: true, json: async () => ({ numbers: { ':b': 1 }, hidden: [10], missing: [':gone'], lists: {
        447: '<div data-fn-list="447" data-fn-list-hash="new" data-fn-scope="tl_page.5"><ol></ol></div>',
        448: '<div data-fn-list="448" data-fn-list-hash="same" data-fn-scope="tl_page.5"><ol></ol></div>',
    } }) };
};

new Function(readFileSync(scriptFile, 'utf8'))();

assert.ok(observerCallback, 'observer started');
assert.deepEqual(observed.opts.attributeFilter, ['src', 'data-state']);
assert.ok(typeof window.klausmediaFootnotes.refresh === 'function');
console.log('OK   initialised with observer on #main');

// --- Editor: the plugin is added to the configured fields, existing options are only extended ---
const editor = (id, initial) => {
    const values = { ...initial };
    return { id, values, options: { get: (n) => values[n], set: (n, v) => { values[n] = v; return true; } } };
};
const config = JSON.stringify({ footnotes_plugin_url: '/bundles/x/js/tinymce-footnotes.js', footnotes_content_css: '/bundles/x/css/content.css' });

assert.equal(typeof editorHandlers.AddEditor, 'function', 'AddEditor handler registered');

markers.ctrl_text = config;
const ed1 = editor('ctrl_text', { toolbar: 'bold italic | code', content_css: ['/theme/tinymce.css'], external_plugins: { own: '/own.js' }, plugins: ['link', 'lists'] });
editorHandlers.AddEditor({ editor: ed1 });
// The toolbar option does not exist yet at AddEditor (registered by the theme), the plugin adds the button
assert.equal(ed1.values.toolbar, 'bold italic | code', 'toolbar left to the plugin');
assert.deepEqual(ed1.values.content_css, ['/theme/tinymce.css', '/bundles/x/css/content.css'], 'content CSS appended');
assert.deepEqual(ed1.values.external_plugins, { own: '/own.js', footnotes: '/bundles/x/js/tinymce-footnotes.js' }, 'own external plugins kept');
assert.deepEqual(ed1.values.plugins, ['link', 'lists'], 'plugins of the template unchanged');

markers.ctrl_text_12 = config;
const ed2 = editor('ctrl_text_12', { content_css: '/single.css' });
editorHandlers.AddEditor({ editor: ed2 });
assert.deepEqual(ed2.values.content_css, ['/single.css', '/bundles/x/css/content.css']);

markers.ctrl_content = JSON.stringify({ footnotes_mode: 'footnote_text', footnotes_plugin_url: '/bundles/x/js/tinymce-footnotes.js', footnotes_content_css: '/bundles/x/css/content.css' });
const edText = editor('ctrl_content', { plugins: ['autosave', 'code', 'link', 'table'], content_css: [] });
editorHandlers.AddEditor({ editor: edText });
assert.equal(edText.values.plugins, 'link', 'footnote text: only the link plugin');
assert.equal(edText.values.external_plugins.footnotes, '/bundles/x/js/tinymce-footnotes.js');

markers.ctrl_text_13 = config;
const ed3 = editor('ctrl_text_13', { content_css: false });
editorHandlers.AddEditor({ editor: ed3 });
assert.deepEqual(ed3.values.content_css, ['/bundles/x/css/content.css']);

const foreign = editor('ctrl_teaser', { toolbar: 'bold', content_css: ['/a.css'] });
editorHandlers.AddEditor({ editor: foreign });
assert.deepEqual(foreign.values, { toolbar: 'bold', content_css: ['/a.css'] }, 'editors of other fields unchanged');
console.log('OK   footnote plugin added to the configured editors only');

// Own mutations (inside a sup) must not trigger requests
observerCallback([{ target: { nodeType: 1, closest: () => true } }]);
await sleep(500);
assert.equal(requests.length, 0);
console.log('OK   own mutations ignored');

// A toggle icon change triggers the refresh
observerCallback([{ target: { nodeType: 1, closest: () => null } }]);
await sleep(450);
assert.equal(requests[0], '/contao/footnotes/numbers?ptable=tl_page&pid=5');
await sleep(20);
assert.deepEqual(sups.map((s) => s.textContent), ['[–]', '[1]', '[–]', '[?]']);
assert.ok(box10.classList.set.has('footnote-flash-element'), 'line at the bottom of the element box');
assert.equal(box11.classList.adds, 1, 'element with two changed numbers flashes once');

// The class is removed after the animation, so that moving the element (sorting) does not replay it
box10.listeners.animationend();
assert.ok(!box10.classList.set.has('footnote-flash-element'), 'class removed after animationend');
assert.ok(!sups[1].classList.set.has('footnote-flash'), 'no line under the number inside an element');
assert.ok(sups[3].classList.set.has('footnote-flash'), 'number outside an element keeps its own line');
console.log('OK   numbers updated after toggle');

assert.equal(lists[447].replaced, 1, 'changed list replaced');
assert.equal(box447.classList.adds, 1, 'box of the changed list flashes');
assert.equal(lists[448].replaced, 0, 'unchanged list kept');
assert.equal(box448.classList.adds, 0, 'unchanged list does not flash');
assert.equal(takenRecords, 1, 'own replacement does not trigger another refresh');
console.log('OK   footnote list replaced and flashed when it changed');

await sleep(1200);
assert.equal(requests.length, 2, 'second check after sorting delay');
console.log('OK   second delayed check');

await sleep(400);
assert.equal(box11.classList.adds, 1, 'second check without new numbers does not animate');
assert.equal(lists[447].replaced, 1, 'list not replaced again with the same content');
assert.ok(!box11.classList.set.has('footnote-flash-element'), 'class removed by the fallback timer');
console.log('OK   no animation without a change, class removed afterwards');

// Badge of the backend module: the collapsed footnote legend of the page settings is opened and scrolled to
const legend = {
    events: [],
    scrolled: 0,
    classList: classList(),
    dispatchEvent(event) { this.events.push(event.type); },
    scrollIntoView() { this.scrolled++; },
};
legend.classList.add('collapsed');
fieldsets.pal_footnote_legend = legend;
globalThis.CustomEvent = class { constructor(type) { this.type = type; } };

docListeners['turbo:load'].forEach((fn) => fn());
await sleep(10);
assert.equal(legend.scrolled, 0, 'nothing without the hash');

window.location.hash = '#pal_footnote_legend';
docListeners['turbo:load'].forEach((fn) => fn());
await sleep(10);
assert.deepEqual(legend.events, ['contao--jump-targets:scrollto'], 'opened like by the jump targets');
assert.equal(legend.classList.set.has('collapsed'), false, 'not collapsed');
assert.equal(legend.scrolled, 1, 'scrolled into view');
window.location.hash = '';
console.log('OK   footnote legend of the page settings opened from the badge link');

// Script loaded twice (Turbo) does not initialise again
new Function(readFileSync(scriptFile, 'utf8'))();
assert.deepEqual(errors, [], 'no errors logged');
console.log('ALL OK');
