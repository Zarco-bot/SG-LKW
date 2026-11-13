<?php

namespace Tests\Feature;

use App\Models\Proforma;

/**
 * Rediseño "documento primero" de la proforma.
 *
 * Comprueba la presentación nueva SIN aflojar el contrato existente: los
 * mismos nombres de campo, las mismas rutas y los mismos permisos. Si un
 * cambio visual rompe el formulario, estas pruebas lo detectan.
 */
class ProformaDocumentoTest extends Fase0TestCase
{
    /** Campos que el controlador valida y que deben seguir existiendo en la hoja. */
    private const CAMPOS_HOJA = [
        'fecha', 'validez_dias', 'referencia_os',
        'cliente_nombre', 'cliente_empresa', 'cliente_contacto', 'cliente_nit',
        'cliente_celular', 'cliente_telefono', 'cliente_direccion', 'cliente_email',
        'vehiculo_marca_serie', 'vehiculo_modelo', 'vehiculo_anio', 'vehiculo_motor',
        'vehiculo_color', 'vehiculo_chasis', 'vehiculo_placa', 'vehiculo_kilometraje',
        'implemento_descripcion', 'implemento_marca', 'implemento_modelo', 'implemento_anio',
        'descuento', 'forma_pago', 'nota_cliente', 'observaciones_internas',
    ];

    public function test_la_pantalla_de_proforma_usa_la_capa_de_documento(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');

        $html = $this->actingAs($jefe)->get(route('proformas.create'))->assertOk();

        // Modo documento: riel de menu, hoja y hoja de estilos propia.
        $html->assertSee('doc-modo', false);
        $html->assertSee('css/documento.css', false);
        $html->assertSee('proforma-sheet', false);
        // La hoja conserva su identidad de formulario LKW.
        $html->assertSee('PROFORMA DE SERVICIO');
        $html->assertSee('Servicio de Mano de Obra-LKW');
    }

    public function test_el_menu_se_reduce_a_riel_y_se_despliega_superpuesto(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');

        $html = $this->actingAs($jefe)->get(route('proformas.create'))->assertOk();

        // Las etiquetas del menu van envueltas: es lo unico que oculta el riel.
        $html->assertSee('class="etq"', false);
        // El boton de menu existe y anuncia su estado para lectores de pantalla.
        $html->assertSee('id="botonMenu"', false);
        $html->assertSee('aria-controls="sb"', false);
        $html->assertSee('aria-expanded="false"', false);
        // El velo permite cerrar pulsando fuera.
        $html->assertSee('id="bd"', false);
    }

    public function test_el_resto_de_pantallas_conserva_su_menu_normal(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');

        $this->actingAs($jefe)->get(route('home'))
            ->assertOk()
            ->assertDontSee('doc-modo', false)
            ->assertSee('Mi trabajo de hoy');

        $this->actingAs($jefe)->get(route('proformas.index'))
            ->assertOk()
            ->assertDontSee('doc-modo', false)
            ->assertSee('Proformas de servicio');
    }

    public function test_la_hoja_desaparecio_el_cromo_de_panel_administrativo(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');

        $html = $this->actingAs($jefe)->get(route('proformas.create'))->assertOk();

        // Barra de expediente, recorrido de fases y avisos permanentes.
        $html->assertDontSee('pf-expediente-bar', false);
        $html->assertDontSee('pf-flow', false);
        $html->assertDontSee('pf-signed-data-lock', false);
        $html->assertDontSee('proforma-toolbar', false);
    }

    public function test_una_sola_barra_de_acciones_al_pie(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');

        $html = $this->actingAs($jefe)->get(route('proformas.create'))->assertOk();

        $html->assertSee('doc-barra', false);
        $html->assertSee('id="totalBarra"', false);
        $html->assertSee('Guardar borrador');
        $html->assertSee('Guardar y revisar con cliente');
        // Los botones siguen enviando el formulario real.
        $html->assertSee('form="proformaForm"', false);
        $html->assertSee('name="accion"', false);
    }

