# Decisiones y datos pendientes de LKW

La plataforma y el recorrido desarrollado pueden probarse en local. Los puntos
siguientes requieren información, aprobación o presupuesto de LKW antes de
declarar el uso productivo definitivo.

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
- [ ] Confirmar los usuarios reales que recibirán alcance nacional. La vista
      nacional consolidada está implementada como **solo consulta**; las
      operaciones requieren seleccionar una sucursal concreta.
- [ ] Direcciones y teléfonos reales de las tres sucursales (hoy vacíos).
- [ ] Objetivos **RPO/RTO** de respaldo/restauración (propuesta: 24 h / 4 h).
- [ ] Política definitiva de contraseñas si difiere de la propuesta.
- [ ] Nombre/correo de la cuenta de administración real de producción.

## Regla económica de cierre — bloqueante para producción

- [ ] Confirmar la fórmula exacta del **indicador de beneficio** y qué conceptos
      forman el costo interno.
- [ ] Confirmar si el límite admite un resultado **igual a 2,00** (`>= 2,00`) o
      debe ser estrictamente **mayor a 2,00** (`> 2,00`).
- [ ] Confirmar quién puede modificar los costos internos y qué respaldo exige
      una excepción no rentable.

En desarrollo se utiliza provisionalmente `total cobrado ÷ costo total interno`
y se admite `>= 2,00`. Esa regla está señalizada como provisional en la
interfaz. **No se debe habilitar el cierre de OS en producción hasta que LKW la
apruebe por escrito.**

## Campos y documentos de la Fase 1

- [ ] Confirmar si la Parte 3 termina en “lista para facturación” o incluye
      entrega física, fecha/hora, kilometraje/horas de salida y conformidad.
- [ ] Confirmar si el documento final requiere firma de conformidad del cliente
      y nombres del jefe de taller y técnico responsable.
- [ ] Validar el catálogo detallado del inventario de recepción, ya ampliado
      por componente y lado conservando las claves históricas.
- [ ] Mapear garantías/retrabajos, gastos diversos, posición VW y código SAP.
- [ ] Definir el mecanismo definitivo de aceptación remota del cliente
      (registro interno, enlace personal u otro).

## El archivo definitivo de datos
- [ ] LKW entregará un archivo con muchos apartados y datos. De él dependen las
      tablas y relaciones de los módulos de negocio (Fase 1+). El procedimiento
      de análisis y migración está en `BASE_DE_DATOS.md` e `IMPORTACION_DATOS.md`;
      **no se inventó** la estructura definitiva.

## Verificaciones locales completadas el 28/07/2026

- [x] Worker y scheduler activos como usuario `www-data`; cola sin fallos.
- [x] `/health/ready` y `/health/worker` responden 200 sin crear sesión.
- [x] Suite completa en SQLite y PostgreSQL: 111 pruebas y 639 aserciones.
- [x] Respaldo y restauración en una base separada, con conteos coincidentes.
- [x] Imagen reconstruida y arranque efímero verificado en modo producción.
- [x] Configuración `docker-compose.prod.yml` validada.

## Verificaciones que requieren infraestructura de LKW
- [ ] Prueba de carga de **200 usuarios** en staging (`scripts/k6/carga.js`).
- [ ] Ensayo de restauración en **staging** con datos representativos.
- [ ] Pipeline de CI completo (Pint, `composer audit`, migraciones PostgreSQL)
      en el repositorio remoto de LKW.
- [ ] Repetir `composer audit` al desplegar. La auditoría local de octubre de
      2026 ya se ejecutó sin avisos conocidos; no sustituye revisiones futuras.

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
