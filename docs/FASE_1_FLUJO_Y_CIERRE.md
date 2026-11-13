# Fase 1 — Flujo de proformas y Orden de Servicio

## Alcance desarrollado

La Fase 1 sigue un expediente único por cliente y vehículo. No incluye almacén,
compra de repuestos, cobro, factura fiscal ni diseño visual definitivo.

### Parte 1 — Acuerdo inicial

1. El jefe de taller inicia una atención y guarda la primera proforma. En la
   misma operación se abre la OS en etapa 1, con el cliente y vehículo vinculados.
2. Puede recuperar datos de un cliente y vehículo ya registrados.
3. Edita trabajos, servicios, repuestos y valores mientras sea borrador.
4. Registra la aceptación del cliente.
5. La proforma aceptada queda como base firmada del expediente.
6. La OS ya abierta conserva la proforma inicial y los datos acordados.

Abrir el expediente no autoriza el mantenimiento. El paso a la Parte 2 exige
una proforma inicial aceptada. La fecha de recepción real puede quedar vacía
hasta el ingreso del vehículo.

Si el cliente rechaza el servicio se registra el rechazo y se conserva el
expediente. La anulación de la OS requiere un perfil autorizado de Gerencia
de Servicios. Rechazar algunos trabajos de una ampliación no anula la OS.

### Parte 2 — Trabajo dentro del taller

1. El jefe de taller inicia explícitamente el mantenimiento.
2. La OS se completa progresivamente con diagnóstico, recepción, responsables y
   datos operativos.
3. Si aparecen trabajos adicionales se crea una ampliación acumulativa.
4. La nueva proforma muestra lo aprobado anteriormente y lo nuevo.
5. Cada ítem nuevo se acepta o rechaza; no puede cerrarse con decisiones
   pendientes.
6. La última ampliación aceptada reemplaza a la revisión anterior como total
   vigente; los importes heredados no se suman dos veces.
7. El jefe registra las UT realizadas por técnico, fecha y OS. El técnico no
   necesita una cuenta de acceso. El registro puede corregirse mientras la OS
   esté abierta o en mantenimiento y queda incluido en cada cierre histórico.

Los técnicos no tienen acceso operativo en este alcance; el responsable del
registro es el jefe de taller.

### Parte 3 — Preparación y cierre

1. El jefe de taller pasa la OS a “lista para cierre”.
2. El sistema exige informe técnico con antecedentes, diagnóstico, acciones,
   conclusiones, recomendaciones y repuestos usados o entregados, además de
   responsable, datos obligatorios, ausencia
   de proformas activas y decisiones pendientes.
3. Se registra el costo interno y se calcula provisionalmente el indicador de
   beneficio.
4. Si el indicador no alcanza el umbral, el jefe solicita una excepción y un
   usuario con permiso gerencial distinto debe aprobarla o rechazarla.
5. Al cerrar, el sistema crea una versión inmutable del resultado final.
6. Si se reabre la OS, la versión cerrada anterior se conserva; el nuevo cierre
   genera una versión siguiente.

## Edición y protección de datos

- La OS usa control de versión para detectar ediciones concurrentes.
- La identidad firmada en la Parte 1 —cliente, empresa, NIT y vehículo/implemento—
  no se cambia desde la edición ordinaria de la OS.
- Se pueden editar datos operativos: contacto, recepción, diagnóstico,
  kilometraje/horas, inventario, responsables y datos de entrega cuando apliquen.
- Los cambios de estado y decisiones económicas quedan en auditoría.
- El jefe de taller no puede aprobar su propia excepción de rentabilidad.
- Los datos se filtran por sucursal y los permisos se validan en el servidor.

## Resultado final

El cierre genera un documento de OS listo para el paso posterior de facturación.
Incluye, cuando existen:

- identificación de OS, sucursal y fechas;
- cliente, contacto, pedido y vehículo/implemento;
- los seis apartados del informe técnico y trabajos consolidados;
- importes aceptados y total;
- inventario y datos de recepción/entrega;
- responsables y conformidad.

El documento entregable no muestra costos internos, indicador de beneficio ni la
justificación de una excepción. Cada versión guarda un snapshot JSON y un hash
SHA-256; el hash se verifica al abrirla y una alteración produce error.

## Estados principales

```text
OS abierta (etapa 1) y proforma inicial en borrador
  → aceptada
  → mantenimiento
  → lista para cierre
  → cerrada / lista para facturación
```

Una OS puede volver de “lista para cierre” o “cerrada” a mantenimiento según
permisos. Reabrir invalida aprobaciones anteriores y limpia una conformidad o
entrega que ya no corresponda.

## Decisiones que LKW debe confirmar

La fórmula de rentabilidad, la comparación exacta con 2,00, el detalle final del
inventario y el alcance físico de la Parte 3 siguen pendientes. Están
centralizados en `DECISIONES_PENDIENTES_LKW.md`. El cierre económico no debe
habilitarse en producción antes de aprobar esas reglas.

## Parámetros económicos y traslados

Gerencia General administra la UT en USD, el tipo de cambio Bs./USD, el umbral
de beneficio, los factores de reventa por categoría y las metas/objetivos.
Con ambos valores configurados, C/UT en Bs. se calcula en el servidor como
UT en USD × tipo de cambio. Se conserva la tarifa anterior en Bs. hasta que
Gerencia configure la conversión.

Los factores sugieren costo × factor. El jefe de taller decide aplicar la
sugerencia y puede modificar el precio antes de aprobarlo. Hay costos y
factores para repuestos, lubricantes, insumos, terceros y traslados. Cada
proforma guarda los parámetros con los que se creó. Las líneas aprobadas de
revisiones anteriores conservan sus importes al crear una ampliación.

La proforma incluye una sección de gastos de traslado, integrada en sus
totales, decisiones e impresión. No incluye logística ni compras de almacén.
