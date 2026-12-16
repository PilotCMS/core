@props(['value' => 'asc', 'label' => 'Sort direction'])

@php
    $ascending = $value !== 'desc';
    $currentDirection = $ascending ? 'ascending' : 'descending';
    $nextDirection = $ascending ? 'descending' : 'ascending';
@endphp

<button
    type="button"
    {{ $attributes->class(['cms-btn cms-btn-secondary']) }}
    aria-label="{{ $label }}: {{ $currentDirection }}. Switch to {{ $nextDirection }}"
    title="{{ ucfirst($currentDirection) }}; switch to {{ $nextDirection }}"
>
    <span wire:key="sort-direction-{{ $label }}-{{ $value }}" class="inline-flex">
        <x-jaunt.icon :name="$ascending ? 'arrow-down-a-z' : 'arrow-down-z-a'" size="sm" />
    </span>
</button>
