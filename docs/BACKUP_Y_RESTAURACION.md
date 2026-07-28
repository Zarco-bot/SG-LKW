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

## Objetivos de recuperación (propuesta)

- **RPO** (pérdida máxima de datos): 24 h — respaldo diario. [Confirmar LKW]
- **RTO** (tiempo máximo de recuperación): 4 h. [Confirmar LKW]

Dependen del plan de infraestructura que apruebe LKW (ver
`DECISIONES_PENDIENTES_LKW.md`). Un respaldo sin restauración probada no es un
respaldo: por eso el ensayo de arriba es parte del cierre de la Fase 0.
