# Copias de seguridad y restauración

Scripts: `scripts/respaldo_db.sh` (respaldo) y `scripts/restaurar_db.sh`
(restauración **a una base nueva**, nunca sobre la principal). Ambos leen la
conexión de `.env` y **no** imprimen la contraseña.

## Respaldo

```bash
# Respalda la base principal ($DB_DATABASE de .env) en backups/<base>_<fecha>.sql.gz
bash scripts/respaldo_db.sh

# O una base concreta / archivo de salida a medida
bash scripts/respaldo_db.sh sg_lkw backups/mi_respaldo.sql.gz

# Para otro archivo de entorno:
ENV_FILE=.env.production bash scripts/respaldo_db.sh
```

- `pg_dump` es de **solo lectura**: no modifica la base de origen.
- La imagen incluye `postgresql16-client`, compatible con el servidor
  PostgreSQL 16. No se debe generar el dump con un cliente de versión mayor:
  puede producir instrucciones que el servidor 16 no reconozca al restaurar.
- La carpeta `backups/` está **ignorada por Git** (no se versionan datos).
- Recomendación: respaldo diario automático y retención de ≥7 copias, guardadas
  **fuera** del servidor y cifradas si contienen datos personales.

## Restauración — SIEMPRE a una base nueva y aislada

`restaurar_db.sh` **rechaza** restaurar sobre la base principal (`sg_lkw`), sobre
bases del sistema (`postgres`, `template0/1`) o sobre nombres que parezcan de
producción (`*prod*`), y **rechaza** si la base destino ya existe. Crea una base
**nueva** y restaura allí.

```bash
# Restaura en una base NUEVA (no toca la principal)
bash scripts/restaurar_db.sh backups/sg_lkw_AAAA-MM-DD_HHMMSS.sql.gz sg_lkw_restore_test
```

## Ensayo de respaldo → restauración (base temporal)

Ensayo más reciente: **20/10/2026**, después de las 30 migraciones. El archivo
`backups/sg_lkw_cronograma_verificado_20261020.sql.gz` se restauró mediante el
script en `sg_lkw_restore_test_20261020_verificado`. Coinciden los conteos de
usuarios/proformas/OS: **1 / 4 / 2**. La base principal no fue reemplazada.
También se extrajo el respaldo privado a `backups/restauraciones/cronograma_20261020`
y el archivo recuperado coincide por SHA-256 con su original.

Las copias locales verifican el procedimiento, pero no sustituyen una copia
cifrada fuera del equipo ni el ensayo con datos representativos en staging.

Procedimiento seguro que **no** toca `sg_lkw`:

```bash
# 1. Respaldo de la base local
bash scripts/respaldo_db.sh                                   # -> backups/sg_lkw_<fecha>.sql.gz

# 2 y 3. Crear base temporal y restaurar el respaldo allí
bash scripts/restaurar_db.sh backups/sg_lkw_<fecha>.sql.gz sg_lkw_restore_test

# 4. Comprobar migraciones y conteos en la base restaurada
docker compose exec db psql -U lkw -d sg_lkw_restore_test -c \
  "SELECT (SELECT count(*) FROM sucursales) AS sucursales,
          (SELECT count(*) FROM roles)      AS roles,
          (SELECT count(*) FROM users)      AS usuarios;"

# 5. Confirmar que la base ORIGINAL no cambió (mismos conteos que antes)
docker compose exec db psql -U lkw -d sg_lkw -c "SELECT count(*) FROM users;"

# 6. Al terminar, eliminar SOLO la base temporal
docker compose exec db dropdb -U lkw sg_lkw_restore_test
```

**Estado del ensayo:** ejecutado localmente el **28/07/2026** sobre PostgreSQL 16.
El respaldo se descomprimió y restauró en una base distinta. La base principal
no fue reemplazada ni modificada por el procedimiento.

| Fecha | Respaldo | Base temporal | Conteos (suc/roles/users) | Original intacta | Resultado |
|---|---|---|---|---|---|
| 28/07/2026 | `sg_lkw_verificacion_20260728_020006.sql.gz` · 10.552 bytes · SHA-256 `AE7CB01BB4171B1778973E1406C14C98B0AE0E038EDE4A307595315D738427F7` | `sg_lkw_restore_20260728_020006` | migraciones 22 · OS 0 · proformas 0 · sucursales 3 · usuarios 1 | Sí; conteos iguales | Correcto |

La base restaurada se conservó temporalmente para revisión. El mismo ensayo debe
repetirse en staging con datos representativos antes de producción.

## Fotografías y otros archivos privados

La base de datos conserva referencias a fotografías; `pg_dump` no incluye sus
archivos. El respaldo completo necesita ambos componentes del mismo corte:

```bash
# En un host con acceso al directorio privado, o dentro del contenedor:
sh scripts/respaldo_archivos.sh
# Verifica SHA-256 y extrae SOLO en un directorio nuevo de revisión:
sh scripts/restaurar_archivos.sh backups/archivos_privados_FECHA.tar.gz ensayo_archivos
```

El primer script incluye el directorio privado local (evidencias, miniaturas e
importaciones). Produce un `.tar.gz` y su `.sha256`; ambos deben conservarse.
El segundo rechaza archivos alterados, rutas que salgan del destino, enlaces y
destinos existentes. Extrae en `backups/restauraciones/ensayo_archivos` y no
reemplaza `storage`. Antes de una recuperación real se deben cotejar las rutas
guardadas en `os_evidencias` con originales y miniaturas restauradas.

En producción `docker-compose.prod.yml` monta un volumen privado `evidencias`
persistente para fotografías y miniaturas. No borrar este volumen al desplegar.
Si se configura S3, contratar/versionar y probar su respaldo por separado: estos
scripts cubren archivos locales, no descargan objetos externos. Guardar copias
fuera del host, con acceso restringido y cifrado. La programación y destino de
las copias se configuran al aprobar LKW la infraestructura.

Para un corte consistente, pausar temporalmente escrituras de la aplicación,
respaldar BD y archivos, registrar juntos fecha/versiones y reabrir el servicio.

## Objetivos de recuperación (propuesta)

- **RPO** (pérdida máxima de datos): 24 h — respaldo diario. [Confirmar LKW]
- **RTO** (tiempo máximo de recuperación): 4 h. [Confirmar LKW]

Dependen del plan de infraestructura que apruebe LKW (ver
`DECISIONES_PENDIENTES_LKW.md`). Un respaldo sin restauración probada no es un
respaldo: por eso el ensayo de arriba es parte del cierre de la Fase 0.
