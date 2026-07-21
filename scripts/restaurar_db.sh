#!/usr/bin/env bash
# Restauracion de un respaldo a una base NUEVA (no pisa la actual).
#   bash scripts/restaurar_db.sh backups/lkw_2026-01-01_0300.sql.gz lkw_restore
set -euo pipefail
ARCHIVO="${1:?Uso: restaurar_db.sh <archivo.sql.gz> <base_destino>}"
DESTINO="${2:?Falta la base destino}"
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
set -a; [ -f "$DIR/.env" ] && . "$DIR/.env"; set +a
echo "Creando base $DESTINO y restaurando desde $ARCHIVO ..."
PGPASSWORD="${DB_PASSWORD}" createdb -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USERNAME}" "$DESTINO"
gunzip < "$ARCHIVO" | PGPASSWORD="${DB_PASSWORD}" psql -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USERNAME}" -d "$DESTINO"
echo "Restaurado en $DESTINO. Apunta DB_DATABASE alli y verifica /health e inicio de sesion."
