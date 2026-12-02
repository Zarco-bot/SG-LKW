<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Permiso;
use App\Models\SolicitudPermiso;
use App\Models\User;
use App\Services\RegistroAuditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PermisoSolicitudController extends Controller
{
    private const SOLICITABLES = [
        'ordenes_servicio.editar',
        'ordenes_servicio.anular',
    ];

    public function create(): mixed
    {
        $permisos = Permiso::whereIn('slug', self::SOLICITABLES)->orderBy('slug')->get();
        $propias = SolicitudPermiso::with('permiso')->where('user_id', auth()->id())->latest()->limit(20)->get();

        return view('perfil.solicitar-permiso', compact('permisos', 'propias'));
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'permiso_id' => ['required', 'integer', Rule::exists('permisos', 'id')->where(fn ($q) => $q->whereIn('slug', self::SOLICITABLES))],
            'motivo' => ['nullable', 'string', 'max:2000'],
        ]);

        $yaTiene = $request->user()->permisosDirectos()->whereKey($datos['permiso_id'])->exists()
            || $request->user()->rol?->permisos()->whereKey($datos['permiso_id'])->exists();
        if ($yaTiene) {
            return back()->with('info', 'Tu cuenta ya tiene este permiso.');
        }

        $pendiente = SolicitudPermiso::where('user_id', $request->user()->id)
            ->where('permiso_id', $datos['permiso_id'])->where('estado', 'pendiente')->exists();
        if ($pendiente) {
            return back()->with('info', 'Ya existe una solicitud pendiente para este permiso.');
        }

        $solicitud = SolicitudPermiso::create($datos + ['user_id' => $request->user()->id]);
        RegistroAuditoria::registrar(Auditoria::ACCESO_DENEGADO, [
            'modulo' => 'solicitudes_permisos',
            'descripcion' => 'Solicitud de permiso enviada: '.$solicitud->permiso->slug,
            'resultado' => 'pendiente',
        ]);

        return back()->with('success', 'Solicitud enviada a la cuenta administradora.');
    }

    public function adminIndex(): mixed
    {
        $solicitudes = SolicitudPermiso::with(['usuario.rol', 'usuario.sucursal', 'permiso', 'revisor'])
            ->latest()->paginate(25);
        return view('admin.roles.solicitudes', compact('solicitudes'));
    }

    public function resolver(Request $request, SolicitudPermiso $solicitud): RedirectResponse
    {
        $datos = $request->validate([
            'decision' => ['required', Rule::in(['aprobar', 'rechazar'])],
            'observacion' => ['nullable', 'string', 'max:2000'],
        ]);
        if (! $solicitud->estaPendiente()) {
            return back()->with('error', 'La solicitud ya fue resuelta.');
        }

        DB::transaction(function () use ($request, $solicitud, $datos) {
            $solicitud->update([
                'estado' => $datos['decision'] === 'aprobar' ? 'aprobada' : 'rechazada',
                'revisado_por' => $request->user()->id,
                'revisado_en' => now(),
                'observacion' => $datos['observacion'] ?? null,
            ]);
            if ($datos['decision'] === 'aprobar') {
                DB::table('permisos_usuario')->updateOrInsert(
                    ['user_id' => $solicitud->user_id, 'permiso_id' => $solicitud->permiso_id],
                    ['concedido_por' => $request->user()->id, 'concedido_en' => now(), 'created_at' => now(), 'updated_at' => now()]
                );
            }
        });

        RegistroAuditoria::registrar(Auditoria::ROL_EDITADO, [
            'modulo' => 'solicitudes_permisos',
            'descripcion' => 'Solicitud '.($datos['decision'] === 'aprobar' ? 'aprobada' : 'rechazada').'.',
            'datos_despues' => ['solicitud' => $solicitud->id, 'usuario' => $solicitud->user_id, 'permiso' => $solicitud->permiso->slug],
        ]);

        return back()->with('success', 'Solicitud resuelta correctamente.');
    }
}
