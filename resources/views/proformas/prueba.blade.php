@extends('layouts.app')
@section('titulo', 'Proforma de prueba')
@section('contenido-class', 'contenido-ancho')
@section('body-class', 'proforma-focus')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/proforma-prueba.css') }}?v={{ @filemtime(public_path('css/proforma-prueba.css')) ?: '1' }}">
@endpush

@section('content')
<div class="proforma-workspace">
    <div class="proforma-toolbar no-print">
        <div>
            <div class="migas"><a href="{{ route('home') }}">Inicio</a> / Proxima fase / Proforma de prueba</div>
            <div class="proforma-toolbar-title">
                <h1>Hoja digital de proforma</h1>
                <span class="demo-badge">Prototipo visual</span>
            </div>
            <p>Todos los campos están reunidos en una sola página. Los cambios son temporales y todavía no se guardan.</p>
        </div>
        <div class="proforma-toolbar-actions">
            <span class="demo-save" id="estadoDemo"><span></span> Sin cambios</span>
            <button type="button" class="btn btn-sec" onclick="window.location.reload()">Restablecer ejemplo</button>
            <button type="button" class="btn btn-primario" onclick="window.print()">Vista de impresión</button>
        </div>
    </div>

    <div class="proforma-sheet-scroll">
        <article class="proforma-sheet" id="proformaSheet">
            <header class="pf-brand-row">
                <div class="pf-lkw-logo" aria-label="LKW Camiones y Buses">
                    <div class="pf-lkw-word">Lkw</div>
                    <div class="pf-lkw-caption">CAMIONES &amp; BUSES</div>
                    <div class="pf-branch">{{ strtoupper($sucActiva?->ciudad ?? $sucActiva?->nombre ?? 'COCHABAMBA') }}</div>
                </div>

                <h2>PROFORMA DE SERVICIO</h2>

                <div class="pf-brand-side">
                    <div class="pf-brands" aria-label="Marcas atendidas">
                        <b>MAN</b><b>VW</b><b>SCANIA</b><b>VOLVO</b>
                    </div>
                    <div class="pf-meta-grid">
                        <label>OS</label><input value="1629 C" aria-label="Orden de servicio">
                        <label>Fecha</label><input type="date" value="2026-04-06" aria-label="Fecha">
                        <label>Nro.</label><input value="1629/26" aria-label="Número de proforma">
                    </div>
                </div>
            </header>

            <section class="pf-client-grid pf-box-grid">
                <label>Nombre del Cliente</label><input class="pf-emphasis" value="LIC. LUIS CARCAMO">
                <label>Celular</label><input class="pf-emphasis pf-text-black" value="68329676-71880871">
                <label>Empresa</label><input class="pf-emphasis" value="R&amp;M RIGMASTER">
                <label>Tel/Fax.</label><input>
                <label>Persona de contacto</label><input class="pf-emphasis" value="LIC. LUIS CARCAMO">
                <label>NIT</label><input class="pf-emphasis pf-blue" value="1023181028">
                <label>Dirección</label><input>
                <label>Email</label><input class="pf-blue" type="email" value="eaguilar@iceingenieros.com">
            </section>

            <section class="pf-vehicle-area">
                <div class="pf-vehicle-block">
                    <h3>DATOS DEL CAMIÓN</h3>
                    <div class="pf-vehicle-grid">
                        <label>MARCA-SERIE</label><input value="Constellation">
                        <label>MOTOR</label><input value="Cummins ISC">
                        <label>AÑO</label><input value="2021">
                        <label>COLOR</label><input value="Blanco">
                        <label>No CHASIS</label><input class="pf-emphasis" value="9535J8279NR041835">
                        <label>PLACA</label><input class="pf-emphasis" value="5707-GCN">
                        <label>MODELO</label><input value="19-320 TITAN">
                        <label>KM.</label><input class="pf-emphasis" value="190658">
                    </div>
                </div>
                <div class="pf-vehicle-block">
                    <h3>DATOS DEL IMPLEMENTO</h3>
                    <div class="pf-implement-grid">
                        <label>DESCRIPCIÓN</label><input value="Torna mesa">
                        <label>MARCA</label><input value="Brasil">
                        <label>MODELO</label><input>
                        <label>AÑO</label><input value="2021">
                    </div>
                </div>
            </section>

            <section class="pf-section" data-section="labor">
                <table class="pf-table pf-entry-table">
                    <colgroup>
                        <col class="pf-col-num"><col><col class="pf-col-small"><col class="pf-col-code">
                        <col class="pf-col-code"><col class="pf-col-money"><col class="pf-col-money"><col class="pf-col-action">
                    </colgroup>
                    <thead>
                        <tr><th>Nº</th><th>Servicio de Mano de Obra-LKW</th><th>UT</th><th>COD-VW</th><th>COD-LKW</th><th>Bs. C/UT</th><th>Bs. Total</th><th class="no-print"></th></tr>
                    </thead>
                    <tbody>
                        @foreach([
                            ['Rep. - Cambio parachoque central o frontal',1.5,'','','413.00'],
                            ['Reajuste de retrovisores externos (dos lados)',0.3,'','','413.00'],
                            ['Desmontaje/montaje radiador de aire acondicionado',0.5,'','','413.00'],
                            ['Enderezado - cambio barra larga de dirección',2.0,'','','413.00'],
                            ['Cambio de guardabarros traseros completo',1.8,'','','413.00'],
                        ] as $i => $fila)
                        <tr class="pf-calc-row">
                            <td class="pf-row-number">{{ $i + 1 }}</td>
                            <td><input value="{{ $fila[0] }}"></td>
                            <td><input class="pf-number pf-qty" type="number" min="0" step="0.1" value="{{ $fila[1] }}"></td>
                            <td><input value="{{ $fila[2] }}"></td>
                            <td><input value="{{ $fila[3] }}"></td>
                            <td><input class="pf-number pf-unit" type="number" min="0" step="0.01" value="{{ $fila[4] }}"></td>
                            <td><output class="pf-number pf-total">0.00</output></td>
                            <td class="no-print"><button type="button" class="pf-remove" title="Quitar fila" aria-label="Quitar fila">×</button></td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><td colspan="6">Importe de Servicio Mano de Obra Bs</td><td><output class="pf-section-total">0.00</output></td><td class="no-print"></td></tr></tfoot>
                </table>
                <button type="button" class="pf-add-row no-print">+ Añadir trabajo</button>
            </section>

            <section class="pf-section" data-section="snk">
                <table class="pf-table pf-entry-table">
                    <colgroup>
                        <col class="pf-col-num"><col><col class="pf-col-small"><col class="pf-col-code">
                        <col class="pf-col-code"><col class="pf-col-money"><col class="pf-col-money"><col class="pf-col-action">
                    </colgroup>
                    <thead>
                        <tr><th>Nº</th><th>SNK-LKW (SERVICIOS TERCEROS)</th><th>Cant.</th><th>Unidad</th><th>COD-LKW</th><th>Bs. C/U</th><th>Bs. Total</th><th class="no-print"></th></tr>
                    </thead>
                    <tbody>
                        <tr class="pf-calc-row">
                            <td class="pf-row-number">1</td><td><input value="Escaneo, borrado de fallas y configuración de mantenimiento"></td>
                            <td><input class="pf-number pf-qty" type="number" min="0" step="1" value="1"></td><td><input value="servicio"></td><td><input value="LKW"></td>
                            <td><input class="pf-number pf-unit" type="number" min="0" step="0.01" value="340"></td><td><output class="pf-number pf-total">0.00</output></td>
                            <td class="no-print"><button type="button" class="pf-remove" title="Quitar fila">×</button></td>
                        </tr>
                        <tr class="pf-calc-row">
                            <td class="pf-row-number">2</td><td><input value="Fabricado de gomas de puente tanque a tanque"></td>
                            <td><input class="pf-number pf-qty" type="number" min="0" step="1" value="2"></td><td><input value="servicio"></td><td><input value="N"></td>
                            <td><input class="pf-number pf-unit" type="number" min="0" step="0.01" value="119"></td><td><output class="pf-number pf-total">0.00</output></td>
                            <td class="no-print"><button type="button" class="pf-remove" title="Quitar fila">×</button></td>
                        </tr>
                    </tbody>
                    <tfoot><tr><td colspan="6">Importe de Servicio MOT-SNK Bs</td><td><output class="pf-section-total">0.00</output></td><td class="no-print"></td></tr></tfoot>
                </table>
                <button type="button" class="pf-add-row no-print">+ Añadir servicio externo</button>
            </section>

            <section class="pf-two-sections">
                <div class="pf-section" data-section="insumos">
                    <table class="pf-table pf-entry-table">
                        <thead><tr><th>Nº</th><th>Detalle Insumos y lavado-LKW</th><th>Cant.</th><th>Unidad</th><th>Bs. C/U</th><th>Bs. Total</th><th class="no-print"></th></tr></thead>
                        <tbody>
                            <tr class="pf-calc-row"><td class="pf-row-number">1</td><td><input value="Insumos"></td><td><input class="pf-number pf-qty" type="number" value="1.5" step="0.1"></td><td><input value="servicio"></td><td><input class="pf-number pf-unit" type="number" value="63.10" step="0.01"></td><td><output class="pf-number pf-total">0.00</output></td><td class="no-print"><button type="button" class="pf-remove">×</button></td></tr>
                            <tr class="pf-calc-row"><td class="pf-row-number">2</td><td><input value="Lavado de camión"></td><td><input class="pf-number pf-qty" type="number" value="1"></td><td><input value="servicio"></td><td><input class="pf-number pf-unit" type="number" value="100"></td><td><output class="pf-number pf-total">0.00</output></td><td class="no-print"><button type="button" class="pf-remove">×</button></td></tr>
                        </tbody>
                        <tfoot><tr><td colspan="5">Importe de Insumos y Lavado Bs</td><td><output class="pf-section-total">0.00</output></td><td class="no-print"></td></tr></tfoot>
                    </table>
                    <button type="button" class="pf-add-row no-print">+ Añadir insumo</button>
                </div>

                <div class="pf-section" data-section="lubricantes">
                    <table class="pf-table pf-entry-table">
                        <thead><tr><th>Nº</th><th>Detalle de lubricantes NK-LKW</th><th>Cant.</th><th>Unidad</th><th>Bs. C/U</th><th>Bs. Total</th><th class="no-print"></th></tr></thead>
                        <tbody>
                            <tr class="pf-calc-row"><td class="pf-row-number">1</td><td><input value="Aceite 15W40"></td><td><input class="pf-number pf-qty" type="number" value="4"></td><td><input value="litro"></td><td><input class="pf-number pf-unit" type="number" value="65"></td><td><output class="pf-number pf-total">0.00</output></td><td class="no-print"><button type="button" class="pf-remove">×</button></td></tr>
                        </tbody>
                        <tfoot><tr><td colspan="5">Importe de Lubricantes y NK Bs</td><td><output class="pf-section-total">0.00</output></td><td class="no-print"></td></tr></tfoot>
                    </table>
                    <button type="button" class="pf-add-row no-print">+ Añadir lubricante</button>
                </div>
            </section>

            <section class="pf-section pf-parts-section" data-section="repuestos">
                <div class="pf-internal-note no-print">
                    <b>Informacion interna de compras</b>
                    <span>Estado, cotizaciones y margen permanecen en la misma hoja, pero no aparecerán en la proforma del cliente.</span>
                </div>
                <table class="pf-table pf-entry-table pf-parts-table">
                    <colgroup>
                        <col class="pf-col-num"><col class="pf-col-part"><col class="pf-col-small"><col class="pf-col-code"><col class="pf-col-code">
                        <col class="pf-col-money"><col class="pf-col-money"><col class="pf-col-state"><col class="pf-col-money">
                        <col class="pf-col-money"><col class="pf-col-money"><col class="pf-col-action">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Nº</th><th>Detalle de Repuestos-VW</th><th>Cant.</th><th>Unidad</th><th>COD-LKW</th><th>Bs. C/U</th><th>Bs. Total</th>
                            <th class="pf-internal">Estado</th><th class="pf-internal">Hansa</th><th class="pf-internal">Covimor</th><th class="pf-internal">Margen</th><th class="no-print"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach([
                            ['Parachoque central o frontal (45 días)',1,'pz','H',16870,11736,9456,'Comprar'],
                            ['Tapa retrovisor externo derecho (45 días)',1,'pz','N',518,360,280,'Comprar'],
                            ['Barra larga de dirección y muñones (inmediato)',1,'pz','H',5653,3932.8,3932.8,'Cotizado'],
                            ['Stop trasero derecho (45 días)',1,'pz','N',946,658.4,658.4,'Comprado'],
                        ] as $i => $fila)
                        <tr class="pf-calc-row">
                            <td class="pf-row-number">{{ $i + 1 }}</td><td><input value="{{ $fila[0] }}"></td>
                            <td><input class="pf-number pf-qty" type="number" min="0" step="1" value="{{ $fila[1] }}"></td><td><input value="{{ $fila[2] }}"></td><td><input value="{{ $fila[3] }}"></td>
                            <td><input class="pf-number pf-unit" type="number" min="0" step="0.01" value="{{ $fila[4] }}"></td><td><output class="pf-number pf-total">0.00</output></td>
                            <td class="pf-internal"><select class="pf-state"><option @selected($fila[7] === 'Pendiente')>Pendiente</option><option @selected($fila[7] === 'Cotizado')>Cotizado</option><option @selected($fila[7] === 'Comprar')>Comprar</option><option @selected($fila[7] === 'Comprado')>Comprado</option><option>No aceptado</option></select></td>
                            <td class="pf-internal"><input class="pf-number pf-hansa" type="number" min="0" step="0.01" value="{{ $fila[5] }}"></td>
                            <td class="pf-internal"><input class="pf-number pf-covimor" type="number" min="0" step="0.01" value="{{ $fila[6] }}"></td>
                            <td class="pf-internal"><output class="pf-number pf-margin">0.00</output></td>
                            <td class="no-print"><button type="button" class="pf-remove">×</button></td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><td colspan="6">Importe de Repuestos Bs</td><td><output class="pf-section-total">0.00</output></td><td colspan="4" class="pf-internal pf-cost-summary">Costo seleccionado: <output id="costoRepuestos">0.00</output></td><td class="no-print"></td></tr></tfoot>
                </table>
                <button type="button" class="pf-add-row no-print">+ Añadir repuesto</button>
            </section>

            <section class="pf-summary">
                <div class="pf-grand-total"><span>IMPORTE TOTAL DEL SERVICIO</span><b>Bs.</b><output id="totalGeneral">0.00</output></div>
                <div class="pf-amount-words"><b>Son:</b><span>Importe calculado automáticamente en la versión funcional.</span></div>
                <div class="pf-profit-box no-print">
                    <span>Indicador interno de beneficio</span>
                    <strong id="indicadorBeneficio">0.00</strong>
                    <small id="beneficioEstado">Simulación para evaluar la experiencia visual</small>
                </div>
            </section>

            <footer class="pf-footer">
                <p class="pf-note">NOTA.- Importe total sujeto a variación, en función a servicios y repuestos extras a la proforma actual.</p>
                <p class="pf-payment">FORMA DE PAGO CONTRA - ENTREGA DE LA UNIDAD</p>
                <span class="pf-validity">VALIDEZ 10 DÍAS</span>
                <p>Cualquier consulta no dude en comunicarse con el Servicio Autorizado LKW Bolivia.</p>
                <b>{{ $sucActiva?->nombre ?? 'LKW Bolivia' }}</b>
            </footer>
        </article>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const sheet = document.getElementById('proformaSheet');
    const money = new Intl.NumberFormat('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function numberFrom(element) {
        const value = Number.parseFloat(element?.value ?? element?.textContent ?? '0');
        return Number.isFinite(value) ? value : 0;
    }

    function markChanged() {
        const state = document.getElementById('estadoDemo');
        state.classList.add('changed');
        state.lastChild.textContent = ' Cambios temporales';
    }

    function calculate() {
        let grandTotal = 0;
        let selectedPartsCost = 0;

        sheet.querySelectorAll('.pf-section[data-section]').forEach(function (section) {
            let sectionTotal = 0;
            section.querySelectorAll('tbody .pf-calc-row').forEach(function (row) {
                const quantity = numberFrom(row.querySelector('.pf-qty'));
                const unit = numberFrom(row.querySelector('.pf-unit'));
                const total = quantity * unit;
                row.querySelector('.pf-total').textContent = money.format(total);
                sectionTotal += total;

                if (section.dataset.section === 'repuestos') {
                    const hansa = numberFrom(row.querySelector('.pf-hansa'));
                    const covimor = numberFrom(row.querySelector('.pf-covimor'));
                    const validCosts = [hansa, covimor].filter(function (value) { return value > 0; });
                    const selectedCost = validCosts.length ? Math.min.apply(Math, validCosts) : 0;
                    selectedPartsCost += selectedCost * quantity;
                    const margin = selectedCost > 0 ? unit / selectedCost : 0;
                    const output = row.querySelector('.pf-margin');
                    output.textContent = margin ? margin.toFixed(2) : '—';
                    output.classList.toggle('low', margin > 0 && margin < 1.4);
                }
            });
            section.querySelector('.pf-section-total').textContent = money.format(sectionTotal);
            grandTotal += sectionTotal;
        });

        document.getElementById('totalGeneral').textContent = money.format(grandTotal);
        document.getElementById('costoRepuestos').textContent = money.format(selectedPartsCost);
        const indicator = selectedPartsCost > 0 ? grandTotal / selectedPartsCost : 0;
        const indicatorElement = document.getElementById('indicadorBeneficio');
        indicatorElement.textContent = indicator.toFixed(2);
        indicatorElement.classList.toggle('is-low', indicator > 0 && indicator < 2);
        document.getElementById('beneficioEstado').textContent =
            indicator >= 2 ? 'Referencia visual: por encima del mínimo 2,0' : 'Referencia visual: requiere revisión';
    }

    function renumber(section) {
        section.querySelectorAll('tbody .pf-row-number').forEach(function (cell, index) {
            cell.textContent = index + 1;
        });
    }

    sheet.addEventListener('input', function () {
        calculate();
        markChanged();
    });
    sheet.addEventListener('change', markChanged);
    sheet.addEventListener('click', function (event) {
        const remove = event.target.closest('.pf-remove');
        if (remove) {
            const section = remove.closest('.pf-section');
            if (section.querySelectorAll('tbody .pf-calc-row').length > 1) {
                remove.closest('tr').remove();
                renumber(section);
                calculate();
                markChanged();
            }
            return;
        }

        const add = event.target.closest('.pf-add-row');
        if (!add) return;
        const section = add.closest('.pf-section');
        const tbody = section.querySelector('tbody');
        const row = tbody.querySelector('.pf-calc-row:last-child').cloneNode(true);
        row.querySelectorAll('input').forEach(function (input) {
            if (input.classList.contains('pf-unit') && section.dataset.section === 'labor') return;
            input.value = '';
        });
        row.querySelectorAll('output').forEach(function (output) { output.textContent = '0.00'; });
        const select = row.querySelector('select');
        if (select) select.selectedIndex = 0;
        tbody.appendChild(row);
        renumber(section);
        row.querySelector('input')?.focus();
        calculate();
        markChanged();
    });

    calculate();
})();
</script>
@endpush
