/**
 * Backend module "Footnotes": expand/collapse the site structure (remembered in the browser) and filter by text.
 */
(() => {
    const STORAGE_KEY = 'klausmedia-footnotes-overview';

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

            if (reset) {
                reset.disabled = !term;
            }

            if (!term) {
                restore();

                return;
            }

            entries.forEach((entry) => {
                entry.hidden = !entry.dataset.fnText.includes(term);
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
            if (!filter || !filter.value.trim()) {
                state[node.dataset.fnNode] = open;

                try {
                    window.localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
                } catch (e) {
                    // Storage not available (e.g. private mode): the state is just not remembered
                }
            }
        });

        filter?.addEventListener('input', applyFilter);

        form?.addEventListener('submit', (event) => event.preventDefault());

        form?.addEventListener('reset', (event) => {
            event.preventDefault();
            filter.value = '';
            applyFilter();
            filter.focus();
        });

        restore();
    };

    document.addEventListener('turbo:load', init);
    document.addEventListener('turbo:render', init);

    if ('loading' === document.readyState) {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
