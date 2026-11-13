#!/bin/sh
# Copia archivos privados locales sin modificar los originales.
# Uso: sh scripts/respaldo_archivos.sh [directorio_privado]
set -eu

DIR="$(cd "$(dirname "$0")/.." && pwd)"
ORIGEN="${1:-$DIR/storage/app/private}"
[ -d "$ORIGEN" ] || { echo "ERROR: no existe el directorio privado."; exit 1; }
if find "$ORIGEN" -type l -print -quit | grep -q .; then
    echo "ABORTADO: el directorio contiene enlaces simbolicos. Revísalos antes del respaldo."
    exit 2
fi
OUTDIR="$DIR/backups"
mkdir -p "$OUTDIR"
FILE="$OUTDIR/archivos_privados_$(date +%Y%m%d_%H%M%S)_$$.tar.gz"
TMP="${FILE}.tmp"
trap 'rm -f "$TMP"' EXIT HUP INT TERM
tar -C "$ORIGEN" -czf "$TMP" .
gzip -t "$TMP"
tar -tzf "$TMP" >/dev/null
mv "$TMP" "$FILE"
HASH="$(sha256sum "$FILE" | cut -d ' ' -f1)"
printf '%s  %s\n' "$HASH" "$(basename "$FILE")" > "${FILE}.sha256"
echo "OK: $FILE"
echo "SHA-256: $HASH"
echo "Conserva juntos el archivo, su .sha256 y el respaldo de PostgreSQL del mismo corte."
