<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Error de una fila dentro de un lote de importacion. Se registra sin detener
 * el procesamiento del resto del lote, para poder corregir y reprocesar.
 */
class ErrorImportacion extends Model
{
    protected $table = 'errores_importacion';

    public const UPDATED_AT = null; // solo created_at

    protected $fillable = ['lote_id', 'fila', 'columna', 'mensaje', 'datos'];

    protected function casts(): array
    {
        return ['datos' => 'array'];
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(LoteImportacion::class, 'lote_id');
    }
}
