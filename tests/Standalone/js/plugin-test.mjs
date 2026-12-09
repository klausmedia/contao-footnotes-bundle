// TinyMCE plugin (dialog, numbering in the editor) with a mocked TinyMCE.
// Usage: node tests/Standalone/js/plugin-test.mjs
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';

const pluginFile = fileURLToPath(new URL('../../../public/js/tinymce-footnotes.js', import.meta.url));
const tick = () => new Promise((r) => setTimeout(r, 5));

const listeners = {};
const fakeEl = (attrs = {}) => ({
    attrs, textContent: '*', checked: false, value: '', classList: { toggle() {} },
    getAttribute(n) { return this.attrs[n] ?? null; },
    setAttribute(n, v) { this.attrs[n] = String(v); },
    addEventListener(type, fn) { (this.l ??= {})[type] = fn; },
    closest() { return null; },
});

const formFields = { opt_invisible_0: fakeEl() };

// Configuration elements next to the fields (EditorMarkerCallback), by textarea ID
const markers = {};
globalThis.CSS = { escape: (s) => s };
globalThis.document = {
    head: { appendChild() {} },
    getElementById: (id) => formFields[id] ?? null,
    querySelector: (selector) => {
        const id = selector.match(/^\[data-footnotes-for="(.+)"\]$/)?.[1];
        return id && markers[id] ? fakeEl({ 'data-footnotes-config': markers[id] }) : null;
    },
    querySelectorAll: (selector) => (selector === '[data-footnotes-for]'
        ? Object.entries(markers).map(([id, config]) => fakeEl({ 'data-footnotes-for': id, 'data-footnotes-config': config }))
        : []),
    createElement: () => {
        const el = fakeEl();
        Object.defineProperty(el, 'innerHTML', { set(v) { this.textContent = String(v).replace(/<[^>]*>/g, ''); }, get() { return ''; } });
        return el;
    },
    addEventListener() {},
};

let fetchCalls = [];
globalThis.fetch = async (url, init = {}) => {
    fetchCalls.push({ url, init });
    if (init.method === 'POST') {
        const body = JSON.parse(init.body);
        return { ok: true, status: 200, json: async () => ({ success: true, alias: body.alias }) };
    }
    return { ok: true, status: 200, json: async () => [{ alias: ':old', content: '<p>Alt</p>' }] };
};

let pluginFn;
const registered = {};
globalThis.tinymce = { PluginManager: { add: (name, fn) => { assert.equal(name, 'footnotes'); pluginFn = fn; } }, get: () => null, init() {} };
new Function(readFileSync(pluginFile, 'utf8'))();

let editorCount = 0;

function makeEditor(config, spans, editorOptions = { toolbar: 'bold italic | code' }, editorId = null) {
    const handlers = {};
    let dialog = null;
    const inserted = [];
    const id = editorId ?? `ctrl_text_${++editorCount}`;
    if (config) {
        markers[id] = JSON.stringify(config);
    }
    const filters = { parser: {}, serializer: {} };
    const editor = {
        id,
        filters,
        options: {
            register: (n, spec) => { registered[n] = spec; },
            values: { skin: 'oxide', ...editorOptions },
            get(n) { return this.values[n]; },
            set(n, v) { this.values[n] = v; return true; },
        },
        parser: { addAttributeFilter: (name, fn) => { filters.parser[name] = fn; } },
        serializer: { addAttributeFilter: (name, fn) => { filters.serializer[name] = fn; } },
        dom: { select: () => spans },
        ui: { registry: { addButton: (n, spec) => { editor.button = { n, spec }; } } },
        on: (names, fn) => names.split(' ').forEach((n) => { (handlers[n] ??= []).push(fn); }),
        fire: async (n) => { (handlers[n] || []).forEach((fn) => fn({})); await tick(); },
        getBody: () => fakeEl(),
        selection: { collapse() {}, select() {} },
        insertContent: (html) => inserted.push(html),
        undoManager: { add() {} },
        dispatch() {},
        windowManager: { open: (spec) => { dialog = spec; }, alert: (m) => { throw new Error('alert: ' + m); } },
        get dialog() { return dialog; },
        inserted,
    };
    return editor;
}

const span = (alias) => fakeEl({ 'data-footnote-alias': alias });

