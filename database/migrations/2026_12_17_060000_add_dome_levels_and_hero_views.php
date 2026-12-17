<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Sunrice\Cms\Support\SiteCache;

/** Tingkat kamera, sudut hero */
return new class extends Migration
{
    public function up(): void
    {
        $images = ['types' => ['image'], 'multiple' => true];
        $this->change('tipe', ['turntable', 'tabs'], 'images_top', [
            $this->field('images_top_2', 'media', 'Gambar kamera atas 2', 'Opsional, lebih tinggi', $images),
            $this->field('images_top_3', 'media', 'Gambar kamera atas 3', 'Opsional, paling tinggi', $images),
        ]);

        $letters = ['options' => array_map(fn (string $letter): array => ['value' => $letter, 'label' => $letter], ['A', 'B', 'C'])];
        $this->change('project', ['hero'], 'media', [
            $this->field('views', 'repeater', 'Sudut hero', 'Urutan: A, B, C. Menggantikan Media', ['max' => 3], [
                $this->field('name', 'text', 'Nama'),
            ]),
            $this->field('moves', 'repeater', 'Transisi hero', 'Arah balik otomatis', ['max' => 3], [
                [...$this->field('from', 'select', 'Dari sudut', '', $letters), 'width' => 50],
                [...$this->field('to', 'select', 'Ke sudut', '', $letters), 'width' => 50],
                $this->field('images', 'media', 'Gambar transisi', 'Urut nama file', $images),
            ]),
        ]);
    }

    public function down(): void
    {
        $this->change('tipe', ['turntable', 'tabs'], null, [], ['images_top_2', 'images_top_3']);
        $this->change('project', ['hero'], null, [], ['views', 'moves']);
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
