<?php

namespace App\Jobs;

use App\Models\LoteImportacion;
use App\Support\Importacion\ImportadorLote;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Validator;

/**
 * Procesa un lote de importacion en SEGUNDO PLANO (cola), fila por fila:
 *  - Idempotente: si el lote ya fue procesado, no hace nada (no duplica).
 *  - Valida cada fila con las reglas del importador del 'tipo'.
 *  - Registra cada error sin detener el resto del lote.
 *  - No carga listados completos en memoria: recibe las filas ya troceadas
 *    por quien lo despacha (config('importacion.tamano_lote')).
 */
class ProcesarLoteImportacion implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $loteId, public array $filas) {}

    public function handle(): void
    {
        $lote = LoteImportacion::find($this->loteId);

        if (! $lote || $lote->estaProcesado()) {
            return; // anti-duplicados: no reprocesar un lote ya terminado
        }

        $clase = config("importacion.importadores.{$lote->tipo}");

        if (! $clase || ! class_exists($clase)) {
            $lote->update([
                'estado' => LoteImportacion::FALLIDO,
                'total_filas' => count($this->filas),
                'procesado_en' => now(),
            ]);

            return;
        }

        /** @var ImportadorLote $importador */
        $importador = app($clase);
        $reglas = $importador->reglas();

        $lote->update(['estado' => LoteImportacion::PROCESANDO, 'total_filas' => count($this->filas)]);

        $ok = 0;
        $conError = 0;

        foreach ($this->filas as $indice => $fila) {
            $validador = Validator::make($fila, $reglas);

            if ($validador->fails()) {
                foreach ($validador->errors()->messages() as $columna => $mensajes) {
                    $lote->errores()->create([
                        'fila' => $indice + 1,
                        'columna' => $columna,
                        'mensaje' => $mensajes[0],
                        'datos' => $fila,
                    ]);
                }
                $conError++;

                continue;
            }

            $importador->persistir($validador->validated());
            $ok++;
        }

        $lote->update([
            'filas_ok' => $ok,
            'filas_error' => $conError,
            'estado' => $conError > 0 ? LoteImportacion::CON_ERRORES : LoteImportacion::COMPLETADO,
            'procesado_en' => now(),
        ]);
    }
}