    public function test_existe_vista_previa_sobre_la_misma_hoja(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');

        $html = $this->actingAs($jefe)->get(route('proformas.create'))->assertOk();

        $html->assertSee('id="verPrevia"', false);
        $html->assertSee('doc-previa-barra', false);
        $html->assertSee('id="salirPrevia"', false);
        // Una sola hoja en la pantalla: la vista previa no duplica el formulario.
        $this->assertSame(
            1,
            substr_count($html->getContent(), 'id="proformaSheet"'),
            'La vista previa debe reutilizar la misma hoja, no crear un segundo documento.'
        );
    }

    public function test_los_datos_internos_nacen_ocultos_y_tienen_un_unico_control(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');

        $html = $this->actingAs($jefe)->get(route('proformas.create'))->assertOk();
        $contenido = $html->getContent();

        // Un solo control, y arranca sin pulsar: las columnas nacen ocultas.
        $this->assertSame(1, substr_count($contenido, 'id="toggleInterno"'));
        $html->assertSee('Mostrar datos internos');
        $html->assertSee('aria-pressed="false"', false);
        $html->assertSee('Información interna de compras');

        // Cada dato de compra viaja marcado como interno para poder ocultarlo.
        foreach (['cotizacion_hansa', 'cotizacion_covimor', 'costo_compra_unitario', 'estado_compra'] as $campo) {
            $html->assertSee($campo, false);
        }
        $this->assertStringContainsString('pf-internal', $contenido);
        // Sin la clase que abre el bloque, el CSS mantiene las columnas fuera.
        $this->assertStringNotContainsString('mostrar-interno"', $contenido);
    }

    public function test_la_nota_del_cliente_aparece_una_sola_vez_en_la_hoja(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');

        $contenido = $this->actingAs($jefe)->get(route('proformas.create'))->assertOk()->getContent();

        // Una sola representacion: el campo del pie. Sin copia en texto que
        // pueda quedarse con el valor anterior en la vista previa.
        $this->assertSame(
            1,
            substr_count($contenido, 'name="nota_cliente"'),
            'La nota del cliente debe existir una sola vez en el documento.'
        );
        $this->assertStringContainsString('pf-note-campo', $contenido);
    }

    public function test_la_vista_previa_se_bloquea_de_forma_reversible(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');

        $html = $this->actingAs($jefe)->get(route('proformas.create'))->assertOk();
        $contenido = $html->getContent();

        // El boton anuncia su estado desde el principio.
        $this->assertStringContainsString('id="verPrevia" aria-pressed="false"', $contenido);
        // El bloqueo usa inert (o el respaldo readonly), nunca disabled: ningun
        // valor puede quedar fuera del envio del formulario.
        $this->assertStringContainsString("'inert' in HTMLElement.prototype", $contenido);
        $this->assertStringContainsString('sheet.inert = bloquear', $contenido);
        $this->assertStringContainsString('previaReadonly', $contenido);
        $this->assertStringNotContainsString('campo.disabled = true', $contenido);
        // Y el foco vuelve al boton al cerrar.
        $this->assertStringContainsString('boton?.focus()', $contenido);
    }

    public function test_los_repuestos_con_datos_internos_se_desplazan_dentro_de_su_tabla(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');

        $contenido = $this->actingAs($jefe)->get(route('proformas.create'))->assertOk()->getContent();

        $this->assertStringContainsString('pf-tabla-scroll', $contenido);
        $this->assertStringContainsString('aria-label="Detalle de repuestos"', $contenido);

        $css = file_get_contents(public_path('css/proformas.css'));
        // Se desplaza la tabla, no se comprimen las columnas.
        $this->assertStringContainsString('.pf-tabla-scroll{overflow-x:auto', $css);
        $this->assertStringContainsString('.pf-parts-section.mostrar-interno .pf-parts-table{min-width:', $css);
        $this->assertStringNotContainsString('.pf-parts-section.mostrar-interno .pf-parts-table{font-size:', $css);
    }

