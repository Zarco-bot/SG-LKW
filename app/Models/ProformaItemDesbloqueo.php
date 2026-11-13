<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Solicitud para modificar un trabajo que el cliente ya aprobó.
 *
 * Quien la pide nunca puede resolverla: hace falta el permiso
 * proformas.desbloquear_aprobado, que el jefe de taller no tiene.
 */
class ProformaItemDesbloqueo extends Model
{
    public const PENDIENTE = 'pendiente';

    public const APROBADA = 'aprobada';

    public const RECHAZADA = 'rechazada';

    protected $table = 'proforma_item_desbloqueos';

    protected $fillable = [
        'proforma_id',
        'proforma_item_id',
        'solicitada_por',
        'motivo',
        'estado',
        'resuelta_por',
        'resuelta_at',
        'observacion_resolucion',
        'item_snapshot',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $solicitud) {
            if ($solicitud->item_snapshot === null && $solicitud->proforma_item_id) {
                $item = ProformaItem::find($solicitud->proforma_item_id);
                $solicitud->item_snapshot = $item?->only([
                    'id', 'proforma_id', 'item_origen_id', 'tipo', 'posicion',
                    'descripcion', 'cantidad', 'unidad', 'ut', 'codigo_vw',
                    'codigo_lkw', 'precio_unitario', 'total', 'es_heredado',
                ]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'resuelta_at' => 'datetime',
            'item_snapshot' => 'array',
        ];
    }

    public function proforma(): BelongsTo
    {
        return $this->belongsTo(Proforma::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ProformaItem::class, 'proforma_item_id');
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'solicitada_por');
    }

    public function resolutor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resuelta_por');
    }

    public function estaPendiente(): bool
    {
        return $this->estado === self::PENDIENTE;
    }

    public function getEstadoLabelAttribute(): string
    {
        return match ($this->estado) {
            self::APROBADA => 'Autorizado',
            self::RECHAZADA => 'Rechazado',
            default => 'Esperando autorización',
        };
    }
}
