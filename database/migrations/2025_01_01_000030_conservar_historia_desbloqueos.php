<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proforma_item_desbloqueos', function (Blueprint $table) {
            $table->json('item_snapshot')->nullable();
        });

        // Una autorización conserva el trabajo que se evaluó, aunque después
        // se modifique o se quite de la ampliación pendiente.
        DB::table('proforma_item_desbloqueos')->orderBy('id')->chunkById(200, function ($solicitudes) {
            $items = DB::table('proforma_items')
                ->whereIn('id', $solicitudes->pluck('proforma_item_id')->filter())
                ->get()->keyBy('id');
            foreach ($solicitudes as $solicitud) {
                $item = $items->get($solicitud->proforma_item_id);
                if ($item) {
                    DB::table('proforma_item_desbloqueos')->where('id', $solicitud->id)->update([
                        'item_snapshot' => json_encode((array) $item, JSON_THROW_ON_ERROR),
                    ]);
                }
            }
        });

        Schema::table('proforma_item_desbloqueos', function (Blueprint $table) {
            $table->dropForeign(['proforma_item_id']);
        });
        Schema::table('proforma_item_desbloqueos', function (Blueprint $table) {
            $table->unsignedBigInteger('proforma_item_id')->nullable()->change();
            $table->foreign('proforma_item_id')->references('id')->on('proforma_items')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // No se borra la copia histórica ni se vuelve a exigir un ID que pudo
        // desaparecer. Revertir estructura no debe destruir autorizaciones.
    }
};
