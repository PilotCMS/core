@props(['options', 'field' => 'sortBy', 'direction' => 'sortDir', 'label' => 'list'])

<div {{ $attributes->class(['flex flex-wrap items-center gap-2']) }} role="group" aria-label="Sort {{ $label }}">
    <span class="text-xs font-medium text-tertiary">Sort</span>
    <select wire:model.live="{{ $field }}" class="cms-select" aria-label="Sort {{ $label }} by">
        @foreach($options as $value => $text)
            <option value="{{ $value }}">{{ $text }}</option>
        @endforeach
    </select>
    <select wire:model.live="{{ $direction }}" class="cms-select" aria-label="Sort {{ $label }} direction">
        <option value="asc">Ascending</option>
        <option value="desc">Descending</option>
    </select>
</div>
