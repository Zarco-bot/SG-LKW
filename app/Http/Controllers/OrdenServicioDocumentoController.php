<?php

namespace App\Http\Controllers;

use App\Models\OrdenServicio;
use App\Models\OrdenServicioCierre;

class OrdenServicioDocumentoController extends Controller
{
    public function show(
        OrdenServicio $ordenServicio,
        OrdenServicioCierre $cierre
    ): mixed {
        abort_unless(
            (int) $ordenServicio->sucursal_id === (int) session('sucursal_activa_id')
            && (int) $cierre->orden_servicio_id === (int) $ordenServicio->id,
            404
        );
        $json = json_encode(
            $cierre->documento_snapshot,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
        abort_unless(
            hash_equals($cierre->documento_hash, hash('sha256', $json)),
            409,
            'La verificación de integridad del documento no coincide.'
        );

        return view('ordenes-servicio.documento-final', [
            'orden' => $ordenServicio,
            'cierre' => $cierre,
            'documento' => $cierre->documento_snapshot,
        ]);
    }
}
