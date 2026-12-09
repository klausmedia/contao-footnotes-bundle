/**
 * Backend module "Footnotes": expand/collapse the site structure (remembered in the browser) and filter.
 *
 * Filter: every word must occur in the footnote text or in the title of a page, archive or news item above it.
 * "#3" or "[3]" matches number 3, "#3-7" or "[3-7]" a range ("#10-" from 10, "#-5" up to 5); with several of them,
 * one has to match. The checkbox "unused only" shows only footnotes that are not used in any text.
 */
(() => {
    const STORAGE_KEY = 'klausmedia-footnotes-overview';

    // The overview of the current page, for the "expand/collapse all" button outside of it (global operations)
    let current = null;

    /**
     * Splits the search term into number ranges and words (lower case).
     *
     * @return {{ranges: Array<[number, number]>, words: string[]}}
     */
    const parseTerm = (value) => {
        // Ranges with spaces or a dash instead of the hyphen ("[3 – 7]", "#3 - 7") become "[3-7]" and "#3-7"
        const normalized = value
            .toLowerCase()
            .replace(/\[\s*(\d*)\s*(?:[-\u2012-\u2015]\s*(\d*)\s*)?\]/g, (match, from, to) => `[${from}${undefined === to ? '' : `-${to}`}]`)
            .replace(/#(\d*)\s*[-\u2012-\u2015](?:\s*(\d+))?/g, (match, from, to) => `#${from}-${to ?? ''}`);

        const ranges = [];
        const words = [];

        normalized.split(/\s+/).filter(Boolean).forEach((word) => {
            const match = /^(?:\[(\d*)(-?)(\d*)\]|#(\d*)(-?)(\d*))$/.exec(word);
            const [from, dash, to] = match ? (undefined !== match[1] ? match.slice(1, 4) : match.slice(4, 7)) : [];

            if (!match || (!from && !to)) {
                words.push(word);

                return;
            }

            let min = from ? Number(from) : 0;
            let max = dash ? (to ? Number(to) : Infinity) : min;

            if (min > max) {
                [min, max] = [max, min];
            }

            ranges.push([min, max]);
        });

        return { ranges, words };
    };

    const readState = () => {
        try {
            return JSON.parse(window.localStorage.getItem(STORAGE_KEY)) || {};
        } catch (e) {
            return {};
        }
    };

    const init = () => {
        const root = document.querySelector('[data-fn-overview]');

        if (!root || root.dataset.fnReady) {
            return;
        }

        root.dataset.fnReady = '1';

        const state = readState();
        const nodes = [...root.querySelectorAll('[data-fn-node]')];
        const entries = [...root.querySelectorAll('[data-fn-entry]')];
        const filter = root.querySelector('[data-fn-filter]');
        const unusedOnly = root.querySelector('[data-fn-filter-unused]');
        const noMatch = root.querySelector('[data-fn-no-match]');
        const form = root.querySelector('[data-fn-filter-form]');
        const reset = root.querySelector('[data-fn-filter-reset]');

        const children = (node) => {
            const next = node.nextElementSibling;

            return next && next.hasAttribute('data-fn-children') ? next : null;
        };

        const setOpen = (node, open) => {
            const list = children(node);

            if (!list) {
                return;
            }

            list.hidden = !open;

            const toggle = node.querySelector('[data-fn-toggle]');
            toggle.classList.toggle('foldable--open', open);
            toggle.setAttribute('aria-expanded', String(open));
        };

        const isOpen = (node) => {
            const list = children(node);

            return !!list && !list.hidden;
        };

        const remember = () => {
            try {
                window.localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
            } catch (e) {
                // Storage not available (e.g. private mode): the state is just not remembered
            }
        };

        const filtering = () => (!!filter && '' !== filter.value.trim()) || (!!unusedOnly && unusedOnly.checked);

        // Titles of the nodes above an entry, nearest first
        const titleCache = new Map();

        const titles = (entry) => {
            if (!titleCache.has(entry)) {
                const result = [];
                let list = entry.closest('[data-fn-children]');

                while (list) {
                    const node = list.previousElementSibling;

                    if (node && node.hasAttribute('data-fn-node')) {
                        result.push(node.dataset.fnTitle || '');
                    }

                    list = list.parentElement && list.parentElement.closest('[data-fn-children]');
                }

                titleCache.set(entry, result);
            }

            return titleCache.get(entry);
        };

        const matches = (entry, { ranges, words }) => {
            if (unusedOnly && unusedOnly.checked && !entry.hasAttribute('data-fn-unused')) {
                return false;
            }

            if (ranges.length) {
                const number = entry.dataset.fnNumber;

                // Unused footnotes have no number
                if (!number || !ranges.some(([min, max]) => Number(number) >= min && Number(number) <= max)) {
                    return false;
                }
            }

            const text = entry.dataset.fnText || '';

            return words.every((word) => text.includes(word) || titles(entry).some((title) => title.includes(word)));
        };

        const restore = () => {
            nodes.forEach((node) => {
                node.hidden = false;
                setOpen(node, state[node.dataset.fnNode] ?? node.hasAttribute('data-fn-open'));
            });

            entries.forEach((entry) => {
                entry.hidden = false;
            });

            if (noMatch) {
                noMatch.hidden = true;
            }
        };

        const applyFilter = () => {
            const term = filter.value.trim().toLowerCase();

            // "active" is counted by Contao's element-count controller (number on the filter button)
            filter.classList.toggle('active', !!term);
            unusedOnly?.classList.toggle('active', unusedOnly.checked);

            if (reset) {
                reset.disabled = !filtering();
            }

            if (!filtering()) {
                restore();

                return;
            }

            const parsed = parseTerm(term);

            entries.forEach((entry) => {
                entry.hidden = !matches(entry, parsed);
            });

            // Children before their parents, so that a parent sees the result of its subtree
            nodes.slice().reverse().forEach((node) => {
                const list = children(node);
                const match = !!list && !!list.querySelector('[data-fn-entry]:not([hidden])');

                node.hidden = !match;
                setOpen(node, match);
            });

            if (noMatch) {
                noMatch.hidden = entries.some((entry) => !entry.hidden);
            }
        };

        root.addEventListener('click', (event) => {
            const toggle = event.target.closest('[data-fn-toggle]');

            if (!toggle || !root.contains(toggle)) {
                return;
            }

            event.preventDefault();

            const node = toggle.closest('[data-fn-node]');
            const open = children(node).hidden;

            setOpen(node, open);

            // Only manual changes are remembered, not those of the filter
            if (!filtering()) {
                state[node.dataset.fnNode] = open;
                remember();
            }
        });

        filter?.addEventListener('input', applyFilter);
        unusedOnly?.addEventListener('change', applyFilter);

        form?.addEventListener('submit', (event) => event.preventDefault());

        form?.addEventListener('reset', (event) => {
            event.preventDefault();
            filter.value = '';

            if (unusedOnly) {
                unusedOnly.checked = false;
            }

            applyFilter();
            filter.focus();
        });

        restore();

        current = {
            root,

            // Opens all visible nodes, or closes them if all are open already
            toggleAll: () => {
                const visible = nodes.filter((node) => !node.hidden && children(node));
                const open = !visible.every(isOpen);

                visible.forEach((node) => {
                    setOpen(node, open);

                    if (!filtering()) {
                        state[node.dataset.fnNode] = open;
                    }
                });

                if (!filtering()) {
                    remember();
                }
            },
        };
    };

    // Bound once: the button is part of the global operations, not of the overview
    document.addEventListener('click', (event) => {
        const button = event.target.closest && event.target.closest('[data-fn-toggle-all]');

        if (!button || !current || !current.root.isConnected) {
            return;
        }

        event.preventDefault();
        current.toggleAll();
    });

    document.addEventListener('turbo:load', init);
    document.addEventListener('turbo:render', init);

    if ('loading' === document.readyState) {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
