import test from 'node:test';
import assert from 'node:assert/strict';
import { EditorDraftQueue } from '../../resources/js/editor-draft-queue.mjs';
const edit = (value, fieldKey = 'headline') => ({ blockId: 1, fieldKey, value, original: 'Before' });
const fixture = (t, options) => {
    const queue = new EditorDraftQueue({ delay: 60_000, online: () => true, ...options });
    t.after(() => queue.destroy());
    return queue;
};

test('rapid typing coalesces, fields save in order, and acknowledged values become the next baseline', async t => {
    const writes = [];
    const q = fixture(t, { save: async input => { writes.push(input); return { saved: true, value: input.value }; } });
    q.edit(edit('H')); q.edit(edit('Headline')); q.edit(edit('Description', 'description'));
    await q.flush();
    assert.deepEqual(writes.map(w => w.value), ['Headline', 'Description']);
    q.edit(edit('Headline again')); await q.flush();
    assert.equal(writes[2].original, 'Headline');
    assert.deepEqual(q.pending, {});
});

test('typing during a slow save preserves newer input and serializes its follow-up', async t => {
    const writes = [];
    let release;
    const q = fixture(t, { save: input => { writes.push(input); return writes.length === 1
        ? new Promise(resolve => { release = resolve; }) : Promise.resolve({ saved: true, value: input.value }); } });
    q.edit(edit('First'));
    const saving = q.flush();
    q.edit(edit('Latest'));
    await q.flush();
    assert.equal(writes.length, 1);
    release({ saved: true, value: 'First' });
    await saving;
    assert.deepEqual(writes.map(w => [w.value, w.original]), [['First', 'Before'], ['Latest', 'First']]);
    assert.deepEqual(q.pending, {});
});

test('offline and failed saves retain edits, then retry on reconnect', async t => {
    let online = false, failure = true;
    const q = fixture(t, { online: () => online, save: async input => {
        if (failure) throw new Error('Network failed');
        return { saved: true, value: input.value };
    } });
    q.edit(edit('Keep me')); await q.flush();
    assert.match(q.error, /Offline/); assert.equal(q.pending['1:headline'].value, 'Keep me');
    online = true; await q.flush();
    assert.match(q.error, /Could not save/); assert.equal(q.pending['1:headline'].value, 'Keep me');
    failure = false; await q.flush(); assert.deepEqual(q.pending, {}); assert.equal(q.error, '');
});

test('conflicts pause writes until an explicit choice, then preserve the chosen value', async t => {
    let conflicting = true;
    const writes = [];
    const q = fixture(t, { save: async input => { writes.push(input); return conflicting
        ? { saved: false, current: 'Other session' } : { saved: true, value: input.value }; } });
    q.edit(edit('Mine')); await q.flush(); await q.flush();
    assert.equal(writes.length, 1); assert.equal(q.pending['1:headline'].value, 'Mine');
    conflicting = false; await q.resolveConflict(true);
    assert.equal(writes[1].original, 'Other session'); assert.deepEqual(q.pending, {});
    conflicting = true; q.edit(edit('Discard mine')); await q.flush();
    await q.resolveConflict(false); assert.deepEqual(q.pending, {});
    assert.equal(q.originals['1:headline'], 'Other session');
});


test('typing then reverting before a save leaves no unsaved change', async t => {
    let writes = 0;
    const q = fixture(t, { save: async () => { writes++; } });
    q.edit(edit('Changed')); q.edit(edit('Before'));
    assert.deepEqual(q.pending, {});
    await q.flush(); assert.equal(writes, 0);
});
