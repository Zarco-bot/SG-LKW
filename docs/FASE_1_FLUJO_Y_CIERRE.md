# Fase 1 — Flujo de proformas y Orden de Servicio

## Alcance desarrollado

La Fase 1 sigue un expediente único por cliente y vehículo. No incluye almacén,
compra de repuestos, cobro, factura fiscal ni diseño visual definitivo.

### Parte 1 — Acuerdo inicial

1. El jefe de taller crea la primera proforma.
2. Puede recuperar datos de un cliente y vehículo ya registrados.
3. Edita trabajos, servicios, repuestos y valores mientras sea borrador.
4. Registra la aceptación del cliente.
5. La proforma aceptada queda como base firmada del expediente.
6. El sistema abre la Orden de Servicio con los datos aprobados.

No se crea una OS sin una proforma inicial aceptada.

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

Los técnicos no tienen acceso operativo en este alcance; el responsable del
registro es el jefe de taller.

### Parte 3 — Preparación y cierre

1. El jefe de taller pasa la OS a “lista para cierre”.
2. El sistema exige diagnóstico real, responsable, datos obligatorios, ausencia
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
- diagnóstico y trabajos consolidados;
- importes aceptados y total;
- inventario y datos de recepción/entrega;
- responsables y conformidad.

El documento entregable no muestra costos internos, indicador de beneficio ni la
justificación de una excepción. Cada versión guarda un snapshot JSON y un hash
SHA-256; el hash se verifica al abrirla y una alteración produce error.

## Estados principales

```text
Proforma inicial en borrador
  → aceptada
  → OS abierta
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
