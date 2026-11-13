# SG-LKW · El alcance firmado frente a lo construido

> Diagnóstico histórico previo a la implementación del cronograma de octubre.
> Las brechas que enumera abajo motivaron los cambios posteriores. Para el
> estado actual y las evidencias, consultar `CRONOGRAMA_IMPLEMENTACION.md`.

Comparación del documento **«Alcance acordado SG-LKW — Fases 0 y 1»** (31/08/2026)
con el estado real del repositorio.

Cada punto cita el archivo donde se puede comprobar.

---

## Resumen

| Bloque | Estado |
|---|---|
| Fase 0 · Base del sistema | Cumplido |
| Fase 1 · Parte 1 · Contacto inicial | Cumplido, con **dos** desviaciones |
| Fase 1 · Parte 2 · Trabajo en taller | Cumplido |
| Fase 1 · Parte 3 · Finalización | **Incompleto**: falta el informe técnico completo |
| Condiciones generales · Valores base | **Incompleto**: faltan 3 de 5 valores |
| Página 3 · «En esta etapa solo» | **Falta** el Seguimiento UT diario |

Seis brechas reales. Tres son de fondo y bloquean la aceptación.

---

## Fase 0 · Base del sistema

| Punto del alcance | Estado | Dónde |
|---|---|---|
| Herramientas y forma de trabajo | Sí | Docker, Laravel, PostgreSQL |
| Base de datos preparada para crecer | Sí | 26 migraciones |
| Inicio de sesión, cambio y recuperación de contraseña | Sí | `Auth/` |
| Usuarios, niveles de acceso, roles y permisos | Sí | `RolSeeder`, `PermisoSeeder`, middleware `permiso:` |
| Espacios separados LPZ / CBB / SCZ | Sí | `RequiereSucursalActiva` |
| Vista nacional para usuarios autorizados | Parcial | El alcance mismo lo deja pendiente de definir |
| Registro de acciones importantes | Sí | `Auditoria` |
| Respaldos y recuperación | Sí | probado en base separada |
| Preparación para publicar, pruebas y documentación | Sí | falta la infraestructura, que el alcance **excluye** |

Nada que reclamar aquí. La infraestructura (servidor, dominio, correos,
almacenamiento) está en «No incluido», así que no es una brecha del desarrollo.

---

## Fase 1 · Parte 1 · Contacto inicial

| Punto del alcance | Estado |
|---|---|
| Jefe de taller hace el contacto por sus medios | Sí — `forma_contacto_cliente` |
| Abre la Orden de Servicio | Sí |
| Registra cliente, camión, implemento | Sí |
| Registra servicios técnicos, repuestos, lubricantes, servicios externos, insumos | Sí — 5 tipos de ítem |
| Registra **gastos de traslado** | **NO EXISTE** |
| Guarda los datos para reusarlos en nuevas OS | Sí — `Cliente`, `Vehiculo` |
| Crea la proforma y registra la aceptación | Sí — `ProformaAceptacion` |
| Anulación **bajo autorización del Gerente de Servicio** | **DESVIACIÓN** |
| La OS anulada conserva número y registro | Sí |

### Desviación 1 — Gastos de traslado

`ProformaItem::TIPOS` tiene cinco: `mano_obra`, `servicio_tercero`,
`insumo_lavado`, `lubricante`, `repuesto`. El alcance los nombra en dos sitios
(Parte 1 y Parte 2) y además lo incluye en la lista de factores de reventa.
No hay tabla, ni tipo, ni sección en la proforma.

### Desviación 2 — Quién anula la OS

El alcance dice **Gerente de Servicio**. En el sistema el permiso
`ordenes_servicio.anular` lo tienen `superadmin` y `gerente_general`; el rol
`gerente_servicios` **no** puede anular. Es un cambio de una línea en
`RolSeeder`, pero hay que decidirlo con LKW: no es lo mismo que la anulación
dependa de Gerencia General o de Gerencia de Servicio.

