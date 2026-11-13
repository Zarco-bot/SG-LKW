<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProformaItem extends Model
{
    public const TIPOS = [
        'mano_obra',
        'servicio_tercero',
        'insumo_lavado',
        'lubricante',
        'repuesto',
        'traslado',
    ];

    protected $fillable = [
        'proforma_id', 'item_origen_id', 'es_heredado', 'tipo', 'posicion',
        'descripcion', 'cantidad', 'unidad',
        'ut', 'codigo_vw', 'codigo_lkw', 'precio_unitario', 'total',
        'cotizaciones', 'proveedor_elegido', 'costo_compra_unitario',
        'estado_compra', 'decision_cliente',
    ];

    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:3',
            'es_heredado' => 'boolean',
            'ut' => 'decimal:3',
            'precio_unitario' => 'decimal:2',
            'total' => 'decimal:2',
            'costo_compra_unitario' => 'decimal:2',
            'cotizaciones' => 'array',
        ];
    }

    public function proforma()
    {
        return $this->belongsTo(Proforma::class);
    }

    public function itemOrigen()
    {
        return $this->belongsTo(self::class, 'item_origen_id');
    }

    public function copiasHeredadas()
    {
        return $this->hasMany(self::class, 'item_origen_id');
    }
}
