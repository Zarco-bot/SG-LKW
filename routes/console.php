<?php

use App\Jobs\RegistrarLatidoWorker;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// El scheduler envía un latido a la cola. Solo queda registrado si un worker
// real lo consume; /health/worker permite que un monitor externo lo compruebe.
Schedule::job(new RegistrarLatidoWorker)
    ->name('latido-worker')
    ->everyMinute()
    ->withoutOverlapping();

Artisan::command('lkw:worker-probe', function () {
    RegistrarLatidoWorker::dispatch();
    $this->info('Latido enviado a la cola. Comprueba /health/worker en unos segundos.');
})->purpose('Envía una tarea real para comprobar que el worker la consume');
