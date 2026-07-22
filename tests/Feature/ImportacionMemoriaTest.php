<?php

namespace Tests\Feature;

use App\Jobs\ProcesarArchivoImportacion;
use App\Models\LoteImportacion;
use App\Support\Importacion\ImportadorLote;
use Illuminate\Support\Facades\Storage;

/** Importador que NO acumula (solo cuenta), para medir la memoria del motor. */
class ImportadorContadorFalso implements ImportadorLote
{
    public static int $contador = 0;

    public function reglas(): array
    {
        return ['nombre' => 'required|string', 'email' => 'required|email'];
    }

    public function persistir(array $fila): void
    {
        self::$contador++;
    }
}

/**
 * Prueba controlada de escalabilidad de memoria: un archivo con muchas filas
 * sintéticas se procesa leyendo por bloques, sin cargar el archivo entero. El
 * pico de memoria debe mantenerse ACOTADO y no crecer en proporción al número
 * de filas. Umbral generoso (es una prueba de regresión, no un benchmark fino).
 */
class ImportacionMemoriaTest extends Fase0TestCase
{
    public function test_la_memoria_no_crece_en_proporcion_al_archivo(): void
    {
        $disco = 'importaciones';
        config([
            'importacion.disco' => $disco,
            'importacion.importadores.contador' => ImportadorContadorFalso::class,
        ]);
        Storage::fake($disco);
        ImportadorContadorFalso::$contador = 0;

        // Archivo sintetico grande (20.000 filas) escrito por bloques.
        $ruta = 'grande.csv';
        $tmp = tmpfile();
        fwrite($tmp, "nombre,email\n");
        $n = 20000;
        for ($i = 1; $i <= $n; $i++) {
            fwrite($tmp, "Persona{$i},persona{$i}@lkw.test\n");
        }
        rewind($tmp);
        Storage::disk($disco)->writeStream($ruta, $tmp);
        fclose($tmp);

        [$lote] = LoteImportacion::desdeArchivo('contador', $disco, $ruta, ['bloque_tamano' => 1000]);

        $antes = memory_get_peak_usage(true);
        (new ProcesarArchivoImportacion($lote->id))->handle();
        $delta = memory_get_peak_usage(true) - $antes;

        $lote->refresh();
        $this->assertSame($n, $lote->total_filas);
        $this->assertSame($n, $lote->filas_ok);
        $this->assertSame($n, ImportadorContadorFalso::$contador);

        // Con streaming, procesar 20.000 filas no debe disparar decenas de MB.
        // Umbral amplio (24 MB) para no ser fragil entre entornos.
        $this->assertLessThan(24 * 1024 * 1024, $delta,
            'El pico de memoria crecio demasiado: el motor podria no estar leyendo por bloques.');
    }
}
