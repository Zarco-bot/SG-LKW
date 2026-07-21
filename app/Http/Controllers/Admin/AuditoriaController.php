<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use Illuminate\Http\Request;

/**
 * Consulta de la bitacora de auditoria (solo lectura). Es una herramienta de
 * supervision nacional: solo la ven roles con el permiso auditoria.ver.
 */
class AuditoriaController extends Controller
{
    public function index(Request $request): mixed
    {
        $registros = Auditoria::with(['usuario', 'sucursal'])
            ->when($request->filled('q'), function ($q) use ($request) {
                $t = '%'.$request->q.'%';
                $q->where(fn ($w) => $w->where('email', 'like', $t)->orWhere('descripcion', 'like', $t));
            })
            ->when($request->filled('accion'), fn ($q) => $q->where('accion', $request->accion))
            ->when($request->filled('resultado'), fn ($q) => $q->where('resultado', $request->resultado))
            ->when($request->filled('desde'), fn ($q) => $q->whereDate('created_at', '>=', $request->desde))
            ->when($request->filled('hasta'), fn ($q) => $q->whereDate('created_at', '<=', $request->hasta))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('admin.auditoria.index', [
            'registros' => $registros,
            'acciones' => Auditoria::query()->select('accion')->distinct()->orderBy('accion')->pluck('accion'),
        ]);
    }
}
