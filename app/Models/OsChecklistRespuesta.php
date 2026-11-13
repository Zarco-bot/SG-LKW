<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Respuesta a una casilla del formulario de la Orden de Servicio.
 *
 * Cubre los cuatro bloques de casillas del papel: inventario de equipo,
 * mantenimiento preventivo, servicio de lubricación y lavado. Comparten
 * estructura, así que comparten tabla y se distinguen por 'categoria'.
 */
class OsChecklistRespuesta extends Model
{
    public const INVENTARIO = 'inventario';

    public const PREVENTIVO = 'preventivo';

    public const LUBRICACION = 'lubricacion';

    public const LAVADO_MANTENIMIENTO = 'lavado_mantenimiento';

    public const LAVADO_ENTREGA = 'lavado_entrega';

    /** Valores admitidos según el tipo de la categoría. */
    public const VALORES_SI_NO = ['si', 'no'];

    public const VALORES_REVISION_CAMBIO = ['revision', 'cambio'];

    protected $table = 'os_checklist_respuestas';

    protected $fillable = [
        'orden_servicio_id',
        'categoria',
        'item_clave',
        'item_etiqueta',
        'valor',
        'orden',
        'observacion',
        'catalogo_version',
    ];

    public function ordenServicio(): BelongsTo
    {
        return $this->belongsTo(OrdenServicio::class, 'orden_servicio_id');
    }

    public function marcado(): bool
    {
        return in_array($this->valor, ['si', 'revision', 'cambio'], true);
    }

    /** Valores que acepta una categoría, según el catálogo. */
    public static function valoresDe(string $categoria): array
    {
        $tipo = data_get(config('orden_servicio.checklist_categorias'), "{$categoria}.2", 'si_no');

        return $tipo === 'revision_cambio'
            ? self::VALORES_REVISION_CAMBIO
            : self::VALORES_SI_NO;
    }
}
