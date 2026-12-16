<div class="cms-shell h-screen w-full relative overflow-hidden selection:bg-accent-subtle selection:text-accent-text">
<div
    data-pilot-editor
    wire:ignore.self
    wire:key="editor-workspace-{{ $content->id }}"
    x-data="{
        rightPanelTab: @js((string) $rightPanelTab),
        savedJustNow: @entangle('savedJustNow'),
        blockLibraryOpen: @entangle('blockLibraryOpen'),
        selectedBlockId: @entangle('selectedBlockId'),
        canvasMode: @js($canvasMode),
        localEdits: {},
        localQueue: null,
        localConflictDetails: null,
        localSaving: false,
        localSaveError: '',
        localConflict: false,
        localSavedAt: @js($lastSavedAt?->toISOString()),
        blockAnnouncement: '',
        localPreviewValues: {},
        previewFrameRequestedAt: [performance.now(), 0],
        previewFrameLoaded: [false, false],
        previewDocumentReady: [false, false],
        previewFrameReady: [false, false],
        previewMediaIncomplete: [false, false],
        previewBridgeReady: [false, false],
        previewReady: false,
        previewError: false,
        previewLoadTimer: null,
        previewDevice: 'desktop',
        previewTargetOrigins: @js($this->previewTargetOrigins),
        previewFrameSources: [@js($this->previewFrameUrl), 'about:blank'],
        /* ─────────────────────────────────────────────────────────
         * PREVIEW UPDATE STORYBOARD
         *
         *    0ms   refreshed preview loads invisibly behind current frame
         *   48ms   browser gets two paint frames to render the new document
         *  268ms   crossfade completes; refreshed frame becomes interactive
         * ───────────────────────────────────────────────────────── */
        previewMotion: {
            paintSettle: 48,
            crossfade: 220,
            selectionSettle: 200,
            focusInset: 48,
        },
        previewFocusTimer: null,
        previewClickedBlockId: null,
        previewSwapStage: 0,
        activePreviewFrameIndex: 0,
        previewFrameLoadingIndex: null,
        previewSwapTimer: null,
        previewRefreshTimer: null,
        previewPatchSequence: 0,
        pendingPreviewPatches: {},
        pendingPreviewUrl: null,
        pendingPreviewScroll: null,
        previewScrollPositions: [null, null],
        saveState: @entangle('saveState'),
        conflictMessage: @entangle('conflictMessage'),
        drawerOpen: @entangle('drawerOpen'),
        leftSidebarCollapsed: @entangle('leftSidebarCollapsed'),
        contentSearch: '',
        expandedFolderIds: @if($content->parent_id) [{{ (int) $content->parent_id }}] @else [] @endif,
        pendingDeleteBlockId: null,
        panelsBeforeCollapse: null,
        compactWorkspace: false,
        get inspectorOpen() {
            return this.drawerOpen;
        },
        set inspectorOpen(value) {
            this.drawerOpen = value;
        },
        get leftCollapsed() {
            return this.leftSidebarCollapsed;
        },
        set leftCollapsed(value) {
            this.leftSidebarCollapsed = value;
        },
        isFolderExpanded(folderId) {
            return this.contentSearch.trim() !== '' || this.expandedFolderIds.includes(Number(folderId));
        },
        toggleFolder(folderId) {
            const id = Number(folderId);

            if (this.expandedFolderIds.includes(id)) {
                this.expandedFolderIds = this.expandedFolderIds.filter((expandedId) => expandedId !== id);
            } else {
                this.expandedFolderIds.push(id);
            }
        },
        contentNameMatches(name) {
            return String(name).toLocaleLowerCase().includes(this.contentSearch.trim().toLocaleLowerCase());
        },
        folderMatches(name, childNames) {
            return this.contentSearch.trim() === ''
                || this.contentNameMatches(name)
                || childNames.some((childName) => this.contentNameMatches(childName));
        },
        applyWorkspaceWidth() {
            this.compactWorkspace = window.matchMedia('(max-width: 1499px)').matches;

            if (this.compactWorkspace && this.drawerOpen && ! this.leftSidebarCollapsed) {
                this.leftSidebarCollapsed = true;
            }
        },
        openPages() {
            this.leftSidebarCollapsed = false;

            if (this.compactWorkspace) {
                this.closeInspector();
            }
        },
        openInspector() {
            this.drawerOpen = true;

            if (this.compactWorkspace) {
                this.leftSidebarCollapsed = true;
            }
        },
        closeInspector() {
            window.dispatchEvent(new CustomEvent('pilot-close-expanded-richtext', {
                detail: { restoreFocus: false },
            }));
            this.drawerOpen = false;
        },
        requestBlockDeletion(blockId) {
            this.pendingDeleteBlockId = Number(blockId);
        },
        cancelBlockDeletion() {
            this.pendingDeleteBlockId = null;
        },
        confirmBlockDeletion() {
            const blockId = this.pendingDeleteBlockId;

            this.pendingDeleteBlockId = null;

            if (blockId) {
                $wire.call('deleteBlock', blockId);
            }
        },
        togglePanels() {
            if (this.leftSidebarCollapsed && ! this.drawerOpen) {
                const previous = this.panelsBeforeCollapse ?? { pagesOpen: true, inspectorOpen: true };

                this.leftSidebarCollapsed = ! previous.pagesOpen;
                this.drawerOpen = previous.inspectorOpen;
                this.panelsBeforeCollapse = null;

                return;
            }

            this.panelsBeforeCollapse = {
                pagesOpen: ! this.leftSidebarCollapsed,
                inspectorOpen: this.drawerOpen,
            };
            this.leftSidebarCollapsed = true;
            this.closeInspector();
        },
        setPreviewDevice(device) {
            const start = performance.now();
            this.capturePreviewScroll();
            this.previewDevice = device;
            this.$nextTick(() => {
                this.restorePreviewScroll();
                requestAnimationFrame(() => window.PilotEditorMetrics?.record('device-change', start));
            });
        },
        previewWidth() {
            const desktopWidth = ! this.drawerOpen && this.leftSidebarCollapsed
                ? 'min(100%, 1600px)'
                : 'min(100%, 1280px)';

            return {
                desktop: desktopWidth,
                tablet: '768px',
                mobile: '390px'
            }[this.previewDevice];
        },
        activePreviewFrame() {
            return this.activePreviewFrameIndex === 0
                ? this.$refs.previewFramePrimary
                : this.$refs.previewFrameSecondary;
        },
        previewFrameOrigin() {
            try {
                return new URL(this.activePreviewFrame()?.src || window.location.href).origin;
            } catch (error) {
                return '*';
            }
        },
        postToPreview(message) {
            const frame = this.activePreviewFrame();

            if (! frame?.contentWindow) {
                return;
            }

            frame.contentWindow.postMessage(message, this.previewFrameOrigin());
        },
        applyPreviewSelectionDirectly() {
            const frame = this.activePreviewFrame();

            try {
                const doc = frame?.contentDocument;

                if (! doc) {
                    return;
                }

                doc.querySelectorAll('[data-pilot-selected=true]').forEach((element) => {
                    if (Number(element.dataset.pilotBlockId) !== Number(this.selectedBlockId)) {
                        element.removeAttribute('data-pilot-selected');
                    }
                });

                if (! this.selectedBlockId) {
                    return;
                }

                const selected = doc.querySelector(`[data-pilot-editable=block][data-pilot-block-id='${Number(this.selectedBlockId)}']`);

                if (selected) {
                    selected.setAttribute('data-pilot-selected', 'true');
                }
            } catch (error) {
                // Cross-origin preview targets are handled by the postMessage bridge.
            }
        },
        syncPreviewEditorMode() {
            this.postToPreview({
                type: 'pilot-preview-editor-mode',
                inContextPanel: false,
            });
        },
        syncPreviewWorkspace() {
            this.syncPreviewEditorMode();
            window.setTimeout(() => this.syncPreviewEditorMode(), 100);
            window.setTimeout(() => this.syncPreviewEditorMode(), 500);
        },
        postPreviewSelection() {
            this.postToPreview({
                type: 'pilot-preview-sync-selected-block',
                blockId: this.selectedBlockId ? Number(this.selectedBlockId) : null,
            });
            this.applyPreviewSelectionDirectly();
        },
        syncPreviewSelection() {
            this.syncPreviewWorkspace();
            this.postPreviewSelection();
            window.setTimeout(() => this.postPreviewSelection(), 100);
            window.setTimeout(() => this.postPreviewSelection(), 500);
        },
        refreshPreviewFrame(url) {
            if (! url || this.previewFrameSources[this.activePreviewFrameIndex] === url) {
                return;
            }

            this.capturePreviewScroll();
            const loadingIndex = this.activePreviewFrameIndex === 0 ? 1 : 0;

            this.previewSwapStage = 1;
            this.previewFrameLoadingIndex = loadingIndex;
            this.previewFrameLoaded[loadingIndex] = false;
            this.previewDocumentReady[loadingIndex] = false;
            this.previewFrameReady[loadingIndex] = false;
            this.previewMediaIncomplete[loadingIndex] = false;
            this.previewBridgeReady[loadingIndex] = false;
            this.previewFrameRequestedAt[loadingIndex] = performance.now();
            this.previewFrameSources[loadingIndex] = url;
            this.armPreviewTimeout();
        },
        markPreviewFrameLoaded(index) {
            if (this.previewFrameSources[index] === 'about:blank') return;
            const frame = index === 0 ? this.$refs.previewFramePrimary : this.$refs.previewFrameSecondary;
            try {
                if (frame?.contentDocument?.URL === 'about:blank') return;
            } catch (error) {
                // A cross-origin document is still a valid page preview.
            }
            this.previewFrameLoaded[index] = true;
            this.previewDocumentReady[index] = true;
            this.handlePreviewFrameLoad(index);
        },
        acceptPreviewDocument(index, mediaIncomplete = false) {
            this.previewDocumentReady[index] = true;
            this.previewBridgeReady[index] = true;
            this.previewMediaIncomplete[index] = Boolean(mediaIncomplete);
            this.handlePreviewFrameLoad(index);
        },
        handlePreviewFrameLoad(index) {
            if (this.previewFrameSources[index] === 'about:blank') return;
            if (this.previewFrameLoadingIndex !== null &amp;&amp; this.previewFrameLoadingIndex !== index) return;
            if (this.previewFrameReady[index]) return;
            this.previewFrameReady[index] = true;
            window.PilotEditorMetrics?.record('preview-ready', this.previewFrameRequestedAt[index]);
            clearTimeout(this.previewLoadTimer);
            this.previewError = false;
            this.previewReady = true;
            if (this.previewFrameLoadingIndex === index) {
                // Restore the incoming document before it becomes visible.
                this.restorePreviewScroll(index);
                window.requestAnimationFrame(() => {
                    window.requestAnimationFrame(() => {
                        window.setTimeout(() => {
                            if (this.previewFrameLoadingIndex !== index) {
                                return;
                            }

                            this.previewSwapStage = 2;
                            this.activePreviewFrameIndex = index;
                            this.replayLocalPreview();
                            this.previewFrameLoadingIndex = null;
                            window.clearTimeout(this.previewSwapTimer);
                            this.previewSwapTimer = window.setTimeout(() => {
                                this.previewSwapStage = 0;
                            }, this.previewMotion.crossfade);

                            this.$nextTick(() => {
                                this.syncPreviewSelection();
                            });
                        }, this.previewMotion.paintSettle);
                    });
                });

                return;
            }

            if (this.activePreviewFrameIndex !== index) {
                return;
            }

            this.replayLocalPreview();
            this.$nextTick(() => {
                this.restorePreviewScroll();
                this.syncPreviewSelection();
            });
        },
        queuePreviewFrameRefresh(url) {
            if (! url) {
                return;
            }

            this.pendingPreviewUrl = url;
            clearTimeout(this.previewRefreshTimer);

            if (this.canvasMode !== 'preview') {
                return;
            }

            this.previewRefreshTimer = setTimeout(() => {
                this.refreshPreviewFrame(this.pendingPreviewUrl);
                this.pendingPreviewUrl = null;
            }, 700);
        },
        applyPreviewFieldPatch(event) {
            const payload = Array.isArray(event) ? event[0] : event;
            const patchId = ++this.previewPatchSequence;
            const fallbackUrl = payload?.fallbackUrl;
            const timer = window.setTimeout(() => {
                this.finishPreviewFieldPatch(patchId, false);
            }, 350);

            this.pendingPreviewPatches[patchId] = { fallbackUrl, timer, started: performance.now() };
            this.postToPreview({
                type: 'pilot-preview-field-patch',
                patchId,
                blockId: Number(payload?.blockId),
                fieldKey: payload?.fieldKey,
                value: payload?.value ?? '',
            });
        },
        finishPreviewFieldPatch(patchId, patched) {
            const pending = this.pendingPreviewPatches[patchId];

            if (! pending) {
                return;
            }

            if (patched) window.PilotEditorMetrics?.record('edit-to-preview', pending.started);
            window.clearTimeout(pending.timer);
            delete this.pendingPreviewPatches[patchId];

            if (! patched && pending.fallbackUrl) {
                this.queuePreviewFrameRefresh(pending.fallbackUrl);
            }
        },
        previewScrollPosition() {
            const frame = this.activePreviewFrame();

            try {
                const frameWindow = frame?.contentWindow;
                const doc = frame?.contentDocument;

                if (! frameWindow || ! doc) {
                    return this.previewScrollPositions[this.activePreviewFrameIndex];
                }

                return {
                    x: frameWindow.scrollX ?? doc.documentElement?.scrollLeft ?? doc.body?.scrollLeft ?? 0,
                    y: frameWindow.scrollY ?? doc.documentElement?.scrollTop ?? doc.body?.scrollTop ?? 0,
                };
            } catch (error) {
                return this.previewScrollPositions[this.activePreviewFrameIndex];
            }
        },
        capturePreviewScroll() {
            this.pendingPreviewScroll = this.previewScrollPosition();
        },
        requestPreviewFocus() {
            window.clearTimeout(this.previewFocusTimer);
            this.previewFocusTimer = window.setTimeout(() => {
                this.scrollPreviewBlockIntoView();
            }, this.previewMotion.selectionSettle);
        },
        scrollPreviewBlockIntoView(blockId = this.selectedBlockId) {
            const targetBlockId = blockId ? Number(blockId) : null;

            if (! targetBlockId || this.canvasMode !== 'preview') {
                return false;
            }

            // A block clicked in the preview is already where the user expects it.
            if (targetBlockId === this.previewClickedBlockId) {
                return true;
            }

            const frame = this.activePreviewFrame();

            try {
                const doc = frame?.contentDocument;
                const block = doc?.querySelector(`[data-pilot-editable=block][data-pilot-block-id='${targetBlockId}']`);

                if (block) {
                    const frameWindow = frame.contentWindow;
                    const bounds = block.getBoundingClientRect();
                    const inset = Math.min(this.previewMotion.focusInset, frameWindow.innerHeight / 4);
                    const bottom = frameWindow.innerHeight - inset;
                    const visible = Math.min(bounds.bottom, bottom) - Math.max(bounds.top, inset);
                    const comfortablyVisible = Math.min(bounds.height, bottom - inset);
                    const oversized = bounds.height > bottom - inset;

                    if ((bounds.top >= inset && bounds.bottom <= bottom)
                        || (oversized && visible >= comfortablyVisible / 2)) {
                        return true;
                    }

                    const delta = bounds.top < inset || oversized
                        ? bounds.top - inset
                        : bounds.bottom - bottom;
                    frameWindow.scrollTo({
                        top: Math.max(0, frameWindow.scrollY + delta),
                        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
                    });

                    return true;
                }
            } catch (error) {
                // Cross-origin preview targets use the postMessage bridge below.
            }

            this.postToPreview({ type: 'pilot-preview-scroll-to-block', blockId: targetBlockId });

            return false;
        },
        restorePreviewScroll(index = this.activePreviewFrameIndex) {
            const position = this.pendingPreviewScroll;
            const frame = index === 0 ? this.$refs.previewFramePrimary : this.$refs.previewFrameSecondary;

            this.pendingPreviewScroll = null;

            if (! position) {
                return;
            }

            try {
                if (frame?.contentDocument) {
                    frame.contentWindow.scrollTo({ left: position.x, top: position.y, behavior: 'instant' });

                    return;
                }
            } catch (error) {
                // Restore cross-origin frames through their bridge before the crossfade.
            }

            frame?.contentWindow?.postMessage({
                type: 'pilot-preview-restore-scroll',
                position: { x: Number(position.x), y: Number(position.y) },
            }, new URL(frame.src, window.location.href).origin);
        },
        editLocalField(payload) {
            this.localPreviewValues[`${payload.blockId}:${payload.fieldKey}`] = { ...payload, started: performance.now() };
            this.localQueue.edit(payload);
            this.applyPreviewFieldPatch(payload);
        },
        flushLocalEdits() { return this.localQueue.flush(); },
        retryLocalSave() { return this.localQueue.flush(); },
        resolveLocalConflict(keepMine) {
            const conflict = this.localQueue.conflict;
            if (!keepMine &amp;&amp; conflict) {
                const value = typeof conflict.current === 'object' ? Object.values(conflict.current ?? {})[0] ?? '' : conflict.current;
                this.localPreviewValues[conflict.key] = { ...conflict.edit, value, started: performance.now() };
                this.applyPreviewFieldPatch({ ...conflict.edit, value });
                this.$dispatch('pilot-field-resolved', { ...conflict.edit, value });
            }
            return this.localQueue.resolveConflict(keepMine);
        },
        previewTimedOut() {
            const index = this.previewFrameLoadingIndex ?? this.activePreviewFrameIndex;
            if (this.previewDocumentReady[index] || this.previewFrameLoaded[index] || this.previewBridgeReady[index]) {
                this.acceptPreviewDocument(index, true);
                return;
            }
            this.previewError = true;
            this.previewSwapStage = 0;
        },
        retryPreview() {
            this.previewError = false;
            this.previewFrameLoadingIndex = null;
            this.refreshPreviewFrame(@js($this->previewFrameUrl) + '&retry=' + Date.now());
        },
        armPreviewTimeout() {
            clearTimeout(this.previewLoadTimer);
            this.previewLoadTimer = setTimeout(() => this.previewTimedOut(), 15000);
        },
        replayLocalPreview() {
            Object.entries(this.localPreviewValues).filter(([key, edit]) => this.localEdits[key] || edit.started >= this.previewFrameRequestedAt[this.activePreviewFrameIndex]).forEach(([, edit]) => this.applyPreviewFieldPatch(edit));
        },
        saveLabel() {
            if (this.localSaveError) return this.localConflict ? 'Save conflict' : 'Save failed';
            if (this.localSaving) return 'Saving draft…';
            if (Object.keys(this.localEdits).length) return 'Unsaved edits';
            if (this.conflictMessage) {
                return 'Changed elsewhere';
            }

            if (this.saveState === 'saving') {
                return 'Saving...';
            }

            return this.localSavedAt ? 'Draft saved at ' + new Date(this.localSavedAt).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }) : 'Draft saved';
        },
        init() {
            const listen = (target, type, handler) => {
                target.addEventListener(type, handler);
                this.editorCleanups ??= [];
                this.editorCleanups.push(() => target.removeEventListener(type, handler));
            };
            this.localQueue = new window.PilotEditorDraftQueue({
                save: async (edit) => {
                    const start = performance.now();
                    const result = await this.$wire.call('saveLocalBlockField', Number(edit.blockId), edit.fieldKey, edit.value, edit.original);
                    window.PilotEditorMetrics?.record('save-complete', start);
                    return result;
                },
                changed: (queue) => {
                    this.localEdits = { ...queue.pending };
                    this.localSaving = queue.saving;
                    this.localSaveError = queue.error;
                    this.localConflict = Boolean(queue.conflict);
                    this.localConflictDetails = queue.conflict;
                    this.localSavedAt = queue.savedAt ?? this.localSavedAt;
                    this.$wire.$set('hasLocalEdits', Object.keys(queue.pending).length > 0, false);
                },
            });
            this.armPreviewTimeout();
            listen(window, 'online' , () => this.retryLocalSave());
            listen(window, 'beforeunload', (event) => {
                if (Object.keys(this.localEdits).length) { event.preventDefault(); event.returnValue = ''; }
            });
            listen(document, 'livewire:navigate', (event) => {
                if (Object.keys(this.localEdits).length && ! confirm('Unsaved edits remain in this tab. Leave without saving them?')) event.preventDefault();
            });
            $wire.on('block-position-announced', (event) => { this.blockAnnouncement = event.message; });
            this.applyWorkspaceWidth();
            listen(window, 'resize', () => this.applyWorkspaceWidth());

            $wire.on('saved', () => {
                this.localSavedAt = new Date().toISOString();
                this.savedJustNow = true;
                setTimeout(() => { this.savedJustNow = false; }, 2000);
            });

            $wire.on('preview-frame-refresh', (event) => {
                const payload = Array.isArray(event) ? event[0] : event;

                this.queuePreviewFrameRefresh(payload?.url);
            });

            $wire.on('preview-field-patch', (event) => {
                const payload = Array.isArray(event) ? event[0] : event;
                if (this.localEdits[`${payload.blockId}:${payload.fieldKey}`]) return;
                this.applyPreviewFieldPatch(event);
            });

            $wire.on('preview-selection-sync', (event) => {
                const payload = Array.isArray(event) ? event[0] : event;

                this.selectedBlockId = payload?.blockId ? Number(payload.blockId) : null;
                this.syncPreviewSelection();
                this.requestPreviewFocus();
            });

            this.$watch('selectedBlockId', () => {
                this.rightPanelTab = 'content';

                if (Number(this.selectedBlockId) !== this.previewClickedBlockId) {
                    this.previewClickedBlockId = null;
                }

                if (this.selectedBlockId) {
                    this.openInspector();
                }

                this.$nextTick(() => {
                    this.syncPreviewSelection();
                    this.requestPreviewFocus();
                });
            });

            this.$watch('canvasMode', (mode) => {
                if (mode === 'compose') {
                    this.flushLocalEdits().then(() => this.$wire.$refresh());
                }
                if (mode === 'preview' && this.pendingPreviewUrl) {
                    this.queuePreviewFrameRefresh(this.pendingPreviewUrl);
                }
            });

            this.$nextTick(() => {
                this.syncPreviewSelection();
                this.requestPreviewFocus();
            });

            listen(window, 'message', (event) => {
                const allowedOrigins = [window.location.origin, ...this.previewTargetOrigins];

                if (! allowedOrigins.includes(event.origin) || ! [this.$refs.previewFramePrimary?.contentWindow, this.$refs.previewFrameSecondary?.contentWindow].includes(event.source)) {
                    return;
                }

                if (event.data?.type === 'pilot-preview-document-ready') {
                    const index = event.source === this.$refs.previewFramePrimary?.contentWindow ? 0 : 1;
                    this.previewDocumentReady[index] = true;
                }

                if (event.data?.type === 'pilot-preview-media-status') {
                    const index = event.source === this.$refs.previewFramePrimary?.contentWindow ? 0 : 1;
                    this.previewMediaIncomplete[index] = Boolean(event.data.mediaIncomplete);
                }

                if (event.data?.type === 'pilot-preview-assets-failed') {
                    // Older bridges report image failures as page failures. Keep the document usable.
                    const index = event.source === this.$refs.previewFramePrimary?.contentWindow ? 0 : 1;
                    this.acceptPreviewDocument(index, true);
                }

                if (event.data?.type === 'pilot-preview-scroll') {
                    const index = event.source === this.$refs.previewFramePrimary?.contentWindow ? 0 : 1;
                    const { x, y } = event.data.position ?? {};
                    if (Number.isFinite(x) &amp;&amp; Number.isFinite(y)) this.previewScrollPositions[index] = { x, y };
                }

                if (event.data?.type === 'pilot-preview-ready') {
                    const index = event.source === this.$refs.previewFramePrimary?.contentWindow ? 0
                        : event.source === this.$refs.previewFrameSecondary?.contentWindow ? 1 : null;
                    if (index === null) return;
                    const initialLoad = !this.previewReady;
                    // The bridge has rendered the page; window.load may still await unrelated scripts.
                    this.acceptPreviewDocument(index, event.data.mediaIncomplete);
                    this.syncPreviewSelection();
                    if (initialLoad) this.requestPreviewFocus();
                }

                if (event.data?.type === 'pilot-preview-toggle-panels') {
                    this.togglePanels();
                }

                if (event.data?.type === 'pilot-preview-field-patched') {
                    this.finishPreviewFieldPatch(Number(event.data.patchId), Boolean(event.data.patched));
                }

                if (event.data?.type === 'pilot-preview-select-block' && event.data?.blockId) {
                    this.previewClickedBlockId = Number(event.data.blockId);
                    this.selectedBlockId = Number(event.data.blockId);
                    this.syncPreviewSelection();
                    $wire.call('setSelectedBlockFromPreview', Number(event.data.blockId));
                }

                if (event.data?.type === 'pilot-preview-block-action' && event.data?.blockId && event.data?.action) {
                    this.selectedBlockId = Number(event.data.blockId);
                    this.syncPreviewSelection();

                    const actions = {
                        'move-up': 'moveBlockUp',
                        'move-down': 'moveBlockDown',
                        duplicate: 'duplicateBlock',
                        delete: 'deleteBlock',
                    };

                    if (actions[event.data.action]) {
                        if (event.data.action === 'delete') {
                            this.requestBlockDeletion(event.data.blockId);

                            return;
                        }

                        $wire.call(actions[event.data.action], Number(event.data.blockId));
                    }
                }

                if (event.data?.type === 'pilot-in-context-field-updated' && event.data?.blockId && event.data?.fieldKey) {
                    $wire.call(
                        'updateBlock',
                        Number(event.data.blockId),
                        event.data.fieldKey,
                        event.data.value ?? ''
                    );
                }
            });

            listen(document, 'keydown', (e) => {
                if ((e.metaKey || e.ctrlKey) && (e.code === 'Backslash' || e.key === '\\')) {
                    e.preventDefault();
                    this.togglePanels();
                }

                if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'b') {
                    e.preventDefault();
                    this.blockLibraryOpen = true;
                }

                if ((e.metaKey || e.ctrlKey) && e.key === 's') {
                    e.preventDefault();
                    $wire.call('saveCheckpoint');
                }
            });
        },
        destroy() {
            this.editorCleanups?.forEach((cleanup) => cleanup());
            this.localQueue?.destroy();
            [ this.previewLoadTimer, this.previewFocusTimer, this.previewSwapTimer, this.previewRefreshTimer].forEach(clearTimeout);
        }
    }"
    x-on:pilot-local-field.window="editLocalField($event.detail)"
    class="contents"
    aria-keyshortcuts="Meta+\ Control+\"
