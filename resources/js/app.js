

import Alpine from 'alpinejs';
import htmx from 'htmx.org';

window.Alpine = Alpine;
window.htmx = htmx;

const markdownEditors = new WeakMap();
const initializingMarkdownEditors = new WeakSet();
let crepeImport;

const callCommand = (ctx, commandsCtx, command, payload) => ctx.get(commandsCtx).call(command.key, payload);

const isMarkActive = (ctx, markType, commandsCtx, editorViewCtx, isMarkSelectedCommand) => {
    const commands = ctx.get(commandsCtx);

    if (commands.call(isMarkSelectedCommand.key, markType)) {
        return true;
    }

    const view = ctx.get(editorViewCtx);
    const { state } = view;

    if (state.storedMarks?.some((mark) => mark.type === markType)) {
        return true;
    }

    return Boolean(state.selection.$cursor?.marks().some((mark) => mark.type === markType));
};

const isNodeActive = (ctx, nodeName, editorViewCtx) => {
    const view = ctx.get(editorViewCtx);
    const { $from } = view.state.selection;

    for (let depth = $from.depth; depth > 0; depth -= 1) {
        if ($from.node(depth).type.name === nodeName) {
            return true;
        }
    }

    return false;
};

const isHeadingActive = (ctx, level, editorViewCtx) => {
    const { parent } = ctx.get(editorViewCtx).state.selection.$from;

    return parent.type.name === 'heading' && parent.attrs.level === level;
};

const updateMarkdownEditorSelectionState = (wrapper, editorRoot) => {
    const selection = window.getSelection();
    const hasSelection = Boolean(
        selection
        && !selection.isCollapsed
        && selection.toString().trim()
        && editorRoot.contains(selection.anchorNode)
        && editorRoot.contains(selection.focusNode)
    );

    wrapper.dataset.markdownEditorHasSelection = hasSelection ? 'true' : 'false';
};

const hasSelectedMarkdownText = (ctx, editorViewCtx) => {
    const { state } = ctx.get(editorViewCtx);

    return !state.selection.empty && Boolean(state.doc.textBetween(state.selection.from, state.selection.to).trim());
};

const toggleMarkdownBulletList = (ctx, tools) => {
    if (!isNodeActive(ctx, 'bullet_list', tools.editorViewCtx)) {
        callCommand(ctx, tools.commandsCtx, tools.commonmark.wrapInBulletListCommand);
        return;
    }

    if (!callCommand(ctx, tools.commandsCtx, tools.commonmark.liftListItemCommand)) {
        callCommand(ctx, tools.commandsCtx, tools.commonmark.liftFirstListItemCommand);
    }
};

const toggleMarkdownOrderedList = (ctx, tools) => {
    if (!isNodeActive(ctx, 'ordered_list', tools.editorViewCtx)) {
        callCommand(ctx, tools.commandsCtx, tools.commonmark.wrapInOrderedListCommand);
        return;
    }

    if (!callCommand(ctx, tools.commandsCtx, tools.commonmark.liftListItemCommand)) {
        callCommand(ctx, tools.commandsCtx, tools.commonmark.liftFirstListItemCommand);
    }
};

const toggleMarkdownHeading = (ctx, tools, level) => {
    // Level 0 turns the heading back into a paragraph.
    const next = isHeadingActive(ctx, level, tools.editorViewCtx) ? 0 : level;

    callCommand(ctx, tools.commandsCtx, tools.commonmark.wrapInHeadingCommand, next);
};

const showMarkdownEditorError = (wrapper, message) => {
    const error = wrapper.querySelector('[data-markdown-editor-error]');

    if (!error) {
        if (message) {
            window.crmToast?.show(message, 'error');
        }

        return;
    }

    error.textContent = message || '';
    error.classList.toggle('hidden', !message);
};

const setMarkdownMergeMenuOpen = (wrapper, open) => {
    const menu = wrapper.querySelector('[data-markdown-merge-menu]');
    const button = wrapper.querySelector('[data-markdown-command="merge-tags"]');

    if (!menu || !button) {
        return;
    }

    menu.classList.toggle('hidden', !open);
    button.setAttribute('aria-expanded', open ? 'true' : 'false');
    button.classList.toggle('crm-markdown-editor-toolbar-button-active', open);
};

const insertMarkdownText = (crepe, tools, text) => {
    crepe.editor.action((ctx) => {
        const view = ctx.get(tools.editorViewCtx);

        view.focus();
        view.dispatch(view.state.tr.insertText(text).scrollIntoView());
    });
};

const uploadMarkdownImage = async (wrapper, crepe, tools, file) => {
    const url = wrapper.dataset.markdownImageUploadUrl;
    const button = wrapper.querySelector('[data-markdown-command="image"]');

    if (!url || !file) {
        return;
    }

    const setBusy = (busy) => {
        button?.toggleAttribute('disabled', busy);
        button?.setAttribute('aria-busy', busy ? 'true' : 'false');
        button?.querySelector('[data-markdown-image-idle]')?.classList.toggle('hidden', busy);
        button?.querySelector('[data-markdown-image-busy]')?.classList.toggle('hidden', !busy);
    };

    const body = new FormData();
    body.append('image', file);

    setBusy(true);
    showMarkdownEditorError(wrapper, '');

    try {
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
            body,
        });
        const data = await response.json().catch(() => ({}));

        if (!response.ok || !data.url) {
            throw new Error(data.errors?.image?.[0] || data.message || "The picture couldn't be uploaded. Try again.");
        }

        const alt = window.prompt('Describe the picture in a few words. Email apps show this when pictures are turned off.', '') ?? '';

        crepe.editor.action((ctx) => {
            const view = ctx.get(tools.editorViewCtx);
            const { $from } = view.state.selection;

            view.focus();

            // Give the picture its own paragraph instead of joining the text.
            if ($from.parent.type.name === 'paragraph' && $from.parent.content.size > 0) {
                const end = $from.end();
                const tr = view.state.tr.split(end);

                view.dispatch(tr.setSelection(tools.TextSelection.create(tr.doc, end + 2)));
            }

            callCommand(ctx, tools.commandsCtx, tools.commonmark.insertImageCommand, { src: data.url, alt: alt.trim() });
        });
    } catch (error) {
        showMarkdownEditorError(wrapper, error.message);
    } finally {
        setBusy(false);
    }
};

const updateMarkdownEditorToolbar = (wrapper, editorRoot, crepe, tools) => {
    const toolbar = wrapper.querySelector('[data-markdown-editor-toolbar]');

    if (!toolbar) {
        return;
    }

    updateMarkdownEditorSelectionState(wrapper, editorRoot);

    crepe.editor.action((ctx) => {
        const active = {
            bold: isMarkActive(ctx, tools.commonmark.strongSchema.type(ctx), tools.commandsCtx, tools.editorViewCtx, tools.commonmark.isMarkSelectedCommand),
            italic: isMarkActive(ctx, tools.commonmark.emphasisSchema.type(ctx), tools.commandsCtx, tools.editorViewCtx, tools.commonmark.isMarkSelectedCommand),
            strikethrough: isMarkActive(ctx, tools.gfm.strikethroughSchema.type(ctx), tools.commandsCtx, tools.editorViewCtx, tools.commonmark.isMarkSelectedCommand),
            'bullet-list': isNodeActive(ctx, 'bullet_list', tools.editorViewCtx),
            'ordered-list': isNodeActive(ctx, 'ordered_list', tools.editorViewCtx),
            'heading-1': isHeadingActive(ctx, 1, tools.editorViewCtx),
            'heading-2': isHeadingActive(ctx, 2, tools.editorViewCtx),
            'heading-3': isHeadingActive(ctx, 3, tools.editorViewCtx),
            link: isMarkActive(ctx, tools.commonmark.linkSchema.type(ctx), tools.commandsCtx, tools.editorViewCtx, tools.commonmark.isMarkSelectedCommand),
        };
        const hasSelection = hasSelectedMarkdownText(ctx, tools.editorViewCtx);

        toolbar.querySelectorAll('[data-markdown-command]').forEach((button) => {
            const command = button.dataset.markdownCommand;

            if (command === 'image' || command === 'merge-tags') {
                return;
            }

            const isActive = Boolean(active[command]);

            button.classList.toggle('crm-markdown-editor-toolbar-button-active', isActive);
            button.setAttribute('aria-pressed', isActive ? 'true' : 'false');

            if (command === 'link') {
                button.hidden = !hasSelection;
            }
        });
    });
};

const runMarkdownEditorCommand = (wrapper, editorRoot, crepe, tools, command) => {
    crepe.editor.action((ctx) => {
        const view = ctx.get(tools.editorViewCtx);

        if (!view.hasFocus()) {
            view.focus();
        }

        if (command === 'bold') {
            callCommand(ctx, tools.commandsCtx, tools.commonmark.toggleStrongCommand);
        } else if (command === 'italic') {
            callCommand(ctx, tools.commandsCtx, tools.commonmark.toggleEmphasisCommand);
        } else if (command === 'strikethrough') {
            callCommand(ctx, tools.commandsCtx, tools.gfm.toggleStrikethroughCommand);
        } else if (command === 'bullet-list') {
            toggleMarkdownBulletList(ctx, tools);
        } else if (command === 'ordered-list') {
            toggleMarkdownOrderedList(ctx, tools);
        } else if (command.startsWith('heading-')) {
            toggleMarkdownHeading(ctx, tools, Number(command.slice(8)));
        } else if (command === 'link' && hasSelectedMarkdownText(ctx, tools.editorViewCtx)) {
            callCommand(ctx, tools.commandsCtx, tools.linkTooltip.toggleLinkCommand);
        }
    });

    window.requestAnimationFrame(() => updateMarkdownEditorToolbar(wrapper, editorRoot, crepe, tools));
};

