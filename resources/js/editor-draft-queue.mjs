/** Serial, coalescing draft writes. A failed write never discards pending input. */
export class EditorDraftQueue {
    constructor({ save, online = () => navigator.onLine, changed = () => {}, delay = 450 }) {
        Object.assign(this, { save, online, changed, delay });
        this.pending = {};
        this.originals = {};
        this.sequence = 0;
        this.saving = false;
        this.error = '';
        this.conflict = null;
        this.savedAt = null;
    }

    notify() { this.changed(this); }

    edit(edit) {
        const key = `${edit.blockId}:${edit.fieldKey}`;
        const original = this.originals[key] ?? edit.original;
        if (!this.saving && typeof original === 'string' && edit.value === original) delete this.pending[key];
        else this.pending[key] = { ...edit, sequence: ++this.sequence, original };
        if (!this.conflict) this.error = '';
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.flush(), this.delay);
        this.notify();
    }

    async flush() {
        if (this.saving || this.conflict || !Object.keys(this.pending).length) return;
        if (!this.online()) {
            this.error = 'Offline — edits are kept in this tab';
            this.notify();
            return;
        }
        this.saving = true;
        this.error = '';
        this.notify();
        try {
            while (Object.keys(this.pending).length) {
                const [key, edit] = Object.entries(this.pending)[0];
                const result = await this.save(edit);
                if (!result?.saved) {
                    this.conflict = { key, current: result?.current, edit };
                    this.error = 'This field changed in another session. Choose which value to keep.';
                    break;
                }
                this.originals[key] = result.value;
                if (this.pending[key]?.sequence === edit.sequence) delete this.pending[key];
                else this.pending[key].original = result.value;
                this.savedAt = new Date().toISOString();
                this.notify();
            }
        } catch {
            this.error = 'Could not save — edits are kept in this tab';
        } finally {
            this.saving = false;
            this.notify();
        }
    }

    resolveConflict(keepMine) {
        if (!this.conflict) return;
        const { key, current } = this.conflict;
        this.originals[key] = current;
        if (keepMine) this.pending[key].original = current;
        else delete this.pending[key];
        this.conflict = null;
        this.error = '';
        this.notify();
        return this.flush();
    }

    destroy() { clearTimeout(this.timer); }
}
