import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';

const source = readFileSync(new URL('../../resources/views/livewire/admin/content/editor.blade.php', import.meta.url), 'utf8');
const loadMethods = source.slice(source.indexOf('        markPreviewFrameLoaded(index)'), source.indexOf('        queuePreviewFrameRefresh(url)'));
const timeoutMethod = source.slice(source.indexOf('        previewTimedOut()'), source.indexOf('        retryPreview()'));
function fixture() {
    const paints = [], timers = new Map(), restores = [];
    let nextTimer = 0, replays = 0, clears = 0;
    const clearTimeout = id => { timers.delete(id); clears++; };
    const editor = vm.runInNewContext(`({${(loadMethods + timeoutMethod).replaceAll('&amp;', '&')}})`, {
        clearTimeout,
        window: { clearTimeout, requestAnimationFrame: fn => paints.push(fn), setTimeout: fn => {
            const id = ++nextTimer; timers.set(id, fn); return id;
        } },
    });
    Object.assign(editor, {
        previewFrameSources: ['https://frontend.test/page', 'about:blank'],
        previewFrameLoaded: [false, false], previewDocumentReady: [false, false],
        previewFrameReady: [false, false], previewMediaIncomplete: [false, false],
        previewBridgeReady: [false, false], previewFrameRequestedAt: [0, 0],
        previewFrameLoadingIndex: null, activePreviewFrameIndex: 0,
        previewError: false, previewReady: false, previewSwapStage: 0,
        previewMotion: { paintSettle: 48, crossfade: 220 },
        $refs: { previewFramePrimary: { contentDocument: null }, previewFrameSecondary: { contentDocument: null } },
        restorePreviewScroll: index => restores.push(index), replayLocalPreview: () => replays++,
        syncPreviewSelection() {}, $nextTick: fn => fn(),
    });
    return { editor, restores, replays: () => replays, clears: () => clears,
        paint() {
            while (paints.length || timers.size) {
                while (paints.length) paints.shift()();
                for (const [id, fn] of [...timers]) { timers.delete(id); fn(); }
            }
        },
    };
}

test('missing media is a warning on a usable document, including failures from older preview bridges', () => {
    const f = fixture(); f.editor.acceptPreviewDocument(0, true);
    assert.equal(f.editor.previewReady, true);
    assert.equal(f.editor.previewError, false);
    assert.equal(f.editor.previewMediaIncomplete[0], true);
    assert.equal(f.replays(), 1);
    f.editor.acceptPreviewDocument(0, false);
    assert.equal(f.editor.previewMediaIncomplete[0], false);
    assert.equal(f.replays(), 1, 'late media completion must not reload or reposition the page');
});

test('an iframe document load does not depend on an editor bridge handshake', () => {
    const f = fixture(); f.editor.markPreviewFrameLoaded(0);
    assert.equal(f.editor.previewReady, true);
    assert.equal(f.editor.previewBridgeReady[0], false);
    assert.equal(f.editor.previewError, false);
});

test('an initial about:blank load cannot be mistaken for the requested page', () => {
    const f = fixture();
    f.editor.$refs.previewFramePrimary.contentDocument = { URL: 'about:blank' };
    f.editor.markPreviewFrameLoaded(0);
    assert.equal(f.editor.previewReady, false);
    assert.equal(f.editor.previewFrameLoaded[0], false);
});

test('media timeout reveals an already rendered document instead of showing a failure overlay', () => {
    const f = fixture(); f.editor.previewDocumentReady[0] = true;
    f.editor.previewTimedOut();
    assert.equal(f.editor.previewReady, true);
    assert.equal(f.editor.previewError, false);
    assert.equal(f.editor.previewMediaIncomplete[0], true);
});

test('a real navigation timeout retains the previous frame and remains recoverable', () => {
    const f = fixture();
    Object.assign(f.editor, { previewReady: true, previewFrameLoadingIndex: 1, previewSwapStage: 1 });
    f.editor.previewFrameSources[1] = 'https://frontend.test/replacement';
    f.editor.previewTimedOut();
    assert.equal(f.editor.previewError, true);
    assert.equal(f.editor.activePreviewFrameIndex, 0);
    assert.equal(f.editor.previewReady, true);
    f.editor.acceptPreviewDocument(1); f.paint();
    assert.equal(f.editor.previewError, false);
    assert.equal(f.editor.activePreviewFrameIndex, 1);
});

test('replacement documents with incomplete media still swap after paint while preserving context', () => {
    const f = fixture();
    Object.assign(f.editor, { previewReady: true, previewFrameLoadingIndex: 1 });
    f.editor.previewFrameSources[1] = 'https://frontend.test/replacement';
    f.editor.acceptPreviewDocument(1, true);
    assert.equal(f.editor.activePreviewFrameIndex, 0, 'keep the previous canvas during paint settling');
    assert.deepEqual(f.restores, [1]);
    f.paint();
    assert.equal(f.editor.activePreviewFrameIndex, 1);
    assert.equal(f.editor.previewMediaIncomplete[1], true);
    f.editor.markPreviewFrameLoaded(1); f.paint();
    assert.deepEqual(f.restores, [1], 'window.load and bridge messages must not cause a second swap');
});

test('late events from the previous frame cannot clear the incoming frame timeout', () => {
    const f = fixture();
    f.editor.previewFrameLoadingIndex = 1;
    f.editor.markPreviewFrameLoaded(0);
    assert.equal(f.clears(), 0);
    assert.equal(f.editor.previewFrameReady[0], false);
});
