@php
    $controlId = 'block-field-'.$blockId.'-'.$field['key'];
    $controlClass = $inputClass ?? 'w-full rounded-lg border border-slate-200 bg-white p-2.5 text-sm text-slate-700 shadow-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500';
@endphp
@if(($field['type'] ?? 'text') === 'textarea')
    <textarea wire:ignore id="{{ $controlId }}" aria-label="{{ $field['label'] ?? $field['key'] }}" @required($field['required'] ?? false) rows="{{ $field['rows'] ?? 4 }}" class="{{ $controlClass }}"
        x-init="if (localEdits[{{ $blockId }} + ':' + @js($field['key'])]) $el.value = localEdits[{{ $blockId }} + ':' + @js($field['key'])].value"
        x-on:input="$dispatch('pilot-local-field', { blockId: {{ $blockId }}, fieldKey: @js($field['key']), value: $event.target.value, original: @js($original) })"
        x-on:pilot-field-resolved.window="if ($event.detail.blockId === {{ $blockId }} &amp;&amp; $event.detail.fieldKey === @js($field['key'])) $el.value = $event.detail.value"
    >{{ $value }}</textarea>
@else
    <input wire:ignore id="{{ $controlId }}" type="text" aria-label="{{ $field['label'] ?? $field['key'] }}" @required($field['required'] ?? false) value="{{ $value }}" placeholder="{{ $field['placeholder'] ?? '' }}" class="{{ $controlClass }}"
        x-init="if (localEdits[{{ $blockId }} + ':' + @js($field['key'])]) $el.value = localEdits[{{ $blockId }} + ':' + @js($field['key'])].value"
        x-on:input="$dispatch('pilot-local-field', { blockId: {{ $blockId }}, fieldKey: @js($field['key']), value: $event.target.value, original: @js($original) })"
        x-on:pilot-field-resolved.window="if ($event.detail.blockId === {{ $blockId }} &amp;&amp; $event.detail.fieldKey === @js($field['key'])) $el.value = $event.detail.value"
    />
@endif
