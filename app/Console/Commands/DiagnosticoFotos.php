<?php

namespace App\Console\Commands;

use App\Models\OrdenServicio;
use App\Models\OsEvidencia;
use App\Services\MiniaturaImagen;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Diagnóstico de las fotografías del estado del vehículo.
 *
 * Recorre la cadena completa -base de datos, disco, miniatura, enlace- y dice
 * en qué eslabón se corta. Sirve cuando una fotografía "se sube" pero no
 * aparece en la hoja.
 */
class DiagnosticoFotos extends Command
{
    protected $signature = 'lkw:diagnostico-fotos
        {--os= : Número o id de una Orden de Servicio concreta}';

    protected $description = 'Revisa las fotografías de la Orden de Servicio y dónde se corta la cadena';

    public function handle(): int
    {
        $this->info('=== Entorno ===');
        $disco = (string) config('orden_servicio.evidencias.disco', 'evidencias');
        $this->line('  Disco configurado : '.$disco);
        $this->line('  Carpeta real      : '.(string) config("filesystems.disks.{$disco}.root", '(no definido)'));
        $this->line('  Extensión GD      : '.(MiniaturaImagen::disponible() ? 'presente' : 'AUSENTE'));
        $this->line('  Extensión exif    : '.(function_exists('exif_read_data') ? 'presente' : 'ausente'));
        $this->line('  APP_URL           : '.(string) config('app.url'));

        $this->newLine();
        $this->info('=== Límites de subida ===');
        $limiteApp = (int) config('orden_servicio.evidencias.max_kb', 5120);
        $porArchivo = $this->aKilobytes((string) ini_get('upload_max_filesize'));
        $porPeticion = $this->aKilobytes((string) ini_get('post_max_size'));

        $this->line('  Valida la aplicación : '.$this->legible($limiteApp).' por fotografía');
        $this->line('  upload_max_filesize  : '.$this->legible($porArchivo));
        $this->line('  post_max_size        : '.$this->legible($porPeticion));
        $this->line('  memory_limit         : '.ini_get('memory_limit'));

        if ($porArchivo < $limiteApp) {
            $this->newLine();
            $this->error('  DESCOORDINADO: PHP descarta la fotografía antes de que Laravel la vea.');
            $this->line('  El formulario guarda lo demás y la foto desaparece sin ningún mensaje.');
            $this->line('  Arreglo: docker/subidas.ini y luego docker compose build app');
        } elseif ($porPeticion < $porArchivo) {
            $this->newLine();
            $this->error('  DESCOORDINADO: post_max_size no admite ni un archivo entero.');
        } else {
            $this->line('  Estado               : coordinado');
        }

        $this->newLine();
        $this->info('=== Filas en la base ===');

        $consulta = OsEvidencia::query()->latest('id');
        if ($this->option('os')) {
            $orden = OrdenServicio::where('numero', $this->option('os'))
                ->orWhere('id', (int) $this->option('os'))
                ->first();
            if (! $orden) {
                $this->error('  No existe esa Orden de Servicio.');

                return self::FAILURE;
            }
            $consulta->where('orden_servicio_id', $orden->id);
        }

        $total = (clone $consulta)->count();
        $this->line('  Fotografías registradas: '.$total);

        if ($total === 0) {
            $this->newLine();
            $this->warn('  No hay ninguna fila. La fotografía no llegó a guardarse.');
            $this->line('  Si los límites de arriba salen coordinados, revisa el tamaño real');
            $this->line('  del archivo y el mensaje de validación que muestra la hoja.');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->info('=== Estado de cada archivo ===');

        $filas = [];
        foreach ($consulta->with('ordenServicio')->limit(20)->get() as $ev) {
            $almacen = Storage::disk($ev->disco);
            $filas[] = [
                $ev->id,
                $ev->ordenServicio?->numero ?? '?',
                $ev->nombre_original,
                $almacen->exists($ev->ruta) ? 'sí' : 'NO',
                $ev->ruta_miniatura
                    ? ($almacen->exists($ev->ruta_miniatura) ? 'sí' : 'NO')
                    : '(sin)',
                $ev->tamanoLegible(),
            ];
        }

        $this->table(
            ['id', 'OS', 'Archivo', '¿Original en disco?', '¿Miniatura?', 'Peso'],
            $filas
        );

        $ultima = $consulta->first();
        $this->newLine();
        $this->info('=== La más reciente ===');
        $this->line('  Ruta en el disco : '.$ultima->ruta);
        $this->line('  Enlace completo  : '.route('ordenes-servicio.evidencias.ver', [$ultima->orden_servicio_id, $ultima->id]));
        $this->line('  Enlace miniatura : '.route('ordenes-servicio.evidencias.miniatura', [$ultima->orden_servicio_id, $ultima->id]));

        $ordenDeLaFoto = $ultima->ordenServicio;
        if ($ordenDeLaFoto) {
            $this->newLine();
            $this->info('=== La Orden de Servicio que la contiene ===');
            $this->line('  Número        : '.$ordenDeLaFoto->numero);
            $this->line('  Estado        : '.$ordenDeLaFoto->estado);
            $this->line('  Sucursal (id) : '.$ordenDeLaFoto->sucursal_id);
            $this->newLine();
            $this->warn('  La hoja solo enseña la fotografía si tu sucursal activa es la '.$ordenDeLaFoto->sucursal_id.'.');
            $this->line('  Si estás con otra sucursal elegida, la imagen responde 404 y sale rota.');
        }

        return self::SUCCESS;
    }

    /** Convierte 2M, 80M, 512K, 1G o -1 a kilobytes. */
    protected function aKilobytes(string $valor): int
    {
        $valor = trim($valor);
        if ($valor === '' || $valor === '-1') {
            return -1;
        }

        $numero = (float) $valor;

        return (int) match (strtolower(substr($valor, -1))) {
            'g' => $numero * 1024 * 1024,
            'm' => $numero * 1024,
            'k' => $numero,
            default => $numero / 1024,
        };
    }

    protected function legible(int $kilobytes): string
    {
        if ($kilobytes < 0) {
            return 'sin límite';
        }

        return $kilobytes >= 1024
            ? number_format($kilobytes / 1024, 0, ',', '.').' MB'
            : $kilobytes.' KB';
    }
}
