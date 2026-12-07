<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Sunrice\Cms\Support\SiteCache;

/** Field favicon proyek */
return new class extends Migration
{
    public function up(): void
    {
        $this->change(function (array $children): array {
            if (collect($children)->contains('handle', 'favicon')) {
                return $children;
            }
            $at = collect($children)->search(fn (array $child): bool => ($child['handle'] ?? null) === 'logo');
            $favicon = [
                'handle' => 'favicon', 'type' => 'media', 'label' => 'Favicon', 'required' => false,
                'instructions' => 'Scale 1:1',
                'translatable' => false, 'validation' => [], 'config' => ['types' => ['image']], 'fields' => [],
                'condition' => ['field' => 'active', 'operator' => 'equals', 'value' => true], 'width' => 25,
            ];
            array_splice($children, $at === false ? count($children) : $at + 1, 0, [$favicon]);

            return $children;
        });
    }

    public function down(): void
    {
        $this->change(fn (array $children): array => array_values(array_filter($children, fn (array $child): bool => ($child['handle'] ?? null) !== 'favicon')));
    }

    /**
     * Ubah isi Global Style
     *
     * @param  callable(list<array<string, mixed>>): list<array<string, mixed>>  $change
     */
    private function change(callable $change): void
    {
        $blueprint = DB::table('sunrice_blueprints')->where('handle', 'project')->first(['id', 'fields']);
        $fields = json_decode((string) $blueprint?->fields, true);
        if (! is_array($fields)) {
            return;
        }
        foreach ($fields as &$field) {
            if (($field['handle'] ?? null) === 'global_style') {
                $field['fields'] = $change($field['fields'] ?? []);
            }
        }
        unset($field);

        DB::table('sunrice_blueprints')->where('id', $blueprint->id)->update(['fields' => json_encode($fields)]);
        // Segarkan cache
        app(SiteCache::class)->changed('blueprint proyek dengan favicon');
    }
};
