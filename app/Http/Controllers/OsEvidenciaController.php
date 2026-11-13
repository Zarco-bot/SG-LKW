<?php

namespace App\Http\Controllers;

use App\Models\OrdenServicio;
use App\Models\OsEvidencia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Entrega de las fotografías del estado del vehículo.
 *
 * Las imágenes viven en un disco privado, nunca en public/. Esta es la única
 * puerta: comprueba que la evidencia pertenece a esa OS y que la OS es de la
 * sucursal activa. El permiso de lectura ya lo exige la ruta.
 */
class OsEvidenciaController extends Controller
{
    /** La fotografía completa. */
    public function ver(Request $request, OrdenServicio $ordenServicio, OsEvidencia $evidencia): StreamedResponse
    {
        return $this->entregar($ordenServicio, $evidencia, $evidencia->ruta, $evidencia->mime);
    }

    /**
     * La versión reducida, para la rejilla de la hoja.
     *
     * Si esa fotografía no tiene miniatura -se subió sin GD compilada, o ya era
     * pequeña- se entrega la original. La hoja se ve igual; solo pesa más.
     */
    public function miniatura(Request $request, OrdenServicio $ordenServicio, OsEvidencia $evidencia): StreamedResponse
    {
        $ruta = $evidencia->rutaParaVistaPrevia();
        $tipo = $evidencia->tieneMiniatura()
            ? (str_ends_with($ruta, '.png') ? 'image/png' : 'image/jpeg')
            : $evidencia->mime;

        return $this->entregar($ordenServicio, $evidencia, $ruta, $tipo);
    }

    /**
     * Puerta única: comprueba sucursal y pertenencia antes de tocar el disco.
     */
    protected function entregar(
        OrdenServicio $orden,
        OsEvidencia $evidencia,
        string $ruta,
        string $tipo,
    ): StreamedResponse {
        abort_unless(request()->user()->puedeConsultarSucursal((int) $orden->sucursal_id), 404);
        // Sin esto, cambiando el número en la barra de direcciones se vería la
        // foto de otra Orden de Servicio.
        abort_unless((int) $evidencia->orden_servicio_id === (int) $orden->id, 404);

        $disco = Storage::disk($evidencia->disco);
        abort_unless($disco->exists($ruta), 404);

        return $disco->response($ruta, $evidencia->nombre_original, [
            'Content-Type' => $tipo,
            'Cache-Control' => 'private, max-age=600',
        ]);
    }
}
