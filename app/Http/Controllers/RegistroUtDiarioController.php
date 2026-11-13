<?php

namespace App\Http\Controllers;

use App\Models\OrdenServicio;
use App\Models\RegistroUtDiario;
use App\Services\RegistroAuditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RegistroUtDiarioController extends Controller
{
    public function index(OrdenServicio $ordenServicio): mixed
    {
        $this->comprobarSucursal($ordenServicio);

        return view('ordenes-servicio.uts', [
            'orden' => $ordenServicio,
            'registros' => $ordenServicio->registrosUtDiarios()->orderByDesc('fecha')->orderByDesc('id')->paginate(30),
            'totalUt' => $ordenServicio->registrosUtDiarios()->sum('ut'),
        ]);
    }

    public function store(Request $request, OrdenServicio $ordenServicio): RedirectResponse
    {
        $this->comprobarSucursal($ordenServicio);
        $datos = $this->validar($request);
        DB::transaction(function () use ($request, $ordenServicio, $datos) {
            $orden = $this->bloquearEditable($ordenServicio);
            $registro = $orden->registrosUtDiarios()->create(array_merge($datos, [
                'creado_por' => $request->user()->id, 'actualizado_por' => $request->user()->id,
            ]));
            $orden->increment('lock_version');
            $this->auditar('ut_diaria_creada', $orden, null, $registro->only(['id', 'fecha', 'tecnico_nombre', 'ut', 'observacion']));
        });

        return redirect()->route('ordenes-servicio.uts.index', $ordenServicio)->with('success', 'UT registrada.');
    }

    public function update(Request $request, OrdenServicio $ordenServicio, RegistroUtDiario $registroUtDiario): RedirectResponse
    {
        $this->comprobarSucursal($ordenServicio);
        $datos = $this->validar($request);
        DB::transaction(function () use ($request, $ordenServicio, $registroUtDiario, $datos) {
            $orden = $this->bloquearEditable($ordenServicio);
            $registro = RegistroUtDiario::whereKey($registroUtDiario->id)->where('orden_servicio_id', $orden->id)->lockForUpdate()->firstOrFail();
            $antes = $registro->only(['id', 'fecha', 'tecnico_nombre', 'ut', 'observacion']);
            $registro->update(array_merge($datos, ['actualizado_por' => $request->user()->id]));
            $orden->increment('lock_version');
            $this->auditar('ut_diaria_editada', $orden, $antes, $registro->only(['id', 'fecha', 'tecnico_nombre', 'ut', 'observacion']));
        });

        return redirect()->route('ordenes-servicio.uts.index', $ordenServicio)->with('success', 'UT actualizada.');
    }

    public function destroy(OrdenServicio $ordenServicio, RegistroUtDiario $registroUtDiario): RedirectResponse
    {
        $this->comprobarSucursal($ordenServicio);
        DB::transaction(function () use ($ordenServicio, $registroUtDiario) {
            $orden = $this->bloquearEditable($ordenServicio);
            $registro = RegistroUtDiario::whereKey($registroUtDiario->id)->where('orden_servicio_id', $orden->id)->lockForUpdate()->firstOrFail();
            $antes = $registro->only(['id', 'fecha', 'tecnico_nombre', 'ut', 'observacion']);
            $registro->delete();
            $orden->increment('lock_version');
            $this->auditar('ut_diaria_eliminada', $orden, $antes, null);
        });

        return redirect()->route('ordenes-servicio.uts.index', $ordenServicio)->with('success', 'Registro de UT eliminado.');
    }

    protected function validar(Request $request): array
    {
        return $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'tecnico_nombre' => ['required', 'string', 'max:180'],
            'ut' => ['required', 'numeric', 'gt:0', 'max:9999999999.99', 'decimal:0,2'],
            'observacion' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    protected function comprobarSucursal(OrdenServicio $orden): void
    {
        abort_unless(request()->user()->puedeConsultarSucursal((int) $orden->sucursal_id), 404);
    }

    protected function bloquearEditable(OrdenServicio $orden): OrdenServicio
    {
        abort_if(request()->user()->enVistaNacional(), 403, 'Elige una sucursal para registrar UT.');
        $actual = OrdenServicio::whereKey($orden->id)->lockForUpdate()->firstOrFail();
        $this->comprobarSucursal($actual);
        abort_unless($actual->admiteEdicion(), 409, 'Las UT solo se modifican mientras la OS está abierta o en mantenimiento.');

        return $actual;
    }

    protected function auditar(string $accion, OrdenServicio $orden, ?array $antes, ?array $despues): void
    {
        RegistroAuditoria::registrar($accion, [
            'modulo' => 'ordenes_servicio', 'descripcion' => 'Registro de UT diaria de '.$orden->numero,
            'datos_antes' => $antes, 'datos_despues' => $despues,
        ]);
    }
}
