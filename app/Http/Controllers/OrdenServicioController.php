<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\OrdenServicio;
use App\Models\Proforma;
use App\Models\Sucursal;
use App\Services\RegistroAuditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrdenServicioController extends Controller
{
    public function index(Request $request): mixed
    {
        $sucursalId = $this->sucursalActiva();
        $estados = [
            OrdenServicio::ABIERTA,
            OrdenServicio::EN_MANTENIMIENTO,
            OrdenServicio::LISTA_CIERRE,
            OrdenServicio::CERRADA,
            OrdenServicio::ANULADA,
        ];

        $ordenes = OrdenServicio::query()
            ->with(['proformaInicial', 'creador'])
            ->deSucursal($sucursalId)
            ->when($request->filled('q'), function ($query) use ($request) {
                $termino = '%'.trim((string) $request->q).'%';
                $query->where(function ($q) use ($termino) {
                    $q->where('numero', 'like', $termino)
                        ->orWhere('nombre', 'like', $termino)
                        ->orWhere('cliente_nombre', 'like', $termino)
                        ->orWhere('cliente_empresa', 'like', $termino)
                        ->orWhere('vehiculo_placa', 'like', $termino)
                        ->orWhere('vehiculo_chasis', 'like', $termino);
                });
            })
            ->when(
                $request->filled('estado') && in_array($request->estado, $estados, true),
                fn ($query) => $query->where('estado', $request->estado)
            )
            ->latest('fecha_recepcion')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('ordenes-servicio.index', [
            'ordenes' => $ordenes,
            'sucursal' => Sucursal::findOrFail($sucursalId),
            'estados' => $estados,
        ]);
    }

    public function show(OrdenServicio $ordenServicio): mixed
    {
        $orden = $this->deSucursal($ordenServicio)->load([
            'sucursal',
            'creador',
            'proformaInicial',
            'proformas.items',
            'proformas.aceptacion.registradaPor',
        ]);

        $aprobadas = $orden->proformas
            ->where('estado', Proforma::ACEPTADA)
            ->sortByDesc(fn (Proforma $proforma) => sprintf(
                '%08d-%08d',
                (int) $proforma->revision,
                (int) $proforma->id
            ));
        $ultimaAceptada = $aprobadas->first();
        $proformaActiva = $orden->proformas
            ->where('etapa_servicio', 'parte_2')
            ->whereIn('estado', [Proforma::BORRADOR, Proforma::EN_REVISION])
            ->sortByDesc(fn (Proforma $proforma) => sprintf(
                '%08d-%08d',
                (int) $proforma->revision,
                (int) $proforma->id
            ))
            ->first();
        $totalPendiente = $proformaActiva
            ? (float) $proformaActiva->items
                ->where('es_heredado', false)
                ->where('decision_cliente', 'pendiente')
                ->sum(fn ($item) => (float) $item->total)
            : 0.0;

        return view('ordenes-servicio.show', [
            'orden' => $orden,
            'proformasAprobadas' => $aprobadas,
            'proformasPendientes' => $proformaActiva ? collect([$proformaActiva]) : collect(),
            'ultimaAceptada' => $ultimaAceptada,
            'proformaActiva' => $proformaActiva,
            // Las revisiones de Parte 2 son acumulativas: el total vigente es
            // el de la última aceptada, nunca la suma de todos los documentos.
            'totalAprobado' => (float) ($ultimaAceptada?->total ?? 0),
            'totalPendiente' => $totalPendiente,
        ]);
    }

    public function storeDesdeProforma(Request $request, Proforma $proforma): RedirectResponse
    {
        $proforma = $this->proformaDeSucursal($proforma);
        abort_unless(
            $proforma->estado === Proforma::ACEPTADA
            && ! $proforma->esParteDos(),
            422,
            'La Orden de Servicio solo se abre después de aceptar la proforma final de la parte 1.'
        );

        if ($proforma->orden_servicio_id) {
            return redirect()->route('ordenes-servicio.show', $proforma->orden_servicio_id)
                ->with('info', 'Esta proforma ya tiene una Orden de Servicio.');
        }

        $orden = DB::transaction(function () use ($request, $proforma) {
            $bloqueada = Proforma::whereKey($proforma->id)->lockForUpdate()->firstOrFail();
            abort_unless(
                (int) $bloqueada->sucursal_id === $this->sucursalActiva()
                && $bloqueada->estado === Proforma::ACEPTADA
                && ! $bloqueada->esParteDos(),
                409,
                'La proforma cambió de estado.'
            );

            if ($bloqueada->orden_servicio_id) {
                return OrdenServicio::findOrFail($bloqueada->orden_servicio_id);
            }

            $sucursal = Sucursal::whereKey($bloqueada->sucursal_id)->lockForUpdate()->firstOrFail();
            $gestion = (int) now()->format('Y');
            $correlativo = (int) OrdenServicio::deSucursal($sucursal->id)
                ->where('gestion', $gestion)
                ->where('es_prueba', false)
                ->max('correlativo') + 1;
            $numero = sprintf('OS-%s-%d-%04d', $sucursal->codigo, $gestion, $correlativo);

            $orden = OrdenServicio::create([
                'sucursal_id' => $sucursal->id,
                'cliente_id' => $bloqueada->cliente_id,
                'vehiculo_id' => $bloqueada->vehiculo_id,
                'proforma_inicial_id' => $bloqueada->id,
                'creado_por' => $request->user()->id,
                'actualizado_por' => $request->user()->id,
                'gestion' => $gestion,
                'correlativo' => $correlativo,
                'numero' => $numero,
                'estado' => OrdenServicio::ABIERTA,
                'etapa' => 2,
                'fecha_recepcion' => today(),
                'hora_recepcion' => now()->format('H:i:s'),
                'cliente_nombre' => $bloqueada->cliente_nombre,
                'cliente_empresa' => $bloqueada->cliente_empresa,
                'cliente_nit' => $bloqueada->cliente_nit,
                'cliente_celular' => $bloqueada->cliente_celular,
                'cliente_telefono' => $bloqueada->cliente_telefono,
                'cliente_direccion' => $bloqueada->cliente_direccion,
                'cliente_email' => $bloqueada->cliente_email,
                'vehiculo_marca_serie' => $bloqueada->vehiculo_marca_serie,
                'vehiculo_modelo' => $bloqueada->vehiculo_modelo,
                'vehiculo_anio' => $bloqueada->vehiculo_anio,
                'vehiculo_motor' => $bloqueada->vehiculo_motor,
                'vehiculo_color' => $bloqueada->vehiculo_color,
                'vehiculo_chasis' => $bloqueada->vehiculo_chasis,
                'vehiculo_placa' => $bloqueada->vehiculo_placa,
                'vehiculo_kilometraje' => $bloqueada->vehiculo_kilometraje,
                'implemento_descripcion' => $bloqueada->implemento_descripcion,
                'implemento_marca' => $bloqueada->implemento_marca,
                'implemento_modelo' => $bloqueada->implemento_modelo,
                'implemento_anio' => $bloqueada->implemento_anio,
                'cantidad_llaves' => 1,
                'diagnostico_actual' => 'Pendiente de revisión exhaustiva en taller.',
            ]);

            $bloqueada->update([
                'orden_servicio_id' => $orden->id,
                'referencia_os' => $orden->numero,
                'etapa_servicio' => 'parte_1',
                'revision' => 1,
                'actualizado_por' => $request->user()->id,
            ]);

            RegistroAuditoria::registrar(Auditoria::ORDEN_SERVICIO_CREADA, [
                'modulo' => 'ordenes_servicio',
                'descripcion' => "Orden de Servicio {$orden->numero} abierta desde {$bloqueada->numero}.",
                'datos_despues' => [
                    'numero' => $orden->numero,
                    'proforma_inicial' => $bloqueada->numero,
                    'cliente' => $orden->cliente_nombre,
                    'placa' => $orden->vehiculo_placa,
                ],
            ]);

            return $orden;
        });

        return redirect()->route('ordenes-servicio.show', $orden)
            ->with('success', 'Orden de Servicio abierta. Comienza la parte 2 del proceso.');
    }

    protected function deSucursal(OrdenServicio $orden): OrdenServicio
    {
        abort_unless((int) $orden->sucursal_id === $this->sucursalActiva(), 404);

        return $orden;
    }

    protected function proformaDeSucursal(Proforma $proforma): Proforma
    {
        abort_unless((int) $proforma->sucursal_id === $this->sucursalActiva(), 404);

        return $proforma;
    }

    protected function sucursalActiva(): int
    {
        return (int) session('sucursal_activa_id');
    }
}
