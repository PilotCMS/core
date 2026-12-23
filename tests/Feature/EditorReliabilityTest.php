<?php

namespace Pilot\Core\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Pilot\Core\Livewire\Admin\Content\Editor;
use Pilot\Core\Models\Block;
use Pilot\Core\Models\BlockType;
use Pilot\Core\Models\Content;
use Pilot\Core\Models\Space;
use Pilot\Core\Support\Cms\ContentSyncFingerprint;
use Tests\TestCase;

class EditorReliabilityTest extends TestCase
{
    use RefreshDatabase;

    private function editorFixture(): array
    {
        $this->actingAs(User::factory()->create());
        $space = Space::create(['name' => 'VisitMT', 'slug' => 'visitmt']);
        $content = Content::factory()->create(['space_id' => $space->id]);
        BlockType::create(['name' => 'Ch Hero', 'key' => 'ch_hero', 'schema' => ['fields' => [
            ['key' => 'hero_headline', 'type' => 'text', 'label' => 'Headline'],
            ['key' => 'description', 'type' => 'textarea', 'label' => 'Description', 'translatable' => true],
        ]]]);
        $block = Block::factory()->create(['content_id' => $content->id, 'type' => 'ch_hero', 'position' => 0,
            'data' => ['hero_headline' => 'Before', 'description' => ['en' => 'Before', 'fr' => 'Conserver']]]);

        return [$content, $block];
    }

    public function test_nested_tree_and_database_fingerprints_match_without_false_external_changes(): void
    {
        [$content, $first] = $this->editorFixture();
        $parent = Block::factory()->create(['content_id' => $content->id, 'type' => 'ch_hero', 'position' => 1]);
        $child = Block::factory()->create(['content_id' => $content->id, 'parent_block_id' => $parent->id, 'type' => 'ch_hero', 'position' => 0]);
        $tree = $content->blocks()->with('children')->get()->toArray();
        $fingerprint = ContentSyncFingerprint::make($content);
        $this->assertSame($fingerprint, ContentSyncFingerprint::makeFromBlocks($content, $tree));
        $child->update(['data' => ['hero_headline' => 'Remote edit']]);
        $this->assertNotSame($fingerprint, ContentSyncFingerprint::make($content));
    }

    public function test_local_text_saves_preserve_other_fields_locales_and_selection(): void
    {
        [$content, $block] = $this->editorFixture();
        Livewire::test(Editor::class, ['content' => $content])
            ->call('saveLocalBlockField', $block->id, 'hero_headline', 'After', 'Before')
            ->assertReturned(['saved' => true, 'value' => 'After'])
            ->assertSet('selectedBlockId', null)
            ->call('saveLocalBlockField', $block->id, 'description', 'Latest', ['en' => 'Before'])
            ->assertReturned(['saved' => true, 'value' => ['en' => 'Latest', 'fr' => 'Conserver']]);
        $this->assertSame('After', $block->fresh()->data['hero_headline']);
        $this->assertSame('draft', $content->fresh()->status);
    }

    #[DataProvider('pageImageSelections')]
    public function test_page_level_image_selection_replaces_the_image_and_preserves_other_metadata(string $url, string $expected): void
    {
        [$content] = $this->editorFixture();
        $content->update(['meta' => [
            'hero_image' => '/assets/1/original.jpg',
            'summary' => 'Keep this description',
        ]]);

        Livewire::test(Editor::class, ['content' => $content->fresh()])
            ->call('handleAssetSelected', [
                'fieldKey' => 'content-meta:hero_image',
                'asset' => ['url' => $url],
            ])
            ->assertHasNoErrors()
            ->assertSet('saveState', 'saved');

        $this->assertSame($expected, $content->fresh()->meta['hero_image']);
        $this->assertSame('Keep this description', $content->fresh()->meta['summary']);
        $this->assertSame('draft', $content->fresh()->status);
    }

    public static function pageImageSelections(): array
    {
        return [
            'native image' => ['/assets/42/replacement.jpg?v=new-version', '/assets/42/replacement.jpg?v=new-version'],
            'absolute local image' => ['http://localhost/assets/42/replacement.jpg?v=new-version', '/assets/42/replacement.jpg?v=new-version'],
            'external image' => ['https://images.example.test/replacement.jpg?width=1600', 'https://images.example.test/replacement.jpg?width=1600'],
        ];
    }

    public function test_same_field_conflicts_are_recoverable_without_overwriting_the_other_session(): void
    {
        [$content, $block] = $this->editorFixture();
        $editor = Livewire::test(Editor::class, ['content' => $content]);
        $block->update(['data' => [...$block->data, 'hero_headline' => 'Other session']]);
        $editor->call('saveLocalBlockField', $block->id, 'hero_headline', 'Mine', 'Before')
            ->assertReturned(['saved' => false, 'conflict' => true, 'current' => 'Other session']);
        $this->assertSame('Other session', $block->fresh()->data['hero_headline']);
        $editor->call('saveLocalBlockField', $block->id, 'hero_headline', 'Mine', 'Other session')
            ->assertReturned(['saved' => true, 'value' => 'Mine']);
    }

    public function test_external_refresh_does_not_replace_an_inspector_with_unsaved_local_edits(): void
    {
        [$content, $block] = $this->editorFixture();
        $editor = Livewire::test(Editor::class, ['content' => $content])->set('hasLocalEdits', true);
        $block->update(['data' => [...$block->data, 'hero_headline' => 'Other session']]);
        $editor->call('syncExternalChanges')
            ->assertSet('editorSyncVersion', 1)
            ->assertSet('blocks.0.data.hero_headline', 'Before')
            ->assertSet('conflictMessage', 'Another session changed this page. Your local edits are preserved.');
    }

    public function test_retry_after_a_lost_save_response_is_idempotent(): void
    {
        [$content, $block] = $this->editorFixture();
        Livewire::test(Editor::class, ['content' => $content])
            ->call('saveLocalBlockField', $block->id, 'hero_headline', 'After', 'Before')
            ->call('saveLocalBlockField', $block->id, 'hero_headline', 'After', 'Before')
            ->assertReturned(['saved' => true, 'value' => 'After']);
        $this->assertSame('After', $block->fresh()->data['hero_headline']);
    }

    public function test_local_saves_cannot_write_another_document(): void
    {
        [$content, $block] = $this->editorFixture();
        $other = Content::factory()->create(['space_id' => $content->space_id]);
        Livewire::test(Editor::class, ['content' => $other])
            ->call('saveLocalBlockField', $block->id, 'hero_headline', 'Wrong document', 'Before')
            ->assertStatus(404);
        $this->assertSame('Before', $block->fresh()->data['hero_headline']);
    }

    public function test_reordering_preserves_selection_announces_position_and_can_be_undone(): void
    {
        [$content, $first] = $this->editorFixture();
        $second = Block::factory()->create(['content_id' => $content->id, 'type' => 'ch_hero', 'position' => 1, 'data' => ['hero_headline' => 'Second']]);
        $editor = Livewire::test(Editor::class, ['content' => $content])
            ->call('moveBlockUp', $first->id)->assertSet('saveState', 'saved')
            ->call('moveBlockUp', $second->id)->assertSet('selectedBlockId', $second->id)
            ->assertDispatched('block-position-announced');
        $this->assertSame(0, $second->fresh()->position);
        $editor->call('undoLastChange');
        $this->assertSame(['Before', 'Second'], $content->blocks()->orderBy('position')->get()->map(fn ($block) => $block->data['hero_headline'])->all());
    }
}
