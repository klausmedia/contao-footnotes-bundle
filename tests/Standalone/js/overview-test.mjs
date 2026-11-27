// Tree of the backend module (expand/collapse, filter) with jsdom, on the HTML rendered by twig-test.php.
// Usage: node tests/Standalone/js/overview-test.mjs [overview.html]   (requires "npm install" in this directory)
import { readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';
import { JSDOM } from 'jsdom';

const htmlFile = process.argv[2] || join(tmpdir(), 'klausmedia-footnotes-overview.html');
const scriptFile = fileURLToPath(new URL('../../../public/js/backend-footnote-overview.js', import.meta.url));
const html = readFileSync(htmlFile, 'utf8');
const script = readFileSync(scriptFile, 'utf8');

const load = async (storage = {}) => {
    const dom = new JSDOM(`<!DOCTYPE html><body>${html}</body>`, { runScripts: 'outside-only', url: 'https://example.org/contao?do=footnotes' });
    Object.entries(storage).forEach(([k, v]) => dom.window.localStorage.setItem(k, v));
    dom.window.eval(script);
    if ("complete" !== dom.window.document.readyState) { await new Promise((r) => dom.window.addEventListener("load", r)); }
    return dom.window;
};

const childrenOf = (doc, key) => doc.querySelector(`[data-fn-node="${key}"]`).nextElementSibling;
const isOpen = (doc, key) => !childrenOf(doc, key).hidden;

let win = await load();
let doc = win.document;

assert.equal(isOpen(doc, 'p1'), true, 'root page open by default');
assert.equal(isOpen(doc, 'p10'), true, 'group root open by default');
assert.equal(isOpen(doc, 'p11'), false, 'normal page closed by default');
assert.equal(isOpen(doc, 'orphans'), true, 'orphans open');
assert.equal(doc.querySelector('[data-fn-node="p10"] [data-fn-toggle]').classList.contains('foldable--open'), true);

// Toggle and remember
doc.querySelector('[data-fn-node="p11"] [data-fn-toggle]').click();
assert.equal(isOpen(doc, 'p11'), true, 'opened by click');
doc.querySelector('[data-fn-node="p10"] [data-fn-toggle]').click();
assert.equal(isOpen(doc, 'p10'), false, 'closed by click');
const stored = win.localStorage.getItem('klausmedia-footnotes-overview');
assert.deepEqual(JSON.parse(stored), { p11: true, p10: false });

win = await load({ 'klausmedia-footnotes-overview': stored });
doc = win.document;
assert.equal(isOpen(doc, 'p11'), true, 'state restored (open)');
assert.equal(isOpen(doc, 'p10'), false, 'state restored (closed)');

// Filter
const filter = doc.querySelector('[data-fn-filter]');
const input = (value) => { filter.value = value; filter.dispatchEvent(new win.Event('input')); };
const visibleEntries = () => [...doc.querySelectorAll('[data-fn-entry]')].filter((e) => !e.hidden).map((e) => e.dataset.fnText);

input(':A');
assert.deepEqual(visibleEntries(), ['text :a', 'text :a', 'text :a'], 'matches case-insensitively (K1, A2.1, orphan)');
assert.equal(isOpen(doc, 'p10'), true, 'parents of matches opened');
assert.equal(isOpen(doc, 'p12'), true, 'Kapitel 2 open because Abschnitt 2.1 matches');
assert.equal(doc.querySelector('[data-fn-node="p20"]').hidden, true, 'Impressum hidden');
assert.equal(doc.querySelector('[data-fn-node="news"]').hidden, true, 'news hidden');
assert.equal(doc.querySelector('[data-fn-no-match]').hidden, true);

input('nothing like this');
assert.deepEqual(visibleEntries(), []);
assert.equal(doc.querySelector('[data-fn-no-match]').hidden, false, 'no match message');

// Toggling while filtering is not remembered
input(':a');
doc.querySelector('[data-fn-node="p11"] [data-fn-toggle]').click();
assert.deepEqual(JSON.parse(win.localStorage.getItem('klausmedia-footnotes-overview')), { p11: true, p10: false });

assert.equal(filter.classList.contains('active'), true, 'active class while filtering');
assert.equal(doc.querySelector('[data-fn-filter-reset]').disabled, false, 'reset enabled');
const submit = new win.Event('submit', { cancelable: true });
doc.querySelector('[data-fn-filter-form]').dispatchEvent(submit);
assert.equal(submit.defaultPrevented, true, 'form is never submitted');

doc.querySelector('[data-fn-filter-form]').reset();
assert.equal(filter.value, '', 'reset clears the filter');
assert.equal(filter.classList.contains('active'), false);
assert.equal(doc.querySelector('[data-fn-filter-reset]').disabled, true, 'reset disabled again');

input('');
assert.equal(visibleEntries().length, 14, 'all entries again');
assert.equal(isOpen(doc, 'p10'), false, 'remembered state back after clearing the filter');
assert.equal(doc.querySelector('[data-fn-node="p20"]').hidden, false);

// Turbo: a second init on the same page does not bind twice
doc.dispatchEvent(new win.Event('turbo:load'));
doc.querySelector('[data-fn-node="p20"] [data-fn-toggle]').click();
assert.equal(isOpen(doc, 'p20'), true, 'single toggle after turbo:load');

console.log('overview JS: ALL OK');
