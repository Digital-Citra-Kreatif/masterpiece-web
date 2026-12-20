<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Sunrice\Cms\Support\SiteCache;

/** Urutan section digeser */
return new class extends Migration
{
    /** Bawaan per blueprint */
    private const ORDERS = [
        'project' => ['collection' => 'projects', 'sections' => [
            'masterplan' => 'Masterplan',
            'location' => 'Lokasi',
            'cluster' => 'Cluster',
            'facilities' => 'Fasilitas',
            'turntable' => '360°',
            'types' => 'Tipe',
            'availability' => 'Unit',
        ]],
        'tipe' => ['collection' => 'types', 'sections' => [
            'detail' => '360° dan keterangan',
            'info' => 'Ringkasan unit',
            'specs' => 'Spesifikasi bangunan',
            'plans' => 'Denah (bila tanpa 360°)',
            'others' => 'Tipe lain',
        ]],
    ];

    public function up(): void
    {
        foreach (self::ORDERS as $handle => $order) {
            $this->blueprint($handle, function (array $fields) use ($order): array {
                // Paling akhir
                return [...$this->without($fields), $this->field($order['sections'])];
            });

            // Isi urutan bawaan
            $ids = DB::table('sunrice_entries')
                ->join('sunrice_collections', 'sunrice_collections.id', '=', 'sunrice_entries.collection_id')
                ->where('sunrice_collections.handle', $order['collection'])
                ->pluck('sunrice_entries.id');
            foreach (DB::table('sunrice_entry_translations')->whereIn('entry_id', $ids)->get(['id', 'data', 'draft_data']) as $row) {
                // Baris sama, draft tetap bersih
                $rows = array_map(fn (string $section): array => ['section' => $section, '_id' => (string) Str::ulid(), '_key' => null, '_hidden' => false], array_keys($order['sections']));
                $changes = [];
                foreach (['data', 'draft_data'] as $column) {
                    $data = json_decode((string) $row->{$column}, true);
                    if (is_array($data) && ! array_key_exists('section_order', $data)) {
                        $data['section_order'] = $rows;
                        $changes[$column] = json_encode($data);
                    }
                }
                if ($changes !== []) {
                    DB::table('sunrice_entry_translations')->where('id', $row->id)->update($changes);
                }
            }
        }
        app(SiteCache::class)->changed('urutan section proyek dan tipe');
    }

    public function down(): void
    {
        foreach (array_keys(self::ORDERS) as $handle) {
            $this->blueprint($handle, fn (array $fields): array => $this->without($fields));
        }
    }

    /**
     * @param  array<string, string>  $sections
     * @return array<string, mixed>
     */
    private function field(array $sections): array
    {
        $base = ['required' => false, 'translatable' => false, 'validation' => [], 'fields' => []];

        return [
            ...$base,
            'handle' => 'section_order',
            'type' => 'repeater',
            'label' => 'Urutan section',
            'instructions' => 'Geser baris untuk mengubah urutan. Section yang tidak ada di daftar tampil di akhir.',
            'config' => [],
            'fields' => [[
                ...$base,
                'handle' => 'section',
                'type' => 'select',
                'label' => 'Section',
                'required' => true,
                'instructions' => '',
                'config' => ['options' => collect($sections)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all()],
            ]],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return list<array<string, mixed>>
     */
    private function without(array $fields): array
    {
        return array_values(array_filter($fields, fn (array $field): bool => ($field['handle'] ?? null) !== 'section_order'));
    }

    private function blueprint(string $handle, callable $edit): void
    {
        $blueprint = DB::table('sunrice_blueprints')->where('handle', $handle)->first(['id', 'fields']);
        $fields = json_decode((string) $blueprint?->fields, true);
        if (is_array($fields)) {
            DB::table('sunrice_blueprints')->where('id', $blueprint->id)->update(['fields' => json_encode($edit($fields))]);
        }
    }
};
