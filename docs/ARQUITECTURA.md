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