    public function test_el_menu_devuelve_el_foco_al_boton_al_cerrarse(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');

        $contenido = $this->actingAs($jefe)->get(route('proformas.create'))->assertOk()->getContent();

        $this->assertStringContainsString('if(estaba && boton && !boton.disabled) boton.focus();', $contenido);
        $this->assertStringContainsString("if(e.key!=='Escape') return;", $contenido);
    }

    public function test_el_encabezado_reserva_el_sitio_del_logotipo_oficial(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');

        $html = $this->actingAs($jefe)->get(route('proformas.create'))->assertOk();

        // Mientras no exista el archivo oficial, el sitio queda reservado.
        // La hoja solo lo nombra: no lleva ninguna leyenda que la explique.
        $html->assertSee('Logotipo LKW');
        $html->assertDontSee('Espacio reservado');
        // Fuera el logotipo dibujado con CSS y la fila de marcas en texto.
        $html->assertDontSee('pf-lkw-word', false);
        $html->assertDontSee('SCANIA');
        // El titulo del documento y la sucursal siguen presentes.
        $html->assertSee('PROFORMA DE SERVICIO');
        $html->assertSee('pf-titulo', false);
    }

    public function test_la_hoja_usa_un_solo_tono_para_los_valores(): void
    {
        $css = file_get_contents(public_path('css/proformas.css'));

        // Sistema visual del documento aprobado.
        $this->assertStringContainsString('--h-linea:#2a3644', $css);
        $this->assertStringContainsString('--h-eti:#f1f4f7', $css);
        $this->assertStringContainsString('--h-cab:#cfe0f0', $css);
        $this->assertStringContainsString('--h-tinta:#16202b', $css);

        // Sin la trama casi negra ni los valores en rojo y azul.
        $this->assertStringNotContainsString('#101820', $css);
        $this->assertStringNotContainsString('#ef1c16', $css);
        $this->assertStringNotContainsString('#0645d8', $css);
    }

    public function test_la_hoja_no_usa_degradados(): void
    {
        foreach (['css/proformas.css', 'css/documento.css'] as $hoja) {
            $this->assertStringNotContainsString(
                'linear-gradient',
                file_get_contents(public_path($hoja)),
                "El documento no debe usar degradados ({$hoja})."
            );
        }
    }

    public function test_la_hoja_conserva_todos_los_campos_que_valida_el_servidor(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');

        $html = $this->actingAs($jefe)->get(route('proformas.create'))->assertOk();

        foreach (self::CAMPOS_HOJA as $campo) {
            $html->assertSee('name="'.$campo.'"', false);
        }
        // Identificadores ocultos del autocompletado de cliente y camión.
        $html->assertSee('name="cliente_id"', false);
        $html->assertSee('name="vehiculo_id"', false);
        // Y los campos de cada fila de la tabla.
        foreach (['[tipo]', '[descripcion]', '[ut]', '[cantidad]', '[unidad]', '[precio_unitario]'] as $campo) {
            $html->assertSee($campo, false);
        }
    }

    public function test_la_hoja_redisenada_sigue_guardando_contra_el_backend(): void
    {
        $jefe = $this->crearUsuario('jefe_taller', 'LPZ');

        $this->actingAs($jefe)
            ->post(route('proformas.store'), $this->payloadProforma())
            ->assertRedirect();

        $proforma = Proforma::with('items')->firstOrFail();
        $this->assertSame(Proforma::BORRADOR, $proforma->estado);
        $this->assertSame('819.50', $proforma->total, 'El servidor sigue siendo quien calcula el total.');
        $this->assertCount(2, $proforma->items);

        // Y la edición desde la hoja también persiste.
        $this->actingAs($jefe)
            ->get(route('proformas.edit', $proforma))
            ->assertOk()
            ->assertSee('doc-modo', false)
            ->assertSee($proforma->numero);

        $this->actingAs($jefe)
            ->put(route('proformas.update', $proforma), $this->payloadProforma([
                'nota_cliente' => 'Revisado con el cliente en taller.',
            ]))
            ->assertRedirect();

        $this->assertSame('Revisado con el cliente en taller.', $proforma->fresh()->nota_cliente);
    }

