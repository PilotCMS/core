import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';

const source = readFileSync(new URL('../../resources/views/livewire/admin/content/editor.blade.php', import.meta.url), 'utf8');
const methods = ['scrollPreviewBlockIntoView', 'restorePreviewScroll', 'requestPreviewFocus'];
const code = methods.map(name => {
    const start = source.indexOf(`        ${name}(`);
    const end = source.indexOf('\n        },', start) + '\n        },'.length;
    return source.slice(start, end);
}).join('\n');

function fixture(bounds, reduced = false) {
    const calls = [];
    const messages = [];
    const timers = new Map();
    let timerId = 0;
    const win = {
        innerHeight: 800, scrollY: 400,
        scrollTo: value => calls.push(value),
        postMessage: (...args) => messages.push(args),
    };
    const frame = {
        contentWindow: win,
        contentDocument: { querySelector: () => bounds ? { getBoundingClientRect: () => bounds } : null },
        src: 'https://frontend.test/preview',
    };
    const editor = vm.runInNewContext(`({${code}})`, {
        window: {
            matchMedia: () => ({ matches: reduced }),
            location: { href: 'https://cms.test/editor' },
            clearTimeout: id => timers.delete(id),
            setTimeout: cb => { timers.set(++timerId, cb); return timerId; },
        },
        URL,
    });
    Object.assign(editor, {
        selectedBlockId: 7, previewClickedBlockId: null, canvasMode: 'preview',
        previewMotion: { focusInset: 48, selectionSettle: 200 },
        activePreviewFrameIndex: 0, activePreviewFrame: () => frame,
        postToPreview: value => messages.push(value),
        $refs: { previewFramePrimary: frame, previewFrameSecondary: { ...frame } },
    });
    return { editor, calls, messages, frame, timers };
}

for (const bounds of [
    { top: 100, bottom: 300, height: 200 },
    { top: -400, bottom: 900, height: 1300 },
]) {
    test(`visible block remains anchored (${bounds.height}px tall)`, () => {
        const f = fixture(bounds);
        assert.equal(f.editor.scrollPreviewBlockIntoView(), true);
        assert.equal(f.calls.length, 0);
        assert.equal(f.messages.length, 0);
    });
}

test('offscreen block scrolls only the needed distance using smooth motion', () => {
    const f = fixture({ top: 900, bottom: 1100, height: 200 });
    f.editor.scrollPreviewBlockIntoView();
    assert.equal(f.calls[0].top, 748);
    assert.equal(f.calls[0].behavior, 'smooth');
    assert.equal(f.messages.length, 0, 'same-origin scrolling must not also use the bridge');
});

test('reduced motion and a block above the viewport use an immediate minimal adjustment', () => {
    const f = fixture({ top: -100, bottom: 100, height: 200 }, true);
    f.editor.scrollPreviewBlockIntoView();
    assert.equal(f.calls[0].top, 252);
    assert.equal(f.calls[0].behavior, 'instant');
});

test('clicking a preview block and selecting in Compose do not reposition the viewport', () => {
    const f = fixture({ top: 900, bottom: 1100, height: 200 });
    f.editor.previewClickedBlockId = 7;
    f.editor.scrollPreviewBlockIntoView();
    f.editor.previewClickedBlockId = null;
    f.editor.canvasMode = 'compose';
    f.editor.scrollPreviewBlockIntoView();
    assert.equal(f.calls.length, 0);
    assert.equal(f.messages.length, 0);
});

test('cross-origin focus uses one bridge message', () => {
    const f = fixture(null);
    f.frame.contentDocument = null;
    f.editor.scrollPreviewBlockIntoView();
    assert.equal(f.messages.length, 1);
    assert.equal(f.messages[0].type, 'pilot-preview-scroll-to-block');
});

test('refresh restores the captured position in the incoming frame instead of centering selection', () => {
    const f = fixture(null);
    const restored = [];
    f.editor.$refs.previewFrameSecondary.contentWindow = { scrollTo: value => restored.push(value) };
    f.editor.pendingPreviewScroll = { x: 8, y: 1600 };
    f.editor.restorePreviewScroll(1);
    assert.equal(restored[0].top, 1600);
    assert.equal(restored[0].left, 8);
    assert.equal(restored[0].behavior, 'instant');
    assert.equal(f.calls.length, 0, 'the visible frame should not move');
    assert.equal(f.editor.pendingPreviewScroll, null);
});

test('cross-origin refresh restoration is sent to the incoming frame origin', () => {
    const f = fixture(null);
    f.editor.$refs.previewFrameSecondary.contentDocument = null;
    f.editor.pendingPreviewScroll = { x: 0, y: 900 };
    f.editor.restorePreviewScroll(1);
    assert.equal(f.messages[0][0].type, 'pilot-preview-restore-scroll');
    assert.equal(f.messages[0][1], 'https://frontend.test');
});

test('selection syncs coalesce into one focus adjustment after the inspector settles', () => {
    const f = fixture({ top: 900, bottom: 1100, height: 200 });
    f.editor.requestPreviewFocus();
    f.editor.requestPreviewFocus();
    assert.equal(f.timers.size, 1);
    [...f.timers.values()][0]();
    assert.equal(f.calls.length, 1);
});
