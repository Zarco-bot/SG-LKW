# Escalabilidad — SG-LKW (Fase 0)

Objetivo: que SG-LKW pueda crecer en usuarios, sucursales, registros, archivos y
procesos **sin reconstruir el sistema**, manteniéndolo simple para un solo
desarrollador. No se sobredimensiona ahora: se elimina el estado local
innecesario y se documenta la ruta de crecimiento.

## Qué YA es escalable (base implementada)

- **Aplicación sin estado local por diseño.** Sesiones, caché y colas usan el
  driver `database` (configurable por entorno); no dependen de archivos locales
  de una instancia. El código no llama a un driver concreto: todo pasa por
  configuración (`SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION`).
- **Colas en segundo plano** con un worker separado. El código usa la fachada de
  colas, no el driver directamente: cambiar a Redis es cuestión de configuración.
- **Importación por archivo con payload pequeño.** El job lleva solo el ID del
  lote; el archivo se lee desde `Storage` **por bloques** (memoria acotada), es
  reanudable e idempotente. Escala a archivos grandes sin llenar la tabla `jobs`.
- **Archivos por `Storage`**, no en PostgreSQL. En desarrollo y en el primer
  despliegue, disco local privado compartido en un solo host. Para usar
  S3/compatible se instala su adaptador Laravel, se configura y se prueba antes
  de cambiar las variables.
- **Listados paginados** en el servidor (usuarios, auditoría), con índices para
  las consultas reales.
- **Aislamiento por sucursal** en el servidor: el crecimiento por sucursales no
  cambia la arquitectura.
- **Salud para balanceadores**: `/health` (liveness) y `/health/ready`
  (readiness: comprueba la base de datos).

## Qué funciona SOLO para la etapa inicial

- **`database` para sesiones/caché/colas.** Correcto para una app + un worker.
  Con más instancias y trabajos conviene **Redis/Valkey** (menor latencia y
  contención que la tabla `jobs`).
- **Disco local privado** para archivos e importaciones. Sirve en una sola
  instancia; con varias instancias, los archivos permanentes deben ir a **S3**.
- **Una instancia de app y un worker.** Suficiente al inicio; el diseño permite
  añadir réplicas sin cambiar código.
- **Sin réplicas de lectura ni particiones.** No hay volumen que las justifique
  todavía.

## Qué cambiar cuando aumente el uso

1. Mover **sesiones, caché y colas a Redis/Valkey** (`SESSION_DRIVER=redis`,
   `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`). No requiere cambios de código.
2. Instalar el adaptador S3 de Laravel, probar lectura/escritura y recién entonces
   poner los **archivos en S3** (`FILESYSTEM_DISK=s3`,
   `IMPORTACION_DISCO=s3`).
3. Levantar **varias instancias de app** detrás de un balanceador y **varios
   workers** (ver `docker-compose.prod.yml` y `DESPLIEGUE.md`).
4. Añadir un **pool de conexiones** a PostgreSQL (PgBouncer) cuando las
   conexiones concurrentes crezcan.
5. Añadir **réplicas de lectura** para reportes pesados y, solo si el volumen lo
   exige, **particionar/archivar** tablas históricas (auditoría, importaciones).
6. Separar **workers por tipo de cola** (p. ej. `importaciones` aparte de
   `notificaciones`) para que un lote grande no bloquee tareas rápidas.

## Ruta de crecimiento por niveles

**Nivel inicial** — 1 app · 1 worker · PostgreSQL administrado · volumen privado
compartido en un host · sesiones y colas en `database`.

**Nivel medio** — 2+ apps tras balanceador · Redis/Valkey (sesiones, caché,
colas) · varios workers · pool de conexiones PostgreSQL · más RAM/almacenamiento.

**Nivel alto** — PostgreSQL con standby (alta disponibilidad) · réplicas de
lectura para reportes · partición/archivado de históricos · workers separados
por tipo de cola · CDN para estáticos/archivos públicos · monitoreo y alertas
avanzadas.

## Indicadores que obligan a escalar (vigilar)

- **CPU o RAM** sostenidas por encima de ~70–80%.
- **Almacenamiento** de la base por encima de ~70–80%.
- **Latencia p95** elevada de forma sostenida (p. ej. > 800 ms en el panel).
- **Cola acumulada**: trabajos pendientes que no se drenan (`queue:monitor`).
- **Consultas lentas** recurrentes (log de consultas lentas de PostgreSQL).
- **Demasiadas conexiones** a PostgreSQL (cerca del máximo configurado).
- **Crecimiento acelerado** de `auditoria` o de históricos.
- **Aumento de la tasa de errores** (5xx, trabajos fallidos en `failed_jobs`).

## Qué NO hacer

- No guardar binarios (fotos, PDFs) dentro de PostgreSQL: van a `Storage`/S3.
- No pasar miles de filas dentro del payload de un job: pasar IDs/rutas.
- No cargar listados completos en memoria: paginar, `chunk`, `cursor` o `lazy`.
- No introducir microservicios ni Kubernetes para este tamaño.
- No activar Redis, réplicas o particiones "por si acaso": solo cuando un
  indicador real lo justifique.
- No afirmar que soporta 200 usuarios hasta ejecutar la prueba de carga en
  staging (ver `PRUEBAS_FASE_0.md`).

## Separación entre PostgreSQL y almacenamiento de archivos

- **PostgreSQL** guarda datos estructurados y relaciones. Crece con los registros
  y se escala con más CPU/RAM, pool de conexiones, réplicas de lectura y, en su
  caso, particionado por fecha de los históricos.
- **Los archivos** (fotos, documentos) viven en **S3/compatible** vía `Storage`,
  que escala de forma independiente y barata. **S3 no es por sí mismo un respaldo
  histórico**: hay que versionar/respaldar los objetos según la política de
  retención (ver `BACKUP_Y_RESTAURACION.md`).

## Estado honesto

La base está **preparada** para crecer (estado local eliminado, importación por
archivo, `Storage`, salud/readiness, compose de producción). Lo que **no** está
probado a escala todavía: la corrida de 200 usuarios en staging y el
comportamiento con volúmenes reales de datos (que llegarán con el archivo de
LKW). Nada aquí se declara "probado a escala" sin esa evidencia.
