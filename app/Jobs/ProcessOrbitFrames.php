<?php

namespace App\Jobs;

use App\Support\OrbitFrames;
use App\Support\ProjectTracks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Sunrice\Cms\Models\EntryTranslation;
use Throwable;

/** Proses ZIP orbit */
class ProcessOrbitFrames implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public int $entryId, public string $section) {}

    public function handle(): void
    {
        $zip = OrbitFrames::upload($this->entryId, $this->section).'.zip';
        OrbitFrames::setStatus($this->entryId, $this->section, 'processing');
        try {
            $count = OrbitFrames::process($this->entryId, $this->section, Storage::disk('local')->path($zip));
        } catch (RuntimeException $e) {
            OrbitFrames::setStatus($this->entryId, $this->section, 'failed', $e->getMessage());

            return;
        } finally {
            Storage::disk('local')->delete($zip);
        }

        // Cache gerak
        $base = OrbitFrames::base($this->entryId, $this->section);
        try {
            if ($base !== null) {
                ProjectTracks::prepare($base);
            }
        } catch (RuntimeException $e) {
            report($e);
        }

        OrbitFrames::setStatus($this->entryId, $this->section, 'ready', null, $count);
        self::retrack($this->entryId);
        // Frame AVIF
        if ($base !== null) {
            ConvertOrbitAvif::dispatch($base);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Storage::disk('local')->delete(OrbitFrames::upload($this->entryId, $this->section).'.zip');
        OrbitFrames::setStatus($this->entryId, $this->section, 'failed', 'ZIP gagal diproses. Coba unggah ulang.');
    }

    /** Lacak ulang titik */
    public static function retrack(int $entryId): void
    {
        foreach (EntryTranslation::query()->where('entry_id', $entryId)->pluck('id') as $id) {
            TrackProjectPoints::dispatch($id);
        }
    }
}
