<?php

namespace Pilot\Core\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Pilot\Core\Livewire\Admin\Assets\AssetPickerModal;
use Pilot\Core\Models\Asset;
use Pilot\Core\Models\AssetFolder;
use Pilot\Core\Models\Space;
use Tests\TestCase;

class AssetPickerModalTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_includes_foldered_assets_and_preserves_search_folder_and_space_filters(): void
    {
        $this->actingAs(User::factory()->create());
        $space = Space::create(['name' => 'VisitMT', 'slug' => 'visitmt']);
        $otherSpace = Space::create(['name' => 'Other', 'slug' => 'other']);
        $folder = AssetFolder::create(['space_id' => $space->id, 'name' => 'Editorial']);
        $nested = AssetFolder::create(['space_id' => $space->id, 'parent_id' => $folder->id, 'name' => 'Lodges']);
        foreach ([$folder->id => 'Editorial photo', $nested->id => 'Lodge photo'] as $folderId => $name) {
            Asset::create(['space_id' => $space->id, 'folder_id' => $folderId, 'disk' => 'public', 'path' => $name.'.jpg', 'filename' => $name.'.jpg', 'display_name' => $name, 'mime' => 'image/jpeg', 'size' => 10]);
        }
        Asset::create(['space_id' => $otherSpace->id, 'disk' => 'public', 'path' => 'other.jpg', 'filename' => 'other.jpg', 'display_name' => 'Other workspace photo', 'mime' => 'image/jpeg', 'size' => 10]);

        Livewire::test(AssetPickerModal::class)
            ->call('open', 'image', false, $space->id)
            ->assertSeeHtml('aria-label="Select Editorial photo"')
            ->assertSeeHtml('aria-label="Select Lodge photo"')
            ->assertDontSee('Other workspace photo')
            ->set('search', 'Lodge')
            ->assertSeeHtml('aria-label="Select Lodge photo"')
            ->assertDontSeeHtml('aria-label="Select Editorial photo"')
            ->set('search', '')
            ->call('selectFolder', $folder->id)
            ->assertSeeHtml('aria-label="Select Editorial photo"')
            ->assertDontSeeHtml('aria-label="Select Lodge photo"')
            ->call('selectFolder', null)
            ->assertSeeHtml('aria-label="Select Lodge photo"');
    }
}
