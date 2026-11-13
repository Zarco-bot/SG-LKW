<?php

namespace App\Models;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Fotografía del estado del vehículo en una Orden de Servicio.
 *
 * En la base solo queda la referencia al archivo: el disco donde está y la
 * ruta dentro de ese disco. La imagen nunca es pública; se entrega por
 * OsEvidenciaController::ver, que comprueba sesión, permiso y sucursal.
 */
class OsEvidencia extends Model
{
    protected $table = 'os_evidencias';

    protected $fillable = [
        'orden_servicio_id',
        'disco',
        'ruta',
        'ruta_miniatura',
        'nombre_original',
        'mime',
        'tamano_bytes',
        'ancho',
        'alto',
        'descripcion',
        'orden',
        'subido_por',
    ];

    protected function casts(): array
    {
        return [
            'tamano_bytes' => 'integer',
            'ancho' => 'integer',
            'alto' => 'integer',
            'orden' => 'integer',
        ];
    }

    public function ordenServicio(): BelongsTo
    {
        return $this->belongsTo(OrdenServicio::class, 'orden_servicio_id');
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subido_por');
    }

    /** El disco tal como quedó grabado al subir el archivo. */
    public function almacen(): Filesystem
    {
        return Storage::disk($this->disco);
    }

    public function existeArchivo(): bool
    {
        return $this->almacen()->exists($this->ruta);
    }

    /**
     * Ruta que hay que servir para enseñarla en pequeño.
     *
     * Si no hay miniatura -GD ausente al subirla, o la foto ya era pequeña-
     * se devuelve la original: la hoja se ve igual, solo pesa más.
     */
    public function rutaParaVistaPrevia(): string
    {
        return $this->ruta_miniatura ?: $this->ruta;
    }

    public function tieneMiniatura(): bool
    {
        return filled($this->ruta_miniatura);
    }

    /** Tamaño legible para la hoja. */
    public function tamanoLegible(): string
    {
        $bytes = (int) $this->tamano_bytes;
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 0, ',', '.').' KB';
        }

        return number_format($bytes / 1048576, 1, ',', '.').' MB';
    }

    /** Borra los archivos del disco además de la fila. */
    public function eliminarConArchivo(): void
    {
        $disco = $this->disco;
        $rutas = array_filter([$this->ruta, $this->ruta_miniatura]);
        $this->delete();
        // Si el archivo ya no está, no es un error: la fila es la que manda.
        foreach ($rutas as $ruta) {
            rescue(fn () => Storage::disk($disco)->delete($ruta), report: false);
        }
    }
}
