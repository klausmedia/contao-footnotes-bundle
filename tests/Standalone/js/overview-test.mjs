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

// Filter by the title of a page above, by number and by number range
win = await load();
doc = win.document;

const search = (value) => {
    const field = doc.querySelector('[data-fn-filter]');
    field.value = value;
    field.dispatchEvent(new win.Event('input'));

    // Node and number of the visible entries, e.g. "p12#4" ("p12#" for an unused footnote)
    return [...doc.querySelectorAll('[data-fn-entry]')]
        .filter((e) => !e.hidden)
        .map((e) => `${e.closest('[data-fn-children]').previousElementSibling.dataset.fnNode}#${e.dataset.fnNumber}`);
};

assert.deepEqual(search('Impressum'), ['p20#1'], 'page title');
assert.equal(doc.querySelector('[data-fn-node="p10"]').hidden, true, 'other pages hidden');
assert.deepEqual(search('Kapitel 2'), ['p12#3', 'p12#4', 'p12#5', 'p12#', 'p13#2'], 'every word in a title above, also of a subpage');
assert.deepEqual(search('handbuch :f'), ['p16#1'], 'title and text combined');
assert.deepEqual(search('#3'), ['p11#3', 'p12#3'], 'number');
assert.deepEqual(search('[3]'), ['p11#3', 'p12#3'], 'number in brackets');
assert.deepEqual(search('#3-5'), ['p11#3', 'p12#3', 'p12#4', 'p12#5'], 'range');
assert.deepEqual(search('[3 \u2013 5]'), ['p11#3', 'p12#3', 'p12#4', 'p12#5'], 'range with spaces and dash');
assert.deepEqual(search('#3 - 5'), ['p11#3', 'p12#3', 'p12#4', 'p12#5'], 'range with spaces');
assert.deepEqual(search('#5-3'), ['p11#3', 'p12#3', 'p12#4', 'p12#5'], 'reversed range');
assert.deepEqual(search('#4-'), ['p12#4', 'p12#5'], 'open end');
assert.deepEqual(search('#-1'), ['p10#1', 'p16#1', 'p20#1', 'n5#1'], 'open start');
assert.deepEqual(search('#1 #4-5'), ['p10#1', 'p12#4', 'p12#5', 'p16#1', 'p20#1', 'n5#1'], 'several numbers: one has to match');
assert.deepEqual(search('Impressum #1'), ['p20#1'], 'title and number');
assert.deepEqual(search('Impressum #2'), [], 'title and wrong number');
assert.equal(doc.querySelector('[data-fn-no-match]').hidden, false, 'no match message');
assert.equal(search('#0-').some((e) => e.endsWith('#')), false, 'unused footnotes have no number');
assert.deepEqual(search('#'), [], 'a hash without number is a word');
assert.deepEqual(search(':a'), ['p11#2', 'p13#2', 'orphans#'], 'text search unchanged');

// Unused only: unused footnotes and orphans, not those without number (used in hidden elements only)
const unused = doc.querySelector('[data-fn-filter-unused]');
const setUnused = (checked) => { unused.checked = checked; unused.dispatchEvent(new win.Event('change')); };

setUnused(true);
assert.deepEqual(search(''), ['p10#', 'orphans#'], 'unused only');
assert.equal(unused.classList.contains('active'), true, 'checkbox counted as active filter');
assert.equal(doc.querySelector('[data-fn-filter-reset]').disabled, false, 'reset enabled by the checkbox');
assert.equal(doc.querySelector('[data-fn-node="p20"]').hidden, true, 'pages without unused footnotes hidden');
assert.deepEqual(search('handbuch'), ['p10#'], 'combined with the search');
assert.deepEqual(search('#1'), [], 'unused footnotes have no number');

// Toggling while only the checkbox filters is not remembered
search('');
const remembered = win.localStorage.getItem('klausmedia-footnotes-overview');
doc.querySelector('[data-fn-node="p10"] [data-fn-toggle]').click();
assert.equal(win.localStorage.getItem('klausmedia-footnotes-overview'), remembered, 'not remembered with the checkbox');

doc.querySelector('[data-fn-filter-form]').reset();
assert.equal(unused.checked, false, 'reset unchecks');
assert.equal(unused.classList.contains('active'), false);
assert.equal(doc.querySelector('[data-fn-filter-reset]').disabled, true);
assert.equal(doc.querySelectorAll('[data-fn-entry]:not([hidden])').length, 14, 'all entries after reset');
search('');

// Expand/collapse all (the button is in the global operations, outside of the overview)
win = await load();
doc = win.document;
doc.body.insertAdjacentHTML('afterbegin', '<button type="button" class="header_toggle" data-fn-toggle-all>toggle</button>');

const toggleAll = () => {
    const click = new win.MouseEvent('click', { bubbles: true, cancelable: true });
    doc.querySelector('[data-fn-toggle-all]').dispatchEvent(click);

    return click.defaultPrevented;
};

const expandable = [...doc.querySelectorAll('[data-fn-node]')].map((n) => n.dataset.fnNode).filter((key) => childrenOf(doc, key)?.hasAttribute('data-fn-children'));
const storedState = () => JSON.parse(win.localStorage.getItem('klausmedia-footnotes-overview'));

assert.equal(toggleAll(), true, 'click is prevented');
assert.deepEqual(expandable.filter((key) => !isOpen(doc, key)), [], 'all open (some were closed)');
assert.deepEqual(storedState(), Object.fromEntries(expandable.map((key) => [key, true])), 'all open remembered');

toggleAll();
assert.deepEqual(expandable.filter((key) => isOpen(doc, key)), [], 'all closed (all were open)');
assert.deepEqual(storedState(), Object.fromEntries(expandable.map((key) => [key, false])), 'all closed remembered');

win = await load({ 'klausmedia-footnotes-overview': JSON.stringify(storedState()) });
doc = win.document;
doc.body.insertAdjacentHTML('afterbegin', '<button type="button" data-fn-toggle-all>toggle</button>');
assert.deepEqual(expandable.filter((key) => isOpen(doc, key)), [], 'closed state restored');

// While filtering: only the visible nodes, nothing remembered
const before = win.localStorage.getItem('klausmedia-footnotes-overview');
search('Impressum');
assert.equal(isOpen(doc, 'p1'), true, 'filter opened the path');
toggleAll();
assert.equal(isOpen(doc, 'p1'), false, 'visible nodes closed (all were open)');
assert.equal(isOpen(doc, 'p10'), false, 'hidden node untouched');
toggleAll();
assert.equal(isOpen(doc, 'p1'), true, 'visible nodes open again');
assert.equal(isOpen(doc, 'p10'), false, 'hidden node still untouched');
assert.equal(win.localStorage.getItem('klausmedia-footnotes-overview'), before, 'not remembered while filtering');
search('');
assert.deepEqual(expandable.filter((key) => isOpen(doc, key)), [], 'remembered state back after the filter');

console.log('overview JS: ALL OK');
