@props(['options', 'field' => 'sortBy', 'direction' => 'sortDir', 'label' => 'list'])

<div {{ $attributes->class(['flex flex-wrap items-center gap-2']) }} role="group" aria-label="Sort {{ $label }}">
    <span class="text-xs font-medium text-tertiary">Sort</span>
    <select wire:model.live="{{ $field }}" class="cms-select" aria-label="Sort {{ $label }} by">
        @foreach($options as $value => $text)
            <option value="{{ $value }}">{{ $text }}</option>
        @endforeach
    </select>
    <x-jaunt.data.sort-direction
        :value="$this->{$direction}"
        :label="'Sort '.$label.' direction'"
        wire:click="$set('{{ $direction }}', '{{ $this->{$direction} === 'asc' ? 'desc' : 'asc' }}')"
    />
</div>
