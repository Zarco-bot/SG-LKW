# Sistema de Gestión LKW Bolivia — SG-LKW

Aplicación web segura y multi-sucursal para LKW Bolivia (La Paz, Cochabamba y
Santa Cruz).

La base de la **Fase 0** incluye arquitectura, autenticación, selección
obligatoria de sucursal, aislamiento de datos, roles y permisos, auditoría,
importación por lotes, Docker, pruebas y documentación. El avance funcional de
la **Fase 1** incorpora el recorrido de proformas y órdenes de servicio:
apertura de OS con la proforma inicial, aceptación, mantenimiento, ampliaciones acumulativas,
edición de la OS, preparación del cierre, control del indicador de beneficio y
documento final versionado listo para facturación. Los usuarios reales, el
diseño visual definitivo y la publicación en servicios contratados siguen
pendientes de validación de LKW.

## Tecnologías

| Capa | Tecnología |
|---|---|
| Backend | PHP 8.3 · Laravel 12 (monolito modular, MVC) |
| Base de datos | PostgreSQL 16 (producción/dev) · SQLite en memoria (pruebas) |
| Interfaz | Blade + sistema visual propio (`public/css/lkw.css`, sin CDN) |
| Autenticación | Sesiones + CSRF + cookies HttpOnly/SameSite |
| Contenedores | Docker Compose — app + PostgreSQL + Mailpit + worker + scheduler |
| Pruebas | PHPUnit · Laravel Pint |

Justificación del stack: `docs/HERRAMIENTAS.md` · Arquitectura: `docs/ARQUITECTURA.md`.

## Requisitos

- Docker Desktop (recomendado), **o** PHP 8.3 + Composer 2 + PostgreSQL 16.
- Extensiones PHP: `pdo_pgsql`, `pdo_sqlite`, `mbstring`, `dom`, `openssl`,
  `tokenizer`, `intl`, `bcmath`, `zip`, `gd`, `exif`.

## Iniciar o actualizar la instalación existente

```powershell
cd C:\Users\Zzzar\Documents\SG-LKW
docker compose up -d
docker compose exec app php artisan migrate
docker compose exec app php artisan optimize:clear
```

Abre `http://localhost:8080`. Si cambió el Dockerfile, construye antes con
`docker compose build app` y levanta con `docker compose up -d`.
**No** copies otro `.env`, generes otra APP_KEY ni ejecutes `migrate:fresh` o
seeders para actualizar una instalación que ya tiene usuarios y documentos.

## Levantar el proyecto desde cero (con Docker, recomendado)

```bash
# 1. Variables de entorno. El .env.example trae una contrasena SOLO para
#    desarrollo local (DB_PASSWORD=sg_lkw_local_dev), la MISMA que usa el
#    contenedor de PostgreSQL. No es apta para produccion.
cp .env.example .env

# 2. Construir y levantar contenedores
docker compose up -d --build

# 3. Dependencias (incluye las de desarrollo, para poder correr pruebas)
docker compose exec app composer install

# 4. Clave de la aplicacion (ANTES de cualquier cacheo de configuracion)
docker compose exec app php artisan key:generate

# 5. Migraciones + datos iniciales (solo al crear la base local)
docker compose exec app php artisan migrate --seed

# 6. Limpiar caches para que se lea el .env actual (clave y credenciales)
docker compose exec app php artisan optimize:clear

# 7. Pruebas (suite AISLADA; ver la nota mas abajo)
docker compose exec \
  -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: \
  -e SESSION_DRIVER=array -e CACHE_STORE=array \
  app vendor/bin/phpunit
```

> **PowerShell (Windows):** los comandos `docker compose ...` son idénticos. Solo
> cambia la copia del archivo: usa `Copy-Item .env.example .env` en lugar de `cp`.
> Cada comando va en una sola línea (sin continuaciones).

> **`.env` ya incluido:** este proyecto trae un `.env` local listo para
> desarrollo (fuera de Git, con `APP_KEY` y la contraseña local). Si partes de
> cero en otra máquina, haz el paso 1 y el paso 4.

- Aplicación: **http://localhost:8080**
- Correos de prueba (Mailpit): **http://localhost:8025**
- Salud: **http://localhost:8080/health**
- Disponibilidad de aplicación y BD: **http://localhost:8080/health/ready**
- Actividad del worker: **http://localhost:8080/health/worker**
- PostgreSQL en el host: puerto **5433** (dentro de Docker, `db:5432`).
- **Worker de colas** (`sg-lkw-worker`): procesa los jobs en segundo plano.
- **Scheduler** (`sg-lkw-scheduler`): programa el latido del worker y las tareas
  periódicas. Ambos deben aparecer `Up` en `docker compose ps`.

El nombre de proyecto Docker es **`sg-lkw`** (contenedores `sg-lkw-*`, volumen
`sg-lkw_pgdata`): no choca con proyectos anteriores. El orden importa: `key:generate`
va **antes** de cualquier `config:cache`; en desarrollo el contenedor no cachea la
configuración (lee el `.env` en cada arranque).

## Levantar sin Docker

```bash
composer install
cp .env.example .env
# editar .env: DB_HOST=127.0.0.1, DB_PORT=5433 (o tu PostgreSQL), DB_DATABASE=sg_lkw
php artisan key:generate
php artisan migrate --seed
php artisan serve            # http://localhost:8000
```

## Comandos de base de datos