>
    <livewire:admin.content.content-sync-poller
        :content-id="$content->id"
        :key="'content-sync-poller-' . $content->id"
    />

    <header class="cms-editor-toolbar fixed top-0 z-[45] flex h-topbar items-center gap-3 border-b border-subtle bg-app px-3 transition-[right]" aria-label="Editor toolbar" style="left: var(--admin-nav-width); right: 0;">
        <div class="flex min-w-0 flex-1 items-center gap-2">
            <a href="{{ route('admin.content.index') }}" wire:navigate class="cms-iconbtn text-tertiary hover:bg-hover hover:text-primary" title="Back to content" aria-label="Back to content">
                <x-jaunt.icon name="arrow-left" size="sm" />
            </a>
            <div
                x-data="{ detailsOpen: false }"
                x-on:mouseenter="detailsOpen = true"
                x-on:mouseleave="if (!$el.contains(document.activeElement)) detailsOpen = false"
                x-on:focusin="detailsOpen = true"
                x-on:focusout="if (!$el.contains($event.relatedTarget)) detailsOpen = false"
                x-on:keydown.escape.stop="detailsOpen = false"
                x-on:click.outside="detailsOpen = false"
                class="relative flex min-w-0 items-center gap-2"
            >
                <button
                    type="button"
                    x-on:click="detailsOpen = true"
                    aria-describedby="editor-document-details"
                    aria-label="Page details: {{ $content->name }}"
                    class="flex min-w-0 items-center gap-1.5 rounded-md px-1.5 py-1.5 text-left text-sm font-semibold text-primary hover:bg-hover"
                >
                    <span class="truncate">{{ $content->name }}</span>
                    <x-jaunt.icon name="chevron-down" size="xs" class="text-tertiary" />
                </button>
                <span class="sr-only" role="status" aria-live="polite" x-text="saveLabel()"></span>
                <div
                    x-show="localSaving || Object.keys(localEdits).length || localSaveError || conflictMessage || saveState === 'saving'"
                    x-cloak
                    class="flex shrink-0 items-center gap-2 text-2xs"
                    x-bind:class="localSaveError ? 'text-danger' : (conflictMessage ? 'text-warning' : 'text-tertiary')"
                >
                    <span x-text="saveLabel()"></span>
                    <button type="button" x-show="localSaveError &amp;&amp; !localConflict" x-on:click="retryLocalSave()" class="rounded-sm underline">Retry</button>
                </div>
                <div
                    id="editor-document-details"
                    x-show="detailsOpen"
                    x-cloak
                    role="tooltip"
                    class="absolute left-0 top-full z-50 mt-2 w-64 max-w-[calc(100vw-2rem)] rounded-lg border border-default bg-card p-3 text-xs text-primary shadow-lg"
                >
                    <p class="font-medium" x-text="saveLabel()">Draft saved</p>
                    <p class="mt-1.5 flex flex-wrap items-center gap-x-1.5 text-tertiary">
                        <span>{{ $content->space?->name ?? 'Space' }}</span>
                        <span aria-hidden="true">·</span>
                        <span>{{ $content->status === 'draft' ? 'Unpublished changes' : 'Published' }}</span>
                    </p>
                    <p class="mt-2 border-t border-subtle pt-2 text-2xs leading-relaxed text-tertiary">Draft saves do not publish your changes.</p>
                </div>
            </div>
        </div>

        <div class="flex shrink-0 items-center gap-2">
            <div class="cms-seg" role="group" aria-label="Editor view">
                <button type="button" x-on:click="canvasMode = 'compose'" x-bind:aria-pressed="canvasMode === 'compose'" class="cms-seg-btn">Compose</button>
                <button type="button" x-on:click="canvasMode = 'preview'" x-bind:aria-pressed="canvasMode === 'preview'" class="cms-seg-btn">Preview</button>
            </div>
            <div x-show="canvasMode === 'preview'" class="cms-seg hidden lg:flex" role="group" aria-label="Preview device">
                <button type="button" x-on:click="setPreviewDevice('desktop')" x-bind:aria-pressed="previewDevice === 'desktop'" class="cms-seg-btn !w-[30px] !px-0" aria-label="Desktop preview"><x-jaunt.icon name="monitor" size="sm" /></button>
                <button type="button" x-on:click="setPreviewDevice('tablet')" x-bind:aria-pressed="previewDevice === 'tablet'" class="cms-seg-btn !w-[30px] !px-0" aria-label="Tablet preview"><x-jaunt.icon name="tablet" size="sm" /></button>
                <button type="button" x-on:click="setPreviewDevice('mobile')" x-bind:aria-pressed="previewDevice === 'mobile'" class="cms-seg-btn !w-[30px] !px-0" aria-label="Mobile preview"><x-jaunt.icon name="smartphone" size="sm" /></button>
            </div>
        </div>

        <div x-show="canvasMode === 'preview'" class="hidden text-xs text-tertiary lg:block" x-text="{desktop: 'Desktop · responsive', tablet: 'Tablet · 768 px', mobile: 'Mobile · 390 px'}[previewDevice]"></div>
        <div class="flex min-w-0 flex-1 items-center justify-end gap-2">
            <div class="relative hidden 2xl:block">
                <select wire:model.live="selectedPreviewTargetId" class="cms-select min-w-28" aria-label="Preview target">
                    @if($this->previewTargets->isEmpty())
                        <option value="">No frontend configured</option>
                    @endif
                    @foreach($this->previewTargets as $previewTarget)
                        <option value="{{ $previewTarget->id }}">{{ $previewTarget->name }}</option>
                    @endforeach
                </select>
                <x-jaunt.icon name="chevron-down" size="sm" class="pointer-events-none absolute right-2 top-1.5 text-tertiary" />
            </div>
            @if($this->previewUrl)
                <a href="{{ $this->previewUrl }}" target="_blank" rel="noopener noreferrer" class="cms-iconbtn border border-default bg-card shadow-xs" title="Open preview" aria-label="Open preview">
                    <x-jaunt.icon name="eye" size="sm" />
                </a>
            @endif
            <button type="button" wire:click="undoLastChange" @disabled(! $this->undoRevision) class="cms-iconbtn hidden border border-default bg-card shadow-xs disabled:cursor-not-allowed disabled:opacity-45 lg:inline-flex" title="{{ $this->undoRevision ? 'Undo last change' : 'Nothing to undo' }}" aria-label="Undo last change">
                <x-jaunt.icon name="undo-2" size="md" />
            </button>
            @php
                $revisionTooltip = 'Revisions';

                if ($this->publishedRevisionComparison) {
                    $publishedBlockChanges = count($this->publishedRevisionComparison['block_changes']);
                    $publishedFieldChanges = count($this->publishedRevisionComparison['content_changes']);
                    $revisionTooltip = $this->publishedRevisionComparison['has_changes']
                        ? 'Since publish: '.$publishedBlockChanges.' '.Str::plural('block', $publishedBlockChanges).', '.$publishedFieldChanges.' '.Str::plural('field', $publishedFieldChanges)
                        : 'Matches published';
                }
            @endphp
            <div class="hidden lg:block">
                <x-jaunt.feedback.tooltip :label="$revisionTooltip" side="bottom-end" id="since-publish-tooltip">
                <button
                    type="button"
                    wire:click="openRevisionModal"
                    class="cms-iconbtn border border-default bg-card shadow-xs"
                    aria-label="Revisions"
                    @if($this->publishedRevisionComparison) aria-describedby="since-publish-tooltip" @endif
                >
                    <x-jaunt.icon name="layers-3" size="md" />
                </button>
                </x-jaunt.feedback.tooltip>
            </div>
            <div class="min-w-[84px]">
                <button
                    type="button"
                    wire:click="openCheckpointModal"
                    x-cloak
                    x-show="saveState !== 'saved'"
                    x-bind:disabled="saveState === 'saving' || localSaving || Object.keys(localEdits).length > 0"
                    class="cms-btn cms-btn-primary h-9 w-full disabled:cursor-wait disabled:opacity-75"
                    title="Save checkpoint"
                >
                    Save
                </button>
                <button
                    type="button"
                    wire:click="publish"
                    x-bind:disabled="localSaving || Object.keys(localEdits).length > 0"
                    x-show="saveState === 'saved'"
                    class="cms-btn cms-btn-primary h-9 w-full"
                >
                    Publish
                </button>
            </div>
        </div>
    </header>

    <p class="sr-only" role="status" aria-live="polite" x-text="blockAnnouncement"></p>
    <div x-show="localSaveError" x-cloak class="fixed bottom-4 left-1/2 z-50 max-w-lg -translate-x-1/2 rounded-lg border border-default bg-card p-4 text-sm shadow-lg" role="alert">
        <p x-text="localSaveError"></p>
        <div x-show="localConflict" class="mt-3 space-y-2">
            <p class="break-words text-xs text-secondary"><strong>Latest saved:</strong> <span x-text="typeof localConflictDetails?.current === 'object' ? Object.values(localConflictDetails?.current ?? {})[0] : localConflictDetails?.current"></span></p>
            <p class="break-words text-xs text-secondary"><strong>Your edit:</strong> <span x-text="localEdits[localConflictDetails?.key]?.value"></span></p>
            <div class="flex gap-2"><button type="button" x-on:click="resolveLocalConflict(false)" class="cms-btn cms-btn-secondary">Use latest saved</button><button type="button" x-on:click="resolveLocalConflict(true)" class="cms-btn cms-btn-primary">Keep my edit</button></div>
        </div>
    </div>
    {{-- ─────────────────────────────────────────────────────
     | PANEL LAYOUT STORYBOARD
     |
     |    0ms   Alpine updates the desired left and right rail widths
     |  180ms   one grid transition settles both rails and the canvas
     | ───────────────────────────────────────────────────── --}}
    <div
        class="cms-editor-workspace absolute inset-x-0 top-[var(--topbar-h)] bottom-0 min-w-0 overflow-hidden"
        style="grid-template-rows: minmax(0, 1fr); --editor-pages-width: {{ $leftSidebarCollapsed ? '44px' : '263px' }}; --editor-inspector-width: {{ $drawerOpen ? 'var(--admin-rail-width)' : '44px' }};"
        x-bind:style="{
            'grid-template-rows': 'minmax(0, 1fr)',
            '--editor-pages-width': leftCollapsed ? '44px' : '263px',
            '--editor-inspector-width': inspectorOpen ? 'var(--admin-rail-width)' : '44px',
        }"
    >
    {{-- Left: Content Tree — Figma node 3:797 --}}
    <aside
        id="content-tree"
        class="cms-editor-tree bg-app border-r border-subtle flex flex-col z-40 hidden xl:flex overflow-hidden"
        aria-label="Content tree"
    >
        <div x-cloak x-show="leftCollapsed" class="flex h-full w-11 flex-col items-center gap-2 py-2">
            <button type="button" x-on:click="openPages()" class="cms-iconbtn text-tertiary" title="Expand pages · Toggle all panels with ⌘\" aria-label="Expand pages" aria-expanded="false" aria-controls="content-tree">
                <x-jaunt.icon name="panel-left-open" size="sm" class="pointer-events-none" />
            </button>
            <span class="mt-1 text-[10px] font-semibold uppercase tracking-wider text-tertiary [writing-mode:vertical-rl] rotate-180">Pages</span>
        </div>
        <div x-cloak x-show="! leftCollapsed" class="flex h-full min-h-0 w-[263px] flex-col">
        <div class="flex h-[46px] shrink-0 items-center justify-between border-b border-subtle bg-card pl-3 pr-2">
            <span class="text-[13px] font-medium leading-[17.55px] tracking-[-0.154px] text-primary">Pages</span>
            <div class="flex items-center gap-0.5">
                <a href="{{ route('admin.content.create', ['type' => 'page', 'parent_id' => $content->parent_id ?? null]) }}" wire:navigate class="cms-iconbtn !h-[30px] !w-[30px] text-tertiary hover:bg-hover hover:text-primary" title="New page" aria-label="New page"><x-jaunt.icon name="plus" size="sm" /></a>
                <button type="button" x-on:click="leftCollapsed = true" class="cms-iconbtn text-tertiary" title="Collapse pages · Toggle all panels with ⌘\" aria-label="Collapse pages" aria-expanded="true" aria-controls="content-tree"><x-jaunt.icon name="panel-left-close" size="sm" class="pointer-events-none" /></button>
            </div>
        </div>
        <div class="shrink-0 border-b border-subtle bg-card p-2">
            <label class="cms-input w-full" aria-label="Search pages">
                <x-jaunt.icon name="search" size="sm" class="shrink-0 text-tertiary" />
                <input
                    type="search"
                    x-model.debounce.150ms="contentSearch"
                    placeholder="Search pages"
                    autocomplete="off"
                />
            </label>
        </div>
        <div class="min-h-0 flex-1 overflow-y-auto p-2">
            @foreach($this->contentTree as $item)
                @if($item->isFolder())
                    <div
                        wire:key="editor-tree-folder-{{ $item->id }}"
                        x-show="folderMatches(@js($item->name), @js(($item->children ?? collect())->pluck('name')->all()))"
                    >
                        <div class="group flex h-8 w-full items-center rounded-sm text-[13px] leading-[19.5px] tracking-[-0.154px] text-secondary transition-colors duration-fast hover:bg-hover hover:text-primary">
                            <button
                                type="button"
                                x-on:click="toggleFolder({{ $item->id }})"
                                x-bind:aria-expanded="isFolderExpanded({{ $item->id }})"
                                aria-controls="editor-folder-{{ $item->id }}"
                                class="flex h-8 w-7 shrink-0 items-center justify-center rounded-sm text-tertiary hover:text-primary"
                                title="Toggle {{ $item->name }}"
                                aria-label="Toggle {{ $item->name }}"
                            >
                                <span class="transition-transform duration-fast ease-standard" x-bind:class="isFolderExpanded({{ $item->id }}) && 'rotate-90'">
                                    <x-jaunt.icon name="chevron-right" size="xs" class="pointer-events-none" />
                                </span>
                            </button>
                            <a href="{{ route('admin.content.index', ['folder' => $item->id]) }}" wire:navigate class="flex min-w-0 flex-1 items-center gap-2 self-stretch pr-[9px]">
                                <x-jaunt.icon name="folder" size="sm" class="!h-[15px] !w-[15px] shrink-0 text-tertiary group-hover:text-secondary" />
                                <span class="min-w-0 flex-1 truncate">{{ $item->name }}</span>
                            </a>
                        </div>
                        <div id="editor-folder-{{ $item->id }}" x-show="isFolderExpanded({{ $item->id }})">
                            @foreach($item->children ?? [] as $child)
                                <a
                                    href="{{ route('admin.content.editor', $child) }}"
                                    wire:navigate
                                    x-show="contentNameMatches(@js($child->name))"
                                    class="group flex h-8 w-full cursor-pointer items-center gap-2 rounded-sm pl-[27px] pr-[9px] text-[13px] leading-[19.5px] tracking-[-0.154px] transition-colors duration-fast {{ $child->id === $content->id ? 'bg-selected font-medium text-primary' : 'font-normal text-secondary hover:bg-hover hover:text-primary' }}"
                                >
                                    <x-jaunt.icon name="file-text" size="sm" class="!h-[15px] !w-[15px] shrink-0 {{ $child->id === $content->id ? 'text-primary' : 'text-tertiary group-hover:text-secondary' }}" />
                                    <span class="min-w-0 flex-1 truncate">{{ $child->name }}</span>
                                    @if($child->status === 'published')
                                        <span class="h-[7px] w-[7px] shrink-0 rounded-full bg-success" aria-label="Published"></span>
                                    @else
                                        <span class="h-[7px] w-[7px] shrink-0 rounded-full bg-strong" aria-label="Draft"></span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                @else
                    <a href="{{ route('admin.content.editor', $item) }}" wire:navigate x-show="contentNameMatches(@js($item->name))" class="group flex h-8 w-full cursor-pointer items-center gap-2 rounded-sm px-[9px] text-[13px] leading-[19.5px] tracking-[-0.154px] transition-colors duration-fast {{ $item->id === $content->id ? 'bg-selected font-medium text-primary' : 'font-normal text-secondary hover:bg-hover hover:text-primary' }}">
                        <x-jaunt.icon name="file-text" size="sm" class="!h-[15px] !w-[15px] shrink-0 {{ $item->id === $content->id ? 'text-primary' : 'text-tertiary group-hover:text-secondary' }}" />
                        <span class="min-w-0 flex-1 truncate">{{ $item->name }}</span>
                        @if($item->status === 'published')
                            <span class="h-[7px] w-[7px] shrink-0 rounded-full bg-success" aria-label="Published"></span>
                        @else
                            <span class="h-[7px] w-[7px] shrink-0 rounded-full bg-strong" aria-label="Draft"></span>
                        @endif
                    </a>
                @endif
            @endforeach
        </div>
        </div>
    </aside>

    {{-- Center: Canvas only (header is fixed above) --}}
    <main class="flex-1 min-h-0 min-w-0 flex flex-col bg-sunken relative" role="main" aria-label="Page canvas">
        <div x-show="canvasMode === 'preview'" x-cloak class="relative flex-1 min-h-0 overflow-hidden bg-sunken p-4 pb-16">
            @if($this->previewFrameUrl)
                <div class="absolute inset-x-4 top-4 bottom-16 overflow-x-auto overflow-y-hidden">
                <div
                    x-bind:style="{width: previewWidth(), maxWidth: previewDevice === 'desktop' ? '100%' : 'none'}"
                    class="relative mx-auto h-full"
                >
                    <div x-show="!previewReady" class="absolute inset-0 z-30 flex items-center justify-center rounded-lg border border-default bg-card" role="status">
                        <div class="text-center text-sm text-secondary"><div class="mx-auto mb-4 h-28 w-52 rounded-lg bg-sunken"></div><span x-text="previewError ? 'Preview could not load.' : 'Loading preview…'"></span></div>
                    </div>
                    <div x-show="previewSwapStage === 1 || previewError || previewMediaIncomplete[activePreviewFrameIndex]" x-cloak class="absolute left-3 top-3 z-40 rounded-lg border border-default bg-card px-3 py-2 text-xs shadow-sm" role="status">
                        <span x-text="previewError ? (previewReady ? 'Could not refresh the preview. Your last view is preserved.' : 'Could not reach the preview page.') : (previewSwapStage === 1 ? 'Updating preview…' : 'Some images are still loading or unavailable.')"></span>
                        <button type="button" x-show="previewError || previewMediaIncomplete[activePreviewFrameIndex]" x-on:click="retryPreview()" class="ml-2 underline" x-text="previewError ? 'Retry preview' : 'Reload preview'">Retry preview</button>
                    </div>
                    <iframe
                        x-ref="previewFramePrimary"
                        x-on:load="markPreviewFrameLoaded(0)" x-on:error="previewTimedOut()"
                        wire:ignore
                        name="pilot-cms-preview"
                        x-bind:src="previewFrameSources[0]"
                        x-bind:class="activePreviewFrameIndex === 0 ? 'z-20 opacity-100 pointer-events-auto' : 'z-10 opacity-0 pointer-events-none'"
                        x-bind:style="{ transitionDuration: `${previewMotion.crossfade}ms` }"
                        x-bind:tabindex="activePreviewFrameIndex === 0 ? 0 : -1"
                        x-bind:aria-hidden="activePreviewFrameIndex !== 0"
                        class="absolute inset-0 h-full w-full rounded-lg border border-default bg-card shadow-lg transition-opacity ease-standard motion-reduce:transition-none"
                        title="Live preview"
                    ></iframe>
                    <iframe
                        x-ref="previewFrameSecondary"
                        x-on:load="markPreviewFrameLoaded(1)" x-on:error="previewTimedOut()"
                        wire:ignore
                        x-bind:src="previewFrameSources[1]"
                        x-bind:class="activePreviewFrameIndex === 1 ? 'z-20 opacity-100 pointer-events-auto' : 'z-10 opacity-0 pointer-events-none'"
                        x-bind:style="{ transitionDuration: `${previewMotion.crossfade}ms` }"
                        x-bind:tabindex="activePreviewFrameIndex === 1 ? 0 : -1"
                        x-bind:aria-hidden="activePreviewFrameIndex !== 1"
                        class="absolute inset-0 h-full w-full rounded-lg border border-default bg-card shadow-lg transition-opacity ease-standard motion-reduce:transition-none"
                        title="Live preview"
                    ></iframe>
                </div>
                </div>
            @else
                <div class="mx-auto flex h-full max-w-2xl items-center justify-center">
                    <div class="rounded-lg border border-default bg-card p-8 text-center shadow-sm">
                        <div class="mx-auto flex size-10 items-center justify-center rounded-full bg-slate-100 text-secondary">
                            <x-jaunt.icon name="monitor" size="md" />
                        </div>
                        <h2 class="mt-4 text-base font-semibold text-primary">Connect a frontend preview</h2>
                        <p class="mt-2 text-sm text-secondary">Add a preview URL to this space, then install <span class="font-mono">pilot/laravel</span> in the frontend application.</p>
                        @if(auth()->user()?->hasRole('Admin') && $content->space)
                            <a href="{{ route('admin.spaces.edit', $content->space) }}" wire:navigate class="cms-btn cms-btn-primary mt-5 inline-flex">Configure preview URLs</a>
                        @endif
                    </div>
                </div>
            @endif

            <button type="button" x-on:click="blockLibraryOpen = true" class="cms-fab absolute bottom-2 left-1/2 z-30 -translate-x-1/2">
                <x-jaunt.icon name="plus" size="sm" />
                <span class="text-sm font-medium">Add Block</span>
                <span aria-hidden="true" class="h-4 w-px bg-current opacity-30"></span>
                <span class="font-mono text-xs">⌘B</span>
            </button>
        </div>

        <div x-show="canvasMode === 'compose'" class="flex min-h-0 min-w-0 flex-1 overflow-y-auto">
        <div class="relative flex min-h-0 min-w-0 flex-1 flex-col items-center bg-sunken">
            <div class="w-full flex justify-between items-center px-4 py-2 text-xs text-slate-400 font-mono select-none shrink-0">
                <span x-text="'Compose · block outline'">Compose · block outline</span>
                <div class="flex items-center gap-2">
                    <div class="w-2 h-2 rounded-full bg-green-400"></div>
                    <span>Select a block to edit its fields</span>
                </div>
            </div>

            <div x-bind:style="`width: ${previewWidth()}`" class="min-h-0 max-w-full flex-1 overflow-y-auto bg-white pb-20 shadow-2xl ring-1 ring-slate-900/5 ">
                <div class="min-h-[500px] p-10 lg:p-14">
                    <h1 class="text-3xl lg:text-4xl font-bold mb-8 text-slate-900">{{ $content->name }}</h1>

                    @if(empty($blocks))
                        <div
                            class="text-center py-24 text-slate-500 border-2 border-dashed border-slate-200 rounded-xl cursor-pointer hover:border-blue-500 hover:bg-blue-50/30 transition-colors"
                            x-on:click="blockLibraryOpen = true"
                            role="button"
                            x-on:keydown.enter="blockLibraryOpen = true"
                            x-on:keydown.space.prevent="blockLibraryOpen = true"
                            tabindex="0"
                        >
                            <x-jaunt.icon name="circle-plus" size="lg" class="mx-auto mb-6 text-slate-300" />
                            <p class="font-medium text-lg text-slate-700">No blocks yet</p>
                            <p class="text-sm mt-1">Click to add your first block</p>
                        </div>
                    @else
                        @foreach($blocks as $index => $block)
                            @include('livewire.admin.content.partials.canvas-block', [
                                'block' => $block,
                                'blockTypes' => $blockTypes,
                                'selectedBlockId' => $selectedBlockId,
                                'depth' => 0,
                            ])
                        @endforeach
                        <div class="flex justify-center py-4">
                            <button type="button" x-on:click="blockLibraryOpen = true" class="cms-btn cms-btn-secondary">
                                <x-jaunt.icon name="plus" size="sm" />
                                Add block
                            </button>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Floating Add Block button --}}
            <button type="button" x-on:click="blockLibraryOpen = true" class="cms-fab absolute bottom-8 z-50">
                <x-jaunt.icon name="plus" size="sm" />
                <span class="text-sm font-medium">Add Block</span>
                <span aria-hidden="true" class="h-4 w-px bg-current opacity-30"></span>
                <span class="font-mono text-xs">⌘B</span>
            </button>
        </div>
        </div>
    </main>

    {{-- Right: Edit Panel — the shared grid owns its width and canvas displacement. --}}
    @php
        $editPanelTabs = ['content' => 'Content', 'comments' => 'Comments', 'validation' => 'Checks', 'seo' => 'Advanced'];
        $hasSelectedBlock = $selectedBlockId !== null;
        $sel = $hasSelectedBlock ? $this->selectedBlock : null;
        $bt = $sel ? ($blockTypes[$sel['type']] ?? null) : null;
    @endphp
    <aside
        id="content-inspector"
        x-bind:class="{
            'is-richtext-expanded': $store.pilotRichTextWorkspace?.expanded ?? false,
            'shadow-xl': inspectorOpen,
            'shadow-none': ! inspectorOpen,
        }"
        class="cms-drawer cms-editor-inspector z-40"
        aria-label="Edit panel"
    >
        <div x-cloak x-show="! inspectorOpen" class="flex h-full w-11 flex-col items-center gap-2 py-2">
            <button type="button" x-on:click="openInspector()" class="cms-iconbtn text-tertiary" title="Expand inspector · Toggle all panels with ⌘\" aria-label="Expand inspector" aria-expanded="false" aria-controls="content-inspector">
                <x-jaunt.icon name="panel-right-open" size="sm" class="pointer-events-none" />
            </button>
            <span class="mt-1 text-[10px] font-semibold uppercase tracking-wider text-tertiary [writing-mode:vertical-rl] rotate-180">Inspector</span>
        </div>
        <div x-cloak x-show="inspectorOpen" class="flex h-full min-h-0 flex-col">
        {{-- Header: breadcrumb nav (Page > Block Name) with actions --}}
        <div class="cms-drawer-header">
            <div class="flex items-center gap-1.5 min-w-0">
                {{-- "Page" is always the root, clickable to deselect block --}}
                <button type="button" wire:click="$set('selectedBlockId', null)" class="cms-text-btn shrink-0 {{ $hasSelectedBlock ? '' : 'text-primary' }}" aria-current="{{ $hasSelectedBlock ? 'false' : 'page' }}">
                    <span class="w-6 h-6 rounded bg-blue-50 text-blue-600 flex items-center justify-center text-xs font-bold border border-blue-100">P</span>
                    <span class="text-sm {{ $hasSelectedBlock ? 'font-medium' : 'font-bold' }}">Page</span>
                </button>
                @if($hasSelectedBlock)
                    <x-jaunt.icon name="chevron-right" size="xs" class="text-slate-300 shrink-0 mx-0.5" />
                    <div class="flex items-center gap-1.5 min-w-0">
                        <span class="w-6 h-6 rounded bg-blue-50 text-blue-600 flex items-center justify-center text-xs font-bold border border-blue-100 shrink-0">{{ $bt ? strtoupper(mb_substr($bt->name, 0, 1)) : 'B' }}</span>
                        <span class="font-bold text-slate-800 text-sm truncate">{{ $bt ? \Pilot\Core\Support\Cms\BlockPresentation::for($bt)['name'] : 'Block' }}</span>
                    </div>
                @endif
            </div>
            <div class="flex gap-1 shrink-0">
                @if($hasSelectedBlock)
                <button type="button" wire:click="duplicateBlock({{ $selectedBlockId }})" class="cms-iconbtn" aria-label="Duplicate block" title="Duplicate block"><x-jaunt.icon name="copy" size="sm" /></button>
                <button type="button" wire:click="deleteBlock({{ $selectedBlockId }})" wire:confirm="Delete this block?" class="cms-iconbtn cms-iconbtn-danger" aria-label="Delete block" title="Delete block"><x-jaunt.icon name="trash-2" size="sm" /></button>
                @endif
                <button type="button" x-on:click="closeInspector()" class="cms-iconbtn text-tertiary" title="Collapse inspector · Toggle all panels with ⌘\" aria-label="Collapse inspector" aria-expanded="true" aria-controls="content-inspector">
                    <x-jaunt.icon name="panel-right-close" size="sm" class="pointer-events-none" />
                </button>
            </div>
        </div>

        {{-- Tabs --}}
        <div class="cms-drawer-tabs" role="tablist" aria-label="Inspector sections" data-cms-tabs>
            @foreach($editPanelTabs as $tab => $label)
            <button type="button" id="inspector-tab-{{ $tab }}" x-on:click="rightPanelTab = '{{ $tab }}'" class="cms-tab flex-1" role="tab" x-bind:aria-selected="rightPanelTab === '{{ $tab }}'" aria-controls="inspector-panel-{{ $tab }}" x-bind:tabindex="rightPanelTab === '{{ $tab }}' ? 0 : -1">{{ $label }}</button>
            @endforeach
        </div>

        {{-- Scrollable body --}}
        <div class="cms-drawer-body space-y-7" data-editor-inspector-body>

            {{-- CONTENT TAB --}}
            <div id="inspector-panel-content" x-cloak x-show="rightPanelTab === 'content'" role="tabpanel" aria-labelledby="inspector-tab-content">

                @if($hasSelectedBlock && $bt)
                    {{-- When a block is selected: show ONLY the block fields --}}
                    <livewire:admin.content.block-editor
                        :block="$sel"
                        :block-type="$bt"
                        :expanded-repeater-items="$expandedRepeaterItemsByBlock[(int) $selectedBlockId] ?? []"
                        :key="'block-editor-' . $selectedBlockId . '-' . $editorSyncVersion"
                    />
                @else
                    {{-- No block selected: show full page edit form --}}
                    <div class="space-y-7">

                    {{-- Name --}}
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-xs font-bold text-slate-600 uppercase tracking-wide">Name</label>
                        </div>
                        <input type="text" value="{{ $content->name }}" wire:blur="updateContent('name', $event.target.value)" placeholder="Page title" class="w-full p-2.5 text-sm text-slate-700 bg-white border border-slate-200 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none shadow-sm transition-[border-color,box-shadow,background-color] duration-fast" />
                    </div>

                    {{-- Slug --}}
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-xs font-bold text-slate-600 uppercase tracking-wide">Slug</label>
                        </div>
                        <input type="text" value="{{ $content->slug }}" wire:blur="updateContent('slug', $event.target.value)" placeholder="page-slug" class="w-full p-2.5 text-sm text-slate-700 bg-white border border-slate-200 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none shadow-sm transition-[border-color,box-shadow,background-color] duration-fast" />
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-xs font-bold text-slate-600 uppercase tracking-wide">Categories</label>
                        </div>
                        <input type="text" value="{{ implode(', ', $content->categories ?? []) }}" wire:blur="updateTaxonomy('categories', $event.target.value)" placeholder="News, Destinations" class="w-full p-2.5 text-sm text-slate-700 bg-white border border-slate-200 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none shadow-sm transition-[border-color,box-shadow,background-color] duration-fast" />
                        <p class="mt-1 text-xs text-slate-400">Comma-separated categories for grouping content.</p>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-xs font-bold text-slate-600 uppercase tracking-wide">Tags</label>
                        </div>
                        <input type="text" value="{{ implode(', ', $content->tags ?? []) }}" wire:blur="updateTaxonomy('tags', $event.target.value)" placeholder="family travel, hiking, summer" class="w-full p-2.5 text-sm text-slate-700 bg-white border border-slate-200 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none shadow-sm transition-[border-color,box-shadow,background-color] duration-fast" />
                        <p class="mt-1 text-xs text-slate-400">Comma-separated tags for filtering and discovery.</p>
                    </div>

                    @if($content->contentType && ! empty($content->contentType->schema['fields']))
                        <div class="space-y-5 border-t border-slate-200 pt-6">
                            <div>
                                <div class="text-xs font-bold uppercase tracking-wide text-slate-600">{{ $content->contentType->name }} fields</div>
                                <p class="mt-1 text-xs text-slate-400">Structured fields supplied by this content type.</p>
                            </div>

                            @foreach($content->contentType->schema['fields'] as $contentTypeField)
                                @php
                                    $contentTypeFieldKey = $contentTypeField['key'] ?? '';
                                    $contentTypeFieldType = $contentTypeField['type'] ?? 'text';
                                    $contentTypeFieldValue = $content->meta[$contentTypeFieldKey] ?? ($contentTypeField['default'] ?? '');
                                    $contentTypeFieldValue = is_array($contentTypeFieldValue)
                                        ? ($contentTypeFieldValue['en'] ?? reset($contentTypeFieldValue) ?: '')
                                        : $contentTypeFieldValue;
                                @endphp
                                <div>
                                    <div class="mb-2 flex items-center justify-between gap-3">
                                        <label class="text-xs font-bold uppercase tracking-wide text-slate-600">{{ $contentTypeField['label'] ?? $contentTypeFieldKey }}</label>
                                        <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] text-slate-400">{{ $contentTypeFieldType }}</span>
                                    </div>

                                    @if($contentTypeFieldType === 'textarea')
                                        <textarea rows="{{ $contentTypeField['rows'] ?? 4 }}"
                                            wire:blur="updateContentTypeField(@js($contentTypeFieldKey), $event.target.value, @js((bool) ($contentTypeField['translatable'] ?? false)))"
                                            class="w-full min-h-[80px] resize-none rounded-lg border border-slate-200 bg-white p-3 text-sm text-slate-700 shadow-sm outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500"
                                        >{{ $contentTypeFieldValue }}</textarea>
                                    @elseif($contentTypeFieldType === 'number')
                                        <input type="number" value="{{ $contentTypeFieldValue }}"
                                            wire:blur="updateContentTypeField(@js($contentTypeFieldKey), $event.target.value, @js((bool) ($contentTypeField['translatable'] ?? false)))"
                                            class="w-full rounded-lg border border-slate-200 bg-white p-2.5 text-sm text-slate-700 shadow-sm outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500"
                                        />
                                    @elseif($contentTypeFieldType === 'boolean')
                                        <label class="flex items-center gap-2 text-sm text-slate-600">
                                            <input type="checkbox" {{ $contentTypeFieldValue ? 'checked' : '' }}
                                                wire:blur="updateContentTypeField(@js($contentTypeFieldKey), $event.target.checked, false)"
                                                class="rounded border-slate-300 text-blue-500 focus:ring-blue-500"
                                            />
                                            Enabled
                                        </label>
                                    @elseif($contentTypeFieldType === 'select')
                                        <select wire:blur="updateContentTypeField(@js($contentTypeFieldKey), $event.target.value, @js((bool) ($contentTypeField['translatable'] ?? false)))" class="w-full rounded-lg border border-slate-200 bg-white p-2.5 text-sm text-slate-700 shadow-sm outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                            <option value="">Select...</option>
                                            @foreach($contentTypeField['options'] ?? [] as $option)
                                                <option value="{{ $option['value'] ?? '' }}" {{ $contentTypeFieldValue === ($option['value'] ?? '') ? 'selected' : '' }}>{{ $option['label'] ?? $option['value'] ?? '' }}</option>
                                            @endforeach
                                        </select>
                                    @elseif($contentTypeFieldType === 'image')
                                        <button type="button" wire:click="$dispatch('open-asset-picker', { fieldKey: @js('content-meta:'.$contentTypeFieldKey) })" class="flex w-full items-center gap-3 rounded-lg border border-dashed border-slate-300 bg-white p-3 text-left text-sm text-slate-600 transition hover:border-blue-400 hover:bg-blue-50/30">
                                            @if($contentTypeFieldValue)
                                                <img src="{{ $contentTypeFieldValue }}" alt="" class="size-12 rounded object-cover" />
                                                <span class="min-w-0 truncate">{{ $contentTypeFieldValue }}</span>
                                            @else
                                                <x-jaunt.icon name="image" size="md" class="text-slate-400" />
                                                <span>Choose image</span>
                                            @endif
                                        </button>
                                    @else
                                        <input type="text" value="{{ $contentTypeFieldValue }}"
                                            wire:blur="updateContentTypeField(@js($contentTypeFieldKey), $event.target.value, @js((bool) ($contentTypeField['translatable'] ?? false)))"
                                            class="w-full rounded-lg border border-slate-200 bg-white p-2.5 text-sm text-slate-700 shadow-sm outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500"
                                        />
                                    @endif

                                    @if(! empty($contentTypeField['help']))
                                        <p class="mt-1 text-xs text-slate-400">{{ $contentTypeField['help'] }}</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif

                    {{-- Parent Folder (pages only) --}}
                    @if($content->isPage())
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-xs font-bold text-slate-600 uppercase tracking-wide">Content Type</label>
                        </div>
                        <div class="relative">
                            <select wire:blur="updateContent('content_type_id', $event.target.value)" class="w-full p-2.5 text-sm text-slate-700 bg-white border border-slate-200 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none shadow-sm appearance-none cursor-pointer">
                                <option value="">Generic Page</option>
                                @foreach($this->contentTypes as $contentType)
                                    <option value="{{ $contentType->id }}" {{ $content->content_type_id === $contentType->id ? 'selected' : '' }}>{{ $contentType->name }}</option>
                                @endforeach
                            </select>
                            <x-jaunt.icon name="chevron-down" size="sm" class="absolute right-3 top-3 text-slate-400 pointer-events-none" />
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-xs font-bold text-slate-600 uppercase tracking-wide">Parent Folder</label>
                        </div>
                        <div class="relative">
                            <select wire:blur="updateContent('parent_id', $event.target.value)" class="w-full p-2.5 text-sm text-slate-700 bg-white border border-slate-200 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none shadow-sm appearance-none cursor-pointer">
                                <option value="">None (Root)</option>
                                @foreach($this->folders as $folder)
                                    <option value="{{ $folder->id }}" {{ $content->parent_id == $folder->id ? 'selected' : '' }}>{{ $folder->name }}</option>
                                @endforeach
                            </select>
                            <x-jaunt.icon name="chevron-down" size="sm" class="absolute right-3 top-3 text-slate-400 pointer-events-none" />
                        </div>
                    </div>
                    @endif

                    {{-- Status --}}
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-xs font-bold text-slate-600 uppercase tracking-wide">Status</label>
                        </div>
                        <div class="relative">
                            <select wire:blur="updateContent('status', $event.target.value)" class="w-full p-2.5 text-sm text-slate-700 bg-white border border-slate-200 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none shadow-sm appearance-none cursor-pointer">
                                <option value="draft" {{ $content->status === 'draft' ? 'selected' : '' }}>Draft</option>
                                <option value="published" {{ $content->status === 'published' ? 'selected' : '' }}>Published</option>
                            </select>
                            <x-jaunt.icon name="chevron-down" size="sm" class="absolute right-3 top-3 text-slate-400 pointer-events-none" />
                        </div>
                    </div>

                    </div>{{-- /space-y-7 --}}

                    {{-- Blocks list --}}
                    <div class="pt-5 mt-2 border-t border-slate-100">
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-xs font-bold text-slate-600 uppercase tracking-wide">Blocks</span>
                            <button type="button" x-on:click="blockLibraryOpen = true" class="cms-text-btn">Add block</button>
                        </div>
                        <div wire:sort="sortItem" class="space-y-0.5">
                            @foreach($blocks as $block)
                            <div wire:sort:item="{{ $block['id'] }}" wire:key="block-item-{{ $block['id'] }}" data-block-tree-item="{{ $block['id'] }}" class="flex items-center gap-2 rounded-md px-3 py-2.5 {{ $selectedBlockId === $block['id'] ? 'bg-selected text-primary shadow-[inset_2px_0_0_var(--accent)]' : 'hover:bg-hover' }}">
                                <span class="cursor-grab active:cursor-grabbing touch-none text-slate-400 hover:text-slate-600" wire:sort:handle aria-label="Drag to reorder"><x-jaunt.icon name="grip-vertical" size="sm" /></span>
                                <div class="flex-1 min-w-0 py-1 cursor-pointer" wire:click="$set('selectedBlockId', {{ $block['id'] }})">
                                    <span class="font-medium text-sm truncate block text-slate-700">{{ $blockTypes[$block['type']]->name ?? $block['type'] }}</span>
                                </div>
                                <button type="button" wire:click="deleteBlock({{ $block['id'] }})" wire:confirm="Delete this block?" wire:sort:ignore class="cms-iconbtn cms-iconbtn-danger" aria-label="Delete block"><x-jaunt.icon name="trash-2" size="sm" /></button>
                            </div>
                            @endforeach
                        </div>
                        @if(empty($blocks))
                        <p class="py-6 text-center text-sm text-slate-400">No blocks. Click Add to insert one.</p>
                        @endif
                    </div>
                @endif

                <div class="h-10"></div>
            </div>

            {{-- COMMENTS TAB --}}
            <div id="inspector-panel-comments" x-cloak x-show="rightPanelTab === 'comments'" class="space-y-5" role="tabpanel" aria-labelledby="inspector-tab-comments">
                <div>
                    <span class="text-xs font-bold text-slate-600 uppercase tracking-wide block mb-2">Presence</span>
                    <div wire:poll.visible.15000ms="touchPresence" class="space-y-2">
                        @forelse($this->activePresences as $presence)
                            <div class="flex items-center gap-3 rounded-lg border border-slate-200 bg-white p-3">
                                <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-500 text-xs font-bold text-white">
                                    {{ $presence->user?->initials() ?? '?' }}
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-semibold text-slate-700">{{ $presence->user?->name ?? 'Collaborator' }}</div>
                                    <div class="truncate text-xs text-slate-400">
                                        {{ $presence->status === 'editing' ? 'Editing' : 'Viewing' }}
                                        @if($presence->selectedBlock)
                                            {{ $presence->selectedBlock->reusable_name ?? $presence->selectedBlock->type }}
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @empty
                            <p class="rounded-lg border border-dashed border-slate-200 p-4 text-center text-sm text-slate-400">No other editors are active.</p>
                        @endforelse
                    </div>
                </div>

                <div>
                    <span class="text-xs font-bold text-slate-600 uppercase tracking-wide block mb-2">Block comments</span>
                    @if($hasSelectedBlock)
                        <div class="space-y-3">
                            @forelse($this->selectedBlockComments as $comment)
                                <div class="rounded-lg border border-slate-200 bg-white p-3">
                                    <div class="mb-2 flex items-center justify-between gap-3">
                                        <span class="text-xs font-semibold text-slate-600">{{ $comment->user?->name ?? 'System' }}</span>
                                        <button type="button" wire:click="resolveBlockComment({{ $comment->id }})" class="cms-text-btn">Resolve</button>
                                    </div>
                                    <p class="text-sm text-slate-600">{{ $comment->body }}</p>
                                </div>
                            @empty
                                <p class="rounded-lg border border-dashed border-slate-200 p-4 text-center text-sm text-slate-400">No open comments on this block.</p>
                            @endforelse
                            <textarea rows="3" wire:model="newCommentBody" placeholder="Leave a comment for reviewers" class="w-full resize-none rounded-lg border border-slate-200 bg-white p-3 text-sm text-slate-700 shadow-sm outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500"></textarea>
                            @error('newCommentBody') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                            <button type="button" wire:click="addBlockComment" class="cms-btn cms-btn-primary w-full">Add comment</button>
                        </div>
                    @else
                        <p class="rounded-lg border border-dashed border-slate-200 p-4 text-center text-sm text-slate-400">Select a block to view or add comments.</p>
                    @endif
                </div>
            </div>

            {{-- VALIDATION TAB --}}
            <div id="inspector-panel-validation" x-cloak x-show="rightPanelTab === 'validation'" class="space-y-5" role="tabpanel" aria-labelledby="inspector-tab-validation">
                <div>
                    <span class="text-xs font-bold text-slate-600 uppercase tracking-wide block mb-2">Validation panel</span>
                    <div class="space-y-2">
                        @forelse($this->validationIssues as $issue)
                            <button
                                type="button"
                                @if($issue['block_id']) wire:click="setSelectedBlockFromPreview({{ $issue['block_id'] }})" @endif
                                class="flex w-full items-start gap-3 rounded-lg border {{ $issue['severity'] === 'error' ? 'border-red-200 bg-red-50 text-red-700' : 'border-amber-200 bg-amber-50 text-amber-700' }} p-3 text-left"
                            >
                                <x-jaunt.icon :name="$issue['severity'] === 'error' ? 'octagon-alert' : 'circle-alert'" size="sm" class="mt-0.5" />
                                <span class="text-sm font-medium">{{ $issue['label'] }}</span>
                            </button>
                        @empty
                            <div class="rounded-lg border border-blue-200 bg-blue-50 p-4 text-sm font-medium text-blue-700">No validation issues found.</div>
                        @endforelse
                    </div>
                </div>

                <div>
                    <span class="text-xs font-bold text-slate-600 uppercase tracking-wide block mb-2">Reusable blocks</span>
                    @if($hasSelectedBlock)
                        <div class="space-y-2 rounded-lg border border-slate-200 bg-slate-50 p-3">
                            <input type="text" wire:model="reusableBlockName" placeholder="Reusable block name" class="w-full rounded-lg border border-slate-200 bg-white p-2.5 text-sm text-slate-700 outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500" />
                            @error('reusableBlockName') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                            <button type="button" wire:click="makeSelectedBlockReusable" class="cms-btn cms-btn-secondary w-full">Save selected as reusable</button>
                        </div>
                    @endif
                    <div class="mt-3 space-y-2">
                        @forelse($this->reusableBlocks as $reusableBlock)
                            <div class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 bg-white p-3">
                                <div class="min-w-0">
                                    <div class="truncate text-sm font-semibold text-slate-700">{{ $reusableBlock->reusable_name }}</div>
                                    <div class="truncate text-xs text-slate-400">{{ $reusableBlock->type }} · {{ $reusableBlock->content?->name }}</div>
                                </div>
                                <button type="button" wire:click="insertReusableBlock({{ $reusableBlock->id }})" class="cms-btn cms-btn-sm cms-btn-ghost shrink-0">Insert</button>
                            </div>
                        @empty
                            <p class="rounded-lg border border-dashed border-slate-200 p-4 text-center text-sm text-slate-400">No reusable blocks yet.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            {{-- ADVANCED TAB (SEO + Status + History) --}}
            <div id="inspector-panel-seo" x-cloak x-show="rightPanelTab === 'seo'" class="space-y-6" role="tabpanel" aria-labelledby="inspector-tab-seo">
                <div>
                    <span class="text-xs font-bold text-slate-600 uppercase tracking-wide block mb-2">SEO</span>
                    <div class="group mb-4">
                        <label class="text-xs text-slate-600 block mb-1.5">Meta title</label>
                        <input type="text" value="{{ $content->meta['meta_title'] ?? '' }}" wire:blur="updateContentMeta('meta_title', $event.target.value)" placeholder="Page title for search engines" class="w-full p-2.5 text-sm text-slate-700 bg-white border border-slate-200 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none shadow-sm" />
                    </div>
                    <div class="group">
                        <label class="text-xs text-slate-600 block mb-1.5">Meta description</label>
                        <textarea rows="3" wire:blur="updateContentMeta('meta_description', $event.target.value)" placeholder="Brief description" class="w-full p-2.5 text-sm text-slate-700 bg-white border border-slate-200 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none resize-none">{{ $content->meta['meta_description'] ?? '' }}</textarea>
                    </div>
                    <div class="group mt-4">
                        <label class="text-xs text-slate-600 block mb-1.5">Canonical URL</label>
                        <input type="text" value="{{ $content->meta['canonical_url'] ?? '' }}" wire:blur="updateContentMeta('canonical_url', $event.target.value)" placeholder="https://example.com/page" class="w-full p-2.5 text-sm text-slate-700 bg-white border border-slate-200 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none shadow-sm" />
                    </div>
                    <div class="group mt-4">
                        <label class="text-xs text-slate-600 block mb-1.5">Open Graph image</label>
                        <input type="text" value="{{ $content->meta['og_image'] ?? '' }}" wire:blur="updateContentMeta('og_image', $event.target.value)" placeholder="/storage/social-card.jpg" class="w-full p-2.5 text-sm text-slate-700 bg-white border border-slate-200 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none shadow-sm" />
                    </div>
                    <label class="mt-4 flex items-center gap-2 text-sm text-slate-600">
                        <input type="checkbox" wire:blur="updateContentMeta('noindex', $event.target.checked)" {{ ! empty($content->meta['noindex']) ? 'checked' : '' }} class="rounded border-slate-300 text-blue-500 focus:ring-blue-500" />
                        Hide from search engines
                    </label>
                </div>
                <div>
                    <span class="text-xs font-bold text-slate-600 uppercase tracking-wide block mb-2">Workflow</span>
                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                        <div class="flex items-center justify-between text-sm">
                            <span class="font-medium text-slate-700">State</span>
                            <span class="rounded bg-white px-2 py-0.5 text-xs text-slate-600">{{ str($content->workflow_status)->replace('_', ' ')->title() }}</span>
                        </div>
                        @if($content->scheduled_for)
                            <div class="mt-2 text-xs text-slate-500">Scheduled for {{ $content->scheduled_for->format('M j, Y g:i A') }}</div>
                        @endif
                        @if($content->reviewer)
                            <div class="mt-2 text-xs text-slate-500">Reviewer: {{ $content->reviewer->name }}</div>
                        @endif
                        @if($content->review_due_at)
                            <div class="mt-1 text-xs text-slate-500">Due {{ $content->review_due_at->format('M j, Y g:i A') }}</div>
                        @endif
                        <div class="mt-3 grid grid-cols-2 gap-2">
                            <button type="button" wire:click="requestReview" class="cms-btn cms-btn-sm cms-btn-secondary">Request review</button>
                            <button type="button" wire:click="unpublish" class="cms-btn cms-btn-sm cms-btn-danger">Unpublish</button>
                            <button type="button" wire:click="approveReview" class="cms-btn cms-btn-sm cms-btn-primary">Approve</button>
                            <button type="button" wire:click="requestChanges" class="cms-btn cms-btn-sm cms-btn-secondary">Request changes</button>
                        </div>
                    </div>
                    <div class="mt-3 space-y-2 rounded-lg border border-slate-200 bg-white p-3">
                        <label class="text-xs text-slate-600 block">Assign reviewer</label>
                        <select wire:model="reviewerId" class="w-full rounded-lg border border-slate-200 bg-white p-2.5 text-sm text-slate-700 outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                            <option value="">Unassigned</option>
                            @foreach($this->reviewers as $reviewer)
                                <option value="{{ $reviewer->id }}">{{ $reviewer->name }}</option>
                            @endforeach
                        </select>
                        <label class="text-xs text-slate-600 block">Review due date</label>
                        <input type="datetime-local" wire:model="reviewDueAt" class="w-full rounded-lg border border-slate-200 bg-white p-2.5 text-sm text-slate-700 outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500" />
                        <label class="text-xs text-slate-600 block">Review note</label>
                        <textarea rows="3" wire:model="reviewNote" class="w-full resize-none rounded-lg border border-slate-200 bg-white p-2.5 text-sm text-slate-700 outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500"></textarea>
                        <button type="button" wire:click="assignReview" class="cms-btn cms-btn-sm cms-btn-primary w-full">Assign review</button>
                    </div>
                    <div class="mt-3 space-y-2">
                        <label class="text-xs text-slate-600 block">Schedule publish</label>
                        <input type="datetime-local" wire:model="scheduledFor" class="w-full p-2.5 text-sm text-slate-700 bg-white border border-slate-200 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none shadow-sm" />
                        <button type="button" wire:click="schedulePublishing" class="cms-btn cms-btn-sm cms-btn-secondary w-full">Schedule</button>
                        @error('scheduledFor') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>
        </div>

        {{-- Footer: Block ID + Type when block selected, otherwise Last updated --}}
        <div class="p-4 border-t border-slate-200 bg-slate-50 shrink-0">
            <div class="flex flex-col gap-1">
                @if($hasSelectedBlock)
                    <div class="flex justify-between items-center text-[10px] font-mono text-slate-400">
                        <span>Block ID</span>
                        <span>{{ Str::limit($selectedBlockId, 8) }}</span>
                    </div>
                    <div class="flex justify-between items-center text-[10px] font-mono text-slate-400">
                        <span>Type</span>
                        <span>{{ $sel['type'] ?? '—' }}</span>
                    </div>
                @else
                    <div class="flex justify-between items-center text-xs text-slate-500">
                        <span>Last updated</span>
                        <span x-text="savedJustNow ? 'Just now' : '{{ $lastSavedAt ? $lastSavedAt->diffForHumans() : '2 mins ago' }}'">{{ $lastSavedAt ? $lastSavedAt->diffForHumans() : '2 mins ago' }}</span>
                    </div>
                @endif
            </div>
        </div>
        </div>
    </aside>
    </div>

    <div
        x-cloak
        x-show="pendingDeleteBlockId !== null"
        x-on:keydown.escape.window="cancelBlockDeletion()"
        class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/40 p-4"
        role="alertdialog"
        aria-modal="true"
        aria-labelledby="delete-preview-block-title"
        aria-describedby="delete-preview-block-description"
    >
        <div x-on:click.outside="cancelBlockDeletion()" class="w-full max-w-sm rounded-xl border border-default bg-card p-5 shadow-2xl">
            <h2 id="delete-preview-block-title" class="text-base font-semibold text-primary">Delete this block?</h2>
            <p id="delete-preview-block-description" class="mt-2 text-sm text-secondary">This removes the block and any blocks nested inside it.</p>
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" x-on:click="cancelBlockDeletion()" class="cms-btn cms-btn-secondary">Cancel</button>
                <button type="button" x-on:click="confirmBlockDeletion()" class="cms-btn cms-btn-danger">Delete block</button>
            </div>
        </div>
    </div>

    @if($revisionModalOpen)
        <div
            wire:keydown.escape="closeRevisionModal"
            x-on:keydown.escape.window="$wire.closeRevisionModal()"
            class="fixed inset-0 z-dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="revision-modal-title"
        >
            <button type="button" wire:click="closeRevisionModal" class="absolute inset-0 h-full w-full bg-slate-500/25" aria-label="Close revisions"></button>
            <div class="relative flex h-full w-full items-center justify-center p-4 sm:p-6">
                <div class="relative flex h-[calc(100vh-2rem)] w-full max-w-6xl flex-col overflow-hidden rounded-lg bg-white shadow-2xl ring-1 ring-slate-900/5 sm:h-[calc(100vh-3rem)]">
                    <button type="button" wire:click="closeRevisionModal" class="fixed z-[60] -translate-y-1/2 rounded border border-slate-300 bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] leading-[14px] text-slate-500 transition-colors hover:bg-slate-200 hover:text-slate-700" style="top: 3rem; right: max(1rem, calc((100vw - 72rem) / 2 + 1rem));" title="Close" aria-label="Close revisions">
                        esc
                    </button>
                    <div class="flex shrink-0 items-center justify-between gap-4 border-b border-slate-200 px-5 py-4 pr-16">
                        <div>
                            <h2 id="revision-modal-title" class="text-base font-semibold text-slate-800">Revisions</h2>
                            <p class="mt-0.5 text-xs text-slate-400">{{ $this->revisions->count() }} of {{ $this->revisionTotalCount }} loaded</p>
                        </div>
                    </div>
                    <div class="min-h-0 flex-1 overflow-y-auto bg-slate-50 p-4">
                        @include('livewire.admin.content.partials.revisions-panel')
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Block Library Modal --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="blockLibraryOpen"
            x-on:keydown.escape.window="blockLibraryOpen = false"
            x-on:click.self="blockLibraryOpen = false"
            class="fixed inset-0 z-overlay flex items-center justify-center bg-slate-950/30 p-4 backdrop-blur-sm sm:p-6"
            role="dialog"
            aria-modal="true"
            aria-labelledby="block-library-title"
            x-trap.inert.noscroll="blockLibraryOpen"
            x-transition.opacity
        >
        <div class="absolute inset-0" aria-hidden="true" x-on:click="blockLibraryOpen = false"></div>
        <div
            x-on:click.stop
            x-data="{
                blockSearch: '',
                blockMatches(name, key, description) {
                    const query = this.blockSearch.trim().toLowerCase();

                    if (! query) {
                        return true;
                    }

                    return [name, key, description].some((value) => String(value || '').toLowerCase().includes(query));
                },
                hasBlockMatches() {
                    return Array.from(this.$refs.blockGrid?.querySelectorAll('[data-block-search-text]') || []).some((element) => {
                        return ! this.blockSearch.trim() || element.dataset.blockSearchText.includes(this.blockSearch.trim().toLowerCase());
                    });
                },
            }"
            x-effect="if (! blockLibraryOpen) blockSearch = ''"
            x-transition.scale.origin.center.duration.150ms
            class="relative z-10 flex h-[480px] max-h-[calc(100vh-2rem)] w-full max-w-[720px] flex-col overflow-hidden rounded-[14px] border border-slate-300 bg-white/95 shadow-[0_8px_16px_rgba(19,20,24,0.08),0_28px_64px_rgba(19,20,24,0.18)] ring-1 ring-slate-950/5 sm:max-h-[calc(100vh-3rem)]"
            data-block-library
        >
            <h2 id="block-library-title" class="sr-only">Add a block</h2>

            <div class="flex h-[54px] shrink-0 items-center gap-2.5 border-b border-slate-200 bg-white px-4">
                <x-jaunt.icon name="layout-grid" size="md" class="text-slate-500" />
                <input
                    x-ref="blockSearch"
                    type="search"
                    x-model.debounce.100ms="blockSearch"
                    placeholder="Add a block..."
                    aria-label="Search blocks"
                    class="h-full min-w-0 flex-1 border-0 bg-transparent px-0.5 py-0 text-[15px] font-normal text-slate-800 outline-none placeholder:text-slate-500 focus:ring-0"
                />
                <button type="button" aria-label="Close block library" x-on:click="blockLibraryOpen = false" class="rounded border border-slate-300 bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] leading-[14px] text-slate-500 transition-colors hover:bg-slate-200 hover:text-slate-700">
                    esc
                </button>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto bg-slate-50 p-[14px]">
                @if($addBlockPosition === 'inside' && $addBlockParentId)
                    <p class="mb-4 text-sm text-slate-500">Inserting inside the selected container.</p>
                @endif

                <p class="mb-3 text-xs text-slate-500">{{ $addBlockPosition === 'above' ? 'Inserting before the selected block' : ($addBlockPosition === 'below' ? 'Inserting after the selected block' : ($addBlockPosition === 'inside' ? 'Choose a layout below' : 'Inserting at the end of this page')) }} · layout guides show the general arrangement.</p>
                @if($blockTypes->isEmpty())
                    <div class="flex min-h-56 flex-col items-center justify-center rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center">
                        <span class="mb-4 flex h-12 w-12 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                            <x-jaunt.icon name="layout-grid" size="lg" />
                        </span>
                        <p class="font-medium text-slate-800">You don't have any block types yet</p>
                        <p class="mt-1 text-sm text-slate-500">Create one to start building pages.</p>
                        <a href="{{ route('admin.blocks.create') }}" wire:navigate class="mt-5 inline-flex items-center gap-2 rounded-lg bg-accent px-4 py-2 text-sm font-semibold text-on-accent shadow-sm transition-colors hover:bg-accent-hover">Create Block Type</a>
                    </div>
                @else
                    <div x-ref="blockGrid" class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach($blockTypes->sortBy(fn ($type) => \Pilot\Core\Support\Cms\BlockPresentation::sortKey($type)) as $blockType)
                        @php
                            $presentation = \Pilot\Core\Support\Cms\BlockPresentation::for($blockType);
                            $blockDescription = $presentation['description'];
                            $blockSearchText = strtolower(trim($blockType->name.' '.$blockType->key.' '.$blockDescription));
                            $blockIcon = match ($blockType->icon) {
                                'rectangle-stack' => 'panels-top-left',
                                'document-text' => 'align-left',
                                'photo' => 'image',
                                'squares-2x2' => 'grid-2x2',
                                'arrow-right' => 'mouse-pointer-click',
                                'columns' => 'columns-3',
                                'squares-plus' => 'layout-grid',
                                'map' => 'map',
                                'calendar' => 'calendar-days',
                                default => 'box',
                            };
                        @endphp
                        <button
                            type="button"
                            x-show="blockMatches(@js($blockType->name), @js($blockType->key), @js($blockDescription))"
                            wire:click="addBlock('{{ $blockType->key }}')"
                            data-block-search-text="{{ $blockSearchText }}"
                            class="group rounded-[10px] border border-slate-300 bg-white p-[15px] text-left shadow-[0_1px_1px_rgba(19,20,24,0.06),0_2px_3px_rgba(19,20,24,0.05)] dark:shadow-sm outline-none transition-[border-color,box-shadow,transform] duration-fast hover:-translate-y-0.5 hover:border-blue-200 hover:shadow-md dark:hover:shadow-md focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2"
                        >
                            <span class="mb-2 block text-[10px] font-semibold uppercase tracking-wide text-slate-500">{{ $presentation['group'] }}</span>
                            @include('livewire.admin.content.partials.block-layout-guide', ['layout' => $presentation['layout']])
                            <span class="mt-2.5 block text-[13px] font-medium leading-[18px] tracking-[-0.01em] text-slate-900">{{ $presentation['name'] }}</span>
                            @if($blockDescription)
                                <span class="mt-1 block text-xs leading-[17px] tracking-[-0.01em] text-slate-500">{{ $blockDescription }}</span>
                            @endif
                        </button>
                        @endforeach
                    </div>
                    <div x-show="! hasBlockMatches()" x-cloak class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
                        No blocks match your search.
                    </div>
                @endif
            </div>
            </div>
        </div>
    </template>

    @livewire('admin.assets.asset-picker-modal')
</div>
</div>
