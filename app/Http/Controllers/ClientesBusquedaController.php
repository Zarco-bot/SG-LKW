<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientesBusquedaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $termino = $this->termino($request);
        $sucursalId = (int) $request->session()->get('sucursal_activa_id');
        $clientes = Cliente::query()
            ->where('sucursal_id', $sucursalId)
            ->when($termino !== '', function ($query) use ($termino, $sucursalId) {
                $query->where(function ($busqueda) use ($termino, $sucursalId) {
                    $busqueda->whereRaw("LOWER(nombre) LIKE ? ESCAPE '!'", [$termino])
                        ->orWhereRaw("LOWER(empresa) LIKE ? ESCAPE '!'", [$termino])
                        ->orWhereRaw("LOWER(nit) LIKE ? ESCAPE '!'", [$termino])
                        ->orWhereHas('vehiculos', function ($vehiculos) use ($termino, $sucursalId) {
                            $vehiculos->where('sucursal_id', $sucursalId)
                                ->whereRaw("LOWER(placa) LIKE ? ESCAPE '!'", [$termino]);
                        });
                });
            })
            ->orderBy('nombre')->orderBy('id')->limit(20)->get()
            ->map(fn (Cliente $cliente) => [
                'id' => $cliente->id,
                'nombre' => $cliente->nombre,
                'empresa' => $cliente->empresa,
                'contacto' => $cliente->persona_contacto,
                'nit' => $cliente->nit,
                'celular' => $cliente->celular,
                'telefono' => $cliente->telefono,
                'direccion' => $cliente->direccion,
                'email' => $cliente->email,
                'es_prueba' => str_starts_with((string) $cliente->nit, 'TEST-PROFORMA-'),
            ]);

        return response()->json(['clientes' => $clientes]);
    }

    public function vehiculos(Request $request, Cliente $cliente): JsonResponse
    {
        $sucursalId = (int) $request->session()->get('sucursal_activa_id');
        abort_unless((int) $cliente->sucursal_id === $sucursalId, 404);
        $termino = $this->termino($request);
        $vehiculos = $cliente->vehiculos()
            ->where('sucursal_id', $sucursalId)
            ->when($termino !== '', function ($query) use ($termino) {
                $query->where(function ($busqueda) use ($termino) {
                    $busqueda->whereRaw("LOWER(placa) LIKE ? ESCAPE '!'", [$termino])
                        ->orWhereRaw("LOWER(chasis) LIKE ? ESCAPE '!'", [$termino])
                        ->orWhereRaw("LOWER(modelo) LIKE ? ESCAPE '!'", [$termino]);
                });
            })
            ->orderBy('placa')->orderBy('id')->limit(20)
            ->get([
                'id', 'marca_serie', 'modelo', 'anio', 'motor', 'color',
                'chasis', 'placa', 'kilometraje',
            ]);

        return response()->json(['vehiculos' => $vehiculos]);
    }

    private function termino(Request $request): string
    {
        $datos = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $texto = mb_strtolower(trim($datos['q'] ?? ''));

        return $texto === '' ? '' : '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $texto).'%';
    }
}
