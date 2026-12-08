<?php

namespace Pilot\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Pilot\Core\Livewire\Admin\Content\Index;
use Pilot\Core\Models\Content;
use Pilot\Core\Models\Space;
use Tests\TestCase;

require_once __DIR__.'/../../src/Livewire/Admin/Content/Index.php';

class ContentFoldersTest extends TestCase
{
    use RefreshDatabase;

    public function test_expanded_folders_show_nested_pages_in_all_and_folder_views(): void
    {
        $space = Space::create(['name' => 'Test', 'slug' => 'test']);
        $folder = Content::create(['space_id' => $space->id, 'name' => 'Folder', 'slug' => 'folder', 'type' => 'folder']);
        $nested = Content::create(['space_id' => $space->id, 'parent_id' => $folder->id, 'name' => 'Nested', 'slug' => 'nested', 'type' => 'folder']);
        $page = Content::create(['space_id' => $space->id, 'parent_id' => $nested->id, 'name' => 'Page', 'slug' => 'page', 'type' => 'page']);
        $index = new Index;
        $index->sortBy = 'name';

        foreach (['all', 'folder'] as $filter) {
            $index->typeFilter = $filter;
            $index->expandedFolderIds = [];
            $this->assertSame([$folder->id], $index->getContentTreeProperty()->pluck('content.id')->all());
            $index->toggleFolder($folder->id);
            $index->toggleFolder($nested->id);
            $rows = $index->getContentTreeProperty();
            $this->assertSame([$folder->id, $nested->id, $page->id], $rows->pluck('content.id')->all());
            $this->assertSame([0, 1, 2], $rows->pluck('depth')->all());
            $index->toggleFolder($folder->id);
            $this->assertSame([$folder->id], $index->getContentTreeProperty()->pluck('content.id')->all());
        }

        $index->typeFilter = 'page';
        $this->assertSame([$page->id], $index->getContentTreeProperty()->pluck('content.id')->all());
        $index->typeFilter = 'all';
        $index->search = 'Page';
        $this->assertSame([$page->id], $index->getContentTreeProperty()->pluck('content.id')->all());
    }
}