// 1) Numbering continues after earlier elements and keeps numbers of reused aliases
{
    const spans = [span(':a'), span(':x'), span(':a'), span(':y')];
    const ed = makeEditor({ footnotes_enabled: true, footnotes_start: 3, footnotes_known: { ':x': 1 } }, spans);
    pluginFn(ed);
    await ed.fire('init');
    assert.deepEqual(spans.map((s) => s.textContent), ['3', '1', '3', '4']);
    assert.equal(ed.button.n, 'footnote');
    assert.equal(ed.button.spec.enabled, true);
    console.log('OK   numbering with start/known/reuse');

    // 2) Hiding the element via the "invisible" checkbox
    formFields.opt_invisible_0.checked = true;
    formFields.opt_invisible_0.l.change();
    assert.deepEqual(spans.map((s) => s.textContent), ['–', '–', '–', '–']);
    formFields.opt_invisible_0.checked = false;
    formFields.opt_invisible_0.l.change();
    assert.deepEqual(spans.map((s) => s.textContent), ['3', '1', '3', '4']);
    console.log('OK   invisible checkbox toggles numbers');
}

// 3) Parent hidden → no numbers
{
    const spans = [span(':a')];
    const ed = makeEditor({ footnotes_enabled: true, footnotes_parent_hidden: true }, spans);
    pluginFn(ed);
    await ed.fire('init');
    assert.equal(spans[0].textContent, '–');
    console.log('OK   hidden parent');
}

// 4) Disabled outside a supported scope
{
    const ed = makeEditor({ footnotes_enabled: false }, []);
    pluginFn(ed);
    assert.equal(ed.button.spec.enabled, false);
    console.log('OK   button disabled without scope');
}

// 5) Saving a new footnote posts token/scope and inserts a placeholder
{
    fetchCalls = [];
    const ed = makeEditor({
        footnotes_enabled: true, footnotes_ptable: 'tl_page', footnotes_pid: 7,
        footnotes_api_url: '/contao/footnotes/api', footnotes_request_token: 'TOKEN',
    }, []);
    pluginFn(ed);
    globalThis.tinymce.get = () => ({ getContent: () => '<p>Quelle</p>', remove() {} });
    ed.button.spec.onAction();
    await tick();
    assert.equal(fetchCalls[0].url, '/contao/footnotes/api?ptable=tl_page&pid=7');
    let closed = false;
    await ed.dialog.onSubmit({ close: () => { closed = true; }, block() {}, unblock() {}, getData: () => ({}) });
    const body = JSON.parse(fetchCalls[1].init.body);
    assert.equal(body.REQUEST_TOKEN, 'TOKEN');
    assert.equal(body.ptable, 'tl_page');
    assert.equal(body.pid, 7);
    assert.match(body.alias, /^:\d+$/);
    assert.equal(ed.inserted[0], `<span class="footnote-link" data-footnote-alias="${body.alias}">*</span>`);
    assert.ok(closed);
    console.log('OK   save new footnote');

    // 6) Reuse tab inserts an existing alias without a POST
    ed.button.spec.onAction();
    await tick();
    ed.dialog.onTabChange({ getData: () => ({ search: '' }) }, { newTabName: 'reuse' });
    const before = fetchCalls.length;
    await assert.rejects(() => ed.dialog.onSubmit({ close() {}, getData: () => ({}) }), /alert/);
    console.log('OK   reuse without selection shows alert');
    assert.equal(fetchCalls.length, before);
}

// 7) Reuse list shows number and page of the first use, unused footnotes last, everything escaped
{
    const list = { innerHTML: '', querySelectorAll: () => [], onclick: null };
    formFields['fn-reuse-list'] = list;
    globalThis.fetch = async () => ({
        ok: true,
        status: 200,
        json: async () => [
            { alias: ':a', content: '<p>Quelle A</p>', number: 2, page: 'Kapitel <1>' },
            { alias: ':u', content: 'Unbenutzt', number: null, page: null },
        ],
    });

    const ed = makeEditor({ footnotes_enabled: true, footnotes_ptable: 'tl_page', footnotes_pid: 10, footnotes_api_url: '/api' }, []);
    pluginFn(ed);
    ed.button.spec.onAction();
    await tick();
    ed.dialog.onTabChange({ getData: () => ({ search: '' }) }, { newTabName: 'reuse' });

    assert.match(list.innerHTML, /<div class="fn-item-meta">\[2\] · Kapitel &lt;1&gt;<\/div>/);
    assert.match(list.innerHTML, /<div class="fn-item-meta">not used<\/div>/);
    assert.ok(list.innerHTML.indexOf('Quelle A') < list.innerHTML.indexOf('Unbenutzt'));
    console.log('OK   reuse list with number and page');

    ed.dialog.onChange({ getData: () => ({ search: 'kapitel' }) }, { name: 'search' });
    assert.ok(list.innerHTML.includes('Quelle A') && !list.innerHTML.includes('Unbenutzt'));
    console.log('OK   search also matches the page title');
}

