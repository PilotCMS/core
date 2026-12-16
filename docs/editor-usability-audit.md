# Editor audit implementation — 15 December 2026

Core branch: `codex/editor-usability-audit` in `/Users/kylemcgowan/PilotCMS/core`.
Preview SDK companion branch: `codex/editor-preview-scroll` in `/Users/kylemcgowan/PilotCMS/pilot-laravel`.

## Behavior

- Top-level text and textarea fields patch a compatible frontend immediately. A separate, serial queue coalesces typing after 450 ms and saves each field without replacing the inspector. Newer input survives an in-flight write. Links, rich text, repeaters, and other structured fields retain their existing persistence paths.
- Failed and offline writes stay in memory in the current tab. Retry and reconnect resume the queue. Navigation warns only while edits remain pending. Reverting a scalar field before its save clears the pending change.
- Each local write compares the field's original value under a database row lock. A conflict keeps the local text and offers the latest saved value alongside “Use latest saved” and “Keep my edit.” Retries after a lost success response are idempotent. Other locales and fields survive writes.
- External refreshes defer inspector replacement while local edits remain. Canonical block fingerprints prevent nested tree ordering from falsely appearing to be another session's edit.
- Preview replacement loads behind the current canvas. Media gets at most 1.2 seconds to settle; missing or stalled images never reject a rendered document. An iframe document load also works without a bridge handshake. Initial loads have a stable placeholder. A 15-second timeout labels failure and offers retry while preserving the previous view. Mode, device, and local draft state survive server morphs. The companion bridge reports scroll through the existing origin-checked message channel, allowing cross-origin scroll restoration before a frame swap.
- Image selection is staged in the browser. Tiles retain a border/check, and the footer shows the full filename, dimensions when available, and MIME type. “Use image” applies the choice; Cancel does not. Filtering preserves the staged choice. The larger picker reuses Core's resized, versioned thumbnail URLs and cache; grid and list thumbnails have placeholders and error/retry states. Hidden pickers do not query the asset library.
- Compose cards recognize prefixed field names, display entered copy and thumbnails, and label empty blocks. Selection labels stay inside cards; hover outlines do not cover content. Move controls have disabled boundaries and 36-pixel targets. Alt+Shift+ArrowUp/Down reorders, announces the position, and retains selection. Existing revision undo reverses the change.
- Editorial names, purpose groups, descriptions, and representative layout guides help distinguish hero variants and introductions. `editorial_name`, `editorial_group`, and `description` schema metadata override the defaults. Insertion location is shown before choosing a block.
- The title stays on one row. Saved time, workspace, and publication status appear in a hover/focus tooltip; pending saves, conflicts, errors, and Retry remain visible. Draft saves remain separate from Publish, which is disabled while local text is pending. Routine autosave toasts are suppressed in the editor. Device labels show the selected size; tablet/mobile frames retain their actual widths when the workspace is narrower and can be panned horizontally. Add Block occupies a separate gutter and uses theme-aware foreground colors. Compose uses a flat background, and every block toolbar control has the same 36-pixel target. Width interpolation was removed; reduced-motion rules cover workspace, picker, and chooser transitions.

## VisitMT local integration

The local CMS at `https://pilot-visitmt.test` now resolves `pilotcms/core` through a Composer path repository pointing to the Core checkout. Its `0.2.15` path version is a local resolver alias, not a released version. Composer updated only Core. Original Composer files were copied to `/tmp/pilot-audit-backup`.

VisitMT has a custom native inspector, so its `schema-field.blade.php` includes Core's shared `local-text-control` partial for top-level text/textarea fields. Its custom content editor skips irrelevant parent renders for nested asset events. Core uses a separate `block-asset-applied` event to avoid colliding with the native inspector's `asset-selected` listener.

The frontend at `/Users/kylemcgowan/Herd/visitmt_pilot` marks hero headline/description and intro text with the existing SDK field attributes. Empty hero text remains patchable in preview. A local `resources/views/vendor/pilot/editor-bridge.blade.php` override contains the companion SDK scroll reporting and visible-media readiness changes. Production frontends need equivalent field annotations and the updated bridge; unsupported fields fall back to a labeled background reload.

