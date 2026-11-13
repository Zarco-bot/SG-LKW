<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\OrdenServicio;
use App\Models\Proforma;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AperturaOrdenServicio
{
    public function desdeProforma(Proforma $proforma, User $actor): OrdenServicio
    {
        return DB::transaction(function () use ($proforma, $actor) {
            $documento = Proforma::whereKey($proforma->id)->lockForUpdate()->firstOrFail();
            if ($documento->orden_servicio_id) {
                return OrdenServicio::findOrFail($documento->orden_servicio_id);
            }
            if ($documento->esParteDos() || in_array($documento->estado, [Proforma::ANULADA, Proforma::RECHAZADA], true)) {
                throw ValidationException::withMessages(['estado' => 'Esta proforma no puede iniciar una atención.']);
            }

            $sucursal = Sucursal::whereKey($documento->sucursal_id)->lockForUpdate()->firstOrFail();
            $gestion = (int) now()->format('Y');
            $correlativo = (int) OrdenServicio::deSucursal($sucursal->id)
                ->where('gestion', $gestion)->where('es_prueba', false)->max('correlativo') + 1;
            $numero = sprintf('OS-%s-%d-%04d', $sucursal->codigo, $gestion, $correlativo);
            $orden = OrdenServicio::create(array_merge($this->identidad($documento), [
                'sucursal_id' => $sucursal->id,
                'proforma_inicial_id' => $documento->id,
                'creado_por' => $actor->id,
                'actualizado_por' => $actor->id,
                'gestion' => $gestion,
                'correlativo' => $correlativo,
                'numero' => $numero,
                'estado' => OrdenServicio::ABIERTA,
                'etapa' => 1,
                'fecha_recepcion' => null,
                'hora_recepcion' => null,
                'cantidad_llaves' => 0,
                'jefe_taller_responsable' => $actor->name,
            ]));
            $documento->update([
                'orden_servicio_id' => $orden->id,
                'referencia_os' => $orden->numero,
                'etapa_servicio' => 'parte_1',
                'revision' => 1,
                'actualizado_por' => $actor->id,
            ]);
            RegistroAuditoria::registrar(Auditoria::ORDEN_SERVICIO_CREADA, [
                'modulo' => 'ordenes_servicio',
                'descripcion' => "Atención {$orden->numero} abierta con su primera proforma {$documento->numero}.",
                'datos_despues' => ['numero' => $numero, 'proforma_inicial' => $documento->numero, 'etapa' => 1],
            ]);

            return $orden;
        });
    }

    public function sincronizarContacto(Proforma $proforma): void
    {
        if (! $proforma->orden_servicio_id || $proforma->esParteDos()) {
            return;
        }
        $orden = OrdenServicio::whereKey($proforma->orden_servicio_id)->lockForUpdate()->firstOrFail();
        if ($orden->estado === OrdenServicio::ABIERTA && (int) $orden->etapa === 1) {
            $orden->update(array_merge($this->identidad($proforma), [
                'actualizado_por' => $proforma->actualizado_por,
                'lock_version' => $orden->lock_version + 1,
            ]));
        }
    }

    private function identidad(Proforma $proforma): array
    {
        return $proforma->only([
            'cliente_id', 'vehiculo_id', 'cliente_nombre', 'cliente_contacto',
            'cliente_empresa', 'cliente_nit', 'cliente_celular', 'cliente_telefono',
            'cliente_direccion', 'cliente_email', 'vehiculo_marca_serie',
            'vehiculo_modelo', 'vehiculo_anio', 'vehiculo_motor', 'vehiculo_color',
            'vehiculo_chasis', 'vehiculo_placa', 'vehiculo_kilometraje',
            'implemento_descripcion', 'implemento_marca', 'implemento_modelo', 'implemento_anio',
        ]);
    }
}
