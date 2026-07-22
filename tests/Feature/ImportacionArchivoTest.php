<?php

namespace Tests\Feature;

use App\Jobs\ProcesarArchivoImportacion;
use App\Models\ErrorImportacion;
use App\Models\LoteImportacion;
use App\Support\Importacion\ImportadorLote;
use Illuminate\Support\Facades\Storage;
use ReflectionMethod;

/** Importador de prueba IDEMPOTENTE (clave = email): reprocesar no duplica. */
class ImportadorArchivoFalso implements ImportadorLote
{
    /** @var array<string,array> email => fila */
    public static array $guardados = [];

    public function reglas(): array
    {
        return ['nombre' => 'required|string', 'email' => 'required|email'];
    }

    public function persistir(array $fila): void
    {
        self::$guardados[$fila['email']] = $fila; // updateOrCreate por clave de negocio
    }
}

/**
 * Motor ESCALABLE de importacion por archivo: payload pequeño, procesamiento por
 * bloques desde Storage, reanudacion idempotente, registro de errores y borrado
 * del temporal solo al terminar. Usa el disco configurado (Storage::fake).
 */
class ImportacionArchivoTest extends Fase0TestCase
{
    private string $disco = 'importaciones';

    protected function setUp(): void
    {
        parent::setUp();
        ImportadorArchivoFalso::$guardados = [];
        config([
            'importacion.disco' => $this->disco,
            'importacion.importadores.clientes_arch' => ImportadorArchivoFalso::class,
        ]);
        Storage::fake($this->disco);
    }

    private function guardarCsv(string $ruta, int $filasValidas): void
    {
        $csv = "nombre,email\n";
        for ($i = 1; $i <= $filasValidas; $i++) {
            $csv .= "Persona{$i},persona{$i}@lkw.test\n";
        }
        Storage::disk($this->disco)->put($ruta, $csv);
    }

    public function test_el_payload_del_job_solo_lleva_el_id(): void
    {
        $ctor = new ReflectionMethod(ProcesarArchivoImportacion::class, '__construct');
        $this->assertSame(1, $ctor->getNumberOfParameters());
        $this->assertSame('loteId', $ctor->getParameters()[0]->getName());

        // No existe una propiedad con las filas (el array no viaja en la cola).
        $job = new ProcesarArchivoImportacion(1);
        $this->assertFalse(property_exists($job, 'filas'));
    }

    public function test_procesa_por_bloques_y_borra_el_temporal(): void
    {
        $this->guardarCsv('lote.csv', 5);
        [$lote] = LoteImportacion::desdeArchivo('clientes_arch', $this->disco, 'lote.csv', ['bloque_tamano' => 2]);

        (new ProcesarArchivoImportacion($lote->id))->handle();

        $lote->refresh();
        $this->assertSame(LoteImportacion::COMPLETADO, $lote->estado);
        $this->assertSame(5, $lote->total_filas);
        $this->assertSame(5, $lote->filas_ok);
        $this->assertSame(5, $lote->ultima_fila);
        $this->assertCount(5, ImportadorArchivoFalso::$guardados);
        // El archivo temporal se elimino SOLO tras completar correctamente.
        Storage::disk($this->disco)->assertMissing('lote.csv');
    }

    public function test_registra_errores_por_fila_sin_detener_el_resto(): void
    {
        $csv = "nombre,email\nAna,ana@x.com\n,correo-malo\nBeto,beto@x.com\n";
        Storage::disk($this->disco)->put('conerrores.csv', $csv);
        [$lote] = LoteImportacion::desdeArchivo('clientes_arch', $this->disco, 'conerrores.csv');

        (new ProcesarArchivoImportacion($lote->id))->handle();

        $lote->refresh();
        $this->assertSame(LoteImportacion::CON_ERRORES, $lote->estado);
        $this->assertSame(2, $lote->filas_ok);
        $this->assertSame(1, $lote->filas_error);
        $this->assertSame(2, ErrorImportacion::where('lote_id', $lote->id)->count()); // nombre + email
        $this->assertCount(2, ImportadorArchivoFalso::$guardados);
    }

    public function test_reanuda_desde_el_cursor_sin_reprocesar(): void
    {
        $this->guardarCsv('grande.csv', 5);
        [$lote] = LoteImportacion::desdeArchivo('clientes_arch', $this->disco, 'grande.csv', ['bloque_tamano' => 2]);
        // Simula un intento previo que ya proceso 2 filas y murio.
        $lote->update(['ultima_fila' => 2, 'filas_ok' => 2, 'estado' => LoteImportacion::PROCESANDO]);

        (new ProcesarArchivoImportacion($lote->id))->handle();

        $lote->refresh();
        $this->assertSame(5, $lote->filas_ok);          // 2 previas + 3 nuevas
        $this->assertSame(5, $lote->ultima_fila);
        $this->assertCount(3, ImportadorArchivoFalso::$guardados); // solo se persistieron las filas 3,4,5
    }

    public function test_reprocesar_un_lote_terminado_no_duplica(): void
    {
        $this->guardarCsv('unico.csv', 2);
        [$lote] = LoteImportacion::desdeArchivo('clientes_arch', $this->disco, 'unico.csv');

        (new ProcesarArchivoImportacion($lote->id))->handle();
        (new ProcesarArchivoImportacion($lote->id))->handle(); // segundo intento: no-op

        $this->assertSame(LoteImportacion::COMPLETADO, $lote->refresh()->estado);
        $this->assertCount(2, ImportadorArchivoFalso::$guardados);
    }

    public function test_un_archivo_repetido_se_detecta_como_duplicado(): void
    {
        $this->guardarCsv('dup.csv', 2);
        Storage::disk($this->disco)->put('dup2.csv', Storage::disk($this->disco)->get('dup.csv'));

        [, $dupA] = LoteImportacion::desdeArchivo('clientes_arch', $this->disco, 'dup.csv');
        [, $dupB] = LoteImportacion::desdeArchivo('clientes_arch', $this->disco, 'dup2.csv');

        $this->assertFalse($dupA);
        $this->assertTrue($dupB); // mismo contenido (hash), aunque el nombre difiera
    }

    public function test_sin_importador_marca_fallido_y_conserva_el_archivo(): void
    {
        $this->guardarCsv('sinimp.csv', 1);
        [$lote] = LoteImportacion::desdeArchivo('tipo_inexistente', $this->disco, 'sinimp.csv');

        (new ProcesarArchivoImportacion($lote->id))->handle();

        $this->assertSame(LoteImportacion::FALLIDO, $lote->refresh()->estado);
        Storage::disk($this->disco)->assertExists('sinimp.csv'); // NO se borra: permite diagnosticar
    }
}
