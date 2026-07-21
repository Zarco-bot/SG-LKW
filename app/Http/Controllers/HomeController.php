<?php

namespace App\Http\Controllers;

use App\Models\Sucursal;
use Illuminate\Http\Request;

/**
 * "Mi trabajo de hoy": panel inicial tras elegir sucursal. En la Fase 0 no
 * hay modulos operativos (taller, proformas, almacen...), por eso muestra el
 * contexto real del usuario (sucursal activa, rol) y accesos a lo que su rol
 * permite hoy (administracion), mas los modulos de fases futuras como accesos
 * deshabilitados. No incluye datos simulados.
 */
class HomeController extends Controller
{
    public function index(Request $request): mixed
    {
        $sucursal = Sucursal::find(session('sucursal_activa_id'));

        return view('home', [
            'sucursalActiva' => $sucursal,
        ]);
    }
}
