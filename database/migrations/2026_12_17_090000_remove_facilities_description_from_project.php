<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Sunrice\Cms\Support\SiteCache;

/** Hapus deskripsi fasilitas */
return new class extends Migration
{
    public function up(): void
    {
        $this->change(function (array $group): array {
            if ($group['handle'] === 'facilities') {
                // Tidak tampil di situs
                $group['fields'] = array_values(array_filter($group['fields'], fn (array $field): bool => $field['handle'] !== 'description'));
            }

            return $group;
        });
    }

    public function down(): void
    {
        $this->change(function (array $group): array {
            if ($group['handle'] === 'facilities' && ! in_array('description', array_column($group['fields'], 'handle'), true)) {
                array_splice($group['fields'], 1, 0, [[
                    'handle' => 'description', 'type' => 'textarea', 'label' => 'Deskripsi', 'required' => false,
                    'instructions' => '', 'translatable' => true, 'validation' => [], 'config' => [], 'fields' => [],
                ]]);
            }

            return $group;
        });
    }

    /** @param  callable(array<string, mixed>): array<string, mixed>  $edit */
    private function change(callable $edit): void
    {
        $blueprint = DB::table('sunrice_blueprints')->where('handle', 'project')->first(['id', 'fields']);
        $fields = json_decode((string) $blueprint?->fields, true);
        if (! is_array($fields)) {
            return;
        }

        DB::table('sunrice_blueprints')->where('id', $blueprint->id)->update(['fields' => json_encode(array_map($edit, $fields))]);
        // Segarkan cache
        app(SiteCache::class)->changed('blueprint project tanpa field mati');
    }
};