const initializeMarkdownEditorToolbar = (wrapper, editorRoot, crepe, tools) => {
    const toolbar = wrapper.querySelector('[data-markdown-editor-toolbar]');

    if (!toolbar) {
        return;
    }

    const imageInput = wrapper.querySelector('[data-markdown-image-input]');

    const update = () => {
        if (!wrapper.isConnected) {
            document.removeEventListener('selectionchange', update);
            document.removeEventListener('pointerdown', onDocumentPointerDown);
            editorRoot.removeEventListener('keyup', update);
            editorRoot.removeEventListener('mouseup', update);
            toolbar.removeEventListener('pointerdown', onPointerDown);
            toolbar.removeEventListener('click', onClick);
            toolbar.removeEventListener('keydown', onKeyDown);
            return;
        }

        updateMarkdownEditorToolbar(wrapper, editorRoot, crepe, tools);
    };

    const activate = (target) => {
        const mergeTag = target.closest('[data-merge-tag]');

        if (mergeTag && toolbar.contains(mergeTag)) {
            setMarkdownMergeMenuOpen(wrapper, false);
            insertMarkdownText(crepe, tools, mergeTag.dataset.mergeTag);
            return true;
        }

        const button = target.closest('[data-markdown-command]');

        if (!button || !toolbar.contains(button) || button.hidden || button.disabled) {
            return false;
        }

        const command = button.dataset.markdownCommand;

        if (command === 'merge-tags') {
            setMarkdownMergeMenuOpen(wrapper, button.getAttribute('aria-expanded') !== 'true');
        } else if (command === 'image') {
            setMarkdownMergeMenuOpen(wrapper, false);
            imageInput?.click();
        } else {
            setMarkdownMergeMenuOpen(wrapper, false);
            runMarkdownEditorCommand(wrapper, editorRoot, crepe, tools, command);
        }

        return true;
    };

    // pointerdown keeps the editor's selection; click (detail 0) covers the keyboard.
    const onPointerDown = (event) => {
        if (activate(event.target)) {
            event.preventDefault();
            event.stopPropagation();
        }
    };

    const onClick = (event) => {
        if (event.detail === 0 && activate(event.target)) {
            event.preventDefault();
        }
    };

    const onKeyDown = (event) => {
        if (event.key === 'Escape' && wrapper.querySelector('[data-markdown-merge-menu]:not(.hidden)')) {
            event.stopPropagation();
            setMarkdownMergeMenuOpen(wrapper, false);
            wrapper.querySelector('[data-markdown-command="merge-tags"]')?.focus();
        }
    };

    const onDocumentPointerDown = (event) => {
        if (!wrapper.querySelector('[data-markdown-merge-tags]')?.contains(event.target)) {
            setMarkdownMergeMenuOpen(wrapper, false);
        }
    };

    imageInput?.addEventListener('change', () => {
        const [file] = imageInput.files ?? [];
        imageInput.value = '';
        uploadMarkdownImage(wrapper, crepe, tools, file);
    });

    toolbar.addEventListener('pointerdown', onPointerDown);
    toolbar.addEventListener('click', onClick);
    toolbar.addEventListener('keydown', onKeyDown);
    document.addEventListener('pointerdown', onDocumentPointerDown);
    document.addEventListener('selectionchange', update);
    editorRoot.addEventListener('keyup', update);
    editorRoot.addEventListener('mouseup', update);
    update();
};

const loadCrepe = async () => {
    if (!crepeImport) {
        crepeImport = Promise.all([
            import('@milkdown/crepe/builder'),
            import('@milkdown/crepe/feature/link-tooltip'),
            import('@milkdown/crepe/feature/placeholder'),
            import('@milkdown/crepe/theme/common/prosemirror.css'),
            import('@milkdown/crepe/theme/common/reset.css'),
            import('@milkdown/crepe/theme/common/link-tooltip.css'),
            import('@milkdown/crepe/theme/common/placeholder.css'),
            import('@milkdown/crepe/theme/frame.css'),
            import('@milkdown/kit/core'),
            import('@milkdown/kit/preset/commonmark'),
            import('@milkdown/kit/preset/gfm'),
            import('@milkdown/kit/component/link-tooltip'),
            import('@milkdown/kit/prose/state'),
        ]).then((modules) => {
            const [
                builderModule,
                linkTooltipFeature,
                placeholderFeature,
                _prosemirrorStyles,
                _resetStyles,
                _linkTooltipStyles,
                _placeholderStyles,
                _frameStyles,
                core,
                commonmark,
                gfm,
                linkTooltip,
                proseState,
            ] = modules;

            return {
                CrepeBuilder: builderModule.CrepeBuilder,
                linkTooltipFeature: linkTooltipFeature.linkTooltip,
                placeholderFeature: placeholderFeature.placeholder,
                tools: {
                    commandsCtx: core.commandsCtx,
                    editorViewCtx: core.editorViewCtx,
                    commonmark,
                    gfm,
                    linkTooltip,
                    TextSelection: proseState.TextSelection,
                },
            };
        }).catch((error) => {
            crepeImport = undefined;
            throw error;
        });
    }

    return crepeImport;
};

const syncMarkdownEditor = (wrapper) => {
    const crepe = markdownEditors.get(wrapper);
    const textarea = wrapper.querySelector('textarea');

    if (crepe && textarea) {
        textarea.value = crepe.getMarkdown();
    }
};

const syncMarkdownEditors = (root = document) => {
    markdownEditorWrappers(root).forEach(syncMarkdownEditor);
};

const markdownEditorWrappers = (root = document) => {
    const wrappers = [];

    if (root.matches?.('[data-markdown-editor]')) {
        wrappers.push(root);
    }

    root.querySelectorAll?.('[data-markdown-editor]').forEach((wrapper) => wrappers.push(wrapper));

    return wrappers;
};

const initializeMarkdownEditors = (root = document) => {
    markdownEditorWrappers(root).forEach(async (wrapper) => {
        if (markdownEditors.has(wrapper) || initializingMarkdownEditors.has(wrapper)) {
            return;
        }

        const textarea = wrapper.querySelector('textarea');
        const editorRoot = wrapper.querySelector('[data-markdown-editor-root]');

        if (!textarea || !editorRoot) {
            return;
        }

        initializingMarkdownEditors.add(wrapper);
        wrapper.dataset.markdownEditorReady = 'loading';
        let crepe;

        try {
            const {
                CrepeBuilder,
                linkTooltipFeature,
                placeholderFeature,
                tools,
            } = await loadCrepe();

            crepe = new CrepeBuilder({
                root: editorRoot,
                defaultValue: textarea.value || '',
            })
                .addFeature(linkTooltipFeature, {
                    inputPlaceholder: 'Paste link...',
                })
                .addFeature(placeholderFeature, {
                    text: wrapper.dataset.placeholder || 'Write notes...',
                });

            markdownEditors.set(wrapper, crepe);

            crepe.on((listener) => {
                listener.markdownUpdated((_, markdown) => {
                    textarea.value = markdown;
                });
            });

            await crepe.create();
            initializingMarkdownEditors.delete(wrapper);
            wrapper.dataset.markdownEditorReady = 'true';
            textarea.classList.add('hidden');

            try {
                initializeMarkdownEditorToolbar(wrapper, editorRoot, crepe, tools);
            } catch (toolbarError) {
                console.warn('Unable to initialize markdown editor toolbar.', toolbarError);
            }

            if (textarea.hasAttribute('autofocus')) {
                editorRoot.querySelector('[contenteditable="true"]')?.focus();
            }
        } catch (error) {
            initializingMarkdownEditors.delete(wrapper);
            markdownEditors.delete(wrapper);
            wrapper.dataset.markdownEditorReady = 'false';
            textarea.classList.remove('hidden');
            editorRoot.replaceChildren();

            try {
                crepe?.destroy();
            } catch (destroyError) {
                console.warn('Unable to clean up markdown editor after initialization failure.', destroyError);
            }

            console.warn('Unable to initialize markdown editor. Falling back to textarea.', error);
        }
    });
};

let markdownEditorObserver;

const watchMarkdownEditors = () => {
    if (markdownEditorObserver || !document.body) {
        return;
    }

    markdownEditorObserver = new MutationObserver((mutations) => {
        mutations.forEach((mutation) => {
            mutation.addedNodes.forEach((node) => {
                if (node instanceof HTMLElement) {
                    initializeMarkdownEditors(node);
                }
            });
        });
    });

    markdownEditorObserver.observe(document.body, {
        childList: true,
        subtree: true,
    });
};

window.crmMarkdownEditors = {
    initialize: initializeMarkdownEditors,
    sync: syncMarkdownEditors,
};

window.crmToast = {
    show(message, type = 'success') {
        if (!message) {
            return;
        }

        const wrapper = document.createElement('div');
        const isError = type === 'error';

        wrapper.className = 'pointer-events-none fixed inset-x-3 top-4 z-[70] flex justify-center sm:inset-x-auto sm:right-5 sm:top-5 sm:block';
        wrapper.innerHTML = `
            <div role="status" aria-live="polite" class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-2xl border bg-white/95 px-4 py-3 text-sm font-semibold shadow-2xl shadow-slate-950/15 ring-1 backdrop-blur transition duration-200 ease-out ${isError ? 'border-rose-200 text-rose-950 ring-rose-100' : 'border-emerald-200 text-emerald-950 ring-emerald-100'}">
                <span class="mt-1 h-2 w-2 shrink-0 rounded-full ${isError ? 'bg-rose-500 shadow-sm shadow-rose-500/50' : 'bg-emerald-500 shadow-sm shadow-emerald-500/50'}"></span>
                <span class="min-w-0 flex-1" data-toast-message></span>
                <button type="button" class="shrink-0 rounded-full p-1 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" aria-label="Dismiss notification">x</button>
            </div>
        `;

        wrapper.querySelector('[data-toast-message]').textContent = message;
        wrapper.querySelector('button')?.addEventListener('click', () => wrapper.remove());
        document.body.appendChild(wrapper);

        setTimeout(() => wrapper.remove(), 4000);
    },
};

