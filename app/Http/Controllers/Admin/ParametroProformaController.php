<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\ParametroProforma;
use App\Services\RegistroAuditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ParametroProformaController extends Controller
{
    public function index(): mixed
    {
        return view('admin.parametros-proforma.index', [
            'actual' => ParametroProforma::actual(),
            'historial' => ParametroProforma::with('creador')->latest('vigente_desde')->limit(20)->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'costo_por_ut' => ['required_without:valor_ut_usd', 'nullable', 'numeric', 'gt:0', 'max:999999999'],
            'valor_ut_usd' => ['nullable', 'required_with:tipo_cambio', 'numeric', 'gt:0', 'max:999999'],
            'tipo_cambio' => ['nullable', 'required_with:valor_ut_usd', 'numeric', 'gt:0', 'max:9999'],
            'umbral_beneficio' => ['required', 'numeric', 'gt:0', 'max:9999'],
            'factores_reventa' => ['nullable', 'array:repuesto,repuesto_valor_agregado,lubricante,insumo_lavado,servicio_tercero,traslado'],
            'factores_reventa.*' => ['nullable', 'numeric', 'gt:0', 'max:9999'],
            'metas_objetivos' => ['nullable', 'string', 'max:10000'],
        ]);

        // La UT en USD y el cambio se guardan junto a su conversión en Bs.
        // Los documentos existentes conservan su copia histórica.
        if (isset($datos['valor_ut_usd'], $datos['tipo_cambio'])) {
            $datos['costo_por_ut'] = round((float) $datos['valor_ut_usd'] * (float) $datos['tipo_cambio'], 2);
        }

        $anterior = DB::transaction(function () use ($request, $datos) {
            $momento = now();
            $anterior = ParametroProforma::vigentes()->lockForUpdate()->latest('vigente_desde')->first();
            $anterior?->update(['vigente_hasta' => $momento]);
            ParametroProforma::create([
                'costo_por_ut' => $datos['costo_por_ut'],
                'umbral_beneficio' => $datos['umbral_beneficio'],
                'valor_ut_usd' => $datos['valor_ut_usd'] ?? null,
                'tipo_cambio' => $datos['tipo_cambio'] ?? null,
                'factores_reventa' => array_filter($datos['factores_reventa'] ?? [], fn ($valor) => $valor !== null),
                'metas_objetivos' => $datos['metas_objetivos'] ?? null,
                'vigente_desde' => $momento,
                'creado_por' => $request->user()->id,
            ]);

            return $anterior;
        });

        RegistroAuditoria::registrar(Auditoria::PARAMETRO_PROFORMA_MODIFICADO, [
            'modulo' => 'parametros_proforma',
            'descripcion' => 'Actualización de parámetros globales de proforma.',
            'datos_antes' => $anterior?->snapshotEconomico(),
            'datos_despues' => $datos,
        ]);

        return back()->with('success', 'Parámetros actualizados. Solo se aplicarán a proformas nuevas.');
    }
}
