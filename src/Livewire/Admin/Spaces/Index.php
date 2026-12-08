<?php

namespace Pilot\Core\Livewire\Admin\Spaces;

use Livewire\Attributes\Url;
use Livewire\Component;
use Pilot\Core\Livewire\Concerns\WithSorting;
use Pilot\Core\Models\Space;

class Index extends Component
{
    use WithSorting;

    #[Url(as: 'sort', except: 'name')]
    public string $sortBy = 'name';

    #[Url(as: 'dir', except: 'asc')]
    public string $sortDir = 'asc';

    public function sortOptions(): array
    {
        return ['name' => 'Name', 'slug' => 'Slug', 'contents_count' => 'Contents', 'assets_count' => 'Assets', 'datasources_count' => 'Datasources', 'created_at' => 'Created'];
    }

    public function deleteSpace($id)
    {
        $space = Space::findOrFail($id);

        if ($space->contents()->exists()) {
            $this->addError('space', 'Delete or move this space\'s content before deleting the space.');
            $this->dispatch('error', message: 'Delete or move this space\'s content before deleting the space.');

            return;
        }

        $space->delete();

        $this->dispatch('space-deleted');
    }

    public function render()
    {
        return view('livewire.admin.spaces.index', [
            'spaces' => $this->applySorting(Space::withCount(['contents', 'assets', 'datasources']))->get(),
        ])->layout('layouts.admin');
    }
}
