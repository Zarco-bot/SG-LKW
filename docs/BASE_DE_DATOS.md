# Arquitectura de la base de datos

La base crecerá conforme LKW incorpore datos y módulos. La plataforma aplica
actualmente **22 migraciones** portables y ya contiene la primera estructura de
proformas y órdenes de servicio. Los apartados futuros no se inventan sin datos
reales de LKW.

## Tablas de la Fase 0

| Tabla | Propósito | Claves / relaciones | Índices |
|---|---|---|---|
| `sucursales` | LPZ, CBB, SCZ | PK `id`; `codigo` único | `codigo`, `activo` |
| `roles` | Perfiles configurables | PK `id`; `slug` único | `slug`, `activo` |
| `permisos` | Permisos `modulo.accion` | PK `id`; `slug` único | `slug` |
| `permiso_rol` | Roles ↔ permisos (N:M) | FK `rol_id`, `permiso_id`; único (`rol_id`,`permiso_id`) | ambas FK |
| `users` | Cuentas | PK `id`; `email` único; FK `rol_id`, `sucursal_id` | `email`, `activo` |
| `user_sucursal` | Sucursales adicionales por usuario (N:M) | FK `user_id`, `sucursal_id` | ambas FK |
| `password_reset_tokens` | Recuperación de contraseña | PK `email` | — |
| `sessions` | Sesiones en base (invalidación inmediata) | PK `id`; `user_id` | `user_id`, `last_activity` |
| `cache` / `cache_locks` | Caché y locks | PK `key` | — |
| `jobs` / `job_batches` / `failed_jobs` | Colas (importaciones y tareas en segundo plano) | PK `id` | `queue` |
| `auditoria` | Bitácora de solo lectura | FK `user_id`, `sucursal_id` | `user_id`, `accion`, `created_at` |
| `lotes_importacion` | Lotes de importación | PK `id`; `hash_contenido` **único**; FK `sucursal_id`,`user_id` | `tipo`, `estado`, (`tipo`,`estado`) |
| `errores_importacion` | Errores por fila | FK `lote_id` (cascade) | `lote_id` |

## Tablas del recorrido de la Fase 1

| Grupo | Propósito |
|---|---|
| `clientes`, `vehiculos`, `implementos` | Reutilizar datos del cliente y camión sin volver a escribirlos |
| `parametros_proforma` | Versionar UT, C/UT y umbral vigentes para proformas nuevas |
| `proformas`, `proforma_items` | Borradores, revisiones acumulativas e ítems aceptados/rechazados |
| `proforma_aceptaciones` | Evidencia de aceptación registrada para cada revisión |
| `ordenes_servicio` | Expediente editable, estado, diagnóstico, recepción, cierre y control de versión |
| `orden_servicio_aprobaciones_ratio` | Solicitud y decisión gerencial de una excepción económica |
| `orden_servicio_cierres` | Snapshot final versionado e inmutable con hash SHA-256 |

La última proforma acumulativa aceptada es la fuente del total vigente; no se
suman revisiones históricas. Los datos firmados de identidad quedan bloqueados
en la edición ordinaria de la OS.

## Claves, relaciones y restricciones

- Todas las tablas usan clave primaria propia (`id`) salvo las técnicas de
  Laravel (`password_reset_tokens`, `cache`).
- Integridad referencial con claves foráneas; borrado de sucursal/usuario en
  importaciones con `nullOnDelete`; errores de importación con `cascadeOnDelete`.
- Unicidad de negocio: `sucursales.codigo`, `roles.slug`, `permisos.slug`,
  `users.email`, `lotes_importacion.hash_contenido` (anti-duplicados).
- Borrado lógico (`SoftDeletes`) en entidades administrables (usuarios, roles,
  sucursales) para no perder historia.

## Índices por consultas reales

Se agregan índices solo cuando una consulta real los necesita (no especulativos):

| Índice | Tabla | Consulta que lo justifica |
|---|---|---|
| `users_sucursal_name_idx` (`sucursal_id`, `name`) | `users` | `UsuarioController@index`: `where('sucursal_id', activa)->orderBy('name')->paginate(15)` (lista de usuarios por sucursal, ordenada y paginada). En PostgreSQL las columnas FK no se indexan solas. |
| `auditoria`: `accion`, `resultado`, `modulo`, `sucursal_id`, `created_at` (ya existentes) | `auditoria` | `AuditoriaController@index` filtra por esas columnas y ordena por `created_at`. No se añaden índices nuevos: los actuales ya cubren esos filtros. |

## Convenciones OBLIGATORIAS para los módulos futuros

Reglas que todo módulo operativo (taller, proformas, almacén, caja...) debe
cumplir cuando se construya con el archivo real de LKW:

- **`sucursal_id`** en toda tabla operativa que pertenezca a una sucursal, con
  clave foránea y su índice; el filtrado por sucursal se hace en el servidor.
- **Índices para los filtros reales**, y **compuestos** cuando la consulta lo
  pida (p. ej. `sucursal_id + estado` o `sucursal_id + fecha`). No inventar
  índices sin una consulta que los use.
- **Claves foráneas e integridad** referencial en todas las relaciones.
- **Paginación obligatoria** en listados; nunca devolver colecciones completas.
- **Evitar N+1**: cargar relaciones con `with(...)` (eager loading).
- **No seleccionar columnas innecesarias** en listados grandes (`select` acotado).
- **Procesos masivos** con `chunk`, `cursor` o `lazy` (nunca `->get()` de todo).
- **Transacciones** en operaciones críticas de varios pasos.
- **`SoftDeletes` solo** cuando exista una razón de negocio (no por defecto).
- **Política de archivo/retención** para auditoría e históricos.
- **Partición por fecha solo** cuando el volumen real lo justifique (hoy no).
- **No guardar binarios** en PostgreSQL: fotos/PDF/documentos van a `Storage`/S3.

## Separación entre información operativa e histórica

- **Operativa:** filas vivas de cada módulo (llegarán en fases posteriores).
- **Histórica / de auditoría:** `auditoria` guarda quién hizo qué, con
  `datos_antes`/`datos_despues`, y es de **solo lectura** (no se edita ni borra
  desde la aplicación). Los lotes de importación quedan como registro histórico
  de cargas. Cuando el volumen lo exija, la estrategia prevista es particionar o
  archivar por rango de fecha (`created_at`) sin afectar la operación.

## Estrategia para grandes volúmenes

- **Nunca cargar listados completos en memoria.** Las pantallas usan paginación
  y filtros; las consultas se acotan por sucursal en el servidor.
- **Procesamiento por lotes** para importaciones (ver `IMPORTACION_DATOS.md`):
  las filas se trocean (`config('importacion.tamano_lote')`) y se procesan en
  segundo plano con colas.
- **Índices** en las columnas de filtro y búsqueda (arriba).
- **Trabajos en segundo plano** (`jobs`) para tareas pesadas, de modo que la
  interfaz responda rápido.

## Migración del archivo definitivo de LKW (cuando llegue)

1. Analizar el archivo: apartados, columnas, tipos, relaciones y calidad.
2. Diseñar las tablas de cada módulo (Fase 1+) a partir de ese análisis.
3. Escribir un **importador** por tipo de dato (implementa `ImportadorLote`) con
   sus reglas de validación.
4. Cargar en lotes idempotentes (hash), revisando `errores_importacion`.
5. Verificar integridad y conteos antes de dar por buena la carga.

Los detalles de campos conocidos hoy están en `DICCIONARIO_DATOS_INICIAL.md`.
Portabilidad: las migraciones funcionan en PostgreSQL (producción/desarrollo) y
SQLite (pruebas).
