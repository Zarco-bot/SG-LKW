# Decisiones y datos pendientes de LKW

Nada de esto impide que la Fase 0 esté operativa: todo quedó configurable y
documentado. Estos puntos requieren información, aprobación o presupuesto de LKW.

## Credenciales y servicios (LKW aprueba y costea)
- [ ] Proveedor cloud y plan (Render / DigitalOcean / AWS u otro).
- [ ] PostgreSQL gestionado de producción (host, usuario, contraseña).
- [ ] Dominio del sistema y certificado **HTTPS**.
- [ ] Almacenamiento de objetos S3/compatible (para archivos de fases futuras).
- [ ] Servidor/credenciales **SMTP** para la recuperación de contraseña.
- [ ] Monitoreo de disponibilidad y registro de errores externo (apuntando a `/health`).
- [ ] Secretos del pipeline de despliegue (registry, host) en el repositorio de CI.

## Decisiones de negocio
- [ ] **Aprobar la matriz de roles y permisos** propuesta (provisional) —
      ver `USUARIOS_ROLES_PERMISOS.md`.
- [ ] Definir si existirá **Vista nacional** consolidada y si será solo de
      consulta u operativa. En Fase 0 no se incluyó.
- [ ] Direcciones y teléfonos reales de las tres sucursales (hoy vacíos).
- [ ] Objetivos **RPO/RTO** de respaldo/restauración (propuesta: 24 h / 4 h).
- [ ] Política definitiva de contraseñas si difiere de la propuesta.
- [ ] Nombre/correo de la cuenta de administración real de producción.

## El archivo definitivo de datos
- [ ] LKW entregará un archivo con muchos apartados y datos. De él dependen las
      tablas y relaciones de los módulos de negocio (Fase 1+). El procedimiento
      de análisis y migración está en `BASE_DE_DATOS.md` e `IMPORTACION_DATOS.md`;
      **no se inventó** la estructura definitiva.

## Verificaciones locales pendientes (con Docker en tu máquina)
- [ ] **Reverificar el worker** tras el arreglo del `bootstrap/cache` por
      contenedor: `docker compose up -d --build`, `docker compose ps` (worker en
      `Up`) y `docker compose logs worker` (sin `CollisionServiceProvider`).
- [ ] Ejecutar la suite completa contra **PostgreSQL `lkw_test`**
      (`phpunit.pgsql.xml`) — ver `PRUEBAS_FASE_0.md`.
- [ ] **Ensayo de respaldo→restauración** en base temporal `sg_lkw_restore_test`
      — ver `BACKUP_Y_RESTAURACION.md`.

## Verificaciones que requieren infraestructura de LKW
- [ ] Prueba de carga de **200 usuarios** en staging (`scripts/k6/carga.js`).
- [ ] Ensayo de restauración en **staging** con datos representativos.
- [ ] Pipeline de CI completo (Pint, `composer audit`, migraciones PostgreSQL)
      en el repositorio remoto de LKW.

## Aceptación (cierre de Fase 0)
- [ ] **UAT con las tres sucursales** (LPZ / CBB / SCZ): usuarios reales validan
      login, selección de sucursal, aislamiento y administración.
- [ ] **Aceptación formal del cliente** por escrito.

> Mientras estos puntos sigan abiertos, la Fase 0 está **entregada para
> validación**: la plataforma base funciona en local/desarrollo; el cierre
> depende de la verificación en la infraestructura de LKW y su aprobación.

## Seguridad
- No se incluyó ninguna credencial real en el repositorio. Al configurar
  producción, definir contraseñas fuertes y **no reutilizar** las de desarrollo.
- Rotar cualquier clave que se haya compartido por medios inseguros.
