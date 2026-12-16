import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
const source = readFileSync(new URL('../../resources/views/livewire/admin/content/editor.blade.php', import.meta.url), 'utf8');
const start = source.indexOf('        restorePreviewScroll(index =');
const code = source.slice(start, source.indexOf('        editLocalField(', start));

for (const inaccessible of ['null', 'throws']) test(`cross-origin scroll restoration serializes Alpine proxy coordinates when contentDocument ${inaccessible}`, () => {
    let posted;
    const frame = { src: 'https://frontend.test/preview', contentWindow: { postMessage: (message, origin) => {
        // postMessage structured-clones its payload and rejects reactive proxies.
        posted = { message: structuredClone(message), origin };
    } } };
    Object.defineProperty(frame, 'contentDocument', { get() { if (inaccessible === 'throws') throw new Error('SecurityError'); return null; } });
    const editor = vm.runInNewContext(`({${code}})`, { URL, window: { location: { href: 'https://cms.test' } } });
    editor.activePreviewFrameIndex = 0;
    editor.$refs = { previewFramePrimary: frame };
    editor.pendingPreviewScroll = new Proxy({ x: 12, y: 971.5 }, {});
    editor.restorePreviewScroll();
    assert.deepEqual(posted.message.position, { x: 12, y: 971.5 });
    assert.equal(posted.origin, 'https://frontend.test');
    assert.equal(editor.pendingPreviewScroll, null);
});
