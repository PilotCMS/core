<?php

namespace Pilot\Core\Livewire\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

trait WithSorting
{
    abstract public function sortOptions(): array;

    public function updatedSortBy(): void
    {
        $this->resetSortPage();
    }

    public function updatedSortDir(): void
    {
        $this->resetSortPage();
    }

    public function setSort(string $column): void
    {
        if (! array_key_exists($column, $this->sortOptions())) {
            return;
        }

        $this->sortDir = $this->sortBy === $column && $this->sortDir === 'asc' ? 'desc' : 'asc';
        $this->sortBy = $column;
        $this->resetSortPage();
    }

    protected function safeSortColumn(): string
    {
        return array_key_exists($this->sortBy, $this->sortOptions())
            ? $this->sortBy
            : array_key_first($this->sortOptions());
    }

    protected function safeSortDirection(): string
    {
        return $this->sortDir === 'desc' ? 'desc' : 'asc';
    }

    protected function applySorting(Builder $query): Builder
    {
        return $query->orderBy($this->safeSortColumn(), $this->safeSortDirection())
            ->orderBy($query->getModel()->getQualifiedKeyName(), $this->safeSortDirection());
    }

    protected function sortCollection(Collection $items): Collection
    {
        return $items->sortBy([
            [$this->safeSortColumn(), $this->safeSortDirection()],
            ['id', $this->safeSortDirection()],
        ], SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    protected function resetSortPage(): void
    {
        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }
}