window.crmDrawers = {
    layerSequence: 0,

    root() {
        return document.getElementById('record-drawer');
    },

    layers() {
        return Array.from(this.root()?.querySelectorAll(':scope > [data-record-drawer-layer]') ?? []);
    },

    topLayer() {
        return this.layers().at(-1) ?? null;
    },

    createLayer(drawerKey = '') {
        const layer = document.createElement('div');

        this.layerSequence += 1;
        layer.id = `record-drawer-layer-${this.layerSequence}`;
        layer.dataset.recordDrawerLayer = '';

        if (drawerKey) {
            layer.dataset.drawerKey = drawerKey;
        }

        this.root()?.appendChild(layer);

        return layer;
    },

    normalizeRootContent() {
        const root = this.root();

        if (!root || root.children.length === 0) {
            return null;
        }

        const layers = this.layers();

        if (layers.length > 0 && layers.length === root.children.length) {
            return this.topLayer();
        }

        const layer = this.createLayer();

        Array.from(root.childNodes)
            .filter((node) => node !== layer)
            .forEach((node) => layer.appendChild(node));

        return layer;
    },

    layerForTarget(target) {
        if (!target) {
            return null;
        }

        if (target.id === 'record-drawer') {
            return this.normalizeRootContent();
        }

        if (target.matches?.('[data-record-drawer-layer]')) {
            return target;
        }

        return target.closest?.('[data-record-drawer-layer]') ?? null;
    },

    layerForKey(drawerKey) {
        if (!drawerKey) {
            return null;
        }

        return this.layers().find((layer) => layer.dataset.drawerKey === drawerKey) ?? null;
    },

    popToLayer(layer) {
        const layers = this.layers();
        const layerIndex = layers.indexOf(layer);

        if (layerIndex === -1) {
            return;
        }

        layers.slice(layerIndex + 1).forEach((stackedLayer) => stackedLayer.remove());
    },

    retargetLayerContent(layer) {
        if (!layer?.id) {
            return;
        }

        layer.querySelectorAll('[hx-target="#record-drawer"]').forEach((element) => {
            element.setAttribute('hx-target', `#${layer.id}`);
        });
    },

    scrollLayerToTarget(layer, targetId = '') {
        const scrollTarget = targetId || layer?.dataset.drawerScrollTarget || '';

        if (!layer || !scrollTarget) {
            return;
        }

        delete layer.dataset.drawerScrollTarget;

        requestAnimationFrame(() => {
            layer.querySelector(`#${CSS.escape(scrollTarget)}`)?.scrollIntoView({
                block: 'start',
                behavior: 'smooth',
            });
        });
    },

    openRecordDrawer(drawerUrl, drawerKey = '', fallbackUrl = '', options = {}) {
        const target = this.root();

        if (!target || !drawerUrl || !window.htmx) {
            if (fallbackUrl) {
                window.location.href = fallbackUrl;
            }

            return;
        }

        const existingLayer = this.layerForKey(drawerKey);

        if (existingLayer && existingLayer !== this.topLayer()) {
            this.popToLayer(existingLayer);
            this.setDrawerParam(drawerKey, options.replaceHistory ?? false);
            this.scrollLayerToTarget(existingLayer, options.scrollTarget ?? '');

            return;
        }

        const shouldReplaceStack = options.replaceStack ?? !options.parentLayer;

        if (shouldReplaceStack) {
            target.replaceChildren();
        }

        const layer = shouldReplaceStack || !existingLayer
            ? this.createLayer(drawerKey)
            : existingLayer;

        if (drawerKey) {
            this.setDrawerParam(drawerKey, options.replaceHistory ?? false);
        }

        if (options.scrollTarget) {
            layer.dataset.drawerScrollTarget = options.scrollTarget;
        }

        window.htmx.ajax('GET', drawerUrl, {
            target: `#${layer.id}`,
            swap: 'innerHTML',
        });
    },

    closeRecordDrawer() {
        const root = this.root();
        const topLayer = this.topLayer();

        if (!root) {
            return;
        }

        if (!topLayer) {
            root.replaceChildren();
            this.clearDrawerParam();

            return;
        }

        topLayer.remove();

        const nextLayer = this.topLayer();

        if (nextLayer) {
            this.syncParamFromDrawer(nextLayer, true);
            nextLayer.querySelector('[autofocus]')?.focus();

            return;
        }

        this.clearDrawerParam();
    },

    setDrawerParam(drawerKey, replace = false) {
        const url = new URL(window.location.href);
        url.searchParams.set('drawer', drawerKey);

        if (replace) {
            window.history.replaceState({ crmDrawer: true }, '', url.toString());
        } else {
            window.history.pushState({ crmDrawer: true }, '', url.toString());
        }
    },

    clearDrawerParam() {
        const url = new URL(window.location.href);

        if (!url.searchParams.has('drawer')) {
            return;
        }

        url.searchParams.delete('drawer');
        window.history.replaceState({ crmDrawer: false }, '', url.toString());
    },

    drawerUrlForKey(drawerKey) {
        const target = this.root();
        const urls = {
            'recruiting.intake.create': target?.dataset.recruitingIntakeCreateUrl,
            'people.create': target?.dataset.peopleCreateUrl,
            'people.create.academic': target?.dataset.peopleCreateAcademicUrl,
            'people.create.ministry': target?.dataset.peopleCreateMinistryUrl,
            'people.create.guest_speaker': target?.dataset.peopleCreateGuestSpeakerUrl,
            'churches.create': target?.dataset.churchesCreateUrl,
            'activities.create': target?.dataset.activitiesCreateUrl,
            'admin.users.create': target?.dataset.adminUsersCreateUrl,
        };

        if (urls[drawerKey]) {
            return urls[drawerKey];
        }

        const [resource, id] = (drawerKey ?? '').split(':');
        const templates = {
            people: target?.dataset.peopleDrawerUrlTemplate,
            churches: target?.dataset.churchesDrawerUrlTemplate,
            'event-speakers': target?.dataset.eventSpeakersDrawerUrlTemplate,
            'campaign-members': target?.dataset.campaignMembersDrawerUrlTemplate,
        };

        if (!id || !templates[resource]) {
            return '';
        }

        return templates[resource].replace('__ID__', encodeURIComponent(id));
    },

    syncParamFromDrawer(target, replace = true) {
        const layer = this.layerForTarget(target);
        const drawerKey = target?.querySelector('[data-drawer-key]')?.dataset.drawerKey ?? layer?.dataset.drawerKey;

        if (drawerKey) {
            if (layer) {
                layer.dataset.drawerKey = drawerKey;
            }

            this.setDrawerParam(drawerKey, replace);
        }
    },

    openFromCurrentUrl() {
        const drawerKey = new URL(window.location.href).searchParams.get('drawer');
        const drawerUrl = this.drawerUrlForKey(drawerKey);

        if (drawerUrl) {
            this.openRecordDrawer(drawerUrl, drawerKey, '', { replaceHistory: true, replaceStack: true });
        }
    },
};

document.body.addEventListener('htmx:configRequest', (event) => {
    syncMarkdownEditors(event.detail.elt?.closest('form') ?? document);

    const token = document.querySelector('meta[name="csrf-token"]')?.content;

    if (token) {
        event.detail.headers['X-CSRF-TOKEN'] = token;
    }
});

document.body.addEventListener('click', (event) => {
    const option = event.target.closest('[data-search-select-option]');

    if (option) {
        const multipleRoot = option.closest('[data-search-select-mode="multiple"]');

        if (multipleRoot) {
            multipleRoot.dispatchEvent(new CustomEvent('search-select-multiple-selected', {
                bubbles: true,
                detail: {
                    name: option.dataset.name ?? '',
                    value: option.dataset.value ?? '',
                    label: option.dataset.label ?? '',
                    details: option.dataset.details ?? '',
                    age: option.dataset.age ?? '',
                },
            }));

            return;
        }

        const root = option.closest('[x-data]');
        const field = root?.querySelector('input[type="hidden"]');
        const input = root?.querySelector('[data-search-select-input]');
        const selection = root?.querySelector('[data-search-select-selection]');
        const selectionLabel = root?.querySelector('[data-search-select-selection-label]');
        const profilePills = root?.querySelector('[data-search-select-profile-pills]');
        const details = root?.querySelector('[data-search-select-details]');
        const age = root?.querySelector('[data-search-select-age]');
        const optionProfilePills = option.querySelector('[data-search-select-option-profile-pills]');

        if (field && input) {
            field.value = option.dataset.value ?? '';
            input.value = option.dataset.label ?? '';

            if (selection) {
                selection.classList.toggle('invisible', field.value === '');
            }

            if (selectionLabel) {
                selectionLabel.textContent = input.value;
            }

            if (profilePills) {
                profilePills.innerHTML = optionProfilePills?.innerHTML ?? '';
            }

            if (details) {
                details.textContent = option.dataset.details ?? '';
                details.hidden = details.textContent === '';
            }

            if (age) {
                age.textContent = option.dataset.age ?? '';
                age.hidden = age.textContent === '';
            }

            root?.dispatchEvent(new CustomEvent('search-select-selected', {
                bubbles: true,
                detail: {
                    name: field.name,
                    value: field.value,
                    label: input.value,
                    needsMinistryProfile: option.dataset.needsMinistryProfile ?? '',
                    homeChurchId: option.dataset.homeChurchId ?? '',
                    homeChurchName: option.dataset.homeChurchName ?? '',
                    ministryRole: option.dataset.ministryRole ?? '',
                    ministryRoleLabel: option.dataset.ministryRoleLabel ?? '',
                },
            }));

            if (root?.dataset.searchSelectHxGet && root?.dataset.searchSelectHxTarget && window.htmx) {
                window.htmx.ajax('GET', root.dataset.searchSelectHxGet, {
                    target: root.dataset.searchSelectHxTarget,
                    swap: 'innerHTML',
                    values: {
                        [field.name]: field.value,
                    },
                });
            }
        }

        return;
    }

    const link = event.target.closest('a[data-record-drawer-link]');

    if (!link) {
        return;
    }

    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
    }

    event.preventDefault();
    link.dispatchEvent(new CustomEvent('close', { bubbles: true }));
    event.stopPropagation();
    window.crmDrawers?.openRecordDrawer(link.getAttribute('hx-get'), link.dataset.drawerKey, link.href, {
        parentLayer: link.closest('[data-record-drawer-layer]'),
        scrollTarget: link.dataset.drawerScrollTarget ?? '',
    });
}, true);

document.body.addEventListener('htmx:beforeSwap', (event) => {
    if (event.detail.xhr.status === 422) {
        event.detail.shouldSwap = true;
        event.detail.isError = false;
    }

    if (event.detail.xhr.status === 403) {
        event.detail.shouldSwap = false;
        event.detail.isError = false;
        window.crmToast?.show(event.detail.xhr.responseText || 'You do not have permission to do that.', 'error');
    }
});

document.body.addEventListener('htmx:afterSwap', (event) => {
    const recordDrawerLayer = window.crmDrawers?.layerForTarget(event.detail.target);
    const swappedRecordDrawer = event.detail.target?.id === 'record-drawer' || event.detail.target?.matches?.('[data-record-drawer-layer]');

    if (recordDrawerLayer) {
        window.crmDrawers?.retargetLayerContent(recordDrawerLayer);
    }

    if (event.detail.target?.id === 'record-drawer' && !recordDrawerLayer) {
        window.crmDrawers?.clearDrawerParam();
    }

    if (recordDrawerLayer || event.detail.target?.id === 'filter-drawer' || event.detail.target?.id === 'person-drawer-modal' || event.detail.target?.id === 'campaign-member-modal') {
        Alpine.initTree(event.detail.target);
    }

    if (swappedRecordDrawer && recordDrawerLayer) {
        window.crmDrawers?.syncParamFromDrawer(recordDrawerLayer);
        recordDrawerLayer.querySelector('[autofocus]')?.focus();
        window.crmDrawers?.scrollLayerToTarget(recordDrawerLayer);
    }

    requestAnimationFrame(() => initializeMarkdownEditors(event.detail.target ?? document));
    requestAnimationFrame(() => initializeMarkdownEditors(document));
});

