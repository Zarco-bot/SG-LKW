<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrdenServicioAprobacionRatio extends Model
{
    public const PENDIENTE = 'pendiente';

    public const APROBADA = 'aprobada';

    public const RECHAZADA = 'rechazada';

    public const INVALIDADA = 'invalidada';

    protected $table = 'orden_servicio_aprobaciones_ratio';

    protected $fillable = [
        'orden_servicio_id', 'proforma_final_id', 'solicitada_por',
        'total_final', 'costo_total_interno', 'indicador_beneficio',
        'umbral_beneficio', 'motivo', 'estado', 'resuelta_por',
        'resuelta_at', 'observacion_resolucion',
    ];

    protected function casts(): array
    {
        return [
            'total_final' => 'decimal:2',
            'costo_total_interno' => 'decimal:2',
            'indicador_beneficio' => 'decimal:4',
            'umbral_beneficio' => 'decimal:4',
            'resuelta_at' => 'datetime',
        ];
    }

    public function ordenServicio()
    {
        return $this->belongsTo(OrdenServicio::class);
    }

    public function proformaFinal()
    {
        return $this->belongsTo(Proforma::class, 'proforma_final_id');
    }

    public function solicitante()
    {
        return $this->belongsTo(User::class, 'solicitada_por');
    }

    public function resolutor()
    {
        return $this->belongsTo(User::class, 'resuelta_por');
    }
}
