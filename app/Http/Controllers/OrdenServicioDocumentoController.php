<?php

namespace App\Http\Controllers;

use App\Models\OrdenServicio;
use App\Models\OrdenServicioCierre;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrdenServicioDocumentoController extends Controller
{
    public function show(
        OrdenServicio $ordenServicio,
        OrdenServicioCierre $cierre
    ): mixed {
        $documento = $this->verificarCierre($ordenServicio, $cierre);

        return view('ordenes-servicio.documento-final', [
            'orden' => $ordenServicio,
            'cierre' => $cierre,
            'documento' => $documento,
        ]);
    }

    public function foto(
        Request $request,
        OrdenServicio $ordenServicio,
        OrdenServicioCierre $cierre,
        int $indice
    ): StreamedResponse {
        $documento = $this->verificarCierre($ordenServicio, $cierre);
        $foto = data_get($documento, "servicio.evidencias.{$indice}");
        abort_unless(is_array($foto) && filled($foto['ruta'] ?? null), 404);

        $disco = Storage::disk((string) ($foto['disco'] ?? 'evidencias'));
        $ruta = (string) $foto['ruta'];
        $mime = $foto['mime'] ?? 'application/octet-stream';
        if ($request->boolean('miniatura') && filled($foto['ruta_miniatura'] ?? null)
            && $disco->exists((string) $foto['ruta_miniatura'])) {
            $ruta = (string) $foto['ruta_miniatura'];
            $mime = str_ends_with(strtolower($ruta), '.png') ? 'image/png' : 'image/jpeg';
        }
        abort_unless($disco->exists($ruta), 404);

        return $disco->response($ruta, $foto['nombre_original'] ?? basename($ruta), [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    protected function verificarCierre(OrdenServicio $ordenServicio, OrdenServicioCierre $cierre): array
    {
        abort_unless(
            auth()->user()->puedeConsultarSucursal((int) $ordenServicio->sucursal_id)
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

        return $cierre->documento_snapshot;
    }
}