document.body.addEventListener('htmx:afterSettle', () => {
    initializeMarkdownEditors(document);
});

document.body.addEventListener('htmx:load', (event) => {
    initializeMarkdownEditors(event.detail.elt ?? document);
});

document.body.addEventListener('submit', (event) => {
    syncMarkdownEditors(event.target);
}, true);

window.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        const openModal = ['campaign-member-modal', 'person-drawer-modal']
            .map((id) => document.getElementById(id))
            .find((modal) => modal?.childElementCount);

        if (openModal) {
            openModal.replaceChildren();
            event.preventDefault();

            return;
        }

        window.crmDrawers?.closeRecordDrawer();
    }
});

window.addEventListener('popstate', () => {
    window.crmDrawers?.root()?.replaceChildren();
    window.crmDrawers?.openFromCurrentUrl();
});

document.addEventListener('DOMContentLoaded', () => {
    watchMarkdownEditors();
    initializeMarkdownEditors(document);
    window.crmDrawers?.openFromCurrentUrl();
});

Alpine.store('shell', {
    sidebarCollapsed: document.documentElement.dataset.crmSidebarCollapsed === 'true',

    init() {
        this.sidebarCollapsed = this.readSidebarPreference();
        this.applySidebarPreference(this.sidebarCollapsed);
        this.writeSidebarPreference(this.sidebarCollapsed);
    },

    shellElement() {
        return document.querySelector('[data-sidebar-storage-key][data-sidebar-cookie-name]');
    },

    readSidebarPreference() {
        const storageKey = this.shellElement()?.dataset.sidebarStorageKey;

        if (storageKey) {
            try {
                const value = window.localStorage.getItem(storageKey);

                if (value === 'collapsed' || value === 'expanded') {
                    return value === 'collapsed';
                }
            } catch {
                // Fall back to the server-rendered cookie state below.
            }
        }

        return document.documentElement.dataset.crmSidebarCollapsed === 'true';
    },

    applySidebarPreference(value) {
        document.documentElement.dataset.crmSidebarCollapsed = value ? 'true' : 'false';
    },

    writeSidebarPreference(value) {
        const shell = this.shellElement();
        const preference = value ? 'collapsed' : 'expanded';

        if (shell?.dataset.sidebarStorageKey) {
            try {
                window.localStorage.setItem(shell.dataset.sidebarStorageKey, preference);
            } catch {
                // Browsers can disable localStorage; the cookie still prevents layout jank.
            }
        }

        if (shell?.dataset.sidebarCookieName) {
            document.cookie = `${encodeURIComponent(shell.dataset.sidebarCookieName)}=${preference}; Max-Age=31536000; Path=/; SameSite=Lax`;
        }
    },

    toggleSidebar() {
        this.sidebarCollapsed = !this.sidebarCollapsed;
        this.applySidebarPreference(this.sidebarCollapsed);
        this.writeSidebarPreference(this.sidebarCollapsed);
    },
});

const createGlobalSearch = (suggestionsUrl, resultsUrl) => ({
    query: '',
    results: [],
    activeIndex: -1,
    loading: false,
    debounceTimer: null,
    resultsOpen: false,

    init() {
        this.$nextTick(() => {
            const input = this.$refs.searchInput;

            if (!input) {
                return;
            }

            window.addEventListener('keydown', (event) => {
                const isSearchShortcut = (event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k';

                if (!isSearchShortcut || !this.isVisible(input) || this.isTypingTarget(event.target, input)) {
                    return;
                }

                event.preventDefault();
                input.focus();
                input.select();

                if (this.query.trim().length >= 2) {
                    this.resultsOpen = true;
                }
            });
        });

        this.$watch('query', (value) => {
            window.clearTimeout(this.debounceTimer);

            if (value.trim().length < 2) {
                this.results = [];
                this.activeIndex = -1;
                this.resultsOpen = false;
                this.loading = false;
                return;
            }

            this.loading = true;
            this.resultsOpen = true;
            this.debounceTimer = window.setTimeout(() => this.fetchResults(), 180);
        });
    },

    isVisible(element) {
        return Boolean(element.offsetWidth || element.offsetHeight || element.getClientRects().length);
    },

    isTypingTarget(target, searchInput) {
        if (target === searchInput || !(target instanceof HTMLElement)) {
            return false;
        }

        return Boolean(target.closest('input, textarea, select, [contenteditable="true"]'));
    },

    async fetchResults() {
        const searchParams = new URLSearchParams({ q: this.query.trim() });

        try {
            const response = await fetch(`${suggestionsUrl}?${searchParams.toString()}`, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                throw new Error('Search request failed');
            }

            const payload = await response.json();
            this.results = payload.results ?? [];
            this.activeIndex = this.results.length > 0 ? 0 : -1;
            this.resultsOpen = true;
        } catch {
            this.results = [];
            this.activeIndex = -1;
        } finally {
            this.loading = false;
        }
    },

    moveNext() {
        if (this.results.length === 0) {
            return;
        }

        this.activeIndex = (this.activeIndex + 1) % this.results.length;
    },

    movePrevious() {
        if (this.results.length === 0) {
            return;
        }

        this.activeIndex = this.activeIndex <= 0 ? this.results.length - 1 : this.activeIndex - 1;
    },

    submit() {
        if (this.activeIndex >= 0 && this.results[this.activeIndex]) {
            window.location.href = this.results[this.activeIndex].url;
            return;
        }

        this.showAllResults();
    },

    showAllResults() {
        if (this.query.trim().length === 0) {
            return;
        }

        const searchParams = new URLSearchParams({ q: this.query.trim() });
        window.location.href = `${resultsUrl}?${searchParams.toString()}`;
    },

    close() {
        this.resultsOpen = false;
    },
});

Alpine.data('globalSearch', createGlobalSearch);

Alpine.data('mobileGlobalSearch', (suggestionsUrl, resultsUrl) => ({
    ...createGlobalSearch(suggestionsUrl, resultsUrl),
    sheetOpen: false,

    openSheet() {
        this.sheetOpen = true;
        this.$nextTick(() => this.$refs.mobileSearchInput?.focus());
    },

    closeSheet() {
        this.sheetOpen = false;
        this.close();
    },

    submit() {
        if (this.activeIndex >= 0 && this.results[this.activeIndex]) {
            window.location.href = this.results[this.activeIndex].url;
            return;
        }

        this.showAllResults();
    },
}));

Alpine.data('activityDateTime', (initialValue = '') => ({
    weekdays: ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'],
    dateOpen: false,
    timeOpen: false,
    year: new Date().getFullYear(),
    month: 1,
    day: 1,
    hour24: 12,
    minute: 0,
    second: 0,
    visibleYear: new Date().getFullYear(),
    visibleMonth: 1,
    timeOptions: [],
    datePopoverStyle: '',
    timePopoverStyle: '',
    hasValue: Boolean(initialValue),

    init() {
        this.timeOptions = this.buildTimeOptions();
        this.setFromDate(this.parseInitialDate(initialValue) ?? new Date());
    },

    get value() {
        if (!this.hasValue) {
            return '';
        }

        return `${this.year}-${this.pad(this.month)}-${this.pad(this.day)} ${this.pad(this.hour24)}:${this.pad(this.minute)}:${this.pad(this.second)}`;
    },

    parseInitialDate(value) {
        if (!value) {
            return null;
        }

        const normalized = String(value).trim();
        const localDateTime = normalized.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{1,2}):(\d{2})(?::(\d{2}))?)?/);

        if (localDateTime) {
            return new Date(
                Number(localDateTime[1]),
                Number(localDateTime[2]) - 1,
                Number(localDateTime[3]),
                Number(localDateTime[4] ?? 0),
                Number(localDateTime[5] ?? 0),
                Number(localDateTime[6] ?? 0),
            );
        }

        const parsed = new Date(normalized.replace(' ', 'T'));

        return Number.isNaN(parsed.getTime()) ? null : parsed;
    },

    setFromDate(date) {
        this.year = date.getFullYear();
        this.month = date.getMonth() + 1;
        this.day = date.getDate();
        this.hour24 = date.getHours();
        this.minute = date.getMinutes();
        this.second = date.getSeconds();
        this.visibleYear = this.year;
        this.visibleMonth = this.month;
    },

    setNow() {
        this.setFromDate(new Date());
        this.hasValue = true;
        this.dateOpen = false;
        this.timeOpen = false;
    },

    clear() {
        this.hasValue = false;
        this.dateOpen = false;
        this.timeOpen = false;
    },

    buildTimeOptions() {
        const options = [];

        for (let totalMinutes = 8 * 60; totalMinutes <= 22 * 60; totalMinutes += 15) {
            const hour24 = Math.floor(totalMinutes / 60);
            const minute = totalMinutes % 60;

            options.push({
                value: `${this.pad(hour24)}:${this.pad(minute)}`,
                label: this.formatTime(hour24, minute),
            });
        }

        return options;
    },

    toggleDatePopover() {
        const opening = !this.dateOpen;
        this.dateOpen = opening;

        if (opening) {
            this.timeOpen = false;
            this.visibleYear = this.year;
            this.visibleMonth = this.month;
            this.datePopoverStyle = this.popoverStyle(this.$refs.dateButton, null, 264, 260);
            this.$nextTick(() => window.requestAnimationFrame(() => this.positionOpenPopovers()));
        }
    },

    toggleTimePopover() {
        const opening = !this.timeOpen;
        this.timeOpen = opening;

        if (opening) {
            this.dateOpen = false;
            this.timePopoverStyle = this.popoverStyle(this.$refs.timeButton, null, 256, 360);
            this.$nextTick(() => window.requestAnimationFrame(() => this.positionOpenPopovers()));
        }
    },

    positionOpenPopovers() {
        if (this.dateOpen) {
            this.datePopoverStyle = this.popoverStyle(this.$refs.dateButton, this.$refs.datePopover, 264, 260);
        }

        if (this.timeOpen) {
            this.timePopoverStyle = this.popoverStyle(this.$refs.timeButton, this.$refs.timePopover, 256, 360);
        }
    },

    popoverStyle(anchor, popover, preferredWidth, fallbackHeight) {
        if (!anchor) {
            return '';
        }

        const margin = 12;
        const gap = 8;
        const rect = anchor.getBoundingClientRect();
        const width = Math.min(preferredWidth, window.innerWidth - margin * 2);
        const height = popover?.offsetHeight || fallbackHeight;
        const spaceBelow = window.innerHeight - rect.bottom - gap - margin;
        const spaceAbove = rect.top - gap - margin;
        const openAbove = height > spaceBelow && spaceAbove > spaceBelow;
        const availableHeight = Math.max(160, openAbove ? spaceAbove : spaceBelow);
        const maxHeight = Math.min(height, availableHeight);
        const left = Math.max(margin, Math.min(rect.left, window.innerWidth - width - margin));
        const defaultTop = openAbove ? rect.top - gap - maxHeight : rect.bottom + gap;
        const top = Math.max(margin, Math.min(defaultTop, window.innerHeight - maxHeight - margin));

        return `width: ${width}px; left: ${left}px; top: ${top}px; max-height: ${maxHeight}px;`;
    },

    calendarTitle() {
        return new Intl.DateTimeFormat(undefined, {
            month: 'long',
            year: 'numeric',
        }).format(new Date(this.visibleYear, this.visibleMonth - 1, 1));
    },

    calendarDays() {
        const firstDay = new Date(this.visibleYear, this.visibleMonth - 1, 1);
        const lastDay = new Date(this.visibleYear, this.visibleMonth, 0);
        const startDate = new Date(firstDay);
        startDate.setDate(firstDay.getDate() - firstDay.getDay());
        const endDate = new Date(lastDay);
        endDate.setDate(lastDay.getDate() + (6 - lastDay.getDay()));
        const dayCount = Math.round((endDate - startDate) / 86400000) + 1;

        return Array.from({ length: dayCount }, (_, index) => {
            const date = new Date(startDate);
            date.setDate(startDate.getDate() + index);
            const year = date.getFullYear();
            const month = date.getMonth() + 1;
            const day = date.getDate();

            return {
                key: `${year}-${this.pad(month)}-${this.pad(day)}`,
                year,
                month,
                day,
                currentMonth: year === this.visibleYear && month === this.visibleMonth,
            };
        });
    },

    previousMonth() {
        this.shiftVisibleMonth(-1);
    },

    nextMonth() {
        this.shiftVisibleMonth(1);
    },

    shiftVisibleMonth(offset) {
        const date = new Date(this.visibleYear, this.visibleMonth - 1 + offset, 1);
        this.visibleYear = date.getFullYear();
        this.visibleMonth = date.getMonth() + 1;
    },

    selectCalendarDate(calendarDay) {
        this.year = calendarDay.year;
        this.month = calendarDay.month;
        this.day = calendarDay.day;
        this.visibleYear = calendarDay.year;
        this.visibleMonth = calendarDay.month;
        this.hasValue = true;
        this.dateOpen = false;
    },

    selectToday() {
        const today = new Date();
        this.year = today.getFullYear();
        this.month = today.getMonth() + 1;
        this.day = today.getDate();
        this.visibleYear = this.year;
        this.visibleMonth = this.month;
        this.hasValue = true;
        this.dateOpen = false;
    },

    isSelectedDate(calendarDay) {
        return this.hasValue && this.year === calendarDay.year && this.month === calendarDay.month && this.day === calendarDay.day;
    },

    isToday(calendarDay) {
        const today = new Date();

        return today.getFullYear() === calendarDay.year && today.getMonth() + 1 === calendarDay.month && today.getDate() === calendarDay.day;
    },

    selectedDate() {
        return new Date(this.year, this.month - 1, this.day);
    },

    dateLabel() {
        if (!this.hasValue) {
            return 'Choose date';
        }

        const date = this.selectedDate();
        const today = new Date();
        const selectedDay = new Date(date.getFullYear(), date.getMonth(), date.getDate());
        const currentDay = new Date(today.getFullYear(), today.getMonth(), today.getDate());
        const diffDays = Math.round((selectedDay - currentDay) / 86400000);
        const shortDate = new Intl.DateTimeFormat(undefined, {
            month: 'short',
            day: 'numeric',
        }).format(date);

        if (diffDays === 0) {
            return `Today, ${shortDate}`;
        }

        if (diffDays === 1) {
            return `Tomorrow, ${shortDate}`;
        }

        if (diffDays === -1) {
            return `Yesterday, ${shortDate}`;
        }

        if (date.getFullYear() === today.getFullYear()) {
            return shortDate;
        }

        return new Intl.DateTimeFormat(undefined, {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
        }).format(date);
    },

    selectTime(value) {
        const [hour, minute] = value.split(':').map(Number);

        this.hour24 = hour;
        this.minute = minute;
        this.second = 0;
        this.hasValue = true;
        this.timeOpen = false;
    },

    isSelectedTimeOption(value) {
        const [hour, minute] = value.split(':').map(Number);

        return this.hasValue && this.second === 0 && this.hour24 === hour && this.minute === minute;
    },

    timeLabel() {
        if (!this.hasValue) {
            return 'Choose time';
        }

        return this.formatTime(this.hour24, this.minute);
    },

    formatTime(hour24, minute) {
        return new Intl.DateTimeFormat(undefined, {
            hour: 'numeric',
            minute: '2-digit',
        }).format(new Date(2000, 0, 1, hour24, minute));
    },

    pad(value) {
        return String(value).padStart(2, '0');
    },
}));

