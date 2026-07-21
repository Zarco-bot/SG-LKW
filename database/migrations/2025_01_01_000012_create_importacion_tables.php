<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Estructura BASE y EXTENSIBLE para importar grandes volumenes de datos por
 * lotes (Fase 0 solo prepara el mecanismo; los importadores concretos de cada
 * modulo llegaran en fases posteriores).
 *
 *  - lotes_importacion: un lote = un archivo/bloque procesado en segundo plano.
 *    'hash_contenido' es UNICO: si se reenvia el mismo contenido, no se vuelve
 *    a procesar (evita duplicados cuando un lote se repite).
 *  - errores_importacion: una fila por cada error, sin detener el resto del lote.
 *
 * Portable PostgreSQL (produccion/dev) y SQLite (pruebas).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lotes_importacion', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 60);                 // que se importa: extensible por modulo
            $table->string('origen')->nullable();       // nombre del archivo o fuente
            $table->string('hash_contenido', 64)->unique(); // SHA-256: anti-duplicados
            $table->string('estado', 30)->default('pendiente');
            // pendiente | procesando | completado | completado_con_errores | fallido
            $table->unsignedInteger('total_filas')->default(0);
            $table->unsignedInteger('filas_ok')->default(0);
            $table->unsignedInteger('filas_error')->default(0);
            $table->foreignId('sucursal_id')->nullable()->constrained('sucursales')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('procesado_en')->nullable();
            $table->timestamps();

            $table->index('tipo');
            $table->index('estado');
            $table->index(['tipo', 'estado']);
        });

        Schema::create('errores_importacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lote_id')->constrained('lotes_importacion')->cascadeOnDelete();
            $table->unsignedInteger('fila');            // numero de fila dentro del lote
            $table->string('columna')->nullable();
            $table->string('mensaje');
            $table->json('datos')->nullable();          // fila cruda que fallo (para reproceso)
            $table->timestamp('created_at')->nullable();

            $table->index('lote_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('errores_importacion');
        Schema::dropIfExists('lotes_importacion');
    }
};
