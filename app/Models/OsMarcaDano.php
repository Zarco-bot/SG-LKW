<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Marca de daño sobre el diagrama del vehículo.
 *
 * Es el equivalente digital del bolígrafo sobre el dibujo del formulario
 * impreso. La posición se guarda en porcentaje del ancho y del alto, así que
 * la marca cae en el mismo punto sea cual sea el tamaño de la pantalla.
 */
class OsMarcaDano extends Model
{
    protected $table = 'os_marcas_dano';

    protected $fillable = [
        'orden_servicio_id',
        'vista',
        'pos_x',
        'pos_y',
        'tipo',
        'tipo_etiqueta',
        'observacion',
        'orden',
        'catalogo_version',
    ];

    protected function casts(): array
    {
        return [
            'pos_x' => 'float',
            'pos_y' => 'float',
            'orden' => 'integer',
            'catalogo_version' => 'integer',
        ];
    }

    public function ordenServicio(): BelongsTo
    {
        return $this->belongsTo(OrdenServicio::class, 'orden_servicio_id');
    }

    /** Etiqueta de la vista, con reserva por si el catálogo cambió. */
    public function vistaEtiqueta(): string
    {
        return (string) data_get(
            config('orden_servicio.diagrama_cuadrantes'),
            "{$this->vista}.0",
            $this->vista
        );
    }

    /**
     * Deduce la vista a partir de dónde cayó la marca.
     *
     * El navegador manda la posición, nunca la vista: así no puede inventarse
     * un cuadrante que no corresponde al punto marcado.
     */
    public static function vistaDe(float $x, float $y): string
    {
        foreach ((array) config('orden_servicio.diagrama_cuadrantes', []) as $clave => $definicion) {
            [, $hastaX, $hastaY] = $definicion;
            if ($x <= (float) $hastaX && $y <= (float) $hastaY) {
                return $clave;
            }
        }

        return (string) array_key_first((array) config('orden_servicio.diagrama_cuadrantes', ['lateral_izq' => null]));
    }
}