---

## Fase 1 · Parte 2 · Trabajo dentro del taller

| Punto del alcance | Estado |
|---|---|
| Actualiza mano de obra, repuestos, lubricantes, insumos, servicios externos | Sí |
| Gastos de desplazamiento | **NO EXISTE** (mismo punto de arriba) |
| Ítems adicionales → nueva proforma que suma a lo autorizado | Sí — ampliación acumulativa |
| El cliente acepta o rechaza los ítems nuevos | Sí |
| Lo aceptado pasa a formar parte de la OS | Sí — sincronización al aceptar |

Esta parte está completa salvo el traslado.

---

## Fase 1 · Parte 3 · Finalización

| Punto del alcance | Estado |
|---|---|
| Rentabilidad calculada de forma dinámica y permanente | Sí — `indicador_beneficio` |
| Solo interna de LKW | Sí — `.pf-internal` oculto en vista de cliente e impresión |
| Al cerrar, versión final protegida | Sí — snapshot con hash SHA-256 |
| **Informe técnico** completo | **INCOMPLETO** |

### Brecha — El informe técnico

El alcance pide seis apartados. Existen dos:

| Apartado del alcance | En el sistema |
|---|---|
| Antecedentes | **falta** |
| Diagnóstico | `diagnostico_actual` |
| Acciones | **falta** |
| Conclusiones | **falta** |
| Recomendaciones | `recomendaciones` |
| Repuestos usados / entregados | **falta como bloque del informe** |

Los repuestos existen como ítems de la proforma, pero el informe técnico que
firma el jefe de taller es un documento distinto: dice qué se usó realmente,
que no siempre coincide con lo proformado.

---

## Condiciones generales

| Condición | Estado |
|---|---|
| Formato familiar, similar al papel actual | Sí — hoja de OS y proforma replican el formulario |
| Las proformas conservan los valores con que se crearon | Sí — snapshot por proforma |
| La vista del cliente solo muestra trabajos, precios y totales | Sí |
| Costos internos e indicador son exclusivos de LKW | Sí |
| El proceso operativo lo lleva el jefe de taller | Sí |
| Data, historial, permisos por sucursal, registro de acciones | Sí |
| **Valores base estratégicos del negocio** | **INCOMPLETO — 2 de 5** |

### Brecha — Los valores base estratégicos

Es la brecha más importante, porque el alcance la señala como competencia
exclusiva de Gerencia General y le dedica un párrafo entero en mayúsculas.

Hoy `ParametroProforma` solo tiene dos columnas: `costo_por_ut` y
`umbral_beneficio`.

| Valor que pide el alcance | Estado |
|---|---|
| Valor de la UT | Existe, **pero en Bs.**, y el alcance lo pide en **Usd/UT** |
| Valor del tipo de cambio (Bs./Usd) | **NO EXISTE** |
| Factor de reventa en repuestos, lubricantes, insumos, servicios terceros y traslados | **NO EXISTE** |
| Rentabilidad de la OS | Existe — `umbral_beneficio` |
| Metas y objetivos del sistema | **NO EXISTE** |

El acceso sí está bien resuelto: solo `gerente_general` y `superadmin` entran a
`parametros-proforma`, que es el «campo de acceso destinado solo a la gerencia
general» que pide el documento.

**Lo que esto implica.** El sistema hoy es enteramente en bolivianos. El alcance
describe otro modelo: la UT se fija en dólares, existe un tipo de cambio que la
convierte, y el precio de venta de repuestos, lubricantes, insumos, servicios de
terceros y traslados **se deriva del costo aplicando un factor**. Hoy el precio
de venta y el costo se teclean por separado en cada ítem, sin relación entre
ellos. Cambiar esto no es añadir campos: cambia cómo se calcula cada línea de
cada proforma.

---

## Página 3 · «En esta etapa solo»