Alpine.data('phoneInput', (initialValue = '', initialInternational = false) => ({
    phone: initialValue ?? '',
    international: Boolean(initialInternational),

    init() {
        this.formatInput();
    },

    toggleMode() {
        this.international = !this.international;
        this.formatInput();
    },

    fill(value = '', international = false) {
        this.phone = value ?? '';
        this.international = Boolean(international);
        this.formatInput();
    },

    formatInput() {
        if (this.international) {
            this.phone = this.phone.replace(/[^\d+()\s.-]/g, '').replace(/(?!^)\+/g, '');
            return;
        }

        const digits = this.phone.replace(/\D/g, '').slice(0, 10);

        if (digits.length <= 3) {
            this.phone = digits;
        } else if (digits.length <= 6) {
            this.phone = `${digits.slice(0, 3)}-${digits.slice(3)}`;
        } else {
            this.phone = `${digits.slice(0, 3)}-${digits.slice(3, 6)}-${digits.slice(6)}`;
        }
    },
}));

Alpine.data('multiSelectCombobox', (options = [], initialSelected = []) => ({
    options: Array.isArray(options) ? options : [],
    selected: Array.isArray(initialSelected) ? initialSelected.map(String) : [],
    query: '',
    open: false,

    filteredOptions() {
        const term = this.query.trim().toLowerCase();

        const availableOptions = this.options.filter((option) => !this.isSelected(option.value));

        if (!term) {
            return availableOptions;
        }

        return availableOptions.filter((option) => option.label.toLowerCase().includes(term));
    },

    selectedOptions() {
        return this.selected
            .map((value) => this.options.find((option) => option.value === value) ?? { value, label: value, tone: 'default' })
            .filter((option) => option.value);
    },

    isSelected(value) {
        return this.selected.includes(String(value));
    },

    toggle(value) {
        const selectedValue = String(value);

        this.selected = this.isSelected(selectedValue)
            ? this.selected.filter((item) => item !== selectedValue)
            : [...this.selected, selectedValue];
    },

    remove(value) {
        this.selected = this.selected.filter((item) => item !== String(value));
    },

    clear() {
        this.selected = [];
        this.query = '';
    },

    pillClass(tone) {
        const base = 'inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1';
        const classes = {
            recruiting: 'bg-cyan-50 text-cyan-800 ring-cyan-200',
            ministry: 'bg-emerald-50 text-emerald-800 ring-emerald-200',
            academic: 'bg-violet-50 text-violet-800 ring-violet-200',
            speaker: 'bg-amber-50 text-amber-800 ring-amber-200',
            none: 'bg-slate-100 text-slate-700 ring-slate-200',
            default: 'bg-sky-100 text-sky-700 ring-sky-200',
        };

        return `${base} ${classes[tone] ?? classes.default}`;
    },
}));

Alpine.data('campaignMemberPicker', () => ({
    selectedPeople: [],

    addPerson(person) {
        const value = String(person?.value ?? '');

        if (!value || this.selectedPeople.some((selected) => selected.value === value)) {
            return;
        }

        this.selectedPeople = [...this.selectedPeople, {
            value,
            label: person.label ?? value,
        }];
    },

    removePerson(value) {
        const selectedValue = String(value);

        this.selectedPeople = this.selectedPeople.filter((person) => person.value !== selectedValue);
    },
}));

Alpine.data('personProfiles', (initialProfileEnabled = true, initialProfileStatus = '', initialChurchId = '', initialMinistryRole = '', selectedChurchId = null, selectedMinistryRole = null) => ({
    profileStatus: initialProfileStatus ?? '',
    selectedChurchId: String(selectedChurchId ?? initialChurchId ?? ''),
    initialChurchId: String(initialChurchId ?? ''),
    selectedMinistryRole: selectedMinistryRole ?? initialMinistryRole ?? '',
    initialMinistryRole: initialMinistryRole ?? '',

    isRecruitingStatus() {
        return this.profileStatus === 'recruiting';
    },

    isAttendeeStatus() {
        return ['application_submitted', 'current_student', 'alumni', 'former_student'].includes(this.profileStatus);
    },

    affiliationChanged() {
        return this.selectedChurchId !== this.initialChurchId || this.selectedMinistryRole !== this.initialMinistryRole;
    },
}));

Alpine.data('seniorPastorTransition', (originalPastorId = '', selectedPastorId = '', selectedName = '', currentChurchName = '', currentRoleLabel = '', selectedMinistryRole = 'pastor', previousPastorMinistryRole = 'member', previousPastorChangesChurch = false, previousPastorHomeChurchId = '', dateUnknown = false, confirmed = false, openOnLoad = false) => ({
    originalPastorId: String(originalPastorId ?? ''),
    selectedPastorId: String(selectedPastorId ?? ''),
    selectedName,
    currentChurchName,
    currentRoleLabel,
    ministryRole: selectedMinistryRole || 'pastor',
    previousPastorMinistryRole: previousPastorMinistryRole || 'member',
    previousPastorChangesChurch: Boolean(previousPastorChangesChurch),
    previousPastorHomeChurchId: String(previousPastorHomeChurchId ?? ''),
    previousPastorChurchError: false,
    dateUnknown: Boolean(dateUnknown),
    confirmed: Boolean(confirmed),
    transitionOpen: Boolean(openOnLoad),

    selectPastor(event) {
        if (event.detail.name === 'previous_senior_pastor_home_church_id') {
            this.previousPastorHomeChurchId = String(event.detail.value ?? '');
            this.previousPastorChurchError = false;
            return;
        }

        if (event.detail.name !== 'senior_pastor_id') {
            return;
        }

        this.selectedPastorId = String(event.detail.value ?? '');
        this.selectedName = event.detail.label ?? '';
        this.currentChurchName = event.detail.homeChurchName ?? '';
        this.currentRoleLabel = event.detail.ministryRoleLabel ?? '';
        this.ministryRole = 'pastor';
        this.previousPastorMinistryRole = 'member';
        this.previousPastorChangesChurch = false;
        this.previousPastorHomeChurchId = '';
        this.previousPastorChurchError = false;
        this.dateUnknown = false;
        this.confirmed = false;
        this.transitionOpen = false;
    },

    requiresConfirmation() {
        return this.selectedPastorId !== '' && this.selectedPastorId !== this.originalPastorId;
    },

    submit(event) {
        if (this.requiresConfirmation() && !this.confirmed) {
            event.preventDefault();
            this.transitionOpen = true;
        }
    },

    confirmTransition() {
        const year = this.$refs.transitionYear;

        if (this.previousPastorChangesChurch && this.previousPastorHomeChurchId === '') {
            this.previousPastorChurchError = true;
            return;
        }

        year.setCustomValidity(!this.dateUnknown && year.value.trim() === '' ? 'Enter at least the year this person became senior pastor.' : '');

        if (!this.dateUnknown && !year.reportValidity()) {
            return;
        }

        this.confirmed = true;
        this.transitionOpen = false;
        this.$nextTick(() => this.$root.requestSubmit());
    },
}));

