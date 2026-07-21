# Diagnóstico inicial — traslado a SG-LKW

Resumen breve de lo que se reutilizó del proyecto anterior y lo que se corrigió
al mover el sistema a `C:\Users\Zzzar\Documents\SG-LKW` (carpeta independiente,
fuera de `lkw-app-v2`).

## Qué se reutilizó (estaba correcto)

La base técnica del proyecto anterior era sólida y se conservó:

- Laravel 11 con estructura MVC y esqueleto moderno (`bootstrap/app.php`).
- Autenticación (login, logout, recuperación y cambio de contraseña, bloqueo por
  intentos, invalidación de sesión al desactivar la cuenta).
- Roles y permisos dinámicos (`modulo.accion`) resueltos con `Gate::before`, y
  verificación **en el servidor** vía middleware `permiso:` en las rutas.
- Flujo obligatorio Login → Selección de sucursal → Panel, con filtrado por
  sucursal en el servidor y registro de accesos indebidos.
- Auditoría de solo lectura (quién, qué, cuándo, IP, antes/después).
- Migraciones portables (PostgreSQL y SQLite), seeders idempotentes de las 3
  sucursales, roles, permisos y cuenta de administración.
- Suite de pruebas automatizadas y configuración de Docker/CI.

## Qué se corrigió o añadió en el traslado

- **Ubicación independiente:** el proyecto ya no vive dentro de `lkw-app-v2`. Se
  copió solo lo necesario; se excluyeron `.git`, `vendor`, `node_modules`, logs,
  cachés, bases `.sqlite`, `.env` (con secretos) y artefactos de Docker.
- **Identidad Docker propia:** `docker-compose.yml` con `name: sg-lkw`,
  contenedores `sg-lkw-*`, red `sglkw`, volumen `sg-lkw_pgdata` y puerto de base
  `5433` en el host, para no chocar con los contenedores/volúmenes anteriores.
  Base de datos de desarrollo renombrada a `sg_lkw`.
- **Repositorio Git nuevo:** historia propia desde cero (un commit inicial),
  entregada además como bundle portable `sg-lkw-fase0.bundle`.
- **Errores 403 sin bucles:** la página de error ahora lleva a un destino válido
  según el estado (login / selección de sucursal / panel), evitando volver al
  mismo 403.
- **Motor de importación por lotes (preparación):** estructura extensible con
  control de duplicados por hash, registro de errores por fila y procesamiento
  en segundo plano, con pruebas. Los importadores concretos llegarán con el
  archivo definitivo de LKW.
- **`.env.example`** ajustado a Docker (host `db`, correo `mailpit`) y sin
  secretos.

## Estado de las pruebas tras el traslado

`php artisan test` → **60 pruebas, 216 aserciones, 0 fallos** (SQLite en
memoria). `migrate:fresh --seed` se ejecuta limpio en una base vacía (12
migraciones + 4 seeders). `vendor/bin/pint --test` → sin observaciones.

## Conclusión

No hubo que reconstruir nada: la base era reutilizable. El trabajo consistió en
independizar el proyecto, darle identidad propia (carpeta, Git, Docker), cerrar
el hueco de los 403 y preparar la importación de grandes volúmenes. No se inició
ningún módulo de fases posteriores.
