<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Línea del bloque "Servicios recomendados por el taller".
 *
 * El formulario impreso anota, además del trabajo sugerido, a qué kilometraje
 * u horas conviene hacerlo. Cualquiera de los dos puede quedar vacío.
 */
class OsServicioRecomendado extends Model
{
    protected $table = 'os_servicios_recomendados';

    protected $fillable = [
        'orden_servicio_id',
        'orden',
        'descripcion',
        'kilometraje',
        'horas',
    ];

    protected function casts(): array
    {
        return [
            'kilometraje' => 'integer',
            'horas' => 'decimal:2',
        ];
    }

    public function ordenServicio(): BelongsTo
    {
        return $this->belongsTo(OrdenServicio::class, 'orden_servicio_id');
    }
}
