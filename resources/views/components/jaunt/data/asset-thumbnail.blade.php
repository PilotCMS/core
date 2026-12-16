@props(['asset'])
<div x-data="{ loaded: false, failed: false, retry: 0, started: performance.now() }" {{ $attributes->class('relative overflow-hidden bg-sunken') }}>
    <span x-show="!loaded &amp;&amp; !failed" class="absolute inset-0 flex items-center justify-center p-1 text-center text-[10px] text-tertiary" role="status">Loading…</span>
    <img x-bind:src="@js($asset->thumbnailRelativeUrl()) + (retry ? (@js($asset->thumbnailRelativeUrl()).includes('?') ? '&amp;' : '?') + 'retry=' + retry : '')"
        alt="{{ $asset->displayName() }}" width="640" height="480" decoding="async" loading="lazy"
        x-on:load="loaded = true; failed = false; window.PilotEditorMetrics?.record('thumbnail-ready', started)"
        x-on:error="failed = true" x-bind:class="loaded ? 'opacity-100' : 'opacity-0'" class="absolute inset-0 h-full w-full object-cover" />
    <span x-show="failed" x-cloak class="absolute inset-0 flex flex-col items-center justify-center gap-1 bg-sunken p-1 text-center text-[10px] text-secondary">
        Unavailable
        <span role="button" tabindex="0" aria-label="Retry thumbnail for {{ $asset->displayName() }}"
            x-on:click.stop="failed = false; loaded = false; started = performance.now(); retry = Date.now()"
            x-on:keydown.enter.stop.prevent="failed = false; loaded = false; started = performance.now(); retry = Date.now()"
            x-on:keydown.space.stop.prevent="failed = false; loaded = false; started = performance.now(); retry = Date.now()"
            class="rounded border border-default bg-card px-1 py-1 underline">Retry</span>
    </span>
</div>
