<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Permiso;
use App\Models\Proforma;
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
        'proformas.editar',
        'proformas.anular',
        'proformas.eliminar',
    ];

    public function create(Request $request): mixed
    {
        $permisos = Permiso::whereIn('slug', self::SOLICITABLES)->orderBy('slug')->get();
        $proforma = $request->filled('proforma_id')
            ? Proforma::whereKey($request->integer('proforma_id'))->first()
            : null;
        $propias = SolicitudPermiso::with(['permiso', 'proforma'])->where('user_id', auth()->id())->latest()->limit(20)->get();

        return view('perfil.solicitar-permiso', compact('permisos', 'propias', 'proforma'));
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'permiso_id' => ['nullable', 'required_without:permiso_slug', 'integer', Rule::exists('permisos', 'id')->where(fn ($q) => $q->whereIn('slug', self::SOLICITABLES))],
            'permiso_slug' => ['nullable', 'required_without:permiso_id', Rule::in(self::SOLICITABLES)],
            'proforma_id' => ['nullable', 'integer', 'exists:proformas,id'],
            'motivo' => ['nullable', 'string', 'max:2000'],
        ]);

        $permiso = $datos['permiso_id']
            ? Permiso::findOrFail($datos['permiso_id'])
            : Permiso::where('slug', $datos['permiso_slug'] ?? '')->firstOrFail();
        $datos['permiso_id'] = $permiso->id;
        $proforma = ! empty($datos['proforma_id']) ? Proforma::findOrFail($datos['proforma_id']) : null;
        if ($proforma) {
            abort_unless(
                in_array((int) $proforma->sucursal_id, array_map('intval', $request->user()->sucursalesFiltro()), true)
                || $request->user()->esNacional(),
                404
            );
            abort_unless(in_array($permiso->slug, ['proformas.editar', 'proformas.anular', 'proformas.eliminar'], true), 422);
        }

        $yaTiene = $request->user()->permisosDirectos()->whereKey($datos['permiso_id'])->exists()
            || $request->user()->rol?->permisos()->whereKey($datos['permiso_id'])->exists();
        if ($yaTiene) {
            return back()->with('info', 'Tu cuenta ya tiene este permiso.');
        }

        $pendiente = SolicitudPermiso::where('user_id', $request->user()->id)
            ->where('permiso_id', $datos['permiso_id'])
            ->when($proforma, fn ($q) => $q->where('proforma_id', $proforma->id))
            ->where('estado', 'pendiente')->exists();
        if ($pendiente) {
            return back()->with('info', 'Ya existe una solicitud pendiente para este permiso.');
        }

        $solicitud = SolicitudPermiso::create([
            'user_id' => $request->user()->id,
            'permiso_id' => $datos['permiso_id'],
            'proforma_id' => $proforma?->id,
            'motivo' => $datos['motivo'] ?? null,
        ]);
        RegistroAuditoria::registrar(Auditoria::ACCESO_DENEGADO, [
            'modulo' => 'solicitudes_permisos',
            'descripcion' => 'Solicitud de autorización enviada: '.$solicitud->permiso->slug
                .($proforma ? ' para '.$proforma->numero : ''),
            'resultado' => 'pendiente',
        ]);

        return back()->with('success', 'Solicitud enviada a la cuenta administradora.');
    }

    public function adminIndex(): mixed
    {
        $solicitudes = SolicitudPermiso::with(['usuario.rol', 'usuario.sucursal', 'permiso', 'revisor', 'proforma'])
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
            // Las solicitudes vinculadas a una proforma autorizan solo esa
            // operación. Las solicitudes generales conservan el comportamiento
            // anterior y conceden el permiso directo al usuario.
            if ($datos['decision'] === 'aprobar' && ! $solicitud->proforma_id) {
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
