#!/usr/bin/env bash
# Respaldo de la base PostgreSQL. Lee las variables de .env.
#   bash scripts/respaldo_db.sh
# Genera: backups/lkw_AAAA-MM-DD_HHMM.sql.gz  (backups/ esta en .gitignore)
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
set -a; [ -f "$DIR/.env" ] && . "$DIR/.env"; set +a
OUT="$DIR/backups"; mkdir -p "$OUT"
FILE="$OUT/lkw_$(date +%F_%H%M).sql.gz"
echo "Respaldando ${DB_DATABASE} de ${DB_HOST}:${DB_PORT} -> $FILE"
PGPASSWORD="${DB_PASSWORD}" pg_dump -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USERNAME}" \
  --no-owner --no-privileges "${DB_DATABASE}" | gzip > "$FILE"
echo "Listo: $(du -h "$FILE" | cut -f1). Verifica que el archivo abra antes de confiar en el."