No published content was edited or published. The original temporary draft at `/admin/content/864/editor` demonstrates the new headline, description, and explicitly confirmed image. Test insertions and reorders were undone.

## Verification

Run from the local CMS project:

```sh
vendor/bin/phpunit -c phpunit.xml /Users/kylemcgowan/PilotCMS/core/tests
php artisan test tests/Feature/NativeBlockEditorTest.php
node --test /Users/kylemcgowan/PilotCMS/core/tests/Unit/*.test.mjs
PATH=/opt/homebrew/opt/node/bin:$PATH npm run build
```

Results: 21 Core PHP tests (111 assertions), eight VisitMT native-editor tests (25 assertions), five queue JavaScript tests, two cross-origin scroll serialization tests, and a production asset build passed. Pint and `git diff --check` passed. The SDK's four selection tests, two scroll reporting tests, and three media-readiness tests also passed with Node's test runner.

Chrome checks on the temporary draft confirmed:

- Headline and description changed in the iframe while the toolbar still read “Unsaved edits”; both survived reload.
- A selected image showed a persistent check, filename, and dimensions before insertion. Use image closed the picker and populated the matching inspector image. Search narrowed the library; selecting another image then cancelling retained the applied image.
- Populated Compose summaries remained visible; keyboard reordering announced position 1 of 2 and retained selection. Undo restored the prior order.
- Compose and device choices survived server refreshes after guarding the Alpine workspace attributes from morphing.
- Replacing an image in the separate-domain frontend retained the scroll position at exactly 971.5 px. Reactive coordinates are copied into a plain message payload to avoid structured-clone errors. Visible-media readiness also avoids waiting for unrelated analytics requests.
- At a 1280×900 workspace, iframe elements measured 768 px for tablet and 390 px for mobile; the Add Block control started 12 px below the frame. The temporary browser viewport override was reset afterwards.

Offline, slow-save, retry, and simultaneous-field-conflict behavior were exercised through deterministic queue and Livewire tests. These are not browser network-throttling measurements. Full screen-reader, reduced-motion emulation, large-page, cold/warm-network, and first-time-editor studies remain follow-up validation.

## Local performance sampling

`window.PilotEditorMetrics.summary()` returns count, p50, and p95 in milliseconds from a bounded 200-sample in-memory buffer. It sends no telemetry and records no field values. Samples include preview readiness, edit-to-preview DOM acknowledgement, save completion, picker readiness, thumbnail readiness, device changes, and long tasks where the browser supports them. DOM acknowledgement is not a paint or dropped-frame measurement. Collect repeated cold/warm runs and a browser Performance trace before setting latency/frame budgets.

The microinteractions skill diagnostic currently scores 8/10 (six of eight rows): visible triggers/states, predictable rules, immediate feedback, proportionate feedback, and explicit modes are addressed. Progressive reduction over repeated use is not implemented; first-time learnability still needs a study. These two unchecked rows are follow-up validation/design work, not an accessibility certification.


## Follow-up: false preview failures

The initial media gate incorrectly rejected an entire page if one image failed. Governor’s Welcome reproduced this with a missing signature image (`greg-signature-2.png`, natural width 0 and rendered height 0), although its heading and body were already rendered behind the failure overlay.

The bridge now announces document readiness separately, excludes hidden, empty-source and deferred lazy images from the media gate, and bounds replacement-media waiting to 1200 ms. Broken or slow media produces a non-blocking warning; late successful loads clear that warning without reloading the document. Core accepts older bridges’ asset-failure messages as usable documents with a warning, accepts a genuine iframe document load without a bridge handshake, and reserves the blocking failure state for navigation that never produces a usable document. Readiness is idempotent so window load and bridge messages cannot swap or reposition the same frame twice.

Read-only browser verification passed on Governor’s Welcome (405), Home A (817), Order Guidebooks (294), and Home (821). The editor was left open on the repaired Governor’s Welcome preview. The missing signature asset itself was not replaced, and no content was edited or published during this fix.

Validation for the follow-up: 21 Core PHP tests, 23 Core JavaScript tests, 12 SDK JavaScript tests, Blade compilation, and the VisitMT production asset build passed. Regression cases cover broken/hidden/lazy/empty-source/stalled images, late media completion, a document loading without a bridge, blank-frame events, real navigation timeouts, and duplicate/late readiness events.
