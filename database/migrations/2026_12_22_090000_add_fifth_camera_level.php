<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Sunrice\Cms\Support\SiteCache;

/** Tingkat kamera kelima */
return new class extends Migration
{
    public function up(): void
    {
        $this->change('tipe', ['turntable', 'tabs'], 'images_top_3', [
            $this->field('images_top_4', 'media', 'Gambar kamera atas 4', 'Opsional, tingkat kelima', ['types' => ['image'], 'multiple' => true]),
        ]);
    }

    public function down(): void
    {
        $this->change('tipe', ['turntable', 'tabs'], null, [], ['images_top_4']);
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    private function field(string $handle, string $type, string $label, string $instructions = '', array $config = [], array $fields = []): array
    {
        return [
            'handle' => $handle, 'type' => $type, 'label' => $label, 'required' => false,
            'instructions' => $instructions, 'translatable' => false, 'validation' => [],
            'config' => $config, 'fields' => $fields,
        ];
    }

    /**
     * Sisipkan atau hapus field
     *
     * @param  list<string>  $path
     * @param  list<array<string, mixed>>  $add
     * @param  list<string>  $remove
     */
    private function change(string $handle, array $path, ?string $after, array $add, array $remove = []): void
    {
        $blueprint = DB::table('sunrice_blueprints')->where('handle', $handle)->first(['id', 'fields']);
        $fields = json_decode((string) $blueprint?->fields, true);
        if (! is_array($fields)) {
            return;
        }
        $target = &$fields;
        foreach ($path as $step) {
            $at = array_search($step, array_column($target, 'handle'), true);
            if ($at === false) {
                return;
            }
            $target[$at]['fields'] ??= [];
            $target = &$target[$at]['fields'];
        }
        $target = array_values(array_filter($target, fn (array $field): bool => ! in_array($field['handle'] ?? null, $remove, true)));
        $known = array_column($target, 'handle');
        $add = array_values(array_filter($add, fn (array $field): bool => ! in_array($field['handle'], $known, true)));
        $at = array_search($after, $known, true);
        array_splice($target, $at === false ? count($target) : $at + 1, 0, $add);
        unset($target);

        DB::table('sunrice_blueprints')->where('id', $blueprint->id)->update(['fields' => json_encode($fields)]);
        // Segarkan cache
        app(SiteCache::class)->changed("blueprint {$handle} dengan sudut baru");
    }
};