// 8) Footnotes are not editable in the text, and the attribute is not saved
{
    const ed = makeEditor({ footnotes_enabled: true }, []);
    pluginFn(ed);
    assert.equal(ed.filters.parser.class, undefined, 'parser filters only from PreInit on');
    await ed.fire('PreInit');

    const node = (cls, attrs = {}) => ({ attrs: { class: cls, ...attrs }, attr(n, v) { if (v === undefined) return this.attrs[n]; if (v === null) delete this.attrs[n]; else this.attrs[n] = v; } });
    const footnote = node('footnote-link');
    const other = node('mceNonEditable other');
    ed.filters.parser.class([footnote, other]);
    assert.equal(footnote.attrs.contenteditable, 'false');
    assert.equal(other.attrs.contenteditable, undefined, 'other elements unchanged');

    const saved = node('footnote-link', { contenteditable: 'false' });
    const foreign = node('box', { contenteditable: 'false' });
    ed.filters.serializer.contenteditable([saved, foreign]);
    assert.equal(saved.attrs.contenteditable, undefined, 'removed when saving');
    assert.equal(foreign.attrs.contenteditable, 'false', 'contenteditable of other elements is kept');
    console.log('OK   footnotes not editable, attribute not saved');
}

// 9) Without a configuration element the plugin stays disabled
{
    const ed = makeEditor({}, []);
    delete markers[ed.id];
    pluginFn(ed);
    assert.equal(ed.button.spec.enabled, false);
    console.log('OK   disabled without configuration');
}

// 10) HugeRTE (Contao 6): the plugin registers with the hugerte global
{
    const savedTinymce = globalThis.tinymce;
    let hugerteName = null;
    delete globalThis.tinymce;
    globalThis.hugerte = { PluginManager: { add: (name) => { hugerteName = name; } }, get: () => null, init() {} };
    new Function(readFileSync(pluginFile, 'utf8'))();
    assert.equal(hugerteName, 'footnotes');
    delete globalThis.hugerte;
    globalThis.tinymce = savedTinymce;
    console.log('OK   registers with HugeRTE');
}

// 11) The plugin appends its button to the existing toolbar (rows: the last one), never twice, not without toolbar
{
    const cases = [
        ['bold italic | code', 'bold italic | code | footnote'],
        [['undo redo', 'bold | link'], ['undo redo', 'bold | link | footnote']],
        ['bold | footnote', 'bold | footnote'],
        [false, false],
    ];

    for (const [before, after] of cases) {
        const ed = makeEditor({ footnotes_enabled: true }, [], { toolbar: before });
        pluginFn(ed);
        assert.deepEqual(ed.options.values.toolbar, after);
    }

    console.log('OK   button appended to the existing toolbar');
}

// 12) Footnote text in the backend module: the functions of the dialog editor, no footnote button
{
    const ed = makeEditor({ footnotes_mode: 'footnote_text' }, [], { toolbar: 'undo redo | blocks | bold italic | code', menubar: 'file edit insert' });
    delete ed.button;
    pluginFn(ed);
    assert.equal(ed.options.values.toolbar, 'bold italic | link unlink');
    assert.equal(ed.options.values.menubar, false);
    assert.equal(ed.button, undefined, 'no footnote button');
    console.log('OK   footnote text editor like the dialog');
}

// 13) Several editors of the same element (e.g. Rocksolid Custom Elements): the numbering continues
{
    const first = [span(':a'), span(':b')];
    const second = [span(':b'), span(':c'), span(':k')];
    const config = { footnotes_enabled: true, footnotes_start: 2, footnotes_known: { ':k': 1 }, footnotes_element: 77 };
    const ed1 = makeEditor(config, first, undefined, 'ctrl_rsce_field_text');
    const ed2 = makeEditor(config, second, undefined, 'ctrl_rsce_field_items__0__text');
    pluginFn(ed1);
    pluginFn(ed2);
    await ed1.fire('init');
    await ed2.fire('init');
    assert.deepEqual([first, second].map((spans) => spans.map((s) => s.textContent)), [['2', '3'], ['3', '4', '1']]);

    first.unshift(span(':new'));
    await ed1.fire('Change');
    assert.deepEqual(second.map((s) => s.textContent), ['4', '5', '1'], 'the following editor is renumbered');

    // An editor of another element does not continue the numbering
    const other = [span(':z')];
    const ed3 = makeEditor({ ...config, footnotes_element: 78 }, other);
    pluginFn(ed3);
    await ed3.fire('init');
    assert.equal(other[0].textContent, '2');
    console.log('OK   editors of the same element continue the numbering');
}

// 14) Moved list item of a custom element: the marker still has the old index
{
    const spans = [span(':a')];
    makeEditor({ footnotes_enabled: true, footnotes_start: 9 }, [], undefined, 'ctrl_rsce_field_slides__3__text');
    const ed = makeEditor(null, spans, undefined, 'ctrl_rsce_field_slides__0__text');
    pluginFn(ed);
    await ed.fire('init');
    assert.equal(spans[0].textContent, '9');
    console.log('OK   marker found with another list index');
}

console.log('ALL OK');
