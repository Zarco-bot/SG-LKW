<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('solicitudes_permisos', function (Blueprint $table) {
            $table->foreignId('proforma_id')->nullable()->after('permiso_id')
                ->constrained('proformas')->nullOnDelete();
            $table->timestamp('consumido_en')->nullable()->after('revisado_en');
            $table->index(['proforma_id', 'permiso_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::table('solicitudes_permisos', function (Blueprint $table) {
            $table->dropForeign(['proforma_id']);
            $table->dropIndex(['proforma_id', 'permiso_id', 'estado']);
            $table->dropColumn(['proforma_id', 'consumido_en']);
        });
    }
};
