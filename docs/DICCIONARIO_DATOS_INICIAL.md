# Diccionario de datos inicial (Fase 0)

Campos principales de las tablas de la base técnica. Los módulos de negocio
añadirán sus propias tablas cuando LKW entregue el archivo definitivo; este
diccionario se ampliará entonces.

## sucursales
| Campo | Tipo | Descripción |
|---|---|---|
| id | bigint PK | Identificador. |
| codigo | string único | `LPZ`, `CBB`, `SCZ`. |
| nombre | string | «LKW La Paz», etc. |
| ciudad | string | Ciudad. |
| direccion | string, nulo | [PENDIENTE LKW]. |
| telefono | string, nulo | [PENDIENTE LKW]. |
| activo | bool | Sucursal habilitada. |
| deleted_at | timestamp, nulo | Borrado lógico. |

## roles
| Campo | Tipo | Descripción |
|---|---|---|
| id | bigint PK | Identificador. |
| slug | string único | Clave estable (`superadmin`, `tecnico`…). |
| nombre | string | Nombre visible. |
| alcance | string | `sucursal` o `nacional`. |
| es_sistema | bool | Rol protegido del sistema. |
| activo | bool | Rol asignable. |

## permisos
| Campo | Tipo | Descripción |
|---|---|---|
| id | bigint PK | Identificador. |
| slug | string único | Formato `modulo.accion` (p. ej. `usuarios.crear`). |
| modulo | string | Agrupación. |
| nombre | string | Descripción legible. |

## users
| Campo | Tipo | Descripción |
|---|---|---|
| id | bigint PK | Identificador. |
| name | string | Nombre. |
| email | string único | Inicio de sesión. |
| password | string (hash bcrypt) | Nunca en texto plano. |
| rol_id | FK roles | Rol asignado. |
| sucursal_id | FK sucursales | Sucursal principal. |
| alcance | string, nulo | Sobrescribe el alcance del rol si se define. |
| activo | bool | Cuenta habilitada. |
| must_change_password | bool | Fuerza cambio en el próximo ingreso. |
| last_login_at | timestamp, nulo | Último ingreso. |
| deleted_at | timestamp, nulo | Borrado lógico. |

## auditoria
| Campo | Tipo | Descripción |
|---|---|---|
| id | bigint PK | Identificador. |
| user_id | FK users, nulo | Autor (nulo si anónimo). |
| accion | string | `login`, `acceso_denegado`, `usuario_actualizado`… |
| modulo | string, nulo | Módulo afectado. |
| descripcion | string | Detalle legible. |
| resultado | string | `ok`, `denegado`, `bloqueado`… |
| ip | string, nulo | Dirección de origen. |
| sucursal_id | FK sucursales, nulo | Sucursal activa en el momento. |
| datos_antes | json, nulo | Estado previo. |
| datos_despues | json, nulo | Estado posterior. |
| created_at | timestamp | Momento del evento. |

## lotes_importacion
| Campo | Tipo | Descripción |
|---|---|---|
| id | bigint PK | Identificador. |
| tipo | string | Qué se importa (extensible por módulo). |
| origen | string, nulo | Nombre del archivo o fuente. |
| hash_contenido | string(64) único | SHA-256 del contenido (anti-duplicados). |
| estado | string | `pendiente`, `procesando`, `completado`, `completado_con_errores`, `fallido`. |
| total_filas / filas_ok / filas_error | int | Conteos del proceso. |
| sucursal_id / user_id | FK, nulo | Contexto de la carga. |
| procesado_en | timestamp, nulo | Fin del proceso. |

## errores_importacion
| Campo | Tipo | Descripción |
|---|---|---|
| id | bigint PK | Identificador. |
| lote_id | FK lotes_importacion (cascade) | Lote al que pertenece. |
| fila | int | Número de fila dentro del lote. |
| columna | string, nulo | Columna con el error. |
| mensaje | string | Motivo del rechazo. |
| datos | json, nulo | Fila cruda (para corregir y reprocesar). |
| created_at | timestamp | Momento del error. |
