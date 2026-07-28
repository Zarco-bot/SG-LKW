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
            'costo_por_ut' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'umbral_beneficio' => ['required', 'numeric', 'gt:0', 'max:9999'],
        ]);

        $anterior = DB::transaction(function () use ($request, $datos) {
            $momento = now();
            $anterior = ParametroProforma::vigentes()->lockForUpdate()->latest('vigente_desde')->first();
            $anterior?->update(['vigente_hasta' => $momento]);
            ParametroProforma::create([
                'costo_por_ut' => $datos['costo_por_ut'],
                'umbral_beneficio' => $datos['umbral_beneficio'],
                'vigente_desde' => $momento,
                'creado_por' => $request->user()->id,
            ]);

            return $anterior;
        });

        RegistroAuditoria::registrar(Auditoria::PARAMETRO_PROFORMA_MODIFICADO, [
            'modulo' => 'parametros_proforma',
            'descripcion' => 'Actualización de parámetros globales de proforma.',
            'datos_antes' => $anterior?->only(['costo_por_ut', 'umbral_beneficio']),
            'datos_despues' => $datos,
        ]);

        return back()->with('success', 'Parámetros actualizados. Solo se aplicarán a proformas nuevas.');
    }
}