| Punto | Estado |
|---|---|
| Proforma en el sistema e impresión en papel | Sí |
| Orden de Servicio en el sistema e impresión en papel | Sí |
| **Registro de «Seguimiento UT diario»** | **NO EXISTE** |

### Brecha — Seguimiento UT diario

No hay tabla, pantalla, ni referencia en el código. El documento lo pone como
uno de los tres entregables de esta etapa, al mismo nivel que la proforma y la
OS, así que no es opcional. Falta acordar con LKW qué registra exactamente:
UT vendidas por técnico y por día, UT disponibles frente a UT ocupadas, o el
avance diario de cada OS. Son tres cosas distintas.

---

## Construido fuera del alcance

Conviene tenerlo identificado, porque el documento cierra diciendo que toda
función nueva «deberá definirse y cotizarse por separado».

| Función | Situación |
|---|---|
| Diagrama del camión con marcado de daños | Defendible dentro de «formato familiar»: el dibujo está en el formulario impreso de LKW |
| Fotografías del estado del vehículo, con miniaturas | **Añadido**. No figura en el alcance |
| Desbloqueo de ítems aprobados con permiso de Gerencia | **Añadido**. Resuelve un problema real, pero no está escrito |
| Bloques operativos de la OS (preventivo, lubricación, lavado, correctivo) | Dentro de «formato familiar» |

Las fotografías y el desbloqueo conviene incorporarlos al acta como ampliación
aceptada, o retirarlos. Dejarlos sin registrar juega en contra en las dos
direcciones: no se cobran y, si algo falla, se reclaman.

---

## Problemas del propio documento

Antes de firmarlo:

1. **Página 1 dice literalmente «COLOCAR EL OBJETIVO»** — el objetivo del
   proyecto quedó sin redactar.
2. **Los dos bloques de firma están vacíos** — no hay nombre, cargo ni fecha
   de ninguna de las partes.
3. **No hay fechas ni plazos** en ninguna de las dos fases.
4. **No hay criterio de aceptación**: no dice qué tiene que ocurrir para dar
   una fase por recibida.
5. La aceptación remota del cliente se responde con «A LA LARGA EN OTRAS
   ETAPAS» — es decir, **queda fuera de la Fase 1**. Conviene escribirlo así de
   claro, porque hoy el sistema registra la aceptación con el jefe de taller
   como testigo y esa es la única forma prevista.

---

## Qué hacer, por orden

**Bloquean la aceptación de la Fase 1:**

1. Valores base estratégicos completos: tipo de cambio, UT en dólares, factores
   de reventa y metas. Antes de programar hay que fijar con LKW cómo se aplica
   el factor —si el precio de venta se calcula o solo se sugiere y el jefe de
   taller puede corregirlo— porque de eso depende si las proformas anteriores
   siguen siendo válidas.
2. Seguimiento UT diario, una vez LKW diga qué mide.
3. Informe técnico con los seis apartados.

**Menores, cerrables en una tarde:**

4. Gastos de traslado como sexto tipo de ítem.
5. Pasar la anulación de OS a `gerente_servicios`, si LKW lo confirma.

**Administrativo:**

6. Registrar fotografías y desbloqueo como ampliación, o retirarlos.
7. Completar objetivo, firmas, fechas y criterio de aceptación del documento.

---

## Lo que hay que preguntarle a LKW

1. El factor de reventa, ¿fija el precio o solo lo sugiere?
2. ¿Todos los precios pasan a dólares con conversión, o la UT es lo único en
   dólares y el resto sigue en bolivianos?
3. ¿Qué mide exactamente el Seguimiento UT diario?
4. ¿La anulación de la OS la autoriza Gerencia de Servicio o Gerencia General?
5. ¿Qué son las «metas y objetivos del sistema» que administra Gerencia General?
6. ¿Se cobran las fotografías del vehículo como ampliación?
