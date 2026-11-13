<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\OrdenServicio;
use App\Models\Proforma;
use App\Models\ProformaItem;
use App\Models\ProformaItemDesbloqueo;
use App\Services\CalculoProforma;
use App\Services\RegistroAuditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Desbloqueo de un trabajo ya aprobado por el cliente.
 *
 * Un ítem heredado pertenece a un acuerdo firmado y no se toca. Si el taller
 * necesita cambiarlo, lo solicita con un motivo; alguien con el permiso
 * proformas.desbloquear_aprobado lo autoriza o lo rechaza.
 *
 * Autorizar NO edita el importe: devuelve el trabajo a la ampliación activa
 * como una línea normal, pendiente de decisión del cliente. Así el cambio pasa
 * otra vez por el mismo circuito de acuerdo, sin rutas paralelas.
 */
class ProformaItemDesbloqueoController extends Controller
{
    public function __construct(protected CalculoProforma $calculo) {}

    public function solicitar(Request $request, Proforma $proforma): RedirectResponse
    {
        $proforma = $this->deSucursal($proforma);
        $datos = $request->validate([
            'proforma_item_id' => ['required', 'integer'],
            'motivo' => ['required', 'string', 'min:10', 'max:1000'],
        ], [], [
            'motivo' => 'motivo',
            'proforma_item_id' => 'trabajo',
        ]);

        abort_unless($proforma->esEditable(), 409, 'Esta proforma ya no admite cambios.');
        abort_unless(
            $proforma->esParteDos(),
            409,
            'El desbloqueo solo aplica a los trabajos heredados de una ampliación.'
        );

        DB::transaction(function () use ($request, $proforma, $datos) {
            $proforma = $this->bloquearAmpliacionEditable($proforma);
            $item = ProformaItem::whereKey($datos['proforma_item_id'])
                ->where('proforma_id', $proforma->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $item->es_heredado) {
                throw ValidationException::withMessages([
                    'proforma_item_id' => 'Ese trabajo ya se puede editar; no necesita autorización.',
                ]);
            }

            $yaPendiente = ProformaItemDesbloqueo::where('proforma_item_id', $item->id)
                ->where('estado', ProformaItemDesbloqueo::PENDIENTE)
                ->lockForUpdate()
                ->exists();
            if ($yaPendiente) {
                throw ValidationException::withMessages([
                    'proforma_item_id' => 'Ese trabajo ya tiene una solicitud esperando autorización.',
                ]);
            }

            $solicitud = ProformaItemDesbloqueo::create([
                'proforma_id' => $proforma->id,
                'proforma_item_id' => $item->id,
                'solicitada_por' => $request->user()->id,
                'motivo' => $datos['motivo'],
                'estado' => ProformaItemDesbloqueo::PENDIENTE,
            ]);

            RegistroAuditoria::registrar(Auditoria::PROFORMA_DESBLOQUEO_SOLICITADO, [
                'modulo' => 'proformas',
                'descripcion' => "Solicitud de cambio sobre un trabajo aprobado en {$proforma->numero}.",
                'datos_despues' => [
                    'solicitud' => $solicitud->id,
                    'proforma' => $proforma->numero,
                    'item' => $item->descripcion,
                    'importe' => $item->total,
                    'motivo' => $datos['motivo'],
                ],
            ]);
        });

        return back()->with(
            'info',
            'Solicitud registrada. Un gerente debe autorizar el cambio antes de poder editar ese trabajo.'
        );
    }

