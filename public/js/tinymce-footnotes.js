(function () {
    'use strict';

    const SELECTOR = 'span.footnote-link';
    const MINI_EDITOR_ID = 'fn-editor-inner';
    // Editor of the footnote text: in the dialog and in the backend module
    const FOOTNOTE_TEXT_TOOLBAR = 'bold italic | link unlink';
    // Only what the toolbar offers, so that pasted formatting (fonts, colours, spans …) is removed.
    // Same rules as FootnoteSanitizer (PHP) and backend-footnotes.js (editor of the backend module).
    const FOOTNOTE_TEXT_ELEMENTS = 'p,br,strong/b,em/i,a[href|target|title|rel]';

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[c]);

    const stripTags = (html) => {
        const div = document.createElement('div');
        div.innerHTML = html || '';
        return div.textContent || '';
    };

    // TinyMCE in Contao 5, HugeRTE (a TinyMCE fork with the same API) in Contao 6
    const manager = globalThis.tinymce || globalThis.hugerte;
    const isTinyMce = manager === globalThis.tinymce;

    const DEFAULTS = {
        footnotes_enabled: false,
        footnotes_ptable: '',
        footnotes_pid: 0,
        footnotes_start: 1,
        footnotes_known: {},
        footnotes_parent_hidden: false,
        footnotes_element: 0,
        footnotes_api_url: '',
        footnotes_request_token: '',
        footnotes_layout_css: '',
        footnotes_content_css: '',
        footnotes_i18n: {},
    };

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
     * The configuration is output next to the field (EditorMarkerCallback), not in the editor template,
     * so that any editor template works.
     */
    const readConfig = (editor) => {
        const marker = findMarker(editor.id);

        try {
            return { ...DEFAULTS, ...JSON.parse(marker?.getAttribute('data-footnotes-config') || '{}') };
        } catch (e) {
            return { ...DEFAULTS };
        }
    };

    /**
     * Editors per content element (several rich text fields, e.g. in Rocksolid Custom Elements): the numbering of
     * an editor continues after the editors before it in the form.
     */
    const elementEditors = new Map();

    const editorsOfElement = (element) => {
        const editors = [...(elementEditors.get(element) || [])];
        const textarea = (ed) => (typeof ed.getElement === 'function' ? ed.getElement() : null);

        // Order of the form; without textareas the order of registration
        return editors.sort((a, b) => {
            const ta = textarea(a);
            const tb = textarea(b);

            if (!ta || !tb || ta === tb || typeof ta.compareDocumentPosition !== 'function') {
                return 0;
            }

            return ta.compareDocumentPosition(tb) & 4 ? -1 : 1; // Node.DOCUMENT_POSITION_FOLLOWING
        });
    };

    manager.PluginManager.add('footnotes', function (editor) {
        const config = readConfig(editor);
        const opt = (name) => config[name];

        // Text of a footnote (backend module): the same functions as the editor in the footnote dialog
        if ('footnote_text' === opt('footnotes_mode')) {
            editor.options.set('toolbar', FOOTNOTE_TEXT_TOOLBAR);
            editor.options.set('menubar', false);

            return { getMetadata: () => ({ name: 'Contao footnotes' }) };
        }

        // The theme has registered the toolbar option before the plugins are initialised. A string is one toolbar,
        // an array several rows (the button goes to the last one); false means no toolbar.
        const toolbar = editor.options.get('toolbar');

        if (typeof toolbar === 'string' && !/\bfootnote\b/.test(toolbar)) {
            editor.options.set('toolbar', `${toolbar} | footnote`);
        } else if (Array.isArray(toolbar) && typeof toolbar[toolbar.length - 1] === 'string' && !toolbar.some((row) => /\bfootnote\b/.test(row))) {
            editor.options.set('toolbar', [...toolbar.slice(0, -1), `${toolbar[toolbar.length - 1]} | footnote`]);
        }

        // Same as the editor's "noneditable_class", which only supports one class and may be used otherwise.
        // Parser and serializer only exist from "PreInit" on.
        editor.on('PreInit', () => {
            editor.parser.addAttributeFilter('class', (nodes) => {
                nodes.forEach((node) => {
                    if ((' ' + node.attr('class') + ' ').includes(' footnote-link ')) {
                        node.attr('contenteditable', 'false');
                    }
                });
            });

            editor.serializer.addAttributeFilter('contenteditable', (nodes) => {
                nodes.forEach((node) => {
                    if ((' ' + node.attr('class') + ' ').includes(' footnote-link ')) {
                        node.attr('contenteditable', null);
                    }
                });
            });
        });
        const t = (key, fallback) => opt('footnotes_i18n')[key] || fallback;

        let elementVisible = true;

        const layoutCss = opt('footnotes_layout_css');
        if (layoutCss && !document.getElementById('fn-modal-styles')) {
            const link = document.createElement('link');
            link.id = 'fn-modal-styles';
            link.rel = 'stylesheet';
            link.href = layoutCss;
            document.head.appendChild(link);
        }

        const element = opt('footnotes_element') || 0;

        function renumber(propagate = true) {
            const known = { ...(opt('footnotes_known') || {}) };
            const numbers = {};
            let next = opt('footnotes_start') || 1;
            const siblings = element ? editorsOfElement(element) : [];
            const position = siblings.indexOf(editor);

            // Footnotes of the editors before this one in the same element
            if (elementVisible) {
                siblings.slice(0, Math.max(position, 0)).forEach((other) => {
                    (other.dom?.select(SELECTOR) || []).forEach((el) => {
                        const alias = el.getAttribute('data-footnote-alias');

                        if (alias && !(alias in known)) {
                            known[alias] = next++;
                        }
                    });
                });
            }

            editor.dom.select(SELECTOR).forEach((el) => {
                const alias = el.getAttribute('data-footnote-alias');
                let label = '–';

                if (elementVisible && alias) {
                    if (!(alias in numbers)) {
                        numbers[alias] = known[alias] ?? next++;
                    }
                    label = String(numbers[alias]);
                }

                if (el.textContent !== label) {
                    el.textContent = label;
                }
            });

            // The editors after this one continue its numbering
            if (propagate && position >= 0) {
                siblings.slice(position + 1).forEach((other) => other.footnotesRenumber?.(false));
            }
        }

        if (element) {
            if (!elementEditors.has(element)) {
                elementEditors.set(element, new Set());
            }

            elementEditors.get(element).add(editor);
            editor.footnotesRenumber = renumber;
            editor.on('remove', () => elementEditors.get(element)?.delete(editor));
        }

        function insertPlaceholder(alias) {
            editor.selection.collapse(false);
            editor.insertContent(`<span class="footnote-link" data-footnote-alias="${escapeHtml(alias)}">*</span>`);
        }

        function finish(api) {
            api.close();
            renumber();
            editor.undoManager.add();
            editor.dispatch('change');
        }

        async function loadFootnotes() {
            const params = new URLSearchParams({ ptable: opt('footnotes_ptable'), pid: opt('footnotes_pid') });
            const response = await fetch(`${opt('footnotes_api_url')}?${params}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            return (await response.json()).filter((n) => n.alias);
        }

        async function saveFootnote(alias, content) {
            const response = await fetch(opt('footnotes_api_url'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                body: JSON.stringify({
                    ptable: opt('footnotes_ptable'),
                    pid: opt('footnotes_pid'),
                    alias,
                    content,
                    REQUEST_TOKEN: opt('footnotes_request_token')
                })
            });

            const data = await response.json().catch(() => ({}));

            if (!response.ok || !data.success) {
                throw new Error(data.error || `HTTP ${response.status}`);
            }

            return data.alias || alias;
        }

        function removeMiniEditor() {
            manager.get(MINI_EDITOR_ID)?.remove();
        }

        function initMiniEditor(content) {
            removeMiniEditor();
            manager.init({
                selector: `#${MINI_EDITOR_ID}`,
                height: 240,
                menubar: false,
                branding: false,
                statusbar: false,
                plugins: 'link',
                toolbar: FOOTNOTE_TEXT_TOOLBAR,
                valid_elements: FOOTNOTE_TEXT_ELEMENTS,
                content_css: opt('footnotes_content_css'),
                skin: editor.options.get('skin'),
                // Options that only TinyMCE knows
                ...(isTinyMce ? { license_key: 'gpl', promotion: false } : {}),
                setup: (ed) => {
                    ed.on('init', () => {
                        if (content) ed.setContent(content);
                        ed.focus();
                    });
                }
            });
        }

        async function openDialog(node) {
            let footnotes = [];

            try {
                footnotes = await loadFootnotes();
            } catch (e) {
                console.error('Footnotes: loading failed', e);
            }

            const editAlias = node ? node.getAttribute('data-footnote-alias') : null;
            const initialContent = editAlias ? (footnotes.find((n) => n.alias === editAlias)?.content || '') : '';
            let activeTab = 'new';
            let selectedAlias = null;
            let saving = false;

            const renderList = (filter) => {
                const container = document.getElementById('fn-reuse-list');
                if (!container) return;

                const needle = (filter || '').toLowerCase();
                const matches = footnotes.filter((n) => `${stripTags(n.content)} ${n.page || ''}`.toLowerCase().includes(needle));

                if (!matches.length) {
                    container.innerHTML = `<div class="fn-reuse-empty">${escapeHtml(t('noneFound', 'No footnotes found.'))}</div>`;
                    return;
                }

                const meta = (n) => [n.number ? `[${n.number}]` : t('reuseUnused', 'not used'), n.page].filter(Boolean).map(escapeHtml).join(' · ');

                container.innerHTML = matches.map((n) => `
                    <div class="fn-reuse-item${n.alias === selectedAlias ? ' is-selected' : ''}" data-alias="${escapeHtml(n.alias)}" tabindex="0">
                        <div class="fn-item-meta">${meta(n)}</div>
                        <div class="fn-item-content">${escapeHtml(stripTags(n.content))}</div>
                    </div>
                `).join('');

                container.onclick = (e) => {
                    const item = e.target.closest('.fn-reuse-item');
                    if (!item) return;
                    container.querySelectorAll('.fn-reuse-item').forEach((i) => i.classList.remove('is-selected'));
                    item.classList.add('is-selected');
                    selectedAlias = item.getAttribute('data-alias');
                };
            };

            editor.windowManager.open({
                title: t('modalTitle', 'Footnote'),
                size: 'medium',
                body: {
                    type: 'tabpanel',
                    tabs: [
                        {
                            name: 'new',
                            title: t('tabNew', 'New'),
                            items: [{ type: 'htmlpanel', html: `<div class="fn-editor-wrap"><textarea id="${MINI_EDITOR_ID}"></textarea></div>` }]
                        },
                        {
                            name: 'reuse',
                            title: t('tabReuse', 'Reuse'),
                            items: [
                                { type: 'input', name: 'search', label: t('search', 'Search'), placeholder: t('searchPlaceholder', 'Filter…') },
                                { type: 'htmlpanel', html: '<div id="fn-reuse-list"></div>' }
                            ]
                        }
                    ]
                },
                buttons: [
                    { type: 'cancel', text: t('buttonCancel', 'Cancel') },
                    { type: 'submit', text: t('buttonSave', 'Save'), primary: true }
                ],
                onChange: (api, details) => {
                    if (details.name === 'search') renderList(api.getData().search);
                },
                onTabChange: (api, details) => {
                    activeTab = details.newTabName;
                    if (activeTab === 'new') {
                        setTimeout(() => initMiniEditor(initialContent), 10);
                    } else {
                        renderList(api.getData().search);
                    }
                },
                onSubmit: async (api) => {
                    if (saving) return;

                    if (activeTab === 'reuse') {
                        if (!selectedAlias) {
                            editor.windowManager.alert(t('selectFirst', 'Please select a footnote first.'));
                            return;
                        }

                        if (node) {
                            node.setAttribute('data-footnote-alias', selectedAlias);
                        } else {
                            insertPlaceholder(selectedAlias);
                        }

                        finish(api);
                        return;
                    }

                    const content = manager.get(MINI_EDITOR_ID)?.getContent() || '';

                    if (!stripTags(content).trim()) {
                        api.close();
                        return;
                    }

                    saving = true;
                    api.block(t('buttonSave', 'Save') + ' …');

                    try {
                        const alias = await saveFootnote(editAlias || ':' + Date.now(), content);

                        if (!node) {
                            insertPlaceholder(alias);
                        }

                        finish(api);
                    } catch (e) {
                        console.error('Footnotes: saving failed', e);
                        api.unblock();
                        editor.windowManager.alert(t('saveError', 'The footnote could not be saved.'));
                    } finally {
                        saving = false;
                    }
                },
                onClose: removeMiniEditor
            });

            setTimeout(() => initMiniEditor(initialContent), 50);
        }

        editor.ui.registry.addButton('footnote', {
            icon: 'comment-add',
            tooltip: opt('footnotes_enabled') ? t('tooltip', 'Insert footnote') : t('disabled', 'Footnotes are not available here.'),
            enabled: opt('footnotes_enabled'),
            onAction: () => openDialog(null)
        });

        editor.on('dblclick', (e) => {
            const target = e.target.closest?.(SELECTOR);
            if (target && opt('footnotes_enabled')) {
                e.preventDefault();
                editor.selection.select(target);
                openDialog(target);
            }
        });

        editor.on('SetContent Change Undo Redo', () => setTimeout(() => renumber(), 0));
        editor.on('init', () => initVisibilityWatcher());

        /**
         * Hidden elements (or elements in a hidden article/news item) do not get numbers.
         * Follows the "invisible", "start" and "stop" fields of the edit form live.
         */
        function initVisibilityWatcher() {
            const body = editor.getBody();
            const parentHidden = opt('footnotes_parent_hidden');

            body.setAttribute('data-fn-hidden-label', t('parentHidden', 'This element is hidden by a parent element.'));
            body.classList.toggle('parent-is-hidden', parentHidden);

            const update = () => {
                const invisible = document.getElementById('opt_invisible_0');
                const now = Math.floor(Date.now() / 1000);
                const start = parseDate(document.getElementById('ctrl_start'));
                const stop = parseDate(document.getElementById('ctrl_stop'));

                const hidden = parentHidden
                    || (invisible && invisible.checked)
                    || (start !== null && now < start)
                    || (stop !== null && now >= stop);

                if (elementVisible !== !hidden) {
                    elementVisible = !hidden;
                    renumber();
                }
            };

            document.getElementById('opt_invisible_0')?.addEventListener('change', update);

            ['ctrl_start', 'ctrl_stop'].forEach((id) => {
                const input = document.getElementById(id);
                if (!input) return;
                input.addEventListener('input', update);
                input.addEventListener('change', update);
            });

            // The date picker sets the value without firing events
            document.addEventListener('click', () => setTimeout(update, 150), true);

            update();
            renumber();
        }

        function parseDate(input) {
            if (!input || !input.value.trim()) return null;

            const script = input.closest('.widget')?.querySelector('script');
            const format = script?.textContent.match(/format:\s*["'](.*?)["']/)?.[1];
            if (!format) return null;

            const units = { '%d': 'day', '%m': 'month', '%Y': 'year', '%H': 'hour', '%M': 'minute' };
            const order = [];
            let pattern = format.replace(/[.\-\/\s:]/g, '\\$&');

            Object.keys(units).forEach((key) => {
                if (pattern.includes(key)) {
                    pattern = pattern.replace(key, '(\\d{1,4})');
                    order.push(units[key]);
                }
            });

            const match = input.value.match(new RegExp(pattern));
            if (!match) return null;

            const parts = {};
            order.forEach((unit, i) => { parts[unit] = parseInt(match[i + 1], 10); });

            const date = new Date(parts.year, (parts.month || 1) - 1, parts.day || 1, parts.hour || 0, parts.minute || 0);

            return Math.floor(date.getTime() / 1000);
        }

        return {
            getMetadata: () => ({ name: 'Contao footnotes' })
        };
    });
})();
