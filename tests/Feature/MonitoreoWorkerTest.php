<?php

namespace Tests\Feature;

use App\Jobs\RegistrarLatidoWorker;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

class MonitoreoWorkerTest extends Fase0TestCase
{
    public function test_health_worker_distingue_latido_vigente_ausente_y_vencido(): void
    {
        Cache::forget('monitor:worker:last_seen');
        $this->get(route('health.worker'))
            ->assertStatus(503)
            ->assertHeaderMissing('Set-Cookie')
            ->assertJson([
                'estado' => 'degradado',
                'worker' => 'sin_latido',
            ]);

        Cache::put('monitor:worker:last_seen', now()->toIso8601String(), 600);
        $this->get(route('health.worker'))
            ->assertOk()
            ->assertHeaderMissing('Set-Cookie')
            ->assertJson([
                'estado' => 'ok',
                'worker' => 'ok',
            ]);

        Cache::put(
            'monitor:worker:last_seen',
            now()->subMinutes(10)->toIso8601String(),
            600
        );
        $this->get(route('health.worker'))
            ->assertStatus(503)
            ->assertJson([
                'estado' => 'degradado',
                'worker' => 'latido_vencido',
            ]);

        $this->get(route('health.ready'))
            ->assertOk()
            ->assertHeaderMissing('Set-Cookie')
            ->assertJson(['estado' => 'ok', 'bd' => 'ok']);
    }

    public function test_job_registra_latido_y_comando_envia_tarea_real(): void
    {
        Cache::forget('monitor:worker:last_seen');
        (new RegistrarLatidoWorker)->handle();
        $this->assertNotNull(Cache::get('monitor:worker:last_seen'));

        Queue::fake();
        $this->artisan('lkw:worker-probe')->assertSuccessful();
        Queue::assertPushed(RegistrarLatidoWorker::class);
    }
}
