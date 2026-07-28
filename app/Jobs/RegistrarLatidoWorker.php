<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class RegistrarLatidoWorker implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        Cache::put(
            'monitor:worker:last_seen',
            now()->toIso8601String(),
            now()->addMinutes(10)
        );
    }
}
