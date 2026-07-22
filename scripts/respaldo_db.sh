#!/usr/bin/env bash
# Respaldo de una base PostgreSQL a backups/<base>_<fecha>.sql.gz
#
# Uso:
#   bash scripts/respaldo_db.sh                    # respalda $DB_DATABASE (de .env)
#   bash scripts/respaldo_db.sh <base>             # respalda otra base
#   bash scripts/respaldo_db.sh <base> <archivo>   # base y archivo de salida a medida
#
# Lee la conexion de .env (DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD). No imprime
# la contrasena. pg_dump es de solo lectura: no modifica la base de origen.
# La carpeta backups/ esta en .gitignore.
set -euo pipefail

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
set -a; [ -f "$DIR/.env" ] && . "$DIR/.env"; set +a
: "${DB_HOST:?Define DB_HOST (o .env)}"
: "${DB_USERNAME:?Define DB_USERNAME (o .env)}"
: "${DB_DATABASE:?Define DB_DATABASE (o .env)}"
PORT="${DB_PORT:-5432}"

SRC="${1:-$DB_DATABASE}"
OUTDIR="$DIR/backups"; mkdir -p "$OUTDIR"
FILE="${2:-$OUTDIR/${SRC}_$(date +%F_%H%M%S).sql.gz}"

echo "Respaldando '$SRC' de ${DB_HOST}:${PORT} -> $FILE"
PGPASSWORD="${DB_PASSWORD:-}" pg_dump -h "$DB_HOST" -p "$PORT" -U "$DB_USERNAME" \
    --no-owner --no-privileges "$SRC" | gzip > "$FILE"
echo "Listo: $(du -h "$FILE" | cut -f1). Verifica que el archivo abra antes de confiar en el."
