<?php

namespace App\Jobs;

use App\Models\LoteImportacion;
use App\Support\Importacion\ImportadorLote;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/**
 * Motor ESCALABLE de importacion por ARCHIVO (CSV con encabezado).
 *
 *  - Payload pequeño: el job solo lleva el ID del lote (no miles de filas).
 *  - Lee el archivo desde Storage por bloques (fgetcsv fila a fila): el consumo
 *    de memoria NO crece con el tamaño del archivo.
 *  - Reanudable/idempotente: 'ultima_fila' es un cursor; en un reintento se
 *    saltan las filas ya procesadas. Combinado con un importador cuyo
 *    persistir() sea idempotente (updateOrCreate por clave de negocio), no hay
 *    duplicados aunque el job se reintente o continue tras un error.
 *  - Registra filas correctas, errores por fila y progreso.
 *  - El archivo temporal se elimina SOLO al completar correctamente.
 *  - Independiente del driver: usa Storage::disk($lote->disco) (local o S3).
 */
class ProcesarArchivoImportacion implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 10;

    public function __construct(public int $loteId)
    {
    }

    public function handle(): void
    {
        $lote = LoteImportacion::find($this->loteId);

        if (! $lote || $lote->estaProcesado()) {
            return; // idempotente: lote inexistente o ya terminado
        }

        $clase = config("importacion.importadores.{$lote->tipo}");
        $disco = $lote->disco ? Storage::disk($lote->disco) : null;

        if (! $clase || ! class_exists($clase) || ! $disco || ! $lote->ruta || ! $disco->exists($lote->ruta)) {
            $lote->update(['estado' => LoteImportacion::FALLIDO, 'procesado_en' => now()]);

            return; // el archivo NO se borra: permite diagnosticar y reintentar
        }

        /** @var ImportadorLote $importador */
        $importador = app($clase);
        $reglas = $importador->reglas();

        $lote->update(['estado' => LoteImportacion::PROCESANDO]);

        $stream = $disco->readStream($lote->ruta);
        $encabezados = null;
        $fila = 0;
        $desdeCursor = (int) $lote->ultima_fila;   // reanudacion
        $ok = (int) $lote->filas_ok;
        $conError = (int) $lote->filas_error;
        $bloque = max(1, (int) $lote->bloque_tamano);

        try {
            while (($cols = fgetcsv($stream)) !== false) {
                if ($cols === [null]) {
                    continue; // linea en blanco
                }
                if ($encabezados === null) {
                    $encabezados = array_map(fn ($c) => trim((string) $c), $cols);

                    continue;
                }

                $fila++;
                if ($fila <= $desdeCursor) {
                    continue; // ya procesada en un intento anterior
                }

                $asociada = count($encabezados) === count($cols)
                    ? array_combine($encabezados, $cols)
                    : false;

                if ($asociada === false) {
                    $lote->errores()->create([
                        'fila' => $fila,
                        'columna' => null,
                        'mensaje' => 'El numero de columnas no coincide con el encabezado.',
                        'datos' => ['crudo' => $cols],
                    ]);
                    $conError++;
                } else {
                    $validador = Validator::make($asociada, $reglas);
                    if ($validador->fails()) {
                        foreach ($validador->errors()->messages() as $columna => $mensajes) {
                            $lote->errores()->create([
                                'fila' => $fila,
                                'columna' => $columna,
                                'mensaje' => $mensajes[0],
                                'datos' => $asociada,
                            ]);
                        }
                        $conError++;
                    } else {
                        $importador->persistir($validador->validated());
                        $ok++;
                    }
                }

                // Progreso persistido por bloque: si el job muere aqui, el
                // reintento reanuda desde 'ultima_fila' sin repetir lo hecho.
                if ($fila % $bloque === 0) {
                    $lote->update([
                        'ultima_fila' => $fila,
                        'filas_ok' => $ok,
                        'filas_error' => $conError,
                        'total_filas' => $fila,
                    ]);
                }
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        $lote->update([
            'ultima_fila' => $fila,
            'filas_ok' => $ok,
            'filas_error' => $conError,
            'total_filas' => $fila,
            'estado' => $conError > 0 ? LoteImportacion::CON_ERRORES : LoteImportacion::COMPLETADO,
            'procesado_en' => now(),
        ]);

        // Solo tras completar correctamente se elimina el archivo temporal.
        $disco->delete($lote->ruta);
    }
}
