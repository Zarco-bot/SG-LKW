<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\OrdenServicio;
use App\Models\OrdenServicioAprobacionRatio;
use App\Services\CierreOrdenServicio;
use App\Services\RegistroAuditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrdenServicioAprobacionRatioController extends Controller
{
    public function __construct(protected CierreOrdenServicio $cierre) {}

    public function solicitar(
        Request $request,
        OrdenServicio $ordenServicio
    ): RedirectResponse {
        $ordenServicio = $this->deSucursal($ordenServicio);
        $datos = $request->validate([
            'motivo' => ['required', 'string', 'min:10', 'max:1500'],
        ]);
        $aprobacion = $this->cierre->solicitarExcepcion(
            $ordenServicio,
            $request->user(),
            $datos['motivo']
        );

        RegistroAuditoria::registrar(Auditoria::ORDEN_SERVICIO_EXCEPCION_SOLICITADA, [
            'modulo' => 'ordenes_servicio',
            'descripcion' => "Excepción de indicador solicitada para {$ordenServicio->numero}.",
            'datos_despues' => [
                'solicitud_id' => $aprobacion->id,
                'indicador' => $aprobacion->indicador_beneficio,
                'umbral' => $aprobacion->umbral_beneficio,
            ],
        ]);

        return back()->with('success', 'Solicitud enviada al Gerente General.');
    }

    public function resolver(
        Request $request,
        OrdenServicio $ordenServicio,
        OrdenServicioAprobacionRatio $aprobacion
    ): RedirectResponse {
        $ordenServicio = $this->deSucursal($ordenServicio);
        abort_unless((int) $aprobacion->orden_servicio_id === (int) $ordenServicio->id, 404);
        $datos = $request->validate([
            'decision' => [
                'required',
                Rule::in([
                    OrdenServicioAprobacionRatio::APROBADA,
                    OrdenServicioAprobacionRatio::RECHAZADA,
                ]),
            ],
            'observacion' => ['nullable', 'string', 'max:1500'],
        ]);
        $resuelta = $this->cierre->resolverExcepcion(
            $aprobacion,
            $request->user(),
            $datos['decision'],
            $datos['observacion'] ?? null
        );

        RegistroAuditoria::registrar(Auditoria::ORDEN_SERVICIO_EXCEPCION_RESUELTA, [
            'modulo' => 'ordenes_servicio',
            'descripcion' => "Excepción de {$ordenServicio->numero}: {$resuelta->estado}.",
            'datos_despues' => [
                'solicitud_id' => $resuelta->id,
                'decision' => $resuelta->estado,
            ],
        ]);

        return back()->with(
            $resuelta->estado === OrdenServicioAprobacionRatio::APROBADA ? 'success' : 'info',
            $resuelta->estado === OrdenServicioAprobacionRatio::APROBADA
                ? 'Excepción aprobada. La OS ya puede cerrarse.'
                : 'Excepción rechazada. La OS debe volver a mantenimiento para corregirse.'
        );
    }

    protected function deSucursal(OrdenServicio $orden): OrdenServicio
    {
        abort_unless((int) $orden->sucursal_id === (int) session('sucursal_activa_id'), 404);

        return $orden;
    }
}
