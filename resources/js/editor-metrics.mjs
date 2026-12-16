/** Bounded, local-only timings; never records field values or sends telemetry. */
export class EditorMetrics {
    constructor(limit = 200) { this.limit = limit; this.samples = []; }
    record(name, start, end = performance.now()) {
        const duration = Math.max(0, end - start);
        this.samples.push({ name, duration });
        if (this.samples.length > this.limit) this.samples.shift();
        performance.measure(`pilot:${name}`, { start, duration });
        // Keep the Performance timeline bounded too.
        performance.clearMeasures(`pilot:${name}`);
    }
    summary() {
        return Object.fromEntries([...new Set(this.samples.map(s => s.name))].map(name => {
            const values = this.samples.filter(s => s.name === name).map(s => s.duration).sort((a, b) => a - b);
            const percentile = p => Math.round(values[Math.max(0, Math.ceil(values.length * p) - 1)] * 10) / 10;
            return [name, { count: values.length, p50: percentile(.5), p95: percentile(.95) }];
        }));
    }
}
