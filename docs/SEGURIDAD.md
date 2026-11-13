# Seguridad — plataforma y Fase 1

## Autenticacion
- Contrasenas con **bcrypt** (`config/hashing.php`, cast `hashed`). Nunca en texto plano.
- Politica: minimo 10 caracteres, mayusculas, minusculas y numeros
  (`config/lkw.php` + reglas `Password` en el servidor).
- **Bloqueo temporal**: 5 intentos fallidos por (correo + IP) -> 15 minutos
  (`RateLimiter`, configurable por `AUTH_MAX_INTENTOS`/`AUTH_BLOQUEO_MINUTOS`).
- **Cuentas desactivadas** no pueden iniciar sesion (credencial `activo=true`) y
  su sesion viva se invalida en la siguiente peticion (`VerificarEstadoCuenta`).
- **Cambio obligatorio** de contrasena en el primer ingreso / tras reset.
- Registro publico deshabilitado.
- Sesion regenerada al iniciar (anti-fijacion) e invalidada al salir.

## Sesiones y cookies
- Cookie de sesion **HttpOnly** (no accesible por JS), **SameSite=lax**,
  **Secure** en produccion (`SESSION_SECURE_COOKIE=true`).
- Driver de sesion `database` en produccion (invalidable, persistente).
- **CSRF** en todos los formularios (`@csrf` + VerifyCsrfToken del framework).
- **Rate limiting** disponible (login + limitador de rutas del framework).
- No se usa JWT en localStorage: la web es de sesion + CSRF.

## Autorizacion
- Comprobacion **siempre en el servidor**: middleware `permiso:modulo.accion` y
  `Gate::before`. El menu solo oculta.
- Una URL escrita a mano sin permiso -> **403** y queda **auditado**.
- Aislamiento por sucursal: la sucursal activa vive en la sesion del servidor;
  ninguna consulta confia en un ID del navegador; acceder a otra sucursal -> 404/403.

## Auditoria
Registra: login, login_fallido, bloqueo_temporal, logout, acceso_denegado,
sucursal_seleccionada, usuario_creado/editado/activado/desactivado, cambio_rol,
cambio_sucursal, password_reset, rol_creado/editado, sucursal_editada.
Cada registro guarda usuario/correo, accion, fecha/hora, IP, user-agent,
resultado, sucursal activa y, en cambios sensibles, **datos anteriores y nuevos**.
Es **solo lectura** desde la aplicacion (sin update/delete).

Las transiciones de proforma/OS, solicitudes y decisiones de excepción, cierres
y reaperturas también se registran. El documento final guarda un snapshot
versionado con SHA-256 y el sistema verifica el hash antes de mostrarlo.

## Controles del cierre de OS

- Identidad aceptada en la Parte 1 bloqueada en la edición ordinaria.
- Control optimista de versión para detectar dos ediciones simultáneas.
- El jefe de taller no puede aprobar su propia excepción económica.
- Proformas activas o decisiones pendientes impiden cerrar.
- Reabrir invalida aprobaciones anteriores y conserva la versión cerrada previa.
- La fórmula económica actual es provisional y no se habilita en producción
  hasta aprobación escrita de LKW.

## Entradas y errores
- Validacion en el servidor en cada formulario.
- Paginas de error 403/404/419/429/500/503 **sin exponer** trazas ni informacion
  interna (`APP_DEBUG=false` en produccion).
- Los logs de aplicacion no incluyen contrasenas ni tokens (la auditoria va en su
  propia tabla, con datos controlados).

## Buenas practicas de operacion
- Secretos solo por variables de entorno; `.env` fuera del repositorio.
- Rotar `APP_KEY` y credenciales si se filtran; `previous_keys` permite rotacion.
- HTTPS obligatorio en produccion (ver `docs/DESPLIEGUE.md`).
- Revisar dependencias con `composer audit`. La auditoría local de octubre de
  2026 no detectó avisos conocidos; debe repetirse en cada entrega. El CI está
  preparado en el repositorio, pero aún no existe un remoto configurado.
- Worker y scheduler se ejecutan como `www-data`, no como root.
- Los puertos de desarrollo se publican sólo en `127.0.0.1`, no en toda la red.
- La imagen excluye `.env`, respaldos y archivos privados de desarrollo.

## Pendientes de seguridad para LKW
- Datos SMTP reales (para que la recuperacion envie correos).
- Politica definitiva de contrasenas si difiere de la propuesta.
- Confirmar quién recibirá acceso a la vista nacional ya implementada como
  solo consulta; para modificar datos se debe elegir una sucursal concreta.
