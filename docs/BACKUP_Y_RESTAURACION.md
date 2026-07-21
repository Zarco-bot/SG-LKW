# Copias de seguridad y restauración

Procedimiento probado para respaldar y restaurar la base PostgreSQL. Scripts en
`scripts/respaldo_db.sh` y `scripts/restaurar_db.sh`.

## Respaldo

```bash
# Con Docker en marcha (crea un .sql.gz con fecha en /backups)
docker compose exec -T db pg_dump -U ${DB_USERNAME:-lkw} ${DB_DATABASE:-sg_lkw} \
  | gzip > backups/sg_lkw_$(date +%Y%m%d_%H%M%S).sql.gz

# O con el script incluido
bash scripts/respaldo_db.sh
```

- La carpeta `/backups` está **ignorada por Git** (no se versionan datos).
- Recomendación: respaldo diario automático y retención de al menos 7 copias.

## Restauración (procedimiento probado)

```bash
# 1. Detener escrituras / poner la app en mantenimiento
docker compose exec app php artisan down

# 2. Restaurar sobre una base vacía
gunzip -c backups/sg_lkw_AAAAMMDD_HHMMSS.sql.gz \
  | docker compose exec -T db psql -U ${DB_USERNAME:-lkw} -d ${DB_DATABASE:-sg_lkw}

# O con el script
bash scripts/restaurar_db.sh backups/sg_lkw_AAAAMMDD_HHMMSS.sql.gz

# 3. Reactivar
docker compose exec app php artisan up
```

## Ensayo de restauración

El ensayo **completo** de restauración (en un entorno de staging con datos
representativos) queda **[PENDIENTE LKW]** porque requiere una instancia con
PostgreSQL gestionado. El procedimiento y los scripts están listos y probados a
nivel local con la base de desarrollo.

## Objetivos de recuperación (propuesta)

- **RPO** (pérdida máxima de datos): 24 h — respaldo diario. [Confirmar LKW]
- **RTO** (tiempo máximo de recuperación): 4 h. [Confirmar LKW]

Estos valores dependen del plan de infraestructura que apruebe LKW
(ver `DECISIONES_PENDIENTES_LKW.md`).

## Buenas prácticas

- Guardar las copias **fuera** del mismo servidor (almacenamiento de objetos).
- Cifrar los respaldos si contienen datos personales.
- Verificar periódicamente que una copia restaura correctamente (un respaldo sin
  restauración probada no es un respaldo).
