<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ParametroProforma extends Model
{
    protected $table = 'parametros_proforma';

    protected $fillable = [
        'costo_por_ut', 'umbral_beneficio', 'vigente_desde', 'vigente_hasta', 'creado_por',
        'valor_ut_usd', 'tipo_cambio', 'factores_reventa', 'metas_objetivos',
    ];

    protected function casts(): array
    {
        return [
            'costo_por_ut' => 'decimal:2',
            'umbral_beneficio' => 'decimal:4',
            'valor_ut_usd' => 'decimal:4',
            'tipo_cambio' => 'decimal:6',
            'factores_reventa' => 'array',
            'vigente_desde' => 'datetime',
            'vigente_hasta' => 'datetime',
        ];
    }

    public function creador()
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    public function snapshotEconomico(): array
    {
        return $this->only([
            'valor_ut_usd', 'tipo_cambio', 'costo_por_ut', 'umbral_beneficio',
            'factores_reventa', 'metas_objetivos',
        ]);
    }

    public function scopeVigentes($query)
    {
        return $query
            ->where('vigente_desde', '<=', now())
            ->where(fn ($q) => $q->whereNull('vigente_hasta')->orWhere('vigente_hasta', '>', now()));
    }

    public static function actual(): self
    {
        return static::vigentes()->latest('vigente_desde')->first()
            ?? static::create([
                'costo_por_ut' => 413,
                'umbral_beneficio' => 2,
                'vigente_desde' => now(),
                'creado_por' => auth()->id(),
            ]);
    }
}
