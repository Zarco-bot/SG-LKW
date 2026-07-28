<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrdenServicioCierre extends Model
{
    protected $table = 'orden_servicio_cierres';

    protected $fillable = [
        'orden_servicio_id', 'version', 'proforma_final_id', 'cerrada_por',
        'aprobacion_ratio_id', 'total_final', 'costo_total_interno',
        'indicador_beneficio', 'umbral_beneficio', 'documento_snapshot',
        'documento_hash', 'cerrada_at', 'reabierta_at', 'reabierta_por',
        'motivo_reapertura',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'total_final' => 'decimal:2',
            'costo_total_interno' => 'decimal:2',
            'indicador_beneficio' => 'decimal:4',
            'umbral_beneficio' => 'decimal:4',
            'documento_snapshot' => 'array',
            'cerrada_at' => 'datetime',
            'reabierta_at' => 'datetime',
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

    public function responsableCierre()
    {
        return $this->belongsTo(User::class, 'cerrada_por');
    }

    public function aprobacionRatio()
    {
        return $this->belongsTo(OrdenServicioAprobacionRatio::class, 'aprobacion_ratio_id');
    }

    public function responsableReapertura()
    {
        return $this->belongsTo(User::class, 'reabierta_por');
    }
}