    public function resolver(
        Request $request,
        Proforma $proforma,
        ProformaItemDesbloqueo $desbloqueo
    ): RedirectResponse {
        $proforma = $this->deSucursal($proforma);
        abort_unless((int) $desbloqueo->proforma_id === (int) $proforma->id, 404);

        $datos = $request->validate([
            'decision' => ['required', Rule::in(['aprobar', 'rechazar'])],
            'observacion' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $proforma, $desbloqueo, $datos) {
            $proforma = $this->bloquearAmpliacionEditable($proforma);
            $bloqueada = ProformaItemDesbloqueo::whereKey($desbloqueo->id)
                ->where('proforma_id', $proforma->id)
                ->lockForUpdate()
                ->firstOrFail();
            if (! $bloqueada->estaPendiente()) {
                throw ValidationException::withMessages([
                    'decision' => 'Esta solicitud ya fue resuelta.',
                ]);
            }
            // Separación de funciones: nadie autoriza su propia solicitud.
            if ((int) $bloqueada->solicitada_por === (int) $request->user()->id) {
                throw ValidationException::withMessages([
                    'decision' => 'No puedes autorizar una solicitud que tú mismo registraste.',
                ]);
            }

            $aprobada = $datos['decision'] === 'aprobar';
            $bloqueada->update([
                'estado' => $aprobada
                    ? ProformaItemDesbloqueo::APROBADA
                    : ProformaItemDesbloqueo::RECHAZADA,
                'resuelta_por' => $request->user()->id,
                'resuelta_at' => now(),
                'observacion_resolucion' => $datos['observacion'] ?? null,
            ]);

            $item = ProformaItem::whereKey($bloqueada->proforma_item_id)
                ->where('proforma_id', $proforma->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($item->es_heredado, 409, 'El trabajo ya no pertenece al acuerdo heredado.');

            if ($aprobada) {
                // El trabajo vuelve a la mesa: deja de ser heredado y necesita
                // una decisión nueva del cliente, como cualquier línea nueva.
                $item->update([
                    'es_heredado' => false,
                    'decision_cliente' => 'pendiente',
                ]);
                $this->recalcularAceptados($proforma->fresh());
            }

            RegistroAuditoria::registrar(Auditoria::PROFORMA_DESBLOQUEO_RESUELTO, [
                'modulo' => 'proformas',
                'descripcion' => $aprobada
                    ? "Cambio autorizado sobre un trabajo aprobado en {$proforma->numero}."
                    : "Cambio rechazado sobre un trabajo aprobado en {$proforma->numero}.",
                'datos_antes' => ['estado' => ProformaItemDesbloqueo::PENDIENTE],
                'datos_despues' => [
                    'solicitud' => $bloqueada->id,
                    'estado' => $bloqueada->estado,
                    'item' => $item->descripcion,
                    'resuelta_por' => $request->user()->id,
                    'observacion' => $datos['observacion'] ?? null,
                ],
            ]);
        });

        return back()->with(
            'success',
            $datos['decision'] === 'aprobar'
                ? 'Trabajo desbloqueado. Vuelve a la ampliación pendiente de decisión del cliente.'
                : 'Solicitud rechazada. El trabajo sigue bloqueado.'
        );
    }

    /**
     * Los totales de la ampliación solo cuentan lo aceptado; al devolver un
     * ítem a pendiente hay que recalcularlos.
     */
    protected function recalcularAceptados(Proforma $proforma): void
    {
        $aceptados = $proforma->items()->where('decision_cliente', 'aceptado')->get();
        $subtotal = round((float) $aceptados->sum(fn ($item) => (float) $item->total), 2);
        $descuento = round(min(max(0, (float) $proforma->descuento), $subtotal), 2);

        $proforma->update([
            'subtotal' => $subtotal,
            'descuento' => $descuento,
            'total' => round($subtotal - $descuento, 2),
        ]);
    }

    /** Mismo orden de bloqueos que edición, aceptación y cierre: OS y proforma. */
    protected function bloquearAmpliacionEditable(Proforma $proforma): Proforma
    {
        abort_unless($proforma->orden_servicio_id, 409, 'La proforma no tiene una OS activa.');
        $orden = OrdenServicio::whereKey($proforma->orden_servicio_id)->lockForUpdate()->firstOrFail();
        $actual = Proforma::whereKey($proforma->id)->lockForUpdate()->firstOrFail();
        abort_unless(
            (int) $orden->sucursal_id === (int) session('sucursal_activa_id')
            && (int) $actual->sucursal_id === (int) $orden->sucursal_id
            && (int) $actual->orden_servicio_id === (int) $orden->id,
            404
        );
        abort_unless(
            $actual->esParteDos() && $actual->esEditable()
            && $orden->estado === OrdenServicio::EN_MANTENIMIENTO,
            409,
            'El desbloqueo solo se puede resolver en una ampliación editable de una OS en mantenimiento.'
        );

        return $actual;
    }

    protected function deSucursal(Proforma $proforma): Proforma
    {
        abort_unless(
            (int) $proforma->sucursal_id === (int) session('sucursal_activa_id'),
            404
        );

        return $proforma;
    }
}
