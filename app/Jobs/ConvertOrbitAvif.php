<?php

namespace App\Jobs;

use App\Support\OrbitFrames;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Process;

/** Frame orbit AVIF */
class ConvertOrbitAvif implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    // Lanjut bila terpotong
    public int $tries = 3;

    public function __construct(public string $base) {}

    public function handle(): void
    {
        Process::path(base_path())
            ->timeout(1700)
            ->run(['node', base_path('scripts/orbit-avif.mjs'), OrbitFrames::directory($this->base)])
            ->throw();
    }
}
