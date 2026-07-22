<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Escalabilidad (Fase 0):
 *
 *  1) Importacion por ARCHIVO en vez de por array en el payload del job. Se
 *     guardan el disco y la ruta del archivo (Laravel Filesystem) y un cursor
 *     'ultima_fila' para reanudar sin duplicar tras un error/reintento.
 *
 *  2) Indice compuesto users(sucursal_id, name): la lista de usuarios filtra por
 *     sucursal activa y ordena por nombre paginando
 *     (UsuarioController@index: where('sucursal_id')->orderBy('name')->paginate(15)).
 *     En PostgreSQL las columnas FK no se indexan solas; este indice sirve a esa
 *     consulta real y frecuente.
 *
 * Portable PostgreSQL (produccion/dev) y SQLite (pruebas).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lotes_importacion', function (Blueprint $table) {
            $table->string('disco')->nullable();               // disco de Storage
            $table->string('ruta')->nullable();                // ruta del archivo en ese disco
            $table->unsignedInteger('bloque_tamano')->default(500);
            $table->unsignedInteger('ultima_fila')->default(0); // cursor de reanudacion (idempotencia)
        });

        Schema::table('users', function (Blueprint $table) {
            $table->index(['sucursal_id', 'name'], 'users_sucursal_name_idx');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_sucursal_name_idx');
        });

        Schema::table('lotes_importacion', function (Blueprint $table) {
            $table->dropColumn(['disco', 'ruta', 'bloque_tamano', 'ultima_fila']);
        });
    }
};
