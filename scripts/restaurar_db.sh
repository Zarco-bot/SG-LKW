#!/bin/sh
# Restaura un respaldo en una base NUEVA y AISLADA. NUNCA sobre la base principal
# ni sobre produccion.
#
# Uso:
#   bash scripts/restaurar_db.sh <archivo.sql.gz> <base_destino_nueva>
#   ejemplo: bash scripts/restaurar_db.sh backups/sg_lkw_2026-07-22_0300.sql.gz sg_lkw_restore_test
#
# Lee la conexion de .env (DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD). No imprime
# la contrasena. Protecciones:
#   - Rechaza si el destino es la base principal ($DB_DATABASE) o un nombre
#     protegido (sg_lkw, postgres, template0/1) o parece de produccion (*prod*).
#   - Rechaza si la base destino YA existe (para no pisar datos).
set -eu

ARCHIVO="${1:?Uso: restaurar_db.sh <archivo.sql.gz> <base_destino_nueva>}"
DESTINO="${2:?Falta la base destino (debe ser NUEVA y distinta de la principal)}"

DIR="$(cd "$(dirname "$0")/.." && pwd)"
ENV_FILE="${ENV_FILE:-$DIR/.env}"
set -a; [ -f "$ENV_FILE" ] && . "$ENV_FILE"; set +a
: "${DB_HOST:?Define DB_HOST (o .env)}"
: "${DB_USERNAME:?Define DB_USERNAME (o .env)}"
PORT="${DB_PORT:-5432}"
export PGSSLMODE="${DB_SSLMODE:-prefer}"

[ -f "$ARCHIVO" ] || { echo "ERROR: no existe el archivo de respaldo: $ARCHIVO"; exit 1; }
case "$DESTINO" in
    ''|[0-9]*|*[!A-Za-z0-9_]*)
        echo "ABORTADO: nombre de base no válido. Usa letras, números y guion bajo; no empieces con número."
        exit 2 ;;
esac
gzip -t "$ARCHIVO" || { echo "ERROR: el respaldo gzip esta dañado."; exit 1; }
TMP_SQL="${TMPDIR:-/tmp}/sg_lkw_restore_$$.sql"
trap 'rm -f "$TMP_SQL"' EXIT HUP INT TERM
gunzip -c "$ARCHIVO" > "$TMP_SQL"

# --- Protecciones contra restaurar sobre la base principal o produccion ---
for p in "${DB_DATABASE:-sg_lkw}" sg_lkw postgres template0 template1; do
    if [ "$DESTINO" = "$p" ]; then
        echo "ABORTADO: '$DESTINO' es una base protegida (principal o del sistema)."
        echo "          Usa una base NUEVA, por ejemplo: sg_lkw_restore_test"
        exit 2
    fi
done
case "$DESTINO" in
    *prod*|*produc*)
        echo "ABORTADO: el destino '$DESTINO' parece de produccion. Operacion no permitida."
        exit 2 ;;
esac

psql_() { PGPASSWORD="${DB_PASSWORD:-}" psql -h "$DB_HOST" -p "$PORT" -U "$DB_USERNAME" "$@"; }

# Rechazar si la base destino ya existe (no pisar).
if psql_ -tAc "SELECT 1 FROM pg_database WHERE datname = '${DESTINO}'" postgres | grep -q 1; then
    echo "ABORTADO: la base '$DESTINO' ya existe. Elige un nombre nuevo (o eliminala tu mismo)."
    exit 3
fi

echo "Creando base NUEVA '$DESTINO' y restaurando desde '$ARCHIVO' ..."
PGPASSWORD="${DB_PASSWORD:-}" createdb -h "$DB_HOST" -p "$PORT" -U "$DB_USERNAME" "$DESTINO"
if ! psql_ -v ON_ERROR_STOP=1 -d "$DESTINO" -f "$TMP_SQL"; then
    echo "ERROR: la restauracion fallo. Se elimina la base temporal incompleta."
    PGPASSWORD="${DB_PASSWORD:-}" dropdb -h "$DB_HOST" -p "$PORT" -U "$DB_USERNAME" "$DESTINO" || true
    exit 4
fi

echo "OK: restaurado en '$DESTINO'. La base principal ('${DB_DATABASE:-?}') NO fue modificada."
echo "Verifica tablas y conteos. Para limpiar cuando termines:"
echo "  PGPASSWORD=... dropdb -h $DB_HOST -p $PORT -U $DB_USERNAME $DESTINO"
