<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Sunrice\Cms\Support\SiteCache;

/** Frame kamera atas */
return new class extends Migration
{
    public function up(): void
    {
        $this->change(function (array $children): array {
            if (collect($children)->contains('handle', 'images_top')) {
                return $children;
            }
            $at = collect($children)->search(fn (array $child): bool => ($child['handle'] ?? null) === 'images');
            $field = [
                'handle' => 'images_top', 'type' => 'media', 'label' => 'Gambar kamera atas', 'required' => false,
                'instructions' => 'Opsional, sudut dari atas', 'translatable' => false, 'validation' => [],
                'config' => ['types' => ['image'], 'multiple' => true], 'fields' => [],
            ];
            array_splice($children, $at === false ? count($children) : $at + 1, 0, [$field]);

            return $children;
        });
    }

    public function down(): void
    {
        $this->change(fn (array $children): array => array_values(array_filter($children, fn (array $child): bool => ($child['handle'] ?? null) !== 'images_top')));
    }

    /**
     * Ubah field tab 360°
     *
     * @param  callable(list<array<string, mixed>>): list<array<string, mixed>>  $change
     */
    private function change(callable $change): void
    {
        $blueprint = DB::table('sunrice_blueprints')->where('handle', 'tipe')->first(['id', 'fields']);
        $fields = json_decode((string) $blueprint?->fields, true);
        if (! is_array($fields)) {
            return;
        }
        foreach ($fields as &$field) {
            if (($field['handle'] ?? null) !== 'turntable') {
                continue;
            }
            foreach ($field['fields'] as &$child) {
                if (($child['handle'] ?? null) === 'tabs') {
                    $child['fields'] = $change($child['fields'] ?? []);
                }
            }
            unset($child);
        }
        unset($field);

        DB::table('sunrice_blueprints')->where('id', $blueprint->id)->update(['fields' => json_encode($fields)]);
        // Segarkan cache
        app(SiteCache::class)->changed('blueprint tipe dengan kamera atas');
    }
};
