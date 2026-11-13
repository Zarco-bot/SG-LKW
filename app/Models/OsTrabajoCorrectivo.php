<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Línea del bloque "Servicio de mantenimiento correctivo a realizar".
 *
 * Es la lista numerada del formulario impreso: texto libre, en el orden en que
 * el jefe de taller la escribe.
 */
class OsTrabajoCorrectivo extends Model
{
    protected $table = 'os_trabajos_correctivos';

    protected $fillable = [
        'orden_servicio_id',
        'orden',
        'descripcion',
    ];

    public function ordenServicio(): BelongsTo
    {
        return $this->belongsTo(OrdenServicio::class, 'orden_servicio_id');
    }
}
