<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\OrdenServicio;
use App\Models\Proforma;
use App\Services\CierreOrdenServicio;
use App\Services\RegistroAuditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrdenServicioEstadoController extends Controller
{
    public function __construct(protected CierreOrdenServicio $cierre) {}

    public function iniciarMantenimiento(
        Request $request,
        OrdenServicio $ordenServicio
    ): RedirectResponse {
        $ordenServicio = $this->deSucursal($ordenServicio);

        DB::transaction(function () use ($request, $ordenServicio) {
            $orden = OrdenServicio::whereKey($ordenServicio->id)
                ->lockForUpdate()
                ->firstOrFail();
            if ($orden->estado !== OrdenServicio::ABIERTA) {
                throw ValidationException::withMessages([
                    'estado' => 'Solo una OS abierta puede iniciar mantenimiento.',
                ]);
            }
            $inicial = Proforma::whereKey($orden->proforma_inicial_id)->lockForUpdate()->first();
            if (! $inicial || $inicial->estado !== Proforma::ACEPTADA) {
                throw ValidationException::withMessages([
                    'proforma_inicial' => 'Registra la aceptación de la proforma inicial antes de iniciar mantenimiento.',
                ]);
            }
            $orden->update([
                'estado' => OrdenServicio::EN_MANTENIMIENTO,
                'etapa' => 2,
                'fecha_recepcion' => $orden->fecha_recepcion ?? today(),
                'hora_recepcion' => $orden->hora_recepcion ?? now()->format('H:i:s'),
                'actualizado_por' => $request->user()->id,
                'lock_version' => $orden->lock_version + 1,
            ]);
            RegistroAuditoria::registrar(Auditoria::ORDEN_SERVICIO_MANTENIMIENTO, [
                'modulo' => 'ordenes_servicio',
                'descripcion' => "{$orden->numero} inició mantenimiento.",
            ]);
        });

        return back()->with('success', 'Mantenimiento iniciado.');
    }

    public function prepararCierre(
        Request $request,
        OrdenServicio $ordenServicio
    ): RedirectResponse {
        $ordenServicio = $this->deSucursal($ordenServicio);
        $orden = $this->cierre->preparar($ordenServicio, $request->user());

        RegistroAuditoria::registrar(Auditoria::ORDEN_SERVICIO_LISTA_CIERRE, [
            'modulo' => 'ordenes_servicio',
            'descripcion' => "{$orden->numero} quedó lista para cierre.",
            'datos_despues' => [
                'proforma_final_id' => $orden->proforma_final_id,
                'total_final' => $orden->total_final,
                'indicador_beneficio' => $orden->indicador_beneficio,
                'umbral_beneficio' => $orden->umbral_beneficio_cierre,
            ],
        ]);

        return back()->with(
            $orden->indicador_beneficio >= $orden->umbral_beneficio_cierre
                ? 'success'
                : 'info',
            $orden->indicador_beneficio >= $orden->umbral_beneficio_cierre
                ? 'La OS está lista para cerrar.'
                : 'La OS está lista, pero el indicador requiere aprobación del Gerente General.'
        );
    }

    public function cerrar(
        Request $request,
        OrdenServicio $ordenServicio
    ): RedirectResponse {
        $ordenServicio = $this->deSucursal($ordenServicio);
        $cierre = $this->cierre->cerrar($ordenServicio, $request->user());

        RegistroAuditoria::registrar(Auditoria::ORDEN_SERVICIO_CERRADA, [
            'modulo' => 'ordenes_servicio',
            'descripcion' => "{$ordenServicio->numero} cerrada en versión {$cierre->version}.",
            'datos_despues' => [
                'version' => $cierre->version,
                'proforma_final_id' => $cierre->proforma_final_id,
                'total_final' => $cierre->total_final,
                'documento_hash' => $cierre->documento_hash,
            ],
        ]);

        return redirect()->route('ordenes-servicio.documentos.show', [
            $ordenServicio,
            $cierre,
        ])->with('success', 'OS cerrada y documento final generado.');
    }

    public function volverMantenimiento(
        Request $request,
        OrdenServicio $ordenServicio
    ): RedirectResponse {
        $ordenServicio = $this->deSucursal($ordenServicio);
        $datos = $request->validate([
            'motivo' => ['required', 'string', 'min:5', 'max:1000'],
        ]);
        $estadoAnterior = $ordenServicio->estado;
        $orden = $this->cierre->devolverAMantenimiento(
            $ordenServicio,
            $request->user(),
            $datos['motivo']
        );

        RegistroAuditoria::registrar(Auditoria::ORDEN_SERVICIO_REABIERTA, [
            'modulo' => 'ordenes_servicio',
            'descripcion' => "{$orden->numero} volvió de {$estadoAnterior} a mantenimiento.",
            'datos_antes' => ['estado' => $estadoAnterior],
            'datos_despues' => [
                'estado' => OrdenServicio::EN_MANTENIMIENTO,
                'motivo' => $datos['motivo'],
            ],
        ]);

        return back()->with('success', 'La OS volvió a mantenimiento y puede editarse.');
    }

    public function anular(
        Request $request,
        OrdenServicio $ordenServicio
    ): RedirectResponse {
        $ordenServicio = $this->deSucursal($ordenServicio);
        $datos = $request->validate([
            'motivo' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $ordenServicio, $datos) {
            $orden = OrdenServicio::whereKey($ordenServicio->id)
                ->lockForUpdate()
                ->firstOrFail();
            if (! in_array($orden->estado, [
                OrdenServicio::ABIERTA,
                OrdenServicio::EN_MANTENIMIENTO,
            ], true)) {
                throw ValidationException::withMessages([
                    'estado' => 'La OS solo puede anularse mientras está abierta o en mantenimiento.',
                ]);
            }
            if (
                $orden->proformas()
                    ->where('etapa_servicio', 'parte_2')
                    ->where('estado', Proforma::ACEPTADA)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'estado' => 'Una OS con ampliaciones aceptadas no se anula; debe cerrarse o corregirse.',
                ]);
            }

            $orden->update([
                'estado' => OrdenServicio::ANULADA,
                'anulada_at' => now(),
                'anulada_por' => $request->user()->id,
                'motivo_anulacion' => $datos['motivo'],
                'actualizado_por' => $request->user()->id,
                'lock_version' => $orden->lock_version + 1,
            ]);
            RegistroAuditoria::registrar(Auditoria::ORDEN_SERVICIO_ANULADA, [
                'modulo' => 'ordenes_servicio',
                'descripcion' => "{$orden->numero} anulada.",
                'datos_despues' => ['motivo' => $datos['motivo']],
            ]);
        });

        return back()->with('success', 'Orden de Servicio anulada.');
    }

    protected function deSucursal(OrdenServicio $orden): OrdenServicio
    {
        abort_unless((int) $orden->sucursal_id === (int) session('sucursal_activa_id'), 404);

        return $orden;
    }
}
