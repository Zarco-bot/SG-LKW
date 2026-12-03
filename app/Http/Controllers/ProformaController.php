<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Cliente;
use App\Models\OrdenServicio;
use App\Models\ParametroProforma;
use App\Models\Proforma;
use App\Models\ProformaItem;
use App\Models\Sucursal;
use App\Models\SolicitudPermiso;
use App\Models\Vehiculo;
use App\Services\AperturaOrdenServicio;
use App\Services\CalculoProforma;
use App\Services\CierreOrdenServicio;
use App\Services\RegistroAuditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProformaController extends Controller
{
    public function __construct(protected CalculoProforma $calculo) {}

    public function index(Request $request): mixed
    {
        $sucursalId = $this->sucursalActiva();
        $proformas = Proforma::query()
            ->with(['cliente', 'vehiculo', 'creador'])
            ->whereIn('sucursal_id', $request->user()->sucursalesFiltro())
            ->when($request->filled('q'), function ($query) use ($request) {
                $termino = '%'.trim((string) $request->q).'%';
                $query->where(function ($q) use ($termino) {
                    $q->where('numero', 'like', $termino)
                        ->orWhere('cliente_nombre', 'like', $termino)
                        ->orWhere('cliente_empresa', 'like', $termino)
                        ->orWhere('vehiculo_placa', 'like', $termino)
                        ->orWhere('vehiculo_chasis', 'like', $termino);
                });
            })
            ->when(
                $request->filled('estado') && in_array($request->estado, $this->estados(), true),
                fn ($q) => $q->where('estado', $request->estado)
            )
            ->latest('fecha')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('proformas.index', [
            'proformas' => $proformas,
            'sucursal' => Sucursal::find($sucursalId),
            'estados' => $this->estados(),
        ]);
    }

    public function create(): mixed
    {
        $parametro = ParametroProforma::actual();
        $proforma = new Proforma([
            'fecha' => today(),
            'validez_dias' => 10,
            'costo_por_ut_snapshot' => $parametro->costo_por_ut,
            'umbral_beneficio_snapshot' => $parametro->umbral_beneficio,
            'parametros_economicos_snapshot' => $parametro->snapshotEconomico(),
            'forma_pago' => 'Contra entrega de la unidad',
            'nota_cliente' => 'Importe sujeto a variación según servicios y repuestos adicionales autorizados.',
            'estado' => Proforma::BORRADOR,
        ]);

        return view('proformas.form', $this->datosFormulario($proforma));
    }

    public function crearAmpliacion(
        Request $request,
        OrdenServicio $ordenServicio
    ): RedirectResponse {
        $ordenServicio = $this->ordenDeSucursal($ordenServicio);

        [$proforma, $yaExistia] = DB::transaction(function () use ($request, $ordenServicio) {
            $orden = OrdenServicio::whereKey($ordenServicio->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(
                (int) $orden->sucursal_id === $this->sucursalActiva()
                && $this->ordenAdmiteAmpliaciones($orden),
                409,
                'La Orden de Servicio no admite nuevas ampliaciones en su estado actual.'
            );

            $activa = Proforma::query()
                ->where('orden_servicio_id', $orden->id)
                ->where('etapa_servicio', 'parte_2')
                ->whereIn('estado', [Proforma::BORRADOR, Proforma::EN_REVISION])
                ->orderByDesc('revision')
                ->lockForUpdate()
                ->first();
            if ($activa) {
                return [$activa, true];
            }

            $anterior = Proforma::query()
                ->with('items')
                ->where('orden_servicio_id', $orden->id)
                ->where('estado', Proforma::ACEPTADA)
                ->orderByDesc('revision')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();
            abort_unless(
                $anterior,
                409,
                'La Orden de Servicio no tiene una proforma aceptada para iniciar la ampliación.'
            );

            $sucursal = Sucursal::whereKey($orden->sucursal_id)
                ->lockForUpdate()
                ->firstOrFail();
            $parametro = ParametroProforma::actual();
            $gestion = (int) now()->format('Y');
            $revision = (int) Proforma::where('orden_servicio_id', $orden->id)
                ->max('revision') + 1;

            if ($orden->es_prueba) {
                $correlativo = 900000000 + ((int) $orden->id * 100) + $revision;
                $numero = sprintf(
                    'PF-DEMO-%s-OS%06d-R%02d',
                    $sucursal->codigo,
                    $orden->id,
                    $revision
                );
            } else {
                $correlativo = (int) Proforma::deSucursal($sucursal->id)
                    ->where('gestion', $gestion)
                    ->where('es_prueba', false)
                    ->max('correlativo') + 1;
                $numero = sprintf('PF-%s-%d-%04d', $sucursal->codigo, $gestion, $correlativo);
            }

            $proforma = Proforma::create(array_merge(
                $this->datosDocumentoDesdeRevision($anterior),
                [
                    'sucursal_id' => $orden->sucursal_id,
                    'cliente_id' => $orden->cliente_id,
                    'vehiculo_id' => $orden->vehiculo_id,
                    'creado_por' => $request->user()->id,
                    'actualizado_por' => $request->user()->id,
                    'gestion' => $gestion,
                    'correlativo' => $correlativo,
                    'numero' => $numero,
                    'estado' => Proforma::BORRADOR,
                    'fecha' => today(),
                    'referencia_os' => $orden->numero,
                    'orden_servicio_id' => $orden->id,
                    'proforma_anterior_id' => $anterior->id,
                    'etapa_servicio' => 'parte_2',
                    'revision' => $revision,
                    'es_prueba' => $orden->es_prueba,
                    'costo_por_ut_snapshot' => $parametro->costo_por_ut,
                    'umbral_beneficio_snapshot' => $parametro->umbral_beneficio,
                    'parametros_economicos_snapshot' => $parametro->snapshotEconomico(),
                    'subtotal' => 0,
                    'total' => 0,
                    'costo_interno_repuestos' => 0,
                    'indicador_beneficio' => null,
                ]
            ));

            $this->clonarItemsAceptados($anterior, $proforma);
            $this->actualizarTotalesAceptados($proforma);

            RegistroAuditoria::registrar(Auditoria::PROFORMA_AMPLIACION_CREADA, [
                'modulo' => 'proformas',
                'descripcion' => "Ampliación {$proforma->numero} creada para {$orden->numero}.",
                'datos_despues' => [
                    'numero' => $proforma->numero,
                    'orden_servicio' => $orden->numero,
                    'revision' => $revision,
                    'proforma_anterior' => $anterior->numero,
                ],
            ]);

            return [$proforma, false];
        });

        return redirect()->route('proformas.edit', $proforma)
            ->with(
                $yaExistia ? 'info' : 'success',
                $yaExistia
                    ? 'Ya existe una ampliación activa para esta Orden de Servicio.'
                    : 'Ampliación creada con todos los trabajos aprobados hasta ahora.'
            );
    }

    public function store(Request $request): RedirectResponse
    {
        // La primera proforma abre también una OS: se requieren ambas facultades.
        abort_unless($request->user()->can('ordenes_servicio.crear'), 403);
        $datos = $this->validar($request);
        $sucursalId = $this->sucursalActiva();
        $parametro = ParametroProforma::actual();
        $resultado = $this->calculo->calcular(
            $datos['items'] ?? [],
            (float) $parametro->costo_por_ut,
            (float) ($datos['descuento'] ?? 0)
        );
        $this->validarEnvio($request, $resultado);

        $proforma = DB::transaction(function () use ($request, $datos, $resultado, $sucursalId, $parametro) {
            [$cliente, $vehiculo] = $this->guardarDatosMaestros($datos, $sucursalId);
            $sucursal = Sucursal::whereKey($sucursalId)->lockForUpdate()->firstOrFail();
            $gestion = (int) now()->format('Y');
            $correlativo = (int) Proforma::deSucursal($sucursalId)
                ->where('gestion', $gestion)
                ->where('es_prueba', false)
                ->max('correlativo') + 1;
            $numero = sprintf('PF-%s-%d-%04d', $sucursal->codigo, $gestion, $correlativo);
            $enviar = $request->input('accion') === 'enviar';

            $proforma = Proforma::create(array_merge(
                $this->datosDocumento($datos, $cliente, $vehiculo),
                $resultado,
                [
                    'sucursal_id' => $sucursalId,
                    'cliente_id' => $cliente->id,
                    'vehiculo_id' => $vehiculo->id,
                    'creado_por' => $request->user()->id,
                    'actualizado_por' => $request->user()->id,
                    'gestion' => $gestion,
                    'correlativo' => $correlativo,
                    'numero' => $numero,
                    'estado' => $enviar ? Proforma::EN_REVISION : Proforma::BORRADOR,
                    'enviada_at' => $enviar ? now() : null,
                    'costo_por_ut_snapshot' => $parametro->costo_por_ut,
                    'umbral_beneficio_snapshot' => $parametro->umbral_beneficio,
                    'parametros_economicos_snapshot' => $parametro->snapshotEconomico(),
                ]
            ));
            $proforma->items()->createMany($resultado['items']);

            // Alcance vigente del cronograma 2.1, confirmado expresamente:
            // abrir el expediente en el contacto inicial no autoriza todavía
            // mantenimiento; esa transición exige proforma aceptada.
            app(AperturaOrdenServicio::class)->desdeProforma($proforma, $request->user());

            RegistroAuditoria::registrar(Auditoria::PROFORMA_CREADA, [
                'modulo' => 'proformas',
                'descripcion' => "Proforma {$proforma->numero} creada.",
                'datos_despues' => $this->resumenAuditoria($proforma),
            ]);
            if ($enviar) {
                RegistroAuditoria::registrar(Auditoria::PROFORMA_ENVIADA, [
                    'modulo' => 'proformas',
                    'descripcion' => "Proforma {$proforma->numero} puesta en revisión con el cliente.",
                ]);
            }

            return $proforma;
        });

        if ($request->routeIs('ordenes-servicio.store')) {
            return redirect()->route('ordenes-servicio.show', $proforma->fresh()->orden_servicio_id)
                ->with('success', 'Atención abierta con su OS y primera proforma. Revisa el acuerdo con el cliente antes de iniciar mantenimiento.');
        }

        return redirect()->route('proformas.show', $proforma)
            ->with('success', $proforma->estado === Proforma::EN_REVISION
                ? 'Proforma guardada y puesta en revisión con el cliente.'
                : 'Borrador de proforma guardado.');
    }

    public function show(Proforma $proforma): mixed
    {
        $proforma = $this->deSucursal($proforma)->load([
            'items',
            'aceptacion.registradaPor',
            'sucursal',
            'ordenServicio',
        ]);

        return view('proformas.form', $this->datosFormulario($proforma, true));
    }

    public function edit(Proforma $proforma): mixed
    {
        $proforma = $this->deSucursal($proforma)->load(['items', 'ordenServicio']);
        if (! $proforma->esEditable()) {
            return redirect()->route('proformas.show', $proforma)
                ->with('info', 'La proforma ya no puede editarse en su estado actual.');
        }
        $this->asegurarParteDosModificable($proforma);

        return view('proformas.form', $this->datosFormulario($proforma));
    }

    public function update(Request $request, Proforma $proforma): RedirectResponse
    {
        $proforma = $this->deSucursal($proforma)->load(['items', 'ordenServicio']);
        abort_unless($proforma->esEditable(), 409, 'Esta proforma ya no admite cambios.');
        $this->asegurarParteDosModificable($proforma);

        $datos = $this->validar($request);
        if ($proforma->esParteDos()) {
            // Las filas heredadas se muestran bloqueadas y no se envían desde
            // el formulario. El servidor conserva esas filas y calcula
            // únicamente lo nuevo de esta ampliación.
            $itemsNuevosEntrada = $datos['items'] ?? [];
            $resultadoNuevos = $this->calculo->calcular(
                $itemsNuevosEntrada,
                (float) $proforma->costo_por_ut_snapshot,
                0
            );
            if ($request->input('accion') === 'enviar' && count($resultadoNuevos['items']) === 0) {
                throw ValidationException::withMessages([
                    'items' => 'Agrega al menos un trabajo o producto nuevo antes de enviar la ampliación.',
                ]);
            }
            $resultado = null;
        } else {
            $resultadoNuevos = null;
            $resultado = $this->calculo->calcular(
                $datos['items'] ?? [],
                (float) $proforma->costo_por_ut_snapshot,
                (float) ($datos['descuento'] ?? 0)
            );
            $this->validarEnvio($request, $resultado);
        }

        DB::transaction(function () use (
            $request,
            $proforma,
            $datos,
            $resultado,
            $resultadoNuevos
        ) {
            if ($proforma->orden_servicio_id) {
                OrdenServicio::whereKey($proforma->orden_servicio_id)
                    ->lockForUpdate()
                    ->firstOrFail();
            }
            $bloqueada = Proforma::with('ordenServicio')
                ->whereKey($proforma->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($bloqueada->esEditable(), 409, 'Esta proforma cambió de estado.');
            $this->asegurarParteDosModificable($bloqueada);

            $antes = $this->resumenAuditoria($bloqueada);
            $enviar = $request->input('accion') === 'enviar';
            $nuevoEstado = $enviar ? Proforma::EN_REVISION : $bloqueada->estado;

            if ($bloqueada->esParteDos()) {
                // La identidad del expediente ya fue acordada en Parte 1.
                // En una ampliación no se confía en IDs ni datos maestros
                // enviados por el navegador: se conservan los vinculados a
                // la Orden de Servicio.
                $orden = $bloqueada->ordenServicio;
                abort_unless($orden, 409, 'La ampliación no está vinculada a una Orden de Servicio.');
                abort_unless(
                    (int) $bloqueada->cliente_id === (int) $orden->cliente_id
                    && (int) $bloqueada->vehiculo_id === (int) $orden->vehiculo_id,
                    409,
                    'La identidad de la ampliación no coincide con su Orden de Servicio.'
                );
                $heredados = $bloqueada->items()
                    ->where('es_heredado', true)
                    ->orderBy('tipo')
                    ->orderBy('posicion')
                    ->lockForUpdate()
                    ->get();
                $filasNuevas = $this->sincronizarItemsNuevos(
                    $bloqueada,
                    $datos['items'] ?? [],
                    $resultadoNuevos['items'],
                    $heredados
                );
                $totales = $this->totalesAcumulativos(
                    $heredados,
                    $filasNuevas,
                    (float) $bloqueada->descuento
                );
                $documento = $this->datosDocumentoParteDos($datos, $bloqueada);
                $documento['referencia_os'] = $orden->numero;

                $bloqueada->update(array_merge(
                    $documento,
                    $totales,
                    [
                        'actualizado_por' => $request->user()->id,
                        'estado' => $nuevoEstado,
                        'enviada_at' => $enviar
                            ? ($bloqueada->enviada_at ?? now())
                            : $bloqueada->enviada_at,
                    ]
                ));
            } else {
                [$cliente, $vehiculo] = $this->guardarDatosMaestros(
                    $datos,
                    $bloqueada->sucursal_id
                );
                $bloqueada->update(array_merge(
                    $this->datosDocumento($datos, $cliente, $vehiculo),
                    $resultado,
                    [
                        'cliente_id' => $cliente->id,
                        'vehiculo_id' => $vehiculo->id,
                        'actualizado_por' => $request->user()->id,
                        'estado' => $nuevoEstado,
                        'enviada_at' => $enviar
                            ? ($bloqueada->enviada_at ?? now())
                            : $bloqueada->enviada_at,
                    ]
                ));
                $bloqueada->items()->delete();
                $bloqueada->items()->createMany($resultado['items']);
                app(AperturaOrdenServicio::class)->sincronizarContacto($bloqueada->fresh());
            }

            RegistroAuditoria::registrar(Auditoria::PROFORMA_EDITADA, [
                'modulo' => 'proformas',
                'descripcion' => "Proforma {$bloqueada->numero} actualizada.",
                'datos_antes' => $antes,
                'datos_despues' => $this->resumenAuditoria($bloqueada->fresh()),
            ]);
            if ($enviar && $proforma->estado !== Proforma::EN_REVISION) {
                RegistroAuditoria::registrar(Auditoria::PROFORMA_ENVIADA, [
                    'modulo' => 'proformas',
                    'descripcion' => "Proforma {$bloqueada->numero} puesta en revisión con el cliente.",
                ]);
            }
        });

        $this->consumirAutorizacionContextual($proforma, 'proformas.editar');

        return redirect()->route('proformas.show', $proforma)
            ->with('success', $request->input('accion') === 'enviar'
                ? 'Cambios guardados y proforma lista para revisar con el cliente.'
                : 'Cambios guardados.');
    }

    public function aceptar(Request $request, Proforma $proforma): RedirectResponse
    {
        $proforma = $this->deSucursal($proforma)->load('ordenServicio');
        $reglas = [
            'referencia' => ['nullable', 'string', 'max:255'],
            'observacion' => ['nullable', 'string', 'max:1000'],
        ];
        if ($proforma->esParteDos()) {
            abort_unless(
                $proforma->ordenServicio
                && $this->ordenAdmiteAmpliaciones($proforma->ordenServicio),
                409,
                'La Orden de Servicio no admite decisiones sobre ampliaciones en su estado actual.'
            );
            $reglas['decisiones'] = ['required', 'array', 'min:1'];
            $reglas['decisiones.*'] = ['required', Rule::in(['aceptado', 'rechazado'])];
        }
        $datos = $request->validate($reglas);

        DB::transaction(function () use ($request, $proforma, $datos) {
            if ($proforma->orden_servicio_id) {
                OrdenServicio::whereKey($proforma->orden_servicio_id)
                    ->lockForUpdate()
                    ->firstOrFail();
            }
            $bloqueada = Proforma::with('ordenServicio')
                ->whereKey($proforma->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($bloqueada->estado === Proforma::EN_REVISION, 409, 'Solo una proforma en revisión puede aceptarse.');
            abort_if($bloqueada->ordenServicio?->estado === OrdenServicio::ANULADA, 409, 'La atención fue anulada.');
            abort_if($bloqueada->items()->count() === 0, 422, 'La proforma no tiene trabajos o productos.');

            if ($bloqueada->esParteDos()) {
                abort_unless(
                    $bloqueada->ordenServicio
                    && $this->ordenAdmiteAmpliaciones($bloqueada->ordenServicio),
                    409,
                    'La Orden de Servicio cambió de estado.'
                );
                $itemsNuevos = $bloqueada->items()
                    ->where('es_heredado', false)
                    ->lockForUpdate()
                    ->get();
                $decisiones = collect($datos['decisiones'] ?? [])
                    ->mapWithKeys(fn ($decision, $id) => [(int) $id => $decision]);
                $idsEsperados = $itemsNuevos->pluck('id')->map(fn ($id) => (int) $id)
                    ->sort()->values()->all();
                // Ignora intentos de decidir nuevamente una fila heredada,
                // pero exige una decisión para cada fila nueva.
                $idsRecibidos = $decisiones->keys()
                    ->intersect($idsEsperados)
                    ->sort()
                    ->values()
                    ->all();
                if ($idsEsperados !== $idsRecibidos) {
                    throw ValidationException::withMessages([
                        'decisiones' => 'Debes aceptar o rechazar individualmente cada trabajo nuevo.',
                    ]);
                }

                foreach ($itemsNuevos as $item) {
                    $item->update([
                        'decision_cliente' => $decisiones->get((int) $item->id),
                    ]);
                }
                $bloqueada->items()
                    ->where('es_heredado', true)
                    ->update(['decision_cliente' => 'aceptado']);
            }

            $momento = now();
            $bloqueada->aceptacion()->create([
                'registrada_por' => $request->user()->id,
                'metodo' => 'registro_manual_pendiente',
                'referencia' => $datos['referencia'] ?? null,
                'observacion' => $datos['observacion'] ?? null,
                'aceptada_at' => $momento,
            ]);
            $bloqueada->update([
                'estado' => Proforma::ACEPTADA,
                'aceptada_at' => $momento,
                'actualizado_por' => $request->user()->id,
            ]);
            if ($bloqueada->esParteDos()) {
                $this->actualizarTotalesAceptados($bloqueada);
            } else {
                $bloqueada->items()
                    ->where('decision_cliente', 'pendiente')
                    ->update(['decision_cliente' => 'aceptado']);
            }

            // Al cerrar un acuerdo, el expediente refleja de inmediato el nuevo
            // total aprobado y su indicador. Antes solo se refrescaban al
            // guardar la OS o al preparar el cierre, y el expediente mostraba
            // una cifra vieja hasta entonces.
            $this->sincronizarOrdenServicio($bloqueada);

            RegistroAuditoria::registrar(Auditoria::PROFORMA_ACEPTADA, [
                'modulo' => 'proformas',
                'descripcion' => "Aceptación registrada para {$bloqueada->numero}.",
            ]);
        });

        return redirect()->route('proformas.show', $proforma)
            ->with('success', 'Aceptación registrada. Esta proforma final quedó bloqueada.');
    }

    public function rechazar(Request $request, Proforma $proforma): RedirectResponse
    {
        $proforma = $this->deSucursal($proforma);
        $datos = $request->validate([
            'motivo' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $proforma, $datos) {
            if ($proforma->orden_servicio_id) {
                OrdenServicio::whereKey($proforma->orden_servicio_id)->lockForUpdate()->firstOrFail();
            }
            $documento = Proforma::with('ordenServicio')->whereKey($proforma->id)
                ->lockForUpdate()->firstOrFail();
            abort_unless(
                ! $documento->esParteDos() && $documento->estado === Proforma::EN_REVISION,
                409,
                'El rechazo completo solo se registra sobre una proforma inicial en revisión.'
            );
            abort_if(
                $documento->ordenServicio && ($documento->ordenServicio->estado !== OrdenServicio::ABIERTA
                    || (int) $documento->ordenServicio->etapa !== 1),
                409,
                'La atención ya pasó al trabajo de taller.'
            );
            $documento->items()->update(['decision_cliente' => 'rechazado']);
            $documento->update([
                'estado' => Proforma::RECHAZADA,
                'actualizado_por' => $request->user()->id,
                'motivo_anulacion' => $datos['motivo'],
            ]);
            RegistroAuditoria::registrar('proforma.rechazada', [
                'modulo' => 'proformas',
                'descripcion' => "El cliente rechazó {$documento->numero}.",
                'datos_despues' => [
                    'motivo' => $datos['motivo'],
                    'orden_servicio_id' => $documento->orden_servicio_id,
                ],
            ]);
        });

        return redirect()->route('proformas.show', $proforma)->with(
            'info',
            'Rechazo registrado. Se conserva el documento y, si existe una OS, su anulación corresponde al perfil autorizado.'
        );
    }

    public function anular(Request $request, Proforma $proforma): RedirectResponse
    {
        $proforma = $this->deSucursal($proforma);
        $datos = $request->validate([
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        DB::transaction(function () use ($request, $proforma, $datos) {
            if ($proforma->orden_servicio_id) {
                OrdenServicio::whereKey($proforma->orden_servicio_id)
                    ->lockForUpdate()
                    ->firstOrFail();
            }
            $bloqueada = Proforma::with('ordenServicio')
                ->whereKey($proforma->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(
                (int) $bloqueada->sucursal_id === $this->sucursalActiva(),
                404
            );
            abort_if($bloqueada->estado === Proforma::ANULADA, 409, 'La proforma ya está anulada.');
            abort_if(
                ! $bloqueada->esParteDos() && $bloqueada->orden_servicio_id,
                409,
                'La proforma inicial no puede anularse porque ya abrió una Orden de Servicio.'
            );
            abort_if(
                $bloqueada->esParteDos() && $bloqueada->estado === Proforma::ACEPTADA,
                409,
                'Una ampliación aceptada forma parte del historial firmado y no puede anularse.'
            );
            $this->asegurarParteDosModificable($bloqueada);

            $bloqueada->update([
                'estado' => Proforma::ANULADA,
                'anulada_at' => now(),
                'anulada_por' => $request->user()->id,
                'motivo_anulacion' => $datos['motivo'],
                'actualizado_por' => $request->user()->id,
            ]);
            $this->consumirAutorizacionContextual($bloqueada, 'proformas.anular');
            RegistroAuditoria::registrar(Auditoria::PROFORMA_ANULADA, [
                'modulo' => 'proformas',
                'descripcion' => "Proforma {$bloqueada->numero} anulada: {$datos['motivo']}",
            ]);
        });

        return redirect()->route('proformas.show', $proforma)->with('success', 'Proforma anulada.');
    }

    public function destroy(Proforma $proforma): RedirectResponse
    {
        $proforma = $this->deSucursal($proforma);

        DB::transaction(function () use ($proforma) {
            if ($proforma->orden_servicio_id) {
                OrdenServicio::whereKey($proforma->orden_servicio_id)
                    ->lockForUpdate()
                    ->firstOrFail();
            }
            $bloqueada = Proforma::with('ordenServicio')
                ->whereKey($proforma->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(
                (int) $bloqueada->sucursal_id === $this->sucursalActiva(),
                404
            );
            abort_unless(
                $bloqueada->estado === Proforma::BORRADOR,
                409,
                'Solo se eliminan borradores nunca enviados.'
            );
            abort_if($bloqueada->orden_servicio_id && ! $bloqueada->esParteDos(), 409,
                'La primera proforma pertenece a una OS. Conserva su número y utiliza la anulación autorizada de la atención.');
            $this->asegurarParteDosModificable($bloqueada);
            $numero = $bloqueada->numero;
            $this->consumirAutorizacionContextual($bloqueada, 'proformas.eliminar');
            $bloqueada->delete();

            RegistroAuditoria::registrar(Auditoria::PROFORMA_ELIMINADA, [
                'modulo' => 'proformas',
                'descripcion' => "Borrador {$numero} eliminado.",
            ]);
        });

        return redirect()->route('proformas.index')->with('success', 'Borrador eliminado.');
    }

    protected function validar(Request $request): array
    {
        return $request->validate([
            'fecha' => ['required', 'date'],
            'validez_dias' => ['required', 'integer', 'min:1', 'max:365'],
            'referencia_os' => ['nullable', 'string', 'max:40'],
            'cliente_id' => ['nullable', 'integer'],
            'cliente_nombre' => ['required', 'string', 'max:180'],
            'cliente_empresa' => ['nullable', 'string', 'max:180'],
            'cliente_contacto' => ['nullable', 'string', 'max:180'],
            'cliente_nit' => ['nullable', 'string', 'max:40'],
            'cliente_celular' => ['nullable', 'string', 'max:80'],
            'cliente_telefono' => ['nullable', 'string', 'max:80'],
            'cliente_direccion' => ['nullable', 'string', 'max:255'],
            'cliente_email' => ['nullable', 'email', 'max:180'],
            'vehiculo_id' => ['nullable', 'integer'],
            'vehiculo_marca_serie' => ['nullable', 'string', 'max:120'],
            'vehiculo_modelo' => ['nullable', 'string', 'max:120'],
            'vehiculo_anio' => ['nullable', 'integer', 'min:1900', 'max:'.((int) date('Y') + 2)],
            'vehiculo_motor' => ['nullable', 'string', 'max:120'],
            'vehiculo_color' => ['nullable', 'string', 'max:80'],
            'vehiculo_chasis' => ['nullable', 'required_without:vehiculo_placa', 'string', 'max:80'],
            'vehiculo_placa' => ['nullable', 'required_without:vehiculo_chasis', 'string', 'max:30'],
            'vehiculo_kilometraje' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'implemento_descripcion' => ['nullable', 'string', 'max:180'],
            'implemento_marca' => ['nullable', 'string', 'max:120'],
            'implemento_modelo' => ['nullable', 'string', 'max:120'],
            'implemento_anio' => ['nullable', 'integer', 'min:1900', 'max:'.((int) date('Y') + 2)],
            'descuento' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'forma_pago' => ['required', 'string', 'max:180'],
            'nota_cliente' => ['nullable', 'string', 'max:2000'],
            'observaciones_internas' => ['nullable', 'string', 'max:3000'],
            'items' => ['nullable', 'array', 'max:200'],
            'items.*.id' => ['nullable', 'integer', 'min:1', 'distinct'],
            'items.*.tipo' => ['required', Rule::in(ProformaItem::TIPOS)],
            'items.*.descripcion' => ['nullable', 'string', 'max:500'],
            'items.*.cantidad' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'items.*.unidad' => ['nullable', 'string', 'max:40'],
            'items.*.ut' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'items.*.codigo_vw' => ['nullable', 'string', 'max:80'],
            'items.*.codigo_lkw' => ['nullable', 'string', 'max:80'],
            'items.*.precio_unitario' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'items.*.cotizacion_hansa' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'items.*.cotizacion_covimor' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'items.*.proveedor_elegido' => ['nullable', 'string', 'max:120'],
            'items.*.costo_compra_unitario' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'items.*.estado_compra' => ['nullable', Rule::in(['pendiente', 'cotizado', 'comprar', 'comprado', 'no_aceptado'])],
            'items.*.decision_cliente' => ['nullable', Rule::in(['pendiente', 'aceptado', 'rechazado'])],
            'accion' => ['nullable', Rule::in(['guardar', 'enviar'])],
        ]);
    }

    protected function validarEnvio(Request $request, array $resultado): void
    {
        if ($request->input('accion') === 'enviar' && count($resultado['items']) === 0) {
            throw ValidationException::withMessages([
                'items' => 'Agrega al menos un trabajo, servicio o producto antes de enviar la proforma a revisión.',
            ]);
        }
    }

    protected function guardarDatosMaestros(array $datos, int $sucursalId): array
    {
        $cliente = isset($datos['cliente_id'])
            ? Cliente::whereKey($datos['cliente_id'])->where('sucursal_id', $sucursalId)->firstOrFail()
            : null;
        if (! $cliente && ! empty($datos['cliente_nit'])) {
            $cliente = Cliente::where('sucursal_id', $sucursalId)->where('nit', $datos['cliente_nit'])->first();
        }
        $cliente ??= new Cliente(['sucursal_id' => $sucursalId]);
        $cliente->fill([
            'nombre' => $datos['cliente_nombre'],
            'empresa' => $datos['cliente_empresa'] ?? null,
            'persona_contacto' => $datos['cliente_contacto'] ?? null,
            'nit' => $datos['cliente_nit'] ?? null,
            'celular' => $datos['cliente_celular'] ?? null,
            'telefono' => $datos['cliente_telefono'] ?? null,
            'direccion' => $datos['cliente_direccion'] ?? null,
            'email' => $datos['cliente_email'] ?? null,
        ])->save();

        $vehiculo = isset($datos['vehiculo_id'])
            ? Vehiculo::whereKey($datos['vehiculo_id'])->where('sucursal_id', $sucursalId)->firstOrFail()
            : null;
        if (! $vehiculo) {
            $vehiculo = Vehiculo::where('sucursal_id', $sucursalId)
                ->where(function ($query) use ($datos) {
                    if (! empty($datos['vehiculo_placa'])) {
                        $query->orWhere('placa', $datos['vehiculo_placa']);
                    }
                    if (! empty($datos['vehiculo_chasis'])) {
                        $query->orWhere('chasis', $datos['vehiculo_chasis']);
                    }
                })->first();
        }
        if (
            $vehiculo
            && $vehiculo->cliente_id
            && (int) $vehiculo->cliente_id !== (int) $cliente->id
        ) {
            throw ValidationException::withMessages([
                'vehiculo_id' => 'El camión seleccionado pertenece a otro cliente.',
            ]);
        }
        $vehiculo ??= new Vehiculo(['sucursal_id' => $sucursalId]);
        $vehiculo->fill([
            'cliente_id' => $cliente->id,
            'marca_serie' => $datos['vehiculo_marca_serie'] ?? null,
            'modelo' => $datos['vehiculo_modelo'] ?? null,
            'anio' => $datos['vehiculo_anio'] ?? null,
            'motor' => $datos['vehiculo_motor'] ?? null,
            'color' => $datos['vehiculo_color'] ?? null,
            'chasis' => $datos['vehiculo_chasis'] ?? null,
            'placa' => $datos['vehiculo_placa'] ?? null,
            'kilometraje' => $datos['vehiculo_kilometraje'] ?? null,
        ])->save();

        return [$cliente, $vehiculo];
    }

    protected function datosDocumento(array $datos, Cliente $cliente, Vehiculo $vehiculo): array
    {
        return [
            'fecha' => $datos['fecha'],
            'validez_dias' => $datos['validez_dias'],
            'referencia_os' => $datos['referencia_os'] ?? null,
            'cliente_nombre' => $cliente->nombre,
            'cliente_empresa' => $cliente->empresa,
            'cliente_contacto' => $cliente->persona_contacto,
            'cliente_nit' => $cliente->nit,
            'cliente_celular' => $cliente->celular,
            'cliente_telefono' => $cliente->telefono,
            'cliente_direccion' => $cliente->direccion,
            'cliente_email' => $cliente->email,
            'vehiculo_marca_serie' => $vehiculo->marca_serie,
            'vehiculo_modelo' => $vehiculo->modelo,
            'vehiculo_anio' => $vehiculo->anio,
            'vehiculo_motor' => $vehiculo->motor,
            'vehiculo_color' => $vehiculo->color,
            'vehiculo_chasis' => $vehiculo->chasis,
            'vehiculo_placa' => $vehiculo->placa,
            'vehiculo_kilometraje' => $vehiculo->kilometraje,
            'implemento_descripcion' => $datos['implemento_descripcion'] ?? null,
            'implemento_marca' => $datos['implemento_marca'] ?? null,
            'implemento_modelo' => $datos['implemento_modelo'] ?? null,
            'implemento_anio' => $datos['implemento_anio'] ?? null,
            'forma_pago' => $datos['forma_pago'],
            'nota_cliente' => $datos['nota_cliente'] ?? null,
            'observaciones_internas' => $datos['observaciones_internas'] ?? null,
        ];
    }

    protected function datosDocumentoParteDos(array $datos, Proforma $proforma): array
    {
        return [
            'fecha' => $datos['fecha'],
            'validez_dias' => $datos['validez_dias'],
            'referencia_os' => $proforma->ordenServicio?->numero,
            'forma_pago' => $datos['forma_pago'],
            'nota_cliente' => $datos['nota_cliente'] ?? null,
            'observaciones_internas' => $datos['observaciones_internas'] ?? null,
        ];
    }

    protected function datosFormulario(Proforma $proforma, bool $soloLectura = false): array
    {
        $sucursalId = $proforma->exists ? (int) $proforma->sucursal_id : $this->sucursalActiva();
        if ($proforma->exists) {
            $proforma->loadMissing([
                'items.itemOrigen.proforma',
                'ordenServicio',
                'proformaAnterior',
            ]);
        }
        $itemsHeredados = $proforma->exists
            ? $proforma->items->where('es_heredado', true)->values()
            : collect();
        $clienteId = (int) old('cliente_id', $proforma->cliente_id);
        $vehiculoId = (int) old('vehiculo_id', $proforma->vehiculo_id);
        $clientePruebaId = Cliente::where('sucursal_id', $sucursalId)
            ->where('nit', 'like', 'TEST-PROFORMA-%')->orderBy('id')->value('id');
        $clientes = Cliente::query()
            ->where('sucursal_id', $sucursalId)
            ->whereIn('id', array_filter([$clienteId, $clientePruebaId]))
            ->orderBy('nombre')->limit(2)->get();
        foreach ($clientes as $cliente) {
            $vehiculos = $cliente->vehiculos()->where('sucursal_id', $sucursalId)
                ->orderBy('placa')->orderBy('id')->limit(20)->get();
            if ($vehiculoId && ! $vehiculos->contains('id', $vehiculoId)) {
                $seleccionado = $cliente->vehiculos()->where('sucursal_id', $sucursalId)
                    ->whereKey($vehiculoId)->first();
                if ($seleccionado) {
                    $vehiculos = $vehiculos->take(19)->push($seleccionado);
                }
            }
            $cliente->setRelation('vehiculos', $vehiculos);
        }

        return [
            'proforma' => $proforma,
            'soloLectura' => $soloLectura,
            'clientes' => $clientes,
            'sucursal' => Sucursal::findOrFail($sucursalId),
            'itemsFormulario' => $this->itemsFormulario($proforma),
            'itemsAprobadosAnteriores' => $itemsHeredados->map(
                fn (ProformaItem $item) => array_merge($item->toArray(), [
                    'origen_numero' => $item->itemOrigen?->proforma?->numero
                        ?? $proforma->proformaAnterior?->numero,
                ])
            ),
            // La revisión anterior puede incluir un descuento ya firmado.
            // Su total neto es la base correcta; sumar las filas brutas haría
            // reaparecer ese descuento en la ampliación.
            'totalAprobadoAnterior' => (float) (
                $proforma->proformaAnterior?->total
                ?? $itemsHeredados->sum(
                    fn (ProformaItem $item) => (float) $item->total
                )
            ),
        ];
    }

    protected function itemsFormulario(Proforma $proforma): array
    {
        if (! $proforma->exists) {
            return [];
        }

        // Se incluyen también los heredados: la vista los pinta dentro de su
        // tabla, en verde y bloqueados, y no les pone atributos name, así que
        // nunca vuelven desde el formulario. El servidor los sigue conservando
        // por su cuenta al guardar.
        $numeroAnterior = $proforma->proformaAnterior?->numero;

        return $proforma->items
            ->values()
            ->map(function ($item) use ($numeroAnterior) {
                $cotizaciones = collect($item->cotizaciones ?? [])->keyBy('proveedor');

                return array_merge($item->only([
                    'id', 'item_origen_id', 'es_heredado', 'total',
                    'tipo', 'descripcion', 'cantidad', 'unidad', 'ut', 'codigo_vw',
                    'codigo_lkw', 'precio_unitario', 'proveedor_elegido',
                    'costo_compra_unitario', 'estado_compra', 'decision_cliente',
                ]), [
                    'cotizacion_hansa' => data_get($cotizaciones->get('Hansa'), 'monto'),
                    'cotizacion_covimor' => data_get($cotizaciones->get('Covimor'), 'monto'),
                    'proforma_numero' => $item->es_heredado ? $numeroAnterior : null,
                ]);
            })->all();
    }

    protected function datosDocumentoDesdeRevision(Proforma $anterior): array
    {
        return $anterior->only([
            'validez_dias',
            'cliente_nombre',
            'cliente_empresa',
            'cliente_contacto',
            'cliente_nit',
            'cliente_celular',
            'cliente_telefono',
            'cliente_direccion',
            'cliente_email',
            'vehiculo_marca_serie',
            'vehiculo_modelo',
            'vehiculo_anio',
            'vehiculo_motor',
            'vehiculo_color',
            'vehiculo_chasis',
            'vehiculo_placa',
            'vehiculo_kilometraje',
            'implemento_descripcion',
            'implemento_marca',
            'implemento_modelo',
            'implemento_anio',
            'descuento',
            'forma_pago',
            'nota_cliente',
            'observaciones_internas',
        ]);
    }

    protected function clonarItemsAceptados(
        Proforma $anterior,
        Proforma $nueva
    ): void {
        $filas = $anterior->items()
            ->where('decision_cliente', 'aceptado')
            ->orderBy('tipo')
            ->orderBy('posicion')
            ->get()
            ->map(function (ProformaItem $item) {
                return array_merge(
                    $item->only([
                        'tipo',
                        'posicion',
                        'descripcion',
                        'cantidad',
                        'unidad',
                        'ut',
                        'codigo_vw',
                        'codigo_lkw',
                        'precio_unitario',
                        'total',
                        'cotizaciones',
                        'proveedor_elegido',
                        'costo_compra_unitario',
                        'estado_compra',
                    ]),
                    [
                        'item_origen_id' => $item->item_origen_id ?: $item->id,
                        'es_heredado' => true,
                        'decision_cliente' => 'aceptado',
                    ]
                );
            })
            ->all();

        if ($filas !== []) {
            $nueva->items()->createMany($filas);
        }
    }

    protected function sincronizarItemsNuevos(
        Proforma $proforma,
        array $entradas,
        array $items,
        Collection $heredados
    ): array {
        $existentes = $proforma->items()
            ->where('es_heredado', false)
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
        $idsEntrada = collect($entradas)->pluck('id')
            ->filter(fn ($id) => $id !== null && $id !== '')
            ->map(fn ($id) => (int) $id);
        if ($idsEntrada->unique()->count() !== $idsEntrada->count()
            || $idsEntrada->contains(fn ($id) => ! $existentes->has($id))) {
            throw ValidationException::withMessages([
                'items' => 'Las filas enviadas no pertenecen a esta ampliación editable o están repetidas. Recarga el documento.',
            ]);
        }

        // El cálculo descarta las filas vacías. Se usa la misma selección para
        // relacionar cada resultado con un ID comprobado, nunca con un origen
        // declarado por el navegador.
        $entradasActivas = collect($entradas)
            ->filter(fn ($item) => trim((string) ($item['descripcion'] ?? '')) !== ''
                && in_array($item['tipo'] ?? '', ProformaItem::TIPOS, true))
            ->values();
        $posiciones = [];
        foreach ($heredados->concat($existentes->values()) as $item) {
            $posiciones[$item->tipo] = max(
                $posiciones[$item->tipo] ?? 0,
                (int) $item->posicion
            );
        }

        $conservados = [];
        $filas = [];
        foreach ($items as $indice => $item) {
            $id = data_get($entradasActivas->get($indice), 'id');
            $existente = $id ? $existentes->get((int) $id) : null;
            $tipo = $item['tipo'];
            // Mantener posición e ID evita borrar la autorización de un ítem
            // desbloqueado y evita colisiones al quitar filas intermedias.
            $item['posicion'] = $existente && $existente->tipo === $tipo
                ? $existente->posicion
                : ($posiciones[$tipo] = ($posiciones[$tipo] ?? 0) + 1);
            if ($item['posicion'] > 65535) {
                throw ValidationException::withMessages(['items' => 'La sección alcanzó el límite de filas.']);
            }
            $item['item_origen_id'] = $existente?->item_origen_id;
            $item['es_heredado'] = false;
            $item['decision_cliente'] = 'pendiente';
            if ($existente) {
                $existente->update($item);
                $conservados[] = $existente->id;
            } else {
                $nuevo = $proforma->items()->create($item);
                $conservados[] = $nuevo->id;
            }
            $filas[] = $item;
        }
        $proforma->items()->where('es_heredado', false)
            ->whereNotIn('id', $conservados)->delete();

        return $filas;
    }

    protected function totalesAcumulativos(
        Collection $heredados,
        array $itemsNuevos,
        float $descuento
    ): array {
        $subtotal = $heredados->sum(fn (ProformaItem $item) => (float) $item->total);
        $subtotal += collect($itemsNuevos)->sum(fn (array $item) => (float) $item['total']);

        $costoInterno = $heredados->sum(
            fn (ProformaItem $item) => $this->costoInternoItem($item->toArray())
        );
        $costoInterno += collect($itemsNuevos)->sum(
            fn (array $item) => $this->costoInternoItem($item)
        );

        $subtotal = round((float) $subtotal, 2);
        $descuento = round(min(max(0, $descuento), $subtotal), 2);

        return [
            'subtotal' => $subtotal,
            'descuento' => $descuento,
            'total' => round($subtotal - $descuento, 2),
            'costo_interno_repuestos' => round((float) $costoInterno, 2),
            'indicador_beneficio' => null,
        ];
    }

    protected function costoInternoItem(array $item): float
    {
        if (($item['tipo'] ?? null) !== 'repuesto') {
            return 0;
        }

        $costo = $item['costo_compra_unitario'] ?? null;
        if ($costo === null || $costo === '') {
            return 0;
        }

        return round(
            (float) ($item['cantidad'] ?? 0) * (float) $costo,
            2
        );
    }

    /**
     * Deja el expediente al día con el acuerdo recién aceptado.
     *
     * No toca el estado ni ningún dato que el jefe de taller haya escrito a
     * mano: solo el total aprobado y el indicador, que se derivan de las
     * proformas. Si la OS ya está cerrada o anulada, no se toca nada.
     */
    protected function sincronizarOrdenServicio(Proforma $proforma): void
    {
        if (! $proforma->orden_servicio_id) {
            return;
        }

        $orden = OrdenServicio::whereKey($proforma->orden_servicio_id)->first();
        if (! $orden || ! $orden->admiteEdicion()) {
            return;
        }

        $resumen = app(CierreOrdenServicio::class)->resumenFinanciero($orden->fresh());

        $orden->update([
            'total_final' => $resumen['total'] > 0 ? $resumen['total'] : null,
            'indicador_beneficio' => $resumen['indicador'],
        ]);
    }

    protected function actualizarTotalesAceptados(Proforma $proforma): void
    {
        $aceptados = $proforma->items()
            ->where('decision_cliente', 'aceptado')
            ->get();
        $subtotal = round(
            (float) $aceptados->sum(fn (ProformaItem $item) => (float) $item->total),
            2
        );
        $descuento = round(
            min(max(0, (float) $proforma->descuento), $subtotal),
            2
        );
        $costoInterno = round(
            (float) $aceptados->sum(
                fn (ProformaItem $item) => $this->costoInternoItem($item->toArray())
            ),
            2
        );

        $proforma->update([
            'subtotal' => $subtotal,
            'descuento' => $descuento,
            'total' => round($subtotal - $descuento, 2),
            'costo_interno_repuestos' => $costoInterno,
            'indicador_beneficio' => null,
        ]);
    }

    protected function asegurarParteDosModificable(Proforma $proforma): void
    {
        if (! $proforma->esParteDos()) {
            if ($proforma->orden_servicio_id) {
                $ordenInicial = $proforma->ordenServicio()->first();
                abort_unless(
                    $ordenInicial && $ordenInicial->estado === OrdenServicio::ABIERTA
                    && (int) $ordenInicial->etapa === 1,
                    409,
                    'La proforma inicial no admite cambios cuando la atención está anulada o ya pasó al taller.'
                );
            }

            return;
        }

        $orden = $proforma->relationLoaded('ordenServicio')
            ? $proforma->ordenServicio
            : $proforma->ordenServicio()->first();
        abort_unless($orden, 409, 'La ampliación no está vinculada a una Orden de Servicio.');
        abort_unless(
            $this->ordenAdmiteAmpliaciones($orden),
            409,
            'La ampliación no puede modificarse en el estado actual de la Orden de Servicio.'
        );
    }

    protected function ordenAdmiteAmpliaciones(OrdenServicio $orden): bool
    {
        return $orden->estado === OrdenServicio::EN_MANTENIMIENTO;
    }

    protected function ordenDeSucursal(OrdenServicio $orden): OrdenServicio
    {
        abort_unless((int) $orden->sucursal_id === $this->sucursalActiva(), 404);

        return $orden;
    }

    protected function deSucursal(Proforma $proforma): Proforma
    {
        abort_unless(auth()->user()->puedeConsultarSucursal((int) $proforma->sucursal_id), 404);

        return $proforma;
    }

    protected function sucursalActiva(): int
    {
        return (int) session('sucursal_activa_id');
    }

    protected function consumirAutorizacionContextual(Proforma $proforma, string $permiso): void
    {
        SolicitudPermiso::query()
            ->where('user_id', auth()->id())
            ->where('proforma_id', $proforma->id)
            ->where('estado', 'aprobada')
            ->whereNull('consumido_en')
            ->whereHas('permiso', fn ($q) => $q->where('slug', $permiso))
            ->latest('id')
            ->limit(1)
            ->update(['consumido_en' => now()]);
    }

    protected function estados(): array
    {
        return [Proforma::BORRADOR, Proforma::EN_REVISION, Proforma::ACEPTADA, Proforma::RECHAZADA, Proforma::ANULADA];
    }

    protected function resumenAuditoria(Proforma $proforma): array
    {
        return [
            'numero' => $proforma->numero,
            'estado' => $proforma->estado,
            'cliente' => $proforma->cliente_nombre,
            'placa' => $proforma->vehiculo_placa,
            'total' => (float) $proforma->total,
        ];
    }
}
