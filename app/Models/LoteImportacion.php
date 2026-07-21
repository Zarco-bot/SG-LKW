<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lote de importacion procesado en segundo plano.
 *
 * El anti-duplicados es por 'hash_contenido' (SHA-256 del contenido): si se
 * reenvia el mismo bloque, iniciar() devuelve el lote existente marcado como
 * duplicado y NO se vuelve a procesar.
 */
class LoteImportacion extends Model
{
    protected $table = 'lotes_importacion';

    public const PENDIENTE = 'pendiente';

    public const PROCESANDO = 'procesando';

    public const COMPLETADO = 'completado';

    public const CON_ERRORES = 'completado_con_errores';

    public const FALLIDO = 'fallido';

    protected $fillable = [
        'tipo', 'origen', 'hash_contenido', 'estado',
        'total_filas', 'filas_ok', 'filas_error',
        'sucursal_id', 'user_id', 'procesado_en',
    ];

    protected function casts(): array
    {
        return ['procesado_en' => 'datetime'];
    }

    public function errores(): HasMany
    {
        return $this->hasMany(ErrorImportacion::class, 'lote_id');
    }

    /**
     * Registra un lote de forma idempotente. Devuelve [lote, $duplicado].
     * Si el contenido ya se importo antes (mismo hash), $duplicado = true y el
     * lote NO debe reprocesarse.
     */
    public static function iniciar(string $tipo, string $contenido, array $meta = []): array
    {
        $hash = hash('sha256', $contenido);
        $existente = static::where('hash_contenido', $hash)->first();

        if ($existente) {
            return [$existente, true];
        }

        $lote = static::create([
            'tipo' => $tipo,
            'origen' => $meta['origen'] ?? null,
            'hash_contenido' => $hash,
            'estado' => self::PENDIENTE,
            'sucursal_id' => $meta['sucursal_id'] ?? null,
            'user_id' => $meta['user_id'] ?? null,
        ]);

        return [$lote, false];
    }

    public function estaProcesado(): bool
    {
        return in_array($this->estado, [self::COMPLETADO, self::CON_ERRORES], true);
    }
}
