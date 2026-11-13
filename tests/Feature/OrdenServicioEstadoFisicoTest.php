<?php

namespace Tests\Feature;

use App\Models\OrdenServicio;
use App\Models\OsEvidencia;
use App\Models\Proforma;
use App\Models\User;
use App\Services\MiniaturaImagen;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Estado físico del vehículo en la Orden de Servicio.
 *
 * El formulario impreso trae el dibujo del camión y el jefe de taller marca
 * ahí los golpes. Estas pruebas cubren las dos formas de dejar constancia:
 * marcas sobre el diagrama y fotografías reales.
 */
class OrdenServicioEstadoFisicoTest extends Fase0TestCase
{
    public function test_la_hoja_muestra_el_diagrama_del_vehiculo(): void
    {
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)->get(route('ordenes-servicio.show', $orden))
            ->assertOk()
            ->assertSee('Estado físico del vehículo')
            ->assertSee('img/os/camion-vistas.png')
            ->assertSee('Fotografías');
    }

    public function test_el_diagrama_existe_como_archivo(): void
    {
        $ruta = public_path((string) config('orden_servicio.diagrama_vehiculo'));

        $this->assertFileExists(
            $ruta,
            'El diagrama sale del Excel original de LKW; sin el archivo la hoja queda coja.'
        );
    }

    public function test_se_guardan_las_marcas_con_su_vista_deducida(): void
    {
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'marcas_dano' => [
                    // Cuadrante superior izquierdo: lateral izquierdo.
                    ['x' => 20, 'y' => 20, 'tipo' => 'golpe', 'observacion' => 'Puerta abollada'],
                    // Superior derecho: frontal.
                    ['x' => 85, 'y' => 15, 'tipo' => 'rayon', 'observacion' => ''],
                    // Inferior derecho: lateral derecho.
                    ['x' => 70, 'y' => 80, 'tipo' => 'oxido', 'observacion' => 'Estribo'],
                ],
            ]))
            ->assertRedirect();

        $marcas = $orden->fresh()->marcasDano;

        $this->assertCount(3, $marcas);
        $this->assertSame(['lateral_izq', 'frontal', 'lateral_der'], $marcas->pluck('vista')->all());
        $this->assertSame([1, 2, 3], $marcas->pluck('orden')->all());
        $this->assertSame('Golpe', $marcas->first()->tipo_etiqueta);
        $this->assertSame('Puerta abollada', $marcas->first()->observacion);
        $this->assertNull($marcas[1]->observacion, 'El detalle vacío no se guarda como cadena vacía.');
        $this->assertSame(20.0, (float) $marcas->first()->pos_x);
    }

    public function test_la_vista_no_se_acepta_del_navegador(): void
    {
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'marcas_dano' => [
                    // La posición es del frontal, pero el navegador dice otra cosa.
                    ['x' => 85, 'y' => 15, 'tipo' => 'golpe', 'vista' => 'posterior'],
                ],
            ]))
            ->assertRedirect();

        $this->assertSame(
            'frontal',
            $orden->fresh()->marcasDano->first()->vista,
            'La vista se deduce de la posición en el servidor.'
        );
    }

    public function test_un_tipo_de_dano_fuera_de_catalogo_se_rechaza(): void
    {
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'marcas_dano' => [['x' => 10, 'y' => 10, 'tipo' => 'incendio_total']],
            ]))
            ->assertSessionHasErrors('marcas_dano.0.tipo');

        $this->assertCount(0, $orden->fresh()->marcasDano);
    }

    public function test_una_posicion_fuera_del_diagrama_se_rechaza(): void
    {
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'marcas_dano' => [['x' => 140, 'y' => -5, 'tipo' => 'golpe']],
            ]))
            ->assertSessionHasErrors(['marcas_dano.0.x', 'marcas_dano.0.y']);
    }

    public function test_las_marcas_se_reescriben_en_cada_guardado(): void
    {
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'marcas_dano' => [
                    ['x' => 10, 'y' => 10, 'tipo' => 'golpe'],
                    ['x' => 20, 'y' => 20, 'tipo' => 'rayon'],
                ],
            ]))
            ->assertRedirect();
        $this->assertCount(2, $orden->fresh()->marcasDano);

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden->fresh(), [
                'marcas_dano' => [['x' => 30, 'y' => 30, 'tipo' => 'rotura']],
            ]))
            ->assertRedirect();

        $marcas = $orden->fresh()->marcasDano;
        $this->assertCount(1, $marcas, 'Es un formulario, no un historial.');
        $this->assertSame('rotura', $marcas->first()->tipo);
    }

    public function test_se_sube_una_fotografia_y_queda_en_disco_privado(): void
    {
        Storage::fake('evidencias');
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'evidencias' => [$this->fotoFalsa('golpe-puerta.png')],
            ]))
            ->assertRedirect();

        $evidencia = $orden->fresh()->evidencias->first();

        $this->assertNotNull($evidencia);
        $this->assertSame('golpe-puerta.png', $evidencia->nombre_original);
        $this->assertSame((int) $jefe->id, (int) $evidencia->subido_por);
        Storage::disk('evidencias')->assertExists($evidencia->ruta);

        // Las medidas salen de getimagesize sobre el archivo real.
        $this->assertSame(4, (int) $evidencia->ancho);
        $this->assertSame(3, (int) $evidencia->alto);
        $this->assertGreaterThan(0, (int) $evidencia->tamano_bytes);

        // Nunca en public/: son datos del cliente.
        $this->assertFalse(
            file_exists(public_path('storage/'.$evidencia->ruta)),
            'La fotografía no debe quedar accesible sin sesión.'
        );
    }

    public function test_un_archivo_que_no_es_imagen_se_rechaza(): void
    {
        Storage::fake('evidencias');
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'evidencias' => [UploadedFile::fake()->create('factura.pdf', 40, 'application/pdf')],
            ]))
            ->assertSessionHasErrors('evidencias.0');

        $this->assertCount(0, $orden->fresh()->evidencias);
    }

    public function test_la_fotografia_se_entrega_solo_a_su_sucursal(): void
    {
        Storage::fake('evidencias');
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'evidencias' => [$this->fotoFalsa('lateral.png')],
            ]))
            ->assertRedirect();

        $evidencia = $orden->fresh()->evidencias->first();
        $enlace = route('ordenes-servicio.evidencias.ver', [$orden, $evidencia]);

        $this->actingAs($jefe)->get($enlace)->assertOk();

        // Otra sucursal no la ve, aunque adivine el número.
        $ajeno = $this->crearUsuario('jefe_taller', 'SCZ');
        $this->actingAs($ajeno)->get($enlace)->assertNotFound();

        // Y sin sesión tampoco. flushSession además de logout: el caso base
        // fija la sucursal activa en la sesión y arrastraría a la petición.
        auth()->logout();
        $this->flushSession();
        $this->get($enlace)->assertRedirect(route('login'));
    }

    public function test_una_fotografia_de_otra_orden_no_se_sirve_cambiando_el_numero(): void
    {
        Storage::fake('evidencias');
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'evidencias' => [$this->fotoFalsa('a.png')],
            ]))
            ->assertRedirect();

        $evidencia = $orden->fresh()->evidencias->first();
        [, $otra] = $this->ordenEnMantenimiento('9999-XXX');

        $this->actingAs($jefe)
            ->get(route('ordenes-servicio.evidencias.ver', [$otra, $evidencia]))
            ->assertNotFound();
    }

    public function test_quitar_una_fotografia_borra_la_fila_y_el_archivo(): void
    {
        Storage::fake('evidencias');
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'evidencias' => [$this->fotoFalsa('quitar.png')],
            ]))
            ->assertRedirect();

        $evidencia = $orden->fresh()->evidencias->first();
        $ruta = $evidencia->ruta;

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden->fresh()), $this->payloadEdicion($orden->fresh(), [
                'evidencias_existentes' => [$evidencia->id => ['eliminar' => 1]],
            ]))
            ->assertRedirect();

        $this->assertCount(0, $orden->fresh()->evidencias);
        Storage::disk('evidencias')->assertMissing($ruta);
    }

    public function test_las_fotografias_se_conservan_entre_guardados(): void
    {
        Storage::fake('evidencias');
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'evidencias' => [$this->fotoFalsa('persiste.png')],
            ]))
            ->assertRedirect();

        $evidencia = $orden->fresh()->evidencias->first();

        // Un guardado que no menciona fotografías no debe borrarlas: son
        // archivos, no casillas de un formulario.
        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden->fresh()), $this->payloadEdicion($orden->fresh(), [
                'observaciones_recepcion' => 'Otra cosa',
            ]))
            ->assertRedirect();

        $this->assertCount(1, $orden->fresh()->evidencias);

        // Y la descripción sí se puede corregir.
        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden->fresh()), $this->payloadEdicion($orden->fresh(), [
                'evidencias_existentes' => [$evidencia->id => ['descripcion' => 'Golpe en el estribo']],
            ]))
            ->assertRedirect();

        $this->assertSame('Golpe en el estribo', $orden->fresh()->evidencias->first()->descripcion);
    }

    public function test_no_se_pueden_editar_las_fotografias_de_otra_orden(): void
    {
        Storage::fake('evidencias');
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'evidencias' => [$this->fotoFalsa('propia.png')],
            ]))
            ->assertRedirect();

        [, $otra] = $this->ordenEnMantenimiento('8888-YYY');
        $ajena = OsEvidencia::create([
            'orden_servicio_id' => $otra->id,
            'disco' => 'evidencias',
            'ruta' => 'otra/foto.jpg',
            'nombre_original' => 'foto.jpg',
            'mime' => 'image/jpeg',
            'tamano_bytes' => 100,
            'orden' => 1,
        ]);

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden->fresh()), $this->payloadEdicion($orden->fresh(), [
                'evidencias_existentes' => [$ajena->id => ['eliminar' => 1]],
            ]))
            ->assertRedirect();

        $this->assertNotNull(
            $ajena->fresh(),
            'Mandar el id de una evidencia de otra OS no debe borrarla.'
        );
    }

    public function test_el_estado_fisico_queda_en_la_copia_del_cierre(): void
    {
        Storage::fake('evidencias');
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        // Todo en un solo guardado: las marcas se reescriben en cada envío, así
        // que un segundo put sin ellas las borraría antes de llegar al cierre.
        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'marcas_dano' => [['x' => 25, 'y' => 30, 'tipo' => 'golpe', 'observacion' => 'Puerta']],
                'evidencias' => [$this->fotoFalsa('cierre.png')],
                'diagnostico_actual' => 'Trabajo terminado y verificado.',
                'antecedentes_servicio' => 'Solicitud de mantenimiento del cliente.',
                'acciones_realizadas' => 'Se completaron las tareas autorizadas.',
                'conclusiones_servicio' => 'Vehículo verificado.',
                'recomendaciones' => 'Control periódico.',
                'repuestos_utilizados' => 'Repuestos autorizados instalados.',
                'jefe_taller_responsable' => 'Mauricio Rojas',
                // 150 cubre el costo de los repuestos (60 x 2) y deja el ratio
                // en 300 / 150 = 2,00, el mínimo exigido.
                'costo_total_interno' => 150,
            ]))
            ->assertRedirect();

        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.preparar-cierre', $orden->fresh()))
            ->assertRedirect();
        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.cerrar', $orden->fresh()))
            ->assertRedirect();

        $servicio = $orden->fresh()->cierres()->firstOrFail()->documento_snapshot['servicio'];

        $this->assertSame('Golpe', $servicio['marcas_dano'][0]['tipo_etiqueta']);
        $this->assertSame('lateral_izq', $servicio['marcas_dano'][0]['vista']);
        $this->assertSame(25.0, (float) $servicio['marcas_dano'][0]['pos_x']);
        $this->assertSame('Puerta', $servicio['marcas_dano'][0]['observacion']);
        $this->assertSame('cierre.png', $servicio['evidencias'][0]['nombre_original']);
    }

    // ------------------------------------------------------- miniaturas

    public function test_una_foto_del_cierre_sigue_disponible_despues_de_reabrir_y_quitarla(): void
    {
        [$jefe, $orden, $cierre, $evidencia] = $this->cerrarOrdenConFoto();
        $original = $evidencia->ruta;
        $miniatura = $evidencia->ruta_miniatura;

        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.volver-mantenimiento', $orden), [
                'motivo' => 'Corregir fotografías actuales del vehículo.',
            ])
            ->assertRedirect();
        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden->fresh(), [
                'evidencias_existentes' => [$evidencia->id => ['eliminar' => 1]],
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('os_evidencias', ['id' => $evidencia->id]);
        Storage::disk('evidencias')->assertExists([$original, $miniatura]);
        $enlace = route('ordenes-servicio.documentos.foto', [$orden, $cierre, 0]);
        $this->actingAs($jefe)->get($enlace)->assertOk()->assertHeader('Content-Type', 'image/png');
        $vistaPrevia = $this->actingAs($jefe)->get($enlace.'?miniatura=1')->assertOk();
        $this->assertSame($this->bytesPng(2, 2), $vistaPrevia->streamedContent());
        $this->actingAs($this->crearUsuario('jefe_taller', 'SCZ'))->get($enlace)->assertNotFound();
    }

    public function test_la_foto_historica_verifica_padre_indice_e_integridad_del_cierre(): void
    {
        [$jefe, $orden, $cierre] = $this->cerrarOrdenConFoto();
        [, $otra] = $this->ordenEnMantenimiento('9900-ABC');

        $this->actingAs($jefe)
            ->get(route('ordenes-servicio.documentos.foto', [$otra, $cierre, 0]))
            ->assertNotFound();
        $this->actingAs($jefe)
            ->get(route('ordenes-servicio.documentos.foto', [$orden, $cierre, 99]))
            ->assertNotFound();

        $documento = $cierre->documento_snapshot;
        $documento['servicio']['evidencias'][0]['nombre_original'] = 'alterada.png';
        $cierre->update(['documento_snapshot' => $documento]);
        $this->actingAs($jefe)
            ->get(route('ordenes-servicio.documentos.foto', [$orden, $cierre, 0]))
            ->assertStatus(409);
    }

    public function test_una_foto_grande_genera_su_miniatura(): void
    {
        $this->omitirSinGd();
        Storage::fake('evidencias');
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'evidencias' => [$this->fotoFalsa('grande.png', 480, 360)],
            ]))
            ->assertRedirect();

        $evidencia = $orden->fresh()->evidencias->first();
        $disco = Storage::disk('evidencias');

        $this->assertNotNull($evidencia->ruta_miniatura, 'Con GD la miniatura debe existir.');
        $disco->assertExists($evidencia->ruta_miniatura);

        $this->assertLessThan(
            strlen((string) $disco->get($evidencia->ruta)),
            strlen((string) $disco->get($evidencia->ruta_miniatura)),
            'La miniatura tiene que pesar menos que la original.'
        );

        // La proporción 4:3 se conserva y el lado mayor cabe en el máximo.
        $lado = (int) config('orden_servicio.evidencias.miniatura_lado');
        [$ancho, $alto] = getimagesizefromstring((string) $disco->get($evidencia->ruta_miniatura));
        $this->assertSame($lado, $ancho);
        $this->assertSame((int) round($lado * 3 / 4), $alto);

        // La original se conserva intacta.
        [$anchoOriginal] = getimagesizefromstring((string) $disco->get($evidencia->ruta));
        $this->assertSame(480, $anchoOriginal);
    }

    public function test_una_foto_pequena_no_genera_miniatura(): void
    {
        Storage::fake('evidencias');
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'evidencias' => [$this->fotoFalsa('chica.png', 4, 3)],
            ]))
            ->assertRedirect();

        $this->assertNull(
            $orden->fresh()->evidencias->first()->ruta_miniatura,
            'Una copia más grande que el original no tiene sentido.'
        );
    }

    public function test_sin_miniatura_se_entrega_la_original(): void
    {
        Storage::fake('evidencias');
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'evidencias' => [$this->fotoFalsa('sin-mini.png', 4, 3)],
            ]))
            ->assertRedirect();

        $evidencia = $orden->fresh()->evidencias->first();
        // Es el caso de una instalación sin GD: la hoja sigue viéndose.
        $this->assertNull($evidencia->ruta_miniatura);

        $this->actingAs($jefe)
            ->get(route('ordenes-servicio.evidencias.miniatura', [$orden, $evidencia]))
            ->assertOk();
    }

    public function test_la_miniatura_respeta_la_sucursal(): void
    {
        Storage::fake('evidencias');
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'evidencias' => [$this->fotoFalsa('reservada.png', 480, 360)],
            ]))
            ->assertRedirect();

        $evidencia = $orden->fresh()->evidencias->first();
        $enlace = route('ordenes-servicio.evidencias.miniatura', [$orden, $evidencia]);

        $this->actingAs($jefe)->get($enlace)->assertOk();

        $ajeno = $this->crearUsuario('jefe_taller', 'SCZ');
        $this->actingAs($ajeno)->get($enlace)->assertNotFound();
    }

    public function test_quitar_la_foto_borra_tambien_la_miniatura(): void
    {
        $this->omitirSinGd();
        Storage::fake('evidencias');
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'evidencias' => [$this->fotoFalsa('borrar.png', 480, 360)],
            ]))
            ->assertRedirect();

        $evidencia = $orden->fresh()->evidencias->first();
        $original = $evidencia->ruta;
        $mini = $evidencia->ruta_miniatura;
        $this->assertNotNull($mini);

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden->fresh()), $this->payloadEdicion($orden->fresh(), [
                'evidencias_existentes' => [$evidencia->id => ['eliminar' => 1]],
            ]))
            ->assertRedirect();

        Storage::disk('evidencias')->assertMissing($original);
        Storage::disk('evidencias')->assertMissing($mini);
    }

    public function test_la_hoja_pide_la_miniatura_y_enlaza_la_original(): void
    {
        Storage::fake('evidencias');
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'evidencias' => [$this->fotoFalsa('en-hoja.png', 480, 360)],
            ]))
            ->assertRedirect();

        $evidencia = $orden->fresh()->evidencias->first();

        // Por atributo, no por URL suelta: la ruta de la original es prefijo de
        // la de la miniatura y un assertSee a secas casaría con las dos.
        $this->actingAs($jefe)->get(route('ordenes-servicio.show', $orden))
            ->assertOk()
            // El <img> pide la reducida...
            ->assertSee(
                'src="'.route('ordenes-servicio.evidencias.miniatura', [$orden, $evidencia]).'"',
                false
            )
            // ...y el enlace abre la completa.
            ->assertSee(
                'href="'.route('ordenes-servicio.evidencias.ver', [$orden, $evidencia]).'"',
                false
            );
    }

    // ------------------------------------------------------------ visor

    public function test_el_boton_de_ver_aparece_solo_con_fotografias(): void
    {
        Storage::fake('evidencias');
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        // Sin fotografías no hay nada que ver.
        $this->actingAs($jefe)->get(route('ordenes-servicio.show', $orden))
            ->assertOk()
            ->assertDontSee('Ver fotografías')
            ->assertSee('Añadir fotografías');

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'evidencias' => [$this->fotoFalsa('una.png', 480, 360)],
            ]))
            ->assertRedirect();

        $this->actingAs($jefe)->get(route('ordenes-servicio.show', $orden))
            ->assertOk()
            ->assertSee('Ver fotografías (1)')
            // Sigue estando el de añadir: son dos acciones distintas.
            ->assertSee('Añadir fotografías')
            ->assertSee('id="osVisor"', false);
    }

    public function test_el_visor_recibe_las_dos_urls_de_cada_fotografia(): void
    {
        Storage::fake('evidencias');
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'evidencias' => [
                    $this->fotoFalsa('primera.png', 480, 360),
                    $this->fotoFalsa('segunda.png', 480, 360),
                ],
            ]))
            ->assertRedirect();

        $orden->refresh();
        $this->assertCount(2, $orden->evidencias);

        $html = $this->actingAs($jefe)->get(route('ordenes-servicio.show', $orden))->assertOk();
        $html->assertSee('Ver fotografías (2)');

        foreach ($orden->evidencias as $ev) {
            // El visor necesita la miniatura para pintar al instante y la
            // original para sustituirla cuando termine de bajar.
            $html->assertSee(
                route('ordenes-servicio.evidencias.miniatura', [$orden, $ev]),
                false
            );
        }
        $html->assertSee('data-ver-foto="0"', false);
        $html->assertSee('data-ver-foto="1"', false);
    }

    public function test_el_visor_no_sale_en_el_papel_ni_envia_el_formulario(): void
    {
        Storage::fake('evidencias');
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'evidencias' => [$this->fotoFalsa('impresa.png', 480, 360)],
            ]))
            ->assertRedirect();

        $html = $this->actingAs($jefe)->get(route('ordenes-servicio.show', $orden))->assertOk();
        $contenido = $html->getContent();

        // La hoja impresa no lleva visor.
        $this->assertStringContainsString('class="os-visor no-print"', $contenido);

        // Los botones del visor viven dentro del formulario de la OS: sin
        // type="button" cualquiera de ellos guardaría la Orden de Servicio.
        preg_match('/<div class="os-visor no-print".*?<\/div>\s*<\/div>\s*<\/div>/s', $contenido, $bloque);
        $this->assertNotEmpty($bloque, 'No se encontró el bloque del visor.');
        preg_match_all('/<button(?![^>]*type="button")[^>]*>/', $bloque[0], $sinTipo);
        $this->assertSame(
            [],
            $sinTipo[0],
            'Todo <button> del visor debe declarar type="button".'
        );
    }

    // ------------------------------------------------------------------ apoyo

    protected function cerrarOrdenConFoto(): array
    {
        Storage::fake('evidencias');
        [$jefe, $orden] = $this->ordenEnMantenimiento();
        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'evidencias' => [$this->fotoFalsa('historica.png')],
                'diagnostico_actual' => 'Trabajo terminado y verificado.',
                'antecedentes_servicio' => 'Solicitud de mantenimiento del cliente.',
                'acciones_realizadas' => 'Se completaron las tareas autorizadas.',
                'conclusiones_servicio' => 'Vehículo verificado.',
                'recomendaciones' => 'Control periódico.',
                'repuestos_utilizados' => 'Repuestos autorizados instalados.',
                'jefe_taller_responsable' => 'Mauricio Rojas',
                'costo_total_interno' => 150,
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $evidencia = $orden->fresh()->evidencias->firstOrFail();
        $miniatura = 'historicas/miniatura-regresion.png';
        Storage::disk('evidencias')->put($miniatura, $this->bytesPng(2, 2));
        $evidencia->update(['ruta_miniatura' => $miniatura]);
        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.preparar-cierre', $orden->fresh()))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.cerrar', $orden->fresh()))
            ->assertRedirect()->assertSessionHasNoErrors();

        return [$jefe, $orden->fresh(), $orden->cierres()->firstOrFail(), $evidencia->fresh()];
    }

    /**
     * Fotografía de prueba con bytes PNG de verdad.
     *
     * No se usa UploadedFile::fake()->image() a propósito: ese generador exige
     * la extensión GD, y la aplicación no la necesita para subir ni validar
     * (getimagesize es núcleo de PHP). Con un PNG real la prueba además
     * comprueba que se guardan las medidas.
     */
    protected function fotoFalsa(string $nombre = 'foto.png', int $ancho = 4, int $alto = 3): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nombre, $this->bytesPng($ancho, $alto));
    }

    /**
     * Arma un PNG válido byte a byte, sin GD.
     *
     * Solo usa pack, gzcompress y crc32, que son núcleo de PHP. Así la prueba
     * puede fabricar una foto de cualquier tamaño sin depender de extensiones
     * ni guardar imágenes binarias en el repositorio.
     */
    protected function bytesPng(int $ancho, int $alto): string
    {
        $trozo = fn (string $tipo, string $datos): string => pack('N', strlen($datos))
            .$tipo.$datos.pack('N', crc32($tipo.$datos));

        // Cada línea empieza con el byte de filtro (0 = sin filtro) y sigue con
        // los píxeles en RGB.
        $crudo = str_repeat("\x00".str_repeat("\xd2\x3c\x3c", $ancho), $alto);

        return "\x89PNG\r\n\x1a\n"
            .$trozo('IHDR', pack('NNCCCCC', $ancho, $alto, 8, 2, 0, 0, 0))
            .$trozo('IDAT', gzcompress($crudo, 9))
            .$trozo('IEND', '');
    }

    protected function omitirSinGd(): void
    {
        if (! MiniaturaImagen::disponible()) {
            $this->markTestSkipped(
                'Requiere la extensión GD. Reconstruye la imagen: docker compose build app'
            );
        }
    }

    protected function payloadEdicion(OrdenServicio $orden, array $cambios = []): array
    {
        return array_replace([
            'lock_version' => $orden->fresh()->lock_version,
            'fecha_recepcion' => $orden->fecha_recepcion->format('Y-m-d'),
            'cliente_nombre' => $orden->cliente_nombre,
            'cantidad_llaves' => 2,
            'vehiculo_placa' => $orden->vehiculo_placa,
        ], $cambios);
    }

    /**
     * El proyecto no usa factories: la OS se crea por el mismo recorrido real
     * que sigue el taller. La placa se parametriza para poder levantar una
     * segunda OS en la misma prueba.
     *
     * @return array{0: User, 1: OrdenServicio}
     */
    protected function ordenEnMantenimiento(string $placa = '5707-GCN'): array
    {
        $jefe = $this->crearUsuario('jefe_taller', 'LPZ');

        $this->actingAs($jefe)->post(route('proformas.store'), [
            'fecha' => now()->format('Y-m-d'),
            'validez_dias' => 10,
            'cliente_nombre' => 'Luis Cárcamo',
            'cliente_nit' => '1023181028',
            'vehiculo_marca_serie' => 'Constellation',
            'vehiculo_placa' => $placa,
            'forma_pago' => 'Contra entrega de la unidad',
            'descuento' => 0,
            'accion' => 'enviar',
            'items' => [
                'repuesto_0' => [
                    'tipo' => 'repuesto',
                    'descripcion' => 'Soporte',
                    'cantidad' => 2,
                    'unidad' => 'pz',
                    'precio_unitario' => 150,
                    'costo_compra_unitario' => 60,
                    'proveedor_elegido' => 'Covimor',
                ],
            ],
        ]);

        // latest, no first: si ya hay una OS de una llamada anterior, hay que
        // quedarse con la recién creada.
        $proforma = Proforma::latest('id')->firstOrFail();
        $this->actingAs($jefe)->post(route('proformas.aceptar', $proforma), ['referencia' => 'Firmada']);
        $this->actingAs($jefe)->post(route('ordenes-servicio.desde-proforma', $proforma));

        $orden = OrdenServicio::latest('id')->firstOrFail();
        $this->actingAs($jefe)->post(route('ordenes-servicio.iniciar-mantenimiento', $orden));

        return [$jefe, $orden->fresh()];
    }
}
