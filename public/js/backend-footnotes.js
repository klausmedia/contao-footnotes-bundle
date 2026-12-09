/**
 * Keeps footnote numbers in the backend element list up to date when elements are
 * hidden, shown, moved or deleted, without reloading the page, and adds the footnote
 * plugin to the rich text editor of the content elements.
 */
(function () {
    'use strict';

    if (window.klausmediaFootnotes) {
        return;
    }

    const SELECTOR = 'sup.fn-reference[data-fn-scope]';
    // Footnote lists also need updates when no reference is left on the page
    const SCOPE_SELECTOR = `${SELECTOR}, [data-fn-list][data-fn-scope]`;
    const endpoint = new URL(document.currentScript.src).searchParams.get('numbers');

    let observer = null;
    let timers = [];

    function scopesOnPage() {
        const scopes = new Set();
        document.querySelectorAll(SCOPE_SELECTOR).forEach((el) => scopes.add(el.dataset.fnScope));
        return [...scopes];
    }

    async function refreshScope(scope) {
        const [ptable, pid] = scope.split('.');
        const response = await fetch(`${endpoint}?${new URLSearchParams({ ptable, pid })}`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        });

        if (!response.ok) {
            return;
        }

        const { numbers, hidden, missing, lists } = await response.json();
        const hiddenIds = new Set(hidden.map(String));
        const missingAliases = new Set(missing);
        const changedElements = new Set();
        const changedSups = new Set();

        document.querySelectorAll(`${SELECTOR}[data-fn-scope="${CSS.escape(scope)}"]`).forEach((sup) => {
            const alias = sup.dataset.fnAlias;
            let label = '–';

            if (missingAliases.has(alias)) {
                label = '?';
            } else if (!hiddenIds.has(sup.dataset.fnCe) && numbers[alias] !== undefined) {
                label = String(numbers[alias]);
            }

            label = `[${label}]`;

            if (sup.textContent !== label) {
                sup.textContent = label;

                // The line goes to the bottom of the element box (.inside, without the indentation of wrappers),
                // because the footnote may be outside the visible preview
                const element = sup.closest('.tl_content')?.querySelector(':scope > .inside');
                element ? changedElements.add(element) : changedSups.add(sup);
            }
        });

        // Footnote lists of the page or news item, replaced if their content changed (data-fn-list-hash)
        let listsReplaced = false;

        Object.entries(lists || {}).forEach(([id, html]) => {
            const hash = html.match(/data-fn-list-hash="([^"]*)"/)?.[1];

            document.querySelectorAll(`[data-fn-list="${CSS.escape(id)}"]`).forEach((current) => {
                if (!hash || current.getAttribute('data-fn-list-hash') === hash) {
                    return;
                }

                const box = current.closest('.tl_content')?.querySelector(':scope > .inside');
                current.outerHTML = html;
                listsReplaced = true;

                if (box) {
                    changedElements.add(box);
                }
            });
        });

        // The replacement must not trigger another refresh
        if (listsReplaced) {
            observer?.takeRecords();
        }

        changedElements.forEach((element) => flash(element, 'footnote-flash-element'));
        changedSups.forEach((sup) => flash(sup, 'footnote-flash'));
    }

    // Removing the class and forcing a reflow restarts the animation. The class is removed afterwards,
    // otherwise the browser replays the animation whenever Contao moves the element in the DOM (sorting).
    function flash(target, className) {
        clearTimeout(target.footnoteFlashTimer);
        target.classList.remove(className);
        void target.offsetWidth;
        target.classList.add(className);

        const done = () => {
            clearTimeout(target.footnoteFlashTimer);
            target.removeEventListener('animationend', done);
            target.classList.remove(className);
        };

        target.addEventListener('animationend', done);
        // In case animationend does not fire (e.g. hidden tab)
        target.footnoteFlashTimer = setTimeout(done, 1300);
    }

    function refreshAll() {
        scopesOnPage().forEach((scope) => refreshScope(scope).catch((e) => console.error('Footnotes: refresh failed', e)));
    }

    // Contao updates the DOM before its own request has finished (e.g. when sorting), so check twice
    function scheduleRefresh() {
        timers.forEach(clearTimeout);
        timers = [setTimeout(refreshAll, 400), setTimeout(refreshAll, 1500)];
    }

    function isOwnMutation(mutation) {
        const node = mutation.target.nodeType === Node.TEXT_NODE ? mutation.target.parentElement : mutation.target;
        return !!node?.closest?.('sup.fn-reference');
    }

    function init() {
        observer?.disconnect();
        observer = null;

        if (!endpoint || !document.querySelector(SCOPE_SELECTOR)) {
            return;
        }

        const root = document.getElementById('main') || document.body;

        observer = new MutationObserver((mutations) => {
            if (mutations.some((m) => !isOwnMutation(m))) {
                scheduleRefresh();
            }
        });

        observer.observe(root, { childList: true, subtree: true, attributes: true, attributeFilter: ['src', 'data-state'] });
    }

    /**
     * The marker of an editor (EditorMarkerCallback). Rocksolid Custom Elements does not rename custom attributes
     * when list items are moved or duplicated, so the index of a list item ("__0__") may differ.
     */
    const findMarker = (id) => {
        const exact = document.querySelector(`[data-footnotes-for="${CSS.escape(id)}"]`);

        if (exact || !/__\d+__/.test(id)) {
            return exact;
        }

        const normalize = (value) => value.replace(/__\d+__/g, '__n__');

        return [...document.querySelectorAll('[data-footnotes-for]')].find((el) => normalize(el.getAttribute('data-footnotes-for')) === normalize(id)) || null;
    };

    /**
     * Adds the footnote plugin to the editors of fields with a footnote configuration (EditorMarkerCallback),
     * whatever editor template they use. "AddEditor" fires before the editor loads its plugins, so the options set
     * here are still taken into account. The existing options are only extended. The toolbar option does not exist
     * yet at this point (the theme registers it later), so the plugin adds its button itself.
     */
    let editorHookInstalled = false;

    function installEditorHook() {
        // TinyMCE in Contao 5, HugeRTE in Contao 6; both are loaded before the scripts of extensions
        const manager = window.tinymce || window.hugerte;

        if (editorHookInstalled || !manager?.on) {
            return;
        }

        editorHookInstalled = true;
        manager.on('AddEditor', ({ editor }) => addFootnotesToEditor(editor));
    }

    function addFootnotesToEditor(editor) {
        const marker = findMarker(editor.id);
        let config = null;

        try {
            config = JSON.parse(marker?.getAttribute('data-footnotes-config') || 'null');
        } catch (e) {
            console.error('Footnotes: invalid editor configuration', e);
        }

        if (!config?.footnotes_plugin_url) {
            return;
        }

        const options = editor.options;

        // Text of a footnote (backend module): only the plugins and elements of the editor in the footnote dialog,
        // so that pasted formatting is removed (same rules as FOOTNOTE_TEXT_ELEMENTS in tinymce-footnotes.js)
        if ('footnote_text' === config.footnotes_mode) {
            options.set('plugins', 'link');
            options.set('valid_elements', 'p,br,strong/b,em/i,a[href|target|title|rel]');
            // The editor template may allow further elements (e.g. Contao's be_tinyMCE)
            options.set('extended_valid_elements', '');
        }

        options.set('external_plugins', { ...(options.get('external_plugins') || {}), footnotes: config.footnotes_plugin_url });

        if (config.footnotes_content_css) {
            const css = options.get('content_css');
            const list = Array.isArray(css) ? css : (typeof css === 'string' && css ? [css] : []);

            options.set('content_css', [...list, config.footnotes_content_css]);
        }
    }

    /**
     * Link from the badge "continuous" of the backend module to the page settings (#pal_footnote_legend): the legend
     * is collapsed by default, so it is opened like by Contao's jump targets and scrolled into view.
     */
    function openLegendFromHash() {
        const id = decodeURIComponent(window.location.hash.slice(1));

        if ('pal_footnote_legend' !== id) {
            return;
        }

        const fieldset = document.getElementById(id);

        if (!fieldset) {
            return;
        }

        // Stimulus connects the controllers after the page has been rendered
        setTimeout(() => {
            fieldset.dispatchEvent(new CustomEvent('contao--jump-targets:scrollto'));
            fieldset.classList.remove('collapsed');
            fieldset.scrollIntoView({ block: 'start' });
        }, 0);
    }

    installEditorHook();
    document.addEventListener('DOMContentLoaded', installEditorHook);

    document.addEventListener('turbo:load', openLegendFromHash);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', openLegendFromHash);
    } else {
        openLegendFromHash();
    }

    window.klausmediaFootnotes = { refresh: refreshAll };

    document.addEventListener('turbo:load', init);
    document.addEventListener('turbo:render', init);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
