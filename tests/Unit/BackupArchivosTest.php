<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class BackupArchivosTest extends TestCase
{
    private string $temporal;

    protected function setUp(): void
    {
        parent::setUp();
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Los procedimientos de respaldo se ejecutan en Linux/Docker.');
        }
        $this->temporal = sys_get_temp_dir().'/lkw_backup_test_'.bin2hex(random_bytes(8));
        mkdir($this->temporal.'/scripts', 0700, true);
        mkdir($this->temporal.'/storage/app/private/evidencias', 0700, true);
        foreach (['respaldo_archivos.sh', 'restaurar_archivos.sh'] as $nombre) {
            copy(dirname(__DIR__, 2).'/scripts/'.$nombre, $this->temporal.'/scripts/'.$nombre);
        }
        file_put_contents($this->temporal.'/storage/app/private/evidencias/foto.jpg', 'evidencia de prueba');
    }

    protected function tearDown(): void
    {
        if (isset($this->temporal) && is_dir($this->temporal)) {
            $entradas = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->temporal, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($entradas as $entrada) {
                $entrada->isDir() && ! $entrada->isLink() ? rmdir($entrada->getPathname()) : unlink($entrada->getPathname());
            }
            rmdir($this->temporal);
        }
        parent::tearDown();
    }

    private function ejecutar(string $script, array $argumentos = []): Process
    {
        $proceso = new Process(array_merge(['sh', $this->temporal.'/scripts/'.$script], $argumentos));
        $proceso->mustRun();

        return $proceso;
    }

    public function test_respalda_y_restaura_archivos_en_destino_aislado(): void
    {
        $this->ejecutar('respaldo_archivos.sh');
        $archivos = glob($this->temporal.'/backups/*.tar.gz');
        $this->assertCount(1, $archivos);
        $this->assertFileExists($archivos[0].'.sha256');
        $this->ejecutar('restaurar_archivos.sh', [$archivos[0], 'ensayo']);
        $this->assertSame('evidencia de prueba', file_get_contents($this->temporal.'/backups/restauraciones/ensayo/evidencias/foto.jpg'));
        $this->assertSame('evidencia de prueba', file_get_contents($this->temporal.'/storage/app/private/evidencias/foto.jpg'));

        $repetido = new Process(['sh', $this->temporal.'/scripts/restaurar_archivos.sh', $archivos[0], 'ensayo']);
        $repetido->run();
        $this->assertSame(3, $repetido->getExitCode());
    }

    public function test_rechaza_archivo_alterado_y_destino_fuera_del_directorio_de_revision(): void
    {
        $this->ejecutar('respaldo_archivos.sh');
        $archivo = glob($this->temporal.'/backups/*.tar.gz')[0];
        $fuera = new Process(['sh', $this->temporal.'/scripts/restaurar_archivos.sh', $archivo, '../storage']);
        $fuera->run();
        $this->assertSame(2, $fuera->getExitCode());
        file_put_contents($archivo, 'alterado');
        $corrupto = new Process(['sh', $this->temporal.'/scripts/restaurar_archivos.sh', $archivo, 'alterado']);
        $corrupto->run();
        $this->assertSame(2, $corrupto->getExitCode());
        $this->assertDirectoryDoesNotExist($this->temporal.'/backups/restauraciones/alterado');
    }
}
