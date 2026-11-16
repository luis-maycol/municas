#!/usr/bin/env bash
# Mide el tiempo de respuesta de la landing desde el propio servidor (spec 003: FR-044, SC-011;
# research R-54). Lo ejecuta deploy, el único que lee el .env:
#   sudo -u deploy bash /var/www/municas/current/deploy/medir-landing.sh <etiqueta>
#
# Hace 100 peticiones a https://<host de APP_URL>/ contra 127.0.0.1, sin pasar por Internet
# ni por Cloudflare, descarta la primera (calienta OPcache y la caché) e imprime la mediana y
# el percentil 95 de time_starttransfer (tiempo hasta el primer byte), en segundos.
#
# --insecure solo porque la conexión es a 127.0.0.1: el certificado de origen lo firma la CA de
# origen de Cloudflare, que curl no reconoce, y aquí se mide tiempo, no seguridad.
#
# Para medir sin caché: MUNICAS_CACHE_PLANES=false en el .env compartido y php artisan
# config:cache; al terminar, volver a true y config:cache (research R-54).
set -euo pipefail

RAIZ="${MUNICAS_RAIZ:-/var/www/municas}"
PETICIONES=100

etiqueta="${1:-}"
if [[ -z ${etiqueta} ]]; then
    echo "Uso: bash medir-landing.sh <etiqueta>   (por ejemplo: con-cache, sin-cache)" >&2
    exit 2
fi

url="$(grep -E '^APP_URL=' "${RAIZ}/current/.env" | tail -n 1 | cut -d= -f2- | tr -d "\"'[:space:]")"
host="${url#*://}"
host="${host%%/*}"
host="${host%%:*}"
if [[ -z ${host} ]]; then
    echo "No se pudo leer el host de APP_URL en ${RAIZ}/current/.env" >&2
    exit 1
fi

tiempos="$(mktemp)"
trap 'rm -f -- "${tiempos}"' EXIT

for ((i = 1; i <= PETICIONES; i++)); do
    curl --insecure --silent --show-error --fail --output /dev/null \
        --resolve "${host}:443:127.0.0.1" \
        --write-out '%{time_starttransfer}\n' \
        "https://${host}/" >> "${tiempos}"
done

# Se descarta la primera petición; el resto se ordena para la mediana y el percentil 95.
tail -n +2 "${tiempos}" | sort -n | awk -v etiqueta="${etiqueta}" '
    { valores[NR] = $1 }
    END {
        n = NR
        mitad = int((n + 1) / 2)
        mediana = (n % 2 == 1) ? valores[mitad] : (valores[mitad] + valores[mitad + 1]) / 2
        indice = int(0.95 * n); if (indice < 0.95 * n) indice++
        printf "%s: %d peticiones, mediana %.4f s, percentil 95 %.4f s\n", etiqueta, n, mediana, valores[indice]
    }'