```bash
php artisan migrate                 # actualizar una instalación existente
php artisan migrate:fresh --seed    # primera instalación local (borra todo; solo dev)
php artisan lkw:bootstrap-inicial --confirm=INICIALIZAR
                                     # primera instalación de producción, base vacía
```

Datos iniciales: 3 sucursales (**La Paz, Cochabamba, Santa Cruz**), 13 roles
provisionales, permisos de plataforma/Fase 1, parámetros globales de proforma y
**una** cuenta de administración.

## Usuarios iniciales de prueba

El sistema siembra **solo la cuenta de administración**; el resto de usuarios se
crean desde la administración (el registro público está deshabilitado).

- **Administrador:** `admin@lkw.local` (o el `SEED_ADMIN_EMAIL` que definas).
  - En **desarrollo**, si no fijas `SEED_ADMIN_PASSWORD`, el seeder genera una
    contraseña aleatoria y la muestra **una sola vez en la consola** del comando
    `migrate --seed`. Se exige cambiarla al entrar.
  - En **staging/producción** `SEED_ADMIN_EMAIL` y `SEED_ADMIN_PASSWORD` son
    obligatorias; si faltan, el seeder se detiene. No hay contraseñas por defecto.

Para probar roles y aislamiento entre sucursales, entra como administrador y crea
usuarios con los roles provisionales (`docs/USUARIOS_ROLES_PERMISOS.md`),
asignándoles distintas sucursales.

## Flujo de acceso

```
Login  →  Seleccionar sucursal  →  "Mi trabajo de hoy"  →  módulos filtrados
```

La sucursal activa se guarda en la sesión del servidor y filtra todo lo visible.
Los permisos se verifican **en el servidor**; ocultar botones es solo cosmético.
Los errores 403 llevan a un destino válido según el estado (sin bucles).

## Pruebas y calidad

La suite usa **SQLite en memoria** y una sesión/caché de tipo `array`. El
contenedor corre con `APP_ENV=local`, así que **no** asumas que
`php artisan test` toma el entorno de pruebas por sí solo: ejecútala **aislada**,
forzando el entorno de test (así queda garantizado que no toca la base de
desarrollo):

```bash
# Dentro de Docker — suite AISLADA (recomendado)
docker compose exec \
  -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: \
  -e SESSION_DRIVER=array -e CACHE_STORE=array \
  app vendor/bin/phpunit

# Estilo de código y auditoría de dependencias
docker compose exec app vendor/bin/pint --test
docker compose exec app composer audit

# Suite contra PostgreSQL real (base EXCLUSIVA lkw_test; nunca sg_lkw)
docker compose exec db createdb -U lkw lkw_test           # una vez (ignora si ya existe)
docker compose exec -e APP_ENV=testing -e DB_DATABASE=lkw_test \
  app vendor/bin/phpunit -c phpunit.pgsql.xml
```

`phpunit.xml` ya fija esas variables con `force="true"`; pasarlas de forma
explícita evita cualquier duda cuando el contenedor arranca en `APP_ENV=local`.
`phpunit.pgsql.xml` hereda host, usuario y contraseña del contenedor. El comando
pasa **explícitamente** `DB_DATABASE=lkw_test`, porque Docker puede conservar el
valor original por encima del XML. Como segunda barrera, `Tests\TestCase` aborta
antes de consultar si un proceso `testing` apunta a una base sin `test` en el
nombre.

Para la implementación del cronograma de octubre, consultar
`docs/CRONOGRAMA_IMPLEMENTACION.md` y `docs/EVIDENCIAS_TECNICAS_2026-10-20.md`.
Los resultados siguientes son históricos.

Resultado verificado el **28/07/2026** después de los cambios de esa entrega:

- SQLite en memoria: **111 pruebas, 639 aserciones, 0 fallos**.
- PostgreSQL 16 sobre la base exclusiva `lkw_test`: **111 pruebas,
  639 aserciones, 0 fallos**.
- Laravel Pint: **119 archivos, sin observaciones**.
- `composer validate --strict`: configuración válida.

Las suites deben ejecutarse de manera secuencial porque ambas usan el mismo
almacenamiento temporal del contenedor para las pruebas de importación. Evidencia
y comandos: `docs/EVIDENCIAS_TECNICAS_2026-07-28.md`.

## Escalabilidad y producción

La base está preparada para crecer sin reconstruirse: sesiones, caché y colas
pueden pasar de base de datos a Redis; la importación lee archivos por bloques;
los listados están paginados e indexados; y `/health/ready` comprueba aplicación
y base de datos. La configuración inicial de producción usa **una** app y **un**
worker con volumen privado compartido en un solo host. Para escalar a varios
hosts primero se instala y configura un adaptador S3 compatible. La configuración
separada `docker-compose.prod.yml` exige imagen inmutable y migraciones
controladas. Ruta de crecimiento, indicadores y qué no hacer:
`docs/ESCALABILIDAD.md`.

## Documentación (`docs/`)

Arquitectura, herramientas, base de datos, usuarios/roles/permisos, sucursales,
seguridad, importación, respaldo/restauración, despliegue, flujo de Fase 1,
monitoreo, pruebas, decisiones pendientes y estado de entrega.

## Repositorio Git

Repositorio propio e independiente. La rama de trabajo actual es
`codex/fase1-cierre`; no existe remoto externo configurado. Ver `docs/GIT.md`.

## Reproducibilidad

`vendor/` no se versiona: se reproduce con `composer install` desde
`composer.lock` (versiones exactas). No se requieren pasos manuales fuera de este
README.
