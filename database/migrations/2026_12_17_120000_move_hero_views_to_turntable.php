<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Sunrice\Cms\Support\SiteCache;

/** Sudut hero pindah ke 360° */
return new class extends Migration
{
    public function up(): void
    {
        $letters = ['options' => array_map(fn (string $letter): array => ['value' => $letter, 'label' => $letter], ['A', 'B', 'C'])];
        $moves = $this->field('moves', 'repeater', 'Transisi antar tab', 'Tab berurutan: A, B, C. Arah balik otomatis', ['max' => 3], [
            [...$this->field('from', 'select', 'Dari tab', '', $letters), 'width' => 50],
            [...$this->field('to', 'select', 'Ke tab', '', $letters), 'width' => 50],
            $this->field('images', 'media', 'Gambar transisi', 'Urut nama file', ['types' => ['image'], 'multiple' => true]),
        ]);

        $this->change(fn (string $group, array $fields): array => match ($group) {
            'hero' => $this->without($fields, ['views', 'moves']),
            'turntable' => [...$this->without($fields, ['moves']), $moves],
            default => $fields,
        });
    }

    public function down(): void
    {
        $this->change(fn (string $group, array $fields): array => $group === 'turntable' ? $this->without($fields, ['moves']) : $fields);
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
     * @param  list<array<string, mixed>>  $fields
     * @param  list<string>  $handles
     * @return list<array<string, mixed>>
     */
    private function without(array $fields, array $handles): array
    {
        return array_values(array_filter($fields, fn (array $field): bool => ! in_array($field['handle'] ?? null, $handles, true)));
    }

    /** Ubah isi grup proyek */
    private function change(callable $edit): void
    {
        $blueprint = DB::table('sunrice_blueprints')->where('handle', 'project')->first(['id', 'fields']);
        $fields = json_decode((string) $blueprint?->fields, true);
        if (! is_array($fields)) {
            return;
        }
        foreach ($fields as $index => $group) {
            $fields[$index]['fields'] = $edit((string) ($group['handle'] ?? ''), $group['fields'] ?? []);
        }

        DB::table('sunrice_blueprints')->where('id', $blueprint->id)->update(['fields' => json_encode($fields)]);
        // Segarkan cache
        app(SiteCache::class)->changed('blueprint project dengan transisi 360°');
    }
};
