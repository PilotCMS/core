<?php

namespace Pilot\Core\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Pilot\Core\Livewire\Admin;
use Pilot\Core\Models\Activity;
use Pilot\Core\Models\Asset;
use Pilot\Core\Models\BlockType;
use Pilot\Core\Models\CmsSetting;
use Pilot\Core\Models\Content;
use Pilot\Core\Models\ContentType;
use Pilot\Core\Models\Datasource;
use Pilot\Core\Models\Space;
use Tests\TestCase;

require_once __DIR__.'/../../src/Livewire/Concerns/WithSorting.php';
foreach (['Content', 'Assets', 'Blocks', 'ContentTypes', 'Datasources', 'Users', 'Spaces', 'Activity', 'Settings'] as $area) {
    require_once __DIR__.'/../../src/Livewire/Admin/'.$area.'/Index.php';
}
require_once __DIR__.'/../../src/Livewire/Admin/Assets/AssetPickerModal.php';

class ListSortingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->app['view']->getFinder()->prependLocation(__DIR__.'/../../resources/views');
        $this->app['view']->addNamespace('source-sort-tests', __DIR__.'/../../resources/views');
    }

    public function test_named_lists_default_to_ascending_and_support_descending_with_safe_fallbacks(): void
    {
        $space = Space::create(['name' => 'Test', 'slug' => 'test']);
        foreach (['Zulu', 'Alpha'] as $name) {
            Content::create(['space_id' => $space->id, 'name' => $name, 'slug' => strtolower($name), 'type' => 'page']);
            ContentType::create(['name' => $name, 'key' => strtolower($name)]);
            BlockType::create(['name' => $name, 'key' => strtolower($name), 'schema' => ['fields' => []]]);
            Datasource::create(['space_id' => $space->id, 'name' => $name, 'slug' => strtolower($name)]);
            Asset::create(['space_id' => $space->id, 'filename' => $name.'.jpg', 'path' => $name.'.jpg', 'disk' => 'public', 'mime' => 'image/jpeg', 'size' => 10]);
        }
        $cases = [
            [new Admin\Content\Index, fn ($c) => $c->getContentTreeProperty()->pluck('content.name')->all()],
            [new Admin\Blocks\Index, fn ($c) => $c->getBlockTypesProperty()->pluck('name')->all()],
            [new Admin\ContentTypes\Index, fn ($c) => $c->render()->getData()['contentTypes']->pluck('name')->all()],
            [new Admin\Datasources\Index, fn ($c) => $c->render()->getData()['datasources']->pluck('name')->all()],
        ];
        foreach ($cases as [$component, $names]) {
            $this->assertSame('asc', $component->sortDir);
            $this->assertSame(['Alpha', 'Zulu'], $names($component));
            $component->sortDir = 'desc';
            $this->assertSame(['Zulu', 'Alpha'], $names($component));
            $component->sortBy = 'invalid_column';
            $component->sortDir = 'invalid_direction';
            $this->assertSame(['Alpha', 'Zulu'], $names($component));
        }
        foreach ([new Admin\Assets\Index, new Admin\Assets\AssetPickerModal] as $assets) {
            $assets->spaceId = $space->id;
            if ($assets instanceof Admin\Assets\AssetPickerModal) {
                $assets->open('image', false, $space->id);
            }
            $this->assertSame('asc', $assets->sortDir);
            $this->assertSame(['Alpha.jpg', 'Zulu.jpg'], $assets->render()->getData()['assets']->pluck('filename')->all());
            $assets->sortDir = 'desc';
            $this->assertSame(['Zulu.jpg', 'Alpha.jpg'], $assets->render()->getData()['assets']->pluck('filename')->all());
        }
    }

    public function test_sort_controls_reset_pagination_and_keep_filters_and_direction(): void
    {
        Space::create(['name' => 'Test', 'slug' => 'test']);
        Livewire::test(Admin\Content\Index::class)
            ->assertSet('sortBy', 'name')->assertSet('sortDir', 'asc')
            ->set('search', 'Alpha')->set('typeFilter', 'page')
            ->call('setPage', 3)->set('sortDir', 'desc')
            ->assertSet('paginators.page', 1)
            ->call('setPage', 2)->set('sortBy', 'updated_at')
            ->assertSet('paginators.page', 1)
            ->assertSet('sortDir', 'desc')->assertSet('search', 'Alpha')->assertSet('typeFilter', 'page')
            ->assertSeeHtml('Sort content direction: descending. Switch to ascending')
            ->assertSeeHtml('data-lucide="arrow-down-z-a"')
            ->set('sortDir', 'asc')
            ->assertSeeHtml('Sort content direction: ascending. Switch to descending')
            ->assertSeeHtml('data-lucide="arrow-down-a-z"');
    }

    public function test_spaces_users_and_activity_have_ascending_defaults_and_reversible_order(): void
    {
        Space::create(['name' => 'Zulu', 'slug' => 'zulu']);
        Space::create(['name' => 'Alpha', 'slug' => 'alpha']);
        $spaces = new Admin\Spaces\Index;
        $this->assertSame(['Alpha', 'Zulu'], $spaces->render()->getData()['spaces']->pluck('name')->all());
        $spaces->sortDir = 'desc';
        $this->assertSame(['Zulu', 'Alpha'], $spaces->render()->getData()['spaces']->pluck('name')->all());
        User::factory()->create(['name' => 'Sort fixture Zulu']);
        User::factory()->create(['name' => 'Sort fixture Alpha']);
        $users = new Admin\Users\Index;
        $users->search = 'Sort fixture';
        $this->assertSame(['Sort fixture Alpha', 'Sort fixture Zulu'], $users->render()->getData()['users']->pluck('name')->all());
        $users->sortDir = 'desc';
        $this->assertSame(['Sort fixture Zulu', 'Sort fixture Alpha'], $users->render()->getData()['users']->pluck('name')->all());

        CmsSetting::set('zulu', true);
        CmsSetting::set('alpha', true);
        CmsSetting::set('preview_secret', 'must remain hidden');
        $settings = new Admin\Settings\Index;
        $this->assertSame(['alpha', 'zulu'], $settings->render()->getData()['settings']->pluck('key')->all());
        $settings->sortDir = 'desc';
        $this->assertSame(['zulu', 'alpha'], $settings->render()->getData()['settings']->pluck('key')->all());

        foreach (['Zulu', 'Alpha'] as $action) {
            $activity = Activity::create(['action' => $action, 'user_id' => auth()->id(), 'subject_type' => User::class, 'subject_id' => auth()->id()]);
            $activity->created_at = now()->subDays($action === 'Alpha' ? 2 : 1);
            $activity->save();
        }
        $activities = new Admin\Activity\Index;
        $this->assertSame(['Alpha', 'Zulu'], $activities->render()->getData()['activities']->pluck('action')->all());
        $activities->sortDir = 'desc';
        $this->assertSame(['Zulu', 'Alpha'], $activities->render()->getData()['activities']->pluck('action')->all());

    }

    public function test_datasource_entry_sorting_does_not_change_saved_positions(): void
    {
        $space = Space::create(['name' => 'Test', 'slug' => 'test']);
        $datasource = Datasource::create(['space_id' => $space->id, 'name' => 'Test', 'slug' => 'test']);
        $datasource->entries()->create(['key' => 'zulu', 'value' => ['en' => 'Zulu'], 'order' => 0]);
        $datasource->entries()->create(['key' => 'alpha', 'value' => ['en' => 'Alpha'], 'order' => 1]);
        $index = new Admin\Datasources\Index;
        $index->spaceId = $space->id;
        $index->selectedDatasourceId = $datasource->id;
        $this->assertSame(['zulu', 'alpha'], $index->render()->getData()['entries']->pluck('key')->all());
        $index->entrySortBy = 'key';
        $this->assertSame(['alpha', 'zulu'], $index->render()->getData()['entries']->pluck('key')->all());
        $index->entrySortDir = 'desc';
        $this->assertSame(['zulu', 'alpha'], $index->render()->getData()['entries']->pluck('key')->all());
        $this->assertSame(['zulu', 'alpha'], $datasource->entries()->pluck('key')->all());
    }
}
