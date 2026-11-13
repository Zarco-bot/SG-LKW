#!/bin/sh
# Extrae un respaldo privado en un directorio NUEVO de revisión; no pisa storage.
# Uso: sh scripts/restaurar_archivos.sh <archivo.tar.gz> <nombre_revision>
set -eu

ARCHIVO="${1:?Falta el archivo .tar.gz}"
NOMBRE="${2:?Falta el nombre del directorio nuevo de revision}"
case "$NOMBRE" in
    ''|.*|*[!A-Za-z0-9_-]*) echo "ABORTADO: usa un nombre simple (letras, numeros, _ y -)."; exit 2 ;;
esac
[ -f "$ARCHIVO" ] || { echo "ERROR: no existe el archivo."; exit 1; }
[ -f "${ARCHIVO}.sha256" ] || { echo "ABORTADO: falta el manifiesto SHA-256."; exit 2; }
ESPERADO="$(cut -d ' ' -f1 "${ARCHIVO}.sha256")"
ACTUAL="$(sha256sum "$ARCHIVO" | cut -d ' ' -f1)"
[ "$ESPERADO" = "$ACTUAL" ] || { echo "ABORTADO: el SHA-256 no coincide."; exit 2; }
gzip -t "$ARCHIVO"
# Rechazar rutas fuera del destino y enlaces. Solo directorios/archivos regulares.
if ! tar -tzf "$ARCHIVO" | awk '
    /^\// { bad=1 }
    /(^|\/)\.\.(\/|$)/ { bad=1 }
    /\\/ { bad=1 }
    END { exit bad ? 1 : 0 }'; then
    echo "ABORTADO: el archivo contiene rutas no seguras."
    exit 2
fi
if tar -tvzf "$ARCHIVO" | awk 'substr($0,1,1) != "d" && substr($0,1,1) != "-" { bad=1 } END { exit bad ? 0 : 1 }'; then
    echo "ABORTADO: el archivo contiene enlaces o entradas especiales."
    exit 2
fi
DIR="$(cd "$(dirname "$0")/.." && pwd)"
DESTINO="$DIR/backups/restauraciones/$NOMBRE"
[ ! -e "$DESTINO" ] || { echo "ABORTADO: el destino ya existe; no se reemplaza."; exit 3; }
mkdir -p "$DESTINO"
tar -xzf "$ARCHIVO" -C "$DESTINO"
echo "OK: restauracion aislada en $DESTINO"
echo "Los archivos originales de storage no se modificaron. Revisa referencias de BD y archivos antes de una recuperacion real."
