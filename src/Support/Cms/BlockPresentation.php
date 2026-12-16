<?php

namespace Pilot\Core\Support\Cms;

use Illuminate\Support\Str;
use Pilot\Core\Models\BlockType;

class BlockPresentation
{
    public static function sortKey(BlockType $type): string
    {
        $presentation = self::for($type);
        $priority = match ($presentation['group']) {
            'Page introductions' => 0, 'Content' => 1, 'Media' => 2, 'Layout' => 3, default => 4,
        };

        return $priority.' '.$presentation['name'];
    }

    public static function for(?BlockType $type, string $fallback = ''): array
    {
        $schema = $type?->schema ?? [];
        $name = $schema['editorial_name'] ?? preg_replace('/^(ch|component)[ _-]+/i', '', $type?->name ?? $fallback);
        $name = $schema['editorial_name'] ?? match ($type?->key) {
            'ch_hero' => 'Hero with image or video',
            'hero' => 'Seasonal hero',
            'home_hero' => 'Homepage hero',
            'ch_intro' => 'Introduction',
            'ch_intro_point' => 'Supporting introduction point',
            default => $name,
        };
        $purpose = strtolower(($type?->key ?? $fallback).' '.$name);
        [$group, $description, $layout] = match (true) {
            str_contains($purpose, 'hero') => ['Page introductions', 'Open the page with a headline, supporting copy and a wide image. Video is used when supplied.', 'hero'],
            str_contains($purpose, 'intro_point') => ['Page introductions', 'Add a supporting title and short text alongside an introduction.', 'intro'],
            str_contains($purpose, 'intro') => ['Page introductions', 'Introduce a story or section with a heading and supporting text.', 'intro'],
            (bool) ($schema['can_contain_blocks'] ?? false) => ['Layout', 'Arrange related blocks inside a section or columns.', 'columns'],
            str_contains($purpose, 'image'), str_contains($purpose, 'gallery'), str_contains($purpose, 'video') => ['Media', 'Add visual content with a caption or accessible description.', 'media'],
            default => ['Content', 'Add '.Str::lower($name).' content. Select the block to edit its fields.', 'text'],
        };

        return ['name' => $name, 'group' => $schema['editorial_group'] ?? $group,
            'description' => ($schema['description'] ?? '') ?: $description, 'layout' => $layout];
    }
}
