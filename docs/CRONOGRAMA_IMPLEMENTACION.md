# Implementación del cronograma de las Fases 0 y 1

Referencia: cronograma «Fases 0 y 1 — Por entregas», con inicio el 23/10/2026.
Esta relación describe el desarrollo disponible para revisión. Las fechas del
cronograma son fechas de entrega previstas y no certifican aceptación de LKW.

## Fase 0

| Actividad | Implementación y comprobación |
|---|---|
| 1.1 Arquitectura y ambientes | Laravel MVC, PostgreSQL, Docker, ambientes de prueba aislados y configuración productiva. README, Dockerfile, Compose y CI. |
| 1.2 Base de datos | Migraciones y relaciones de clientes, vehículos, implementos, proformas, OS, parámetros versionados, UT y auditoría. Cambios de esquema incrementales, sin reiniciar los datos de desarrollo. |
| 1.3–1.4 Autenticación y contraseñas | Inicio, cambio obligatorio, recuperación, bloqueo por intentos y control de cuenta activa. |
| 1.5–1.7 Usuarios, perfiles y permisos | Trece perfiles configurables, permisos en servidor y protección para impedir administrar cuentas o roles superiores. La lista definitiva de personas sigue a cargo de LKW. |
| 1.8–1.9 Sucursales y nacional | Selección de La Paz, Cochabamba o Santa Cruz. Vista nacional elegida expresamente, autorizada por alcance nacional y limitada a consulta. |
| 1.10 Auditoría | Registro de accesos, cambios, decisiones, UT, anulaciones, cierres y operaciones administrativas. |
| 1.11 Respaldo y recuperación | Respaldo PostgreSQL y archivos privados. Restauración aislada, integridad SHA-256 y persistencia de fotos en producción. |
| 1.12 Pruebas y documentación | Pruebas SQLite y PostgreSQL, documentos de arquitectura, accesos, servicios, recuperación y operación. Evidencias de la ronda actual se registran al final de este documento. |

## Fase 1

| Actividad | Dónde se utiliza |
|---|---|
| 2.1 Contacto y apertura de OS | «Nueva atención»: primera proforma y OS etapa 1 vinculadas desde el primer guardado. El mantenimiento exige aceptación. |
| 2.2–2.4 Clientes, camiones e implementos | Formulario inicial con búsqueda por sucursal, reutilización de maestros y datos conservados dentro del expediente. Las búsquedas traen lotes acotados, no todo el catálogo al navegador. |
| 2.5–2.10 Conceptos y condiciones | Mano de obra, repuestos, lubricantes, insumos, terceros y traslados, con cantidades, precios, totales y condiciones. |
| 2.11 Aceptación | Aceptación inicial registrada por el jefe de taller. Las ampliaciones exigen decidir cada trabajo nuevo. Rechazo completo documentado. |
| 2.12 Vinculación | Proformas y OS comparten expediente y datos sin duplicar el total aprobado. |
| 2.13 Anulación | Permiso de Gerencia de Servicios, motivo obligatorio y conservación del número e historial. |
| 2.14 Ejecución | Hoja editable de OS con recepción, inventario, diagnóstico, trabajos y responsables. |
| 2.15–2.16 Ampliaciones y valores aprobados | Nuevas proformas acumulativas. Lo firmado aparece bloqueado y conserva sus valores. Las excepciones autorizadas conservan su procedencia y aprobación incluso si se retira la fila editable. |
| 2.17 Informe técnico | Antecedentes, diagnóstico, acciones, conclusiones, recomendaciones y repuestos usados/entregados. Se verifica antes del cierre. |
| 2.18 Rentabilidad interna | Total aprobado frente al costo interno registrado. No aparece en el documento del cliente. La fórmula vigente de desarrollo requiere ratificación de LKW. |
| 2.19 Valores base | Pantalla de Gerencia: UT en USD, tipo de cambio, tarifa derivada en Bs., factores de reventa, umbral y metas. |
| 2.20 Historia económica | Copia de los parámetros por proforma. Cambiar los valores globales no recalcula documentos anteriores. |
| 2.21 UT diario | En el expediente: fecha, técnico, UT realizadas y observación. Edición, permisos, auditoría e inclusión en el cierre histórico. |
| 2.22 Cierre inalterable | Versión final con copia de datos y SHA-256 verificado al consultar. Reabrir crea una nueva etapa de trabajo sin alterar cierres previos. Las fotos referenciadas se conservan aunque se quiten de la OS actual. |
| 2.23–2.24 Pantalla e impresión | Proforma familiar, hoja de OS y documento final imprimible o guardable como PDF desde el navegador. |

## Cómo revisar el recorrido

1. Ingresar y elegir una sucursal.
2. Abrir «Nueva atención» y seleccionar el cliente Prueba, si está sembrado.
3. Guardar la primera proforma. El expediente debe mostrar una OS en etapa 1.
4. Revisar/editar la proforma y registrar su aceptación.
5. Iniciar mantenimiento y completar la hoja de OS.
6. Crear una ampliación, decidir los trabajos nuevos y verificar lo ya aprobado.
7. Registrar UT y completar el informe técnico y costo interno.
8. Preparar y cerrar. Abrir el documento final y comprobar que no muestre costos
   internos ni rentabilidad.

## Validaciones que requieren a LKW

- Usuarios reales y aprobación de la matriz de permisos.
- Fórmula definitiva de rentabilidad y comparación exacta con su mínimo.
- Valores reales de UT, tipo de cambio, factores y metas de Gerencia.
- Validación del recorrido con personal de las tres sucursales.
- Servicios contratados, dominio, SMTP y almacenamiento externo.

La aceptación remota por enlace, caja, facturación fiscal, almacén y logística
de compras siguen fuera de este desarrollo.

## Verificación técnica de esta entrega

- Se aplicaron las migraciones 27 a 30 primero sobre una copia restaurada y
  después en desarrollo, sin reinicializar la base ni ejecutar seeders.
- Se conservaron 1 usuario, 4 proformas, 2 OS y los 4 clientes Prueba existentes.
- SQLite: 230 pruebas, 1.422 comprobaciones, sin fallos.
- PostgreSQL 16, en la base exclusiva `lkw_test`: 230 pruebas,
  1.422 comprobaciones, sin fallos.
- Pint: 157 archivos sin observaciones. `composer validate --strict` válido y
  `composer audit` sin avisos conocidos en las dependencias instaladas.
- Respaldo SQL y archivos privados restaurados en destinos aislados;
  conteos y archivo privado verificados.
- La imagen sin dependencias de desarrollo inicia en modo producción sobre
  una copia aislada. Esto no es una publicación ni aceptación de LKW.

La ejecución PostgreSQL y el control final de contenedores se registran en
`EVIDENCIAS_TECNICAS_2026-10-20.md`. Las pruebas locales no certifican carga,
disponibilidad pública ni seguridad absoluta en infraestructura aún no contratada.
