# Alcance de la Fase 0

Confirmación breve del alcance (ya hubo varias reuniones con la Gerencia General
de LKW; no se repite el análisis extenso del negocio).

## Qué es LKW y qué resuelve la Fase 0

LKW Bolivia opera talleres de servicio de vehículos con tres sucursales. El
sistema de gestión cubrirá, en fases sucesivas, el trabajo de taller, proformas,
almacén, caja/contabilidad, RRHH y reportes. **La Fase 0 entrega solo la
plataforma base** sobre la que se construirá todo lo demás: cuentas y accesos
seguros, organización por sucursal y cimientos de datos y despliegue.

La Fase 0 **no** desarrolla los módulos de negocio (órdenes de servicio,
almacén, contabilidad, RRHH, estadísticas ni asistente de IA). Estos aparecen en
la interfaz únicamente como accesos deshabilitados, para mostrar hacia dónde
crecerá el sistema.

## Sucursales iniciales (confirmadas)

- **LKW La Paz** (código `LPZ`)
- **LKW Cochabamba** (código `CBB`)
- **LKW Santa Cruz** (código `SCZ`)

## Áreas y tipos generales de usuario

Se registran como **roles iniciales provisionales** (editables desde la
administración, sin reprogramar). Reflejan las áreas de LKW: gerencia
(general/servicios), jefatura administrativa nacional, jefatura de taller,
técnicos, asistencia comercial, ventas de repuestos, almacén, recursos humanos,
marketing, consulta y un rol de cliente (aún inactivo). El detalle está en
`USUARIOS_ROLES_PERMISOS.md`.

## Separación entre base técnica y módulos futuros

- **Base técnica (Fase 0):** autenticación, usuarios, roles, permisos, sesiones,
  auditoría, sucursales y aislamiento, más los cimientos de datos, importación,
  respaldo y despliegue.
- **Módulos posteriores (Fase 1+):** taller/órdenes, proformas, almacén, caja y
  contabilidad, RRHH operativo, reportes. Su estructura de datos definitiva
  depende del archivo que entregará LKW y **no** se inventa aquí.

## Entregable de la Fase 0

Una plataforma base **operativa**: se levanta con Docker, se conecta a
PostgreSQL, migra y siembra en una base vacía, permite iniciar sesión, obliga a
elegir sucursal, aísla la información por sucursal, aplica permisos en el
servidor y trae administración de usuarios/roles/permisos, con pruebas
automatizadas y documentación.

Las decisiones aún abiertas están en `DECISIONES_PENDIENTES_LKW.md`.
