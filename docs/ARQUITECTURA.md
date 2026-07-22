# Arquitectura — Sistema de Gestion LKW (Fase 0)

## Estilo

Monolito **modular** sobre Laravel 11 (MVC + servicios + middleware). Cada area
de negocio futura sera un modulo (conjunto de controladores, rutas con permisos,
vistas y pruebas) que se apoya en la misma plataforma de acceso construida aqui.

## Diagrama de componentes

```mermaid
flowchart TD
    Nav[Navegador del personal LKW] -->|HTTPS + cookie de sesion| Web

    subgraph App[Aplicacion Laravel 11]
        Web[Rutas web + Blade]
        Api[API /api/v1 - integraciones futuras]
        MW[Middleware: auth, VerificarEstadoCuenta,\nRequiereSucursalActiva, VerificarPermiso]
        Gate[Gate dinamico modulo.accion]
        Ctrl[Controladores: Auth, Sucursal, Admin, Home]
        Svc[Servicios: RegistroAuditoria]
        Modelos[Eloquent: User, Rol, Permiso, Sucursal, Auditoria]
    end

    Web --> MW --> Ctrl --> Modelos
    Ctrl --> Gate
    Ctrl --> Svc --> Modelos
    Modelos -->|PDO pgsql| DB[(PostgreSQL)]
    Svc --> DB
    App --> Files[(Almacenamiento S3\nfotos - fase futura)]
    App --> Mail[SMTP - recuperacion]
    Monitor[/health/] --- App
```

## Flujo de una peticion autenticada

```mermaid
sequenceDiagram
    participant U as Usuario
    participant M as Middleware
    participant C as Controlador
    participant D as PostgreSQL
    U->>M: GET /admin/usuarios (cookie de sesion)
    M->>M: auth (sesion valida)
    M->>M: VerificarEstadoCuenta (activo, sin cambio pendiente)
    M->>M: RequiereSucursalActiva (sucursal en sesion, autorizada)
    M->>M: VerificarPermiso: usuarios.ver (si no -> 403 auditado)
    M->>C: continua
    C->>D: usuarios WHERE sucursal_id = sucursal_activa
    D-->>C: filas de la sucursal activa
    C-->>U: vista (menu segun permisos)
```

## Capas y responsabilidades

- **Interfaz (Blade + `public/css/lkw.css`):** vistas y sistema visual. El menu
  solo *oculta*; nunca es la unica proteccion.
- **Rutas (`routes/web.php`, `routes/api.php`):** declaran los middlewares de
  acceso por grupo. Nombres estables.
- **Middleware:** `auth`, `VerificarEstadoCuenta` (cuenta activa + cambio de
  contrasena), `RequiereSucursalActiva` (sucursal obligatoria), `VerificarPermiso`
  (permiso puntual en el servidor).
- **Autorizacion:** `Gate::before` resuelve `modulo.accion` contra los permisos
  del rol; superadmin pasa todo.
- **Controladores:** validan entrada, aplican reglas y delegan.
- **Servicios:** `RegistroAuditoria` es el punto unico de escritura de la bitacora.
- **Modelos (Eloquent):** entidades y relaciones; borrado logico; helpers de
  permiso y alcance en `User`.
- **Datos:** PostgreSQL (produccion/dev), SQLite en memoria (pruebas).

## Convenciones

- Nomenclatura en espanol para dominio (sucursales, roles, permisos, auditoria).
- Permisos `modulo.accion` (ej. `usuarios.crear`).
- Migraciones portables (sin SQL especifico de un motor); columnas tipo "enum"
  como `string` + validacion, para compatibilidad PostgreSQL/SQLite.
- Toda operacion sensible se audita; toda consulta operativa se limita por la
  sucursal activa.
- Un modulo nuevo = controladores + rutas con `permiso:` + entradas en
  `PermisoSeeder` + vistas con `@can(...)` + pruebas.

## Estructura de carpetas (resumen)

```
app/
  Http/Controllers/         Auth, Sucursal, Home, Perfil
  Http/Controllers/Admin/   Usuario, Rol, Sucursal, Auditoria
  Http/Middleware/          VerificarPermiso, VerificarEstadoCuenta, RequiereSucursalActiva
  Listeners/                AuditoriaEventosAuth
  Models/                   User, Rol, Permiso, Sucursal, Auditoria
  Providers/                App, Auth (Gate dinamico)
  Services/                 RegistroAuditoria
config/                     app, database, session, auth, hashing, lkw, ...
database/migrations|seeders
resources/views/            layouts, auth, sucursal, admin, errors, components
routes/                     web, api, console
docker/                     nginx, supervisord, opcache, entrypoint
scripts/                    respaldo/restauracion, k6
tests/Feature | tests/Unit
docs/                       esta documentacion
```

## Escalabilidad y estado (sin estado local)

El monolito está preparado para ejecutarse en **varias instancias** sin
reconstruirse. El estado NO vive en el disco de una instancia:

- **Sesiones, caché y colas** por configuración (`SESSION_DRIVER`, `CACHE_STORE`,
  `QUEUE_CONNECTION`): `database` al inicio, `redis` en el nivel medio. El código
  usa las fachadas, no un driver concreto.
- **Archivos** con `Storage` (disco local privado en dev; S3 en prod vía
  `FILESYSTEM_DISK`/`IMPORTACION_DISCO`). Ninguna instancia depende de archivos
  temporales de otra; los importadores leen/escriben por `Storage`.
- **Configuración y secretos** por variables de entorno.
- **Logs** a `stderr` en producción (`LOG_CHANNEL=stderr`) para el recolector.
- **Salud:** `/health` (liveness) y `/health/ready` (readiness: app + BD).

Ruta de crecimiento, indicadores y qué no hacer: `ESCALABILIDAD.md`. Producción
escalable: `docker-compose.prod.yml` y `DESPLIEGUE.md`.

## Almacenamiento de archivos: límites y reglas

Fotos, PDF y documentos **no** se guardan en PostgreSQL: van a `Storage`/S3. Toda
referencia a archivos usa `Storage` (nunca rutas físicas). Reglas a aplicar
cuando lleguen los módulos que suban archivos:

- **Tipos permitidos** y **tamaño máximo** validados en el servidor (p. ej.
  imágenes `jpg/png/webp`, documentos `pdf`; límite configurable por tipo).
- **Nombres seguros**: nombre generado (hash/uuid), sin datos del usuario ni
  rutas relativas; extensión validada por contenido, no solo por el nombre.
- **Visibilidad privada** por defecto; acceso mediante URLs temporales firmadas.
- **Eliminación controlada** vía `Storage::delete` cuando el registro dueño se
  borra (o política de retención).
- **S3/Spaces no es un respaldo por sí mismo**: hay que versionar/respaldar los
  objetos según la política (ver `BACKUP_Y_RESTAURACION.md`).
