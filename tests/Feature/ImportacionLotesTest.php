<?php

namespace Tests\Feature;

use App\Jobs\ProcesarLoteImportacion;
use App\Models\ErrorImportacion;
use App\Models\LoteImportacion;
use App\Support\Importacion\ImportadorLote;

/** Importador de prueba: valida nombre/email y "persiste" en memoria. */
class ImportadorClientesFalso implements ImportadorLote
{
    public static array $guardados = [];

    public function reglas(): array
    {
        return ['nombre' => 'required|string', 'email' => 'required|email'];
    }

    public function persistir(array $fila): void
    {
        self::$guardados[] = $fila;
    }
}

/**
 * Motor de importacion por lotes (Fase 0 solo prepara el mecanismo):
 * anti-duplicados por hash, registro de errores por fila e idempotencia.
 */
class ImportacionLotesTest extends Fase0TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ImportadorClientesFalso::$guardados = [];
        config(['importacion.importadores.clientes_test' => ImportadorClientesFalso::class]);
    }

    public function test_un_lote_repetido_no_se_registra_dos_veces(): void
    {
        $contenido = "nombre,email\nAna,ana@x.com\n";

        [$primero, $dupA] = LoteImportacion::iniciar('clientes_test', $contenido);
        [$segundo, $dupB] = LoteImportacion::iniciar('clientes_test', $contenido);

        $this->assertFalse($dupA);
        $this->assertTrue($dupB, 'El segundo intento con el mismo contenido debe marcarse como duplicado');
        $this->assertSame($primero->id, $segundo->id);
        $this->assertSame(1, LoteImportacion::count());
    }

    public function test_procesa_filas_validas_y_registra_errores(): void
    {
        [$lote] = LoteImportacion::iniciar('clientes_test', 'lote-1');

        $filas = [
            ['nombre' => 'Ana', 'email' => 'ana@x.com'],   // valida
            ['nombre' => '', 'email' => 'no-es-email'],     // 2 errores
            ['nombre' => 'Beto', 'email' => 'beto@x.com'],  // valida
        ];

        (new ProcesarLoteImportacion($lote->id, $filas))->handle();

        $lote->refresh();
        $this->assertSame(3, $lote->total_filas);
        $this->assertSame(2, $lote->filas_ok);
        $this->assertSame(1, $lote->filas_error);
        $this->assertSame(LoteImportacion::CON_ERRORES, $lote->estado);
        $this->assertSame(2, ErrorImportacion::where('lote_id', $lote->id)->count());
        $this->assertCount(2, ImportadorClientesFalso::$guardados);
    }

    public function test_reprocesar_un_lote_terminado_no_duplica(): void
    {
        [$lote] = LoteImportacion::iniciar('clientes_test', 'lote-2');
        $filas = [['nombre' => 'Ana', 'email' => 'ana@x.com']];

        (new ProcesarLoteImportacion($lote->id, $filas))->handle();
        (new ProcesarLoteImportacion($lote->id, $filas))->handle(); // segunda vez: no debe hacer nada

        $lote->refresh();
        $this->assertSame(LoteImportacion::COMPLETADO, $lote->estado);
        $this->assertSame(1, $lote->filas_ok);
        $this->assertCount(1, ImportadorClientesFalso::$guardados);
    }

    public function test_tipo_sin_importador_marca_el_lote_como_fallido(): void
    {
        [$lote] = LoteImportacion::iniciar('inexistente', 'x');

        (new ProcesarLoteImportacion($lote->id, [['a' => 1]]))->handle();

        $this->assertSame(LoteImportacion::FALLIDO, $lote->refresh()->estado);
    }
}
