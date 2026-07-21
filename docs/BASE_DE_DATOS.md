# Arquitectura de la base de datos

La base será grande cuando LKW entregue su archivo definitivo. La Fase 0 deja
una **arquitectura escalable** con la base técnica poblada y los cimientos para
grandes volúmenes; **no** inventa la estructura de los módulos futuros.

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

## Claves, relaciones y restricciones

- Todas las tablas usan clave primaria propia (`id`) salvo las técnicas de
  Laravel (`password_reset_tokens`, `cache`).
- Integridad referencial con claves foráneas; borrado de sucursal/usuario en
  importaciones con `nullOnDelete`; errores de importación con `cascadeOnDelete`.
- Unicidad de negocio: `sucursales.codigo`, `roles.slug`, `permisos.slug`,
  `users.email`, `lotes_importacion.hash_contenido` (anti-duplicados).
- Borrado lógico (`SoftDeletes`) en entidades administrables (usuarios, roles,
  sucursales) para no perder historia.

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