Alpine.data('infiniteTable', (rowsId, initialNextUrl = '') => ({
    rowsId,
    nextUrl: initialNextUrl,
    loading: false,
    error: false,
    observer: null,

    init() {
        this.$nextTick(() => {
            if (!this.$refs.sentinel) {
                return;
            }

            this.observer = new IntersectionObserver((entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    this.loadMore();
                }
            }, { root: this.$refs.scrollContainer ?? null, rootMargin: '700px 0px' });

            this.observer.observe(this.$refs.sentinel);
        });
    },

    async loadMore() {
        if (this.loading || !this.nextUrl) {
            return;
        }

        this.loading = true;
        this.error = false;

        try {
            const response = await fetch(this.nextUrl, {
                headers: {
                    'Accept': 'text/html',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                throw new Error('Next page request failed');
            }

            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const currentRows = document.getElementById(this.rowsId);
            const incomingRows = page.getElementById(this.rowsId);

            if (!currentRows || !incomingRows) {
                throw new Error('Next page rows were not found');
            }

            Array.from(incomingRows.children).forEach((row) => {
                const importedRow = document.importNode(row, true);
                currentRows.appendChild(importedRow);
                Alpine.initTree(importedRow);
                htmx.process(importedRow);
            });

            const pagination = page.getElementById(`${this.rowsId}-pagination`);
            this.nextUrl = pagination?.dataset.nextUrl ?? '';

            if (!this.nextUrl) {
                this.observer?.disconnect();
            }
        } catch {
            this.error = true;
        } finally {
            this.loading = false;
        }
    },
}));

Alpine.data('powerTable', ({ rowsId, initialNextUrl = '', resource = 'table', createUrl = '', createDrawerUrl = '', createDrawerKey = '', initialDensity = 'compact', densityCookieName = '', perPageCookieName = '', preferenceCookieScope = 'guest', filterDrawerUrl = '', filterDrawerTarget = '#filter-drawer', initialTotal = 0, initialFrom = 0, initialTo = 0, resultLabel = 'records', visibleColumns = [], exportColumns = {}, bulkEmailUrl = '', bulkExportUrl = '', bulkApplyTagUrl = '', bulkCampaignUrl = '', bulkRecruiterUrl = '', bulkStageUrl = '', bulkDeactivateUrl = '', bulkRemoveUrl = '', bulkBroadcastUrl = '', bulkFilters = {}, bulkFilterLabels = [], bulkRecordLabel = 'recruits', refreshUrl = '' }) => ({
    rowsId,
    resource,
    createUrl,
    createDrawerUrl,
    createDrawerKey,
    nextUrl: initialNextUrl,
    loading: false,
    error: false,
    observer: null,
    filtersOpen: false,
    columnsOpen: false,
    viewsOpen: false,
    settingsOpen: false,
    selectedRows: [],
    lastSelectedRowId: null,
    selectionMode: 'explicit',
    excludedRows: [],
    bulkActionsOpen: false,
    bulkTagOpen: false,
    bulkCampaignOpen: false,
    bulkRecruiterOpen: false,
    bulkStageOpen: false,
    bulkDeactivateOpen: false,
    exportModalOpen: false,
    selectedExportColumns: [],
    bulkCopyMessage: '',
    bulkCopyMessageTimeout: null,
    density: initialDensity === 'comfortable' ? 'comfortable' : 'compact',
    densityCookieName,
    perPageCookieName,
    preferenceCookieScope,
    filterDrawerUrl,
    filterDrawerTarget,
    totalResults: Number(initialTotal) || 0,
    visibleFrom: Number(initialFrom) || 0,
    visibleTo: Number(initialTo) || 0,
    resultLabel,
    visibleColumns,
    exportColumns,
    bulkEmailUrl,
    bulkExportUrl,
    bulkApplyTagUrl,
    bulkCampaignUrl,
    bulkRecruiterUrl,
    bulkStageUrl,
    bulkDeactivateUrl,
    bulkRemoveUrl,
    bulkBroadcastUrl,
    bulkFilters,
    bulkFilterLabels,
    bulkRecordLabel,
    refreshUrl,
    refreshingRows: false,
    pendingMutation: null,

    init() {
        this.observeInfiniteScroll();
    },

    observeInfiniteScroll() {
        this.observer?.disconnect();
        this.$nextTick(() => {
            if (!this.$refs.sentinel || !this.nextUrl) {
                return;
            }

            this.observer = new IntersectionObserver((entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    this.loadMore();
                }
            }, { root: this.$refs.scrollContainer ?? null, rootMargin: '700px 0px' });

            this.observer.observe(this.$refs.sentinel);
        });
    },

    async refreshAfterMutation(detail = {}) {
        if (!this.refreshUrl) {
            return;
        }

        if (this.refreshingRows) {
            this.pendingMutation = detail;
            return;
        }

        this.refreshingRows = true;
        this.error = false;

        const memberId = String(detail.memberId ?? '');
        const currentRows = document.getElementById(this.rowsId);
        const changedRow = memberId ? document.getElementById(`campaign-member-row-${memberId}`) : null;
        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const oldPositions = new Map(
            Array.from(currentRows?.querySelectorAll('[data-row-id]') ?? []).map((row) => [row.dataset.rowId, row.getBoundingClientRect().top]),
        );

        try {
            const request = fetch(this.refreshUrl, {
                headers: {
                    'Accept': 'text/html',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const exit = changedRow && !reduceMotion
                ? changedRow.animate([
                    { opacity: 1, transform: 'translateX(0)' },
                    { opacity: 0, transform: 'translateX(-8px)' },
                ], { duration: 160, easing: 'ease-out', fill: 'forwards' }).finished.catch(() => {})
                : Promise.resolve();
            const [response] = await Promise.all([request, exit]);

            if (!response.ok) {
                throw new Error('Campaign member table refresh failed');
            }

            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const incomingRows = page.getElementById(this.rowsId);
            const pagination = page.getElementById(`${this.rowsId}-pagination`);

            if (!currentRows || !incomingRows || !pagination) {
                throw new Error('Campaign member table refresh content was not found');
            }

            const incomingMetrics = page.getElementById('campaign-member-metrics');
            const currentMetrics = document.getElementById('campaign-member-metrics');
            if (incomingMetrics && currentMetrics) {
                currentMetrics.replaceWith(document.importNode(incomingMetrics, true));
            }

            const importedRows = Array.from(incomingRows.children).map((row) => document.importNode(row, true));
            currentRows.replaceChildren(...importedRows);
            importedRows.forEach((row) => {
                Alpine.initTree(row);
                htmx.process(row);
            });

            this.totalResults = Number(pagination.dataset.total) || 0;
            this.visibleFrom = Number(pagination.dataset.from) || 0;
            this.visibleTo = Number(pagination.dataset.to) || 0;
            this.nextUrl = pagination.dataset.nextUrl ?? '';
            this.loading = false;
            this.syncBulkCheckbox();
            this.observeInfiniteScroll();

            const refreshedChangedRow = memberId ? document.getElementById(`campaign-member-row-${memberId}`) : null;
            if (!reduceMotion) {
                await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
                currentRows.querySelectorAll('[data-row-id]').forEach((row) => {
                    const previousTop = oldPositions.get(row.dataset.rowId);
                    if (previousTop === undefined) {
                        return;
                    }

                    const offset = previousTop - row.getBoundingClientRect().top;
                    if (Math.abs(offset) > 0.5) {
                        row.animate([
                            { transform: `translateY(${offset}px)` },
                            { transform: 'translateY(0)' },
                        ], { duration: 220, easing: 'cubic-bezier(0.2, 0.8, 0.2, 1)' });
                    }
                });

                if (refreshedChangedRow) {
                    refreshedChangedRow.classList.add('crm-table-row-updated');
                    window.setTimeout(() => refreshedChangedRow.classList.remove('crm-table-row-updated'), 900);
                }
            }

            if (detail.removed) {
                window.crmDrawers?.closeRecordDrawer();
            }
        } catch {
            changedRow?.getAnimations().forEach((animation) => animation.cancel());
            this.error = true;
            window.crmToast?.show('The change was saved, but the table could not be refreshed. Reload the page to see the latest results.', 'error');
        } finally {
            this.refreshingRows = false;
            const pendingMutation = this.pendingMutation;
            this.pendingMutation = null;
            if (pendingMutation) {
                this.refreshAfterMutation(pendingMutation);
            }
        }
    },

    async loadMore() {
        if (this.loading || !this.nextUrl) {
            return;
        }

        this.loading = true;
        this.error = false;

        try {
            const response = await fetch(this.nextUrl, {
                headers: {
                    'Accept': 'text/html',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                throw new Error('Next page request failed');
            }

            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const currentRows = document.getElementById(this.rowsId);
            const incomingRows = page.getElementById(this.rowsId);

            if (!currentRows || !incomingRows) {
                throw new Error('Next page rows were not found');
            }

            const incomingRowCount = incomingRows.children.length;

            Array.from(incomingRows.children).forEach((row) => {
                const importedRow = document.importNode(row, true);
                currentRows.appendChild(importedRow);
                Alpine.initTree(importedRow);
                htmx.process(importedRow);
            });

            this.visibleTo = Math.min(this.totalResults, this.visibleTo + incomingRowCount);

            this.syncBulkCheckbox();

            const pagination = page.getElementById(`${this.rowsId}-pagination`);
            this.nextUrl = pagination?.dataset.nextUrl ?? '';

            if (!this.nextUrl) {
                this.observer?.disconnect();
            }
        } catch {
            this.error = true;
        } finally {
            this.loading = false;
        }
    },

    handleShortcut(event) {
        const target = event.target;
        const isTyping = ['INPUT', 'TEXTAREA', 'SELECT'].includes(target?.tagName) || target?.isContentEditable;

        if (event.key === 'Escape') {
            this.closePanels();
            return;
        }

        if (isTyping || event.metaKey || event.ctrlKey || event.altKey) {
            return;
        }

        if (event.key === '/') {
            event.preventDefault();
            this.$refs.quickSearch?.focus();
        }

        if (event.key.toLowerCase() === 'f') {
            event.preventDefault();
            this.openFilters();
        }

        if (event.key.toLowerCase() === 'v') {
            event.preventDefault();
            this.viewsOpen = !this.viewsOpen;
            this.columnsOpen = false;
        }

        if (event.key.toLowerCase() === 'c') {
            event.preventDefault();
            this.columnsOpen = !this.columnsOpen;
            this.viewsOpen = false;
        }

        if (event.key.toLowerCase() === 'n' && this.createUrl) {
            event.preventDefault();
            if (window.crmDrawers && this.createDrawerUrl) {
                window.crmDrawers.openRecordDrawer(this.createDrawerUrl, this.createDrawerKey, this.createUrl);
            } else {
                window.location.href = this.createUrl;
            }
        }
    },

    formatNumber(value) {
        return new Intl.NumberFormat('en-US').format(Number(value) || 0);
    },

    resultCountText() {
        if (this.totalResults === 0) {
            return `0 of 0 ${this.resultLabel}`;
        }

        return `${this.formatNumber(this.visibleFrom)}-${this.formatNumber(this.visibleTo)} of ${this.formatNumber(this.totalResults)} ${this.resultLabel}`;
    },

    printCountText() {
        const loadedCount = this.visibleTo > 0 ? this.visibleTo - this.visibleFrom + 1 : 0;

        return `${this.formatNumber(loadedCount)} shown of ${this.formatNumber(this.totalResults)} matching ${this.resultLabel}`;
    },

    closePanels() {
        this.filtersOpen = false;
        this.columnsOpen = false;
        this.viewsOpen = false;
        this.settingsOpen = false;
        this.bulkActionsOpen = false;
        this.bulkTagOpen = false;
        this.bulkCampaignOpen = false;
        this.bulkRecruiterOpen = false;
        this.bulkStageOpen = false;
        this.bulkDeactivateOpen = false;

        if (this.filterDrawerUrl) {
            document.querySelector(this.filterDrawerTarget)?.replaceChildren();
        }
    },

    openFilters() {
        if (!this.filterDrawerUrl) {
            this.filtersOpen = true;

            return;
        }

        this.filtersOpen = true;

        if (window.htmx) {
            window.htmx.ajax('GET', this.filterDrawerUrl, {
                target: this.filterDrawerTarget,
                swap: 'innerHTML',
            });
        }
    },

    toggleDensity() {
        this.setDensity(this.density === 'compact' ? 'comfortable' : 'compact');
    },

    setDensity(density) {
        this.density = density === 'comfortable' ? 'comfortable' : 'compact';

        try {
            window.localStorage.setItem('crm:table:density', this.density);
        } catch {
            // The cookie is the source for server-rendered table density.
        }

        if (this.densityCookieName) {
            document.cookie = `${encodeURIComponent(this.densityCookieName)}=${encodeURIComponent(`${this.preferenceCookieScope}:${this.density}`)}; Max-Age=31536000; Path=/; SameSite=Lax`;
        }
    },

    setPerPage(event) {
        const form = event.target.form;

        if (this.perPageCookieName) {
            document.cookie = `${encodeURIComponent(this.perPageCookieName)}=${encodeURIComponent(`${this.preferenceCookieScope}:${event.target.value}`)}; Max-Age=31536000; Path=/; SameSite=Lax`;
        }

        if (form?.requestSubmit) {
            form.requestSubmit();
            return;
        }

        form?.submit();
    },

    toggleVisibleRows(event) {
        const checked = event.target.checked;
        const visibleIds = this.visibleRowIds();

        this.lastSelectedRowId = null;

        if (checked && this.hasVirtualBulkActions()) {
            this.selectionMode = 'all';
            this.selectedRows = [];
            this.excludedRows = [];
            return;
        }

        if (checked) {
            this.selectedRows = Array.from(new Set([...this.selectedRows, ...visibleIds]));
            return;
        }

        if (this.selectionMode === 'all') {
            this.clearSelection();
        } else {
            this.selectedRows = this.selectedRows.filter((id) => !visibleIds.includes(id));
        }
    },

    visibleRowIds() {
        const rows = document.getElementById(this.rowsId);

        return rows
            ? Array.from(rows.querySelectorAll('.row-checkbox')).map((checkbox) => String(checkbox.value))
            : [];
    },

    rowRangeIds(anchorId, rowId) {
        const visibleIds = this.visibleRowIds();
        const anchorIndex = visibleIds.indexOf(String(anchorId));
        const rowIndex = visibleIds.indexOf(String(rowId));

        if (anchorIndex === -1 || rowIndex === -1) {
            return [];
        }

        const start = Math.min(anchorIndex, rowIndex);
        const end = Math.max(anchorIndex, rowIndex);

        return visibleIds.slice(start, end + 1);
    },

    isRowSelected(id) {
        const rowId = String(id);

        if (this.selectionMode === 'all') {
            return !this.excludedRows.includes(rowId);
        }

        return this.selectedRows.includes(rowId);
    },

    toggleRow(id, checked, event = null) {
        const rowId = String(id);
        const rangeIds = event?.shiftKey && this.lastSelectedRowId
            ? this.rowRangeIds(this.lastSelectedRowId, rowId)
            : [];
        const rowIds = rangeIds.length > 0 ? rangeIds : [rowId];

        if (this.selectionMode === 'all') {
            this.excludedRows = checked
                ? this.excludedRows.filter((excludedId) => !rowIds.includes(excludedId))
                : Array.from(new Set([...this.excludedRows, ...rowIds]));

            if (this.selectionCount() === 0) {
                this.clearSelection();
            }

            this.lastSelectedRowId = rowId;

            return;
        }

        this.selectedRows = checked
            ? Array.from(new Set([...this.selectedRows, ...rowIds]))
            : this.selectedRows.filter((selectedId) => !rowIds.includes(selectedId));

        this.lastSelectedRowId = rowId;
    },

    selectionCount() {
        if (this.selectionMode === 'all') {
            return Math.max(this.totalResults - this.excludedRows.length, 0);
        }

        return this.selectedRows.length;
    },

    selectionCountText() {
        return this.formatNumber(this.selectionCount());
    },

    hasVirtualBulkActions() {
        return Boolean(this.bulkEmailUrl || this.bulkExportUrl || this.bulkApplyTagUrl || this.bulkCampaignUrl || this.bulkRecruiterUrl || this.bulkStageUrl || this.bulkDeactivateUrl || this.bulkRemoveUrl || this.bulkBroadcastUrl);
    },

    syncBulkCheckbox() {
        const visibleIds = this.visibleRowIds();
        const selectedVisibleCount = visibleIds.filter((id) => this.isRowSelected(id)).length;
        const bulkCheckbox = this.$root.querySelector('.bulk-select-checkbox');

        if (!bulkCheckbox) {
            return;
        }

        bulkCheckbox.checked = visibleIds.length > 0 && selectedVisibleCount === visibleIds.length;
        bulkCheckbox.indeterminate = selectedVisibleCount > 0 && selectedVisibleCount < visibleIds.length;
    },

    clearSelection() {
        this.selectedRows = [];
        this.excludedRows = [];
        this.lastSelectedRowId = null;
        this.selectionMode = 'explicit';
        this.bulkActionsOpen = false;
        this.bulkTagOpen = false;
        this.bulkCampaignOpen = false;
        this.bulkRecruiterOpen = false;
        this.bulkStageOpen = false;
        this.bulkDeactivateOpen = false;
        this.exportModalOpen = false;
        this.selectedExportColumns = [];
        this.bulkCopyMessage = '';
        this.syncBulkCheckbox();
    },

    async copySelectedEmails() {
        this.bulkActionsOpen = false;

        if (this.selectionMode === 'all' && this.bulkEmailUrl) {
            await this.copyFilteredEmails();
            return;
        }

        const rows = Array.from(this.$root.querySelectorAll('[data-row-id]'));
        const emails = this.selectedRows
            .map((id) => rows.find((row) => row.dataset.rowId === id)?.dataset.email)
            .filter((email) => email && email.includes('@'));

        if (emails.length === 0) {
            this.showBulkCopyMessage('No emails to copy');
            return;
        }

        try {
            await navigator.clipboard.writeText(emails.join(', '));
            this.showBulkCopyMessage(`${emails.length} ${emails.length === 1 ? 'email' : 'emails'} copied`);
        } catch {
            this.showBulkCopyMessage('Unable to copy emails');
        }
    },

    async copyFilteredEmails() {
        const requestUrl = new URL(this.bulkEmailUrl, window.location.origin);

        Object.entries(this.bulkFilters ?? {}).forEach(([key, value]) => this.appendFilterParam(requestUrl, key, value));

        this.excludedRows.forEach((id) => {
            requestUrl.searchParams.append('exclude_ids[]', id);
        });

        try {
            const response = await fetch(requestUrl.toString(), {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                throw new Error('Bulk email request failed');
            }

            const payload = await response.json();
            const emails = payload.emails ?? [];

            if (emails.length === 0) {
                this.showBulkCopyMessage('No emails to copy');
                return;
            }

            await navigator.clipboard.writeText(emails.join(', '));
            this.showBulkCopyMessage(`${this.formatNumber(emails.length)} ${emails.length === 1 ? 'email' : 'emails'} copied`);
        } catch {
            this.showBulkCopyMessage('Unable to copy emails');
        }
    },

    exportSelectedCsv() {
        this.openExportModal();
    },

    openExportModal() {
        this.bulkActionsOpen = false;

        if (!this.bulkExportUrl || this.selectionCount() === 0) {
            return;
        }

        this.selectedExportColumns = this.defaultExportColumns();
        this.exportModalOpen = true;
    },

    closeExportModal() {
        this.exportModalOpen = false;
    },

    defaultExportColumns() {
        const availableColumns = this.exportColumnKeys();
        const defaults = (this.visibleColumns ?? [])
            .filter((column) => availableColumns.includes(column));

        return defaults.length > 0 ? defaults : availableColumns.slice(0, 1);
    },

    exportColumnKeys() {
        return Object.values(this.exportColumns ?? {})
            .flatMap((columns) => Object.keys(columns ?? {}));
    },

    resetExportColumnsToVisible() {
        this.selectedExportColumns = this.defaultExportColumns();
    },

    selectAllExportColumns() {
        this.selectedExportColumns = this.exportColumnKeys();
    },

    submitExportCsv() {
        this.bulkActionsOpen = false;

        if (!this.bulkExportUrl || this.selectionCount() === 0 || this.selectedExportColumns.length === 0) {
            return;
        }

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = this.bulkExportUrl;
        form.className = 'hidden';

        const token = document.querySelector('meta[name="csrf-token"]')?.content;

        if (token) {
            this.appendHiddenInput(form, '_token', token);
        }

        this.appendHiddenInput(form, 'selection_mode', this.selectionMode);
        this.selectedExportColumns.forEach((column) => this.appendHiddenInput(form, 'export_columns[]', column));

        if (this.selectionMode === 'all') {
            Object.entries(this.bulkFilters ?? {}).forEach(([key, value]) => this.appendFilterInput(form, key, value));

            this.excludedRows.forEach((id) => this.appendHiddenInput(form, 'exclude_ids[]', id));
        } else {
            this.selectedRows.forEach((id) => this.appendHiddenInput(form, 'ids[]', id));
        }

        document.body.appendChild(form);
        form.submit();
        form.remove();
        this.closeExportModal();
    },

    submitBulkApplyTag(tagId) {
        this.bulkActionsOpen = false;
        this.bulkTagOpen = false;

        if (!this.bulkApplyTagUrl || this.selectionCount() === 0 || !tagId) {
            return;
        }

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = this.bulkApplyTagUrl;
        form.className = 'hidden';

        const token = document.querySelector('meta[name="csrf-token"]')?.content;

        if (token) {
            this.appendHiddenInput(form, '_token', token);
        }

        this.appendHiddenInput(form, 'selection_mode', this.selectionMode);
        this.appendHiddenInput(form, 'bulk_tag_id', tagId);

        if (this.selectionMode === 'all') {
            Object.entries(this.bulkFilters ?? {}).forEach(([key, value]) => this.appendFilterInput(form, key, value));

            this.excludedRows.forEach((id) => this.appendHiddenInput(form, 'exclude_ids[]', id));
        } else {
            this.selectedRows.forEach((id) => this.appendHiddenInput(form, 'ids[]', id));
        }

        document.body.appendChild(form);
        form.submit();
        form.remove();
    },

    submitBulkBroadcast() {
        this.bulkActionsOpen = false;

        if (!this.bulkBroadcastUrl || this.selectionCount() === 0) {
            return;
        }

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = this.bulkBroadcastUrl;
        form.className = 'hidden';

        const token = document.querySelector('meta[name="csrf-token"]')?.content;

        if (token) {
            this.appendHiddenInput(form, '_token', token);
        }

        this.appendHiddenInput(form, 'selection_mode', this.selectionMode);

        if (this.selectionMode === 'all') {
            Object.entries(this.bulkFilters ?? {}).forEach(([key, value]) => this.appendFilterInput(form, key, value));
            (this.bulkFilterLabels ?? []).forEach((label) => this.appendHiddenInput(form, 'filter_labels[]', label));

            this.excludedRows.forEach((id) => this.appendHiddenInput(form, 'exclude_ids[]', id));
        } else {
            this.selectedRows.forEach((id) => this.appendHiddenInput(form, 'ids[]', id));
        }

        document.body.appendChild(form);
        form.submit();
        form.remove();
    },

    submitBulkCampaign(campaignId, stageId, callerId = '') {
        this.bulkActionsOpen = false;
        this.bulkCampaignOpen = false;

        if (!this.bulkCampaignUrl || this.selectionCount() === 0 || !campaignId || !stageId) {
            return;
        }

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = this.bulkCampaignUrl;
        form.className = 'hidden';
        const token = document.querySelector('meta[name="csrf-token"]')?.content;

        if (token) {
            this.appendHiddenInput(form, '_token', token);
        }

        this.appendHiddenInput(form, 'selection_mode', this.selectionMode);
        this.appendHiddenInput(form, 'campaign_id', campaignId);
        this.appendHiddenInput(form, 'campaign_stage_id', stageId);
        this.appendHiddenInput(form, 'campaign_caller_id', callerId || '');

        if (this.selectionMode === 'all') {
            Object.entries(this.bulkFilters ?? {}).forEach(([key, value]) => this.appendFilterInput(form, key, value));
            this.excludedRows.forEach((id) => this.appendHiddenInput(form, 'exclude_ids[]', id));
        } else {
            this.selectedRows.forEach((id) => this.appendHiddenInput(form, 'ids[]', id));
        }

        document.body.appendChild(form);
        form.submit();
        form.remove();
    },

    submitBulkRecruiter(recruiterId) {
        this.bulkActionsOpen = false;
        this.bulkRecruiterOpen = false;

        if (!this.bulkRecruiterUrl || this.selectionCount() === 0) {
            return;
        }

        const normalizedRecruiterId = recruiterId === '__unassigned' || recruiterId === null || recruiterId === undefined ? '' : String(recruiterId);

        if (normalizedRecruiterId === '' && !window.confirm(`Mark selected ${this.bulkRecordLabel} as unassigned?`)) {
            return;
        }

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = this.bulkRecruiterUrl;
        form.className = 'hidden';

        const token = document.querySelector('meta[name="csrf-token"]')?.content;

        if (token) {
            this.appendHiddenInput(form, '_token', token);
        }

        this.appendHiddenInput(form, 'selection_mode', this.selectionMode);
        this.appendHiddenInput(form, 'bulk_recruiter_id', normalizedRecruiterId);

        if (this.selectionMode === 'all') {
            Object.entries(this.bulkFilters ?? {}).forEach(([key, value]) => this.appendFilterInput(form, key, value));

            this.excludedRows.forEach((id) => this.appendHiddenInput(form, 'exclude_ids[]', id));
        } else {
            this.selectedRows.forEach((id) => this.appendHiddenInput(form, 'ids[]', id));
        }

        document.body.appendChild(form);
        form.submit();
        form.remove();
    },

    submitBulkStage(stage) {
        this.bulkActionsOpen = false;
        this.bulkStageOpen = false;

        if (!this.bulkStageUrl || this.selectionCount() === 0 || !stage) {
            return;
        }

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = this.bulkStageUrl;
        form.className = 'hidden';

        const token = document.querySelector('meta[name="csrf-token"]')?.content;

        if (token) {
            this.appendHiddenInput(form, '_token', token);
        }

        this.appendHiddenInput(form, 'selection_mode', this.selectionMode);
        this.appendHiddenInput(form, 'bulk_stage', stage);

        if (this.selectionMode === 'all') {
            Object.entries(this.bulkFilters ?? {}).forEach(([key, value]) => this.appendFilterInput(form, key, value));

            this.excludedRows.forEach((id) => this.appendHiddenInput(form, 'exclude_ids[]', id));
        } else {
            this.selectedRows.forEach((id) => this.appendHiddenInput(form, 'ids[]', id));
        }

        document.body.appendChild(form);
        form.submit();
        form.remove();
    },

    submitBulkDeactivate(reason) {
        this.bulkActionsOpen = false;
        this.bulkDeactivateOpen = false;

        if (!this.bulkDeactivateUrl || this.selectionCount() === 0 || !reason) {
            return;
        }

        if (reason === 'delete_recruiting_profile' && !window.confirm('This will permanently delete the selected recruiting profiles and their recruiting details. Continue?')) {
            return;
        }

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = this.bulkDeactivateUrl;
        form.className = 'hidden';

        const token = document.querySelector('meta[name="csrf-token"]')?.content;

        if (token) {
            this.appendHiddenInput(form, '_token', token);
        }

        this.appendHiddenInput(form, 'selection_mode', this.selectionMode);
        this.appendHiddenInput(form, 'inactive_reason', reason);

        if (this.selectionMode === 'all') {
            Object.entries(this.bulkFilters ?? {}).forEach(([key, value]) => this.appendFilterInput(form, key, value));

            this.excludedRows.forEach((id) => this.appendHiddenInput(form, 'exclude_ids[]', id));
        } else {
            this.selectedRows.forEach((id) => this.appendHiddenInput(form, 'ids[]', id));
        }

        document.body.appendChild(form);
        form.submit();
        form.remove();
    },

    submitBulkRemove() {
        this.bulkActionsOpen = false;

        if (!this.bulkRemoveUrl || this.selectionCount() === 0) {
            return;
        }

        if (!window.confirm(`Permanently remove ${this.selectionCountText()} selected ${this.bulkRecordLabel} from this campaign? This cannot be undone.`)) {
            return;
        }

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = this.bulkRemoveUrl;
        form.className = 'hidden';

        const token = document.querySelector('meta[name="csrf-token"]')?.content;

        if (token) {
            this.appendHiddenInput(form, '_token', token);
        }

        this.appendHiddenInput(form, 'selection_mode', this.selectionMode);

        if (this.selectionMode === 'all') {
            Object.entries(this.bulkFilters ?? {}).forEach(([key, value]) => this.appendFilterInput(form, key, value));

            this.excludedRows.forEach((id) => this.appendHiddenInput(form, 'exclude_ids[]', id));
        } else {
            this.selectedRows.forEach((id) => this.appendHiddenInput(form, 'ids[]', id));
        }

        document.body.appendChild(form);
        form.submit();
        form.remove();
    },

    appendHiddenInput(form, name, value) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
    },

    appendFilterParam(url, key, value) {
        if (Array.isArray(value)) {
            value.forEach((item) => this.appendFilterParam(url, `${key}[]`, item));
            return;
        }

        if (value !== null && value !== undefined && value !== '') {
            url.searchParams.append(key, value);
        }
    },

    appendFilterInput(form, key, value) {
        if (Array.isArray(value)) {
            value.forEach((item) => this.appendFilterInput(form, `${key}[]`, item));
            return;
        }

        if (value !== null && value !== undefined && value !== '') {
            this.appendHiddenInput(form, key, value);
        }
    },

    showBulkCopyMessage(message) {
        this.bulkCopyMessage = message;

        if (this.bulkCopyMessageTimeout) {
            clearTimeout(this.bulkCopyMessageTimeout);
        }

        this.bulkCopyMessageTimeout = setTimeout(() => {
            this.bulkCopyMessage = '';
            this.bulkCopyMessageTimeout = null;
        }, 2200);
    },

}));

Alpine.start();
