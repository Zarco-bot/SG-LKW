# Campos de la Orden de Servicio

La OS toma la identidad y los trabajos de la proforma inicial aceptada. Después,
el jefe de taller completa únicamente la información operativa del expediente.

## Datos incorporados

| Grupo | Campos principales |
|---|---|
| Identificación | gestión, correlativo, número, sucursal, etapa, estado |
| Coordinación | forma de contacto, fecha/hora coordinada, recepción y entrega estimada |
| Cliente | nombre, contacto, empresa, NIT, celular, teléfono, dirección, correo y orden del cliente |
| Vehículo | marca/serie, modelo, año, motor, color, chasis, placa, km, horas, cilindrada, número interno y procedencia |
| Implemento | descripción, marca, modelo, año, color, número interno, procedencia y chasis |
| Recepción | llaves, combustible, inventario agrupado y observaciones |
| Taller | diagnóstico, recomendaciones, datos adicionales, jefe responsable y técnico asignado |
| Resultado | proforma final, total, costo interno, indicador, umbral y decisión gerencial cuando corresponda |
| Entrega opcional | fecha/hora real, km/horas de salida y conformidad del cliente |
| Control | versión de edición, quién preparó/cerró/anuló, fechas, motivo y versiones de cierre |

## Reglas

- Nombre/empresa/NIT del cliente y la identidad firmada de vehículo/implemento
  quedan bloqueados tras la aceptación de la Parte 1.
- Los campos de recepción y taller se editan solo con la OS abierta o en
  mantenimiento.
- Los importes del cliente se consolidan desde la última proforma acumulativa
  aceptada.
- El costo interno y el indicador nunca aparecen en el documento del cliente.
- El documento final muestra únicamente los campos opcionales que tengan valor.

## Definiciones todavía abiertas

Antes de llamar “definitivo” al formato de producción, LKW debe confirmar:

1. inventario resumido en 20 grupos o detalle exacto por pieza/lado;
2. si Parte 3 incluye entrega física y conformidad o termina lista para facturar;
3. firma/nombre de jefe de taller y técnico en el documento;
4. campos históricos de garantía, retrabajo, gastos, posición VW y código SAP;
5. fórmula y comparación exacta del indicador de beneficio.

Estas decisiones no bloquean las pruebas del recorrido, pero sí la aprobación
del documento definitivo por parte del cliente.