    public function test_la_proforma_aceptada_se_lee_como_documento_sin_controles_de_edicion(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');
        $this->actingAs($jefe)->post(route('proformas.store'), $this->payloadProforma(['accion' => 'enviar']));
        $proforma = Proforma::firstOrFail();
        $this->actingAs($jefe)->post(route('proformas.aceptar', $proforma), ['referencia' => 'Firmada']);

        $html = $this->actingAs($jefe)->get(route('proformas.show', $proforma))->assertOk();

        // Sigue siendo la misma hoja, en modo documento.
        $html->assertSee('doc-modo', false);
        $html->assertSee('proforma-sheet', false);
        // Sin botones de edición y con la acción que corresponde al estado.
        $html->assertDontSee('id="verPrevia"', false);
        $html->assertDontSee('Guardar y revisar con cliente');
        $html->assertSee('Imprimir / PDF');
        $html->assertSee('Volver al expediente');
        $html->assertSee(route('ordenes-servicio.show', $proforma->fresh()->ordenServicio), false);
    }

    public function test_los_permisos_siguen_aplicandose_en_el_servidor(): void
    {
        $consulta = $this->crearUsuario('consulta');

        $this->actingAs($consulta)->get(route('proformas.create'))->assertForbidden();

        $jefe = $this->crearUsuario('jefe_taller');
        $this->actingAs($jefe)->post(route('proformas.store'), $this->payloadProforma());
        $proforma = Proforma::firstOrFail();

        $this->actingAs($consulta)->get(route('proformas.edit', $proforma))->assertForbidden();
    }

    public function test_no_se_puede_ver_la_hoja_de_otra_sucursal(): void
    {
        $jefeLpz = $this->crearUsuario('jefe_taller', 'LPZ');
        $this->actingAs($jefeLpz)->post(route('proformas.store'), $this->payloadProforma());
        $proforma = Proforma::firstOrFail();

        $jefeScz = $this->crearUsuario('jefe_taller', 'SCZ');
        $this->actingAs($jefeScz)->get(route('proformas.show', $proforma))->assertNotFound();
    }

    /**
     * Mismo payload que usa ProformaFlujoTest, para comprobar que el rediseño
     * no cambió el contrato de entrada del formulario.
     */
    protected function payloadProforma(array $cambios = []): array
    {
        return array_replace_recursive([
            'fecha' => now()->format('Y-m-d'),
            'validez_dias' => 10,
            'cliente_nombre' => 'Luis Cárcamo',
            'cliente_empresa' => 'R&M Rigmaster',
            'cliente_contacto' => 'Luis Cárcamo',
            'cliente_nit' => '1023181028',
            'cliente_celular' => '68329676',
            'cliente_email' => 'cliente@lkw.test',
            'vehiculo_marca_serie' => 'Constellation',
            'vehiculo_modelo' => '19-320 Titan',
            'vehiculo_anio' => 2021,
            'vehiculo_chasis' => '9535J8279NR041835',
            'vehiculo_placa' => '5707-GCN',
            'vehiculo_kilometraje' => 190658,
            'forma_pago' => 'Contra entrega de la unidad',
            'descuento' => 0,
            'accion' => 'guardar',
            'items' => [
                'mano_obra_0' => [
                    'tipo' => 'mano_obra',
                    'descripcion' => 'Cambio de parachoque',
                    'ut' => 1.5,
                    'precio_unitario' => 1,
                ],
                'repuesto_0' => [
                    'tipo' => 'repuesto',
                    'descripcion' => 'Soporte',
                    'cantidad' => 2,
                    'unidad' => 'pz',
                    'precio_unitario' => 100,
                    'cotizacion_hansa' => 70,
                    'cotizacion_covimor' => 60,
                    'proveedor_elegido' => 'Covimor',
                    'costo_compra_unitario' => 60,
                    'estado_compra' => 'comprar',
                ],
            ],
        ], $cambios);
    }
}
