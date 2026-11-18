#!/usr/bin/env bash
# Sincroniza las reglas web de ufw con los rangos de Cloudflare (spec 003: FR-008; research R-46).
#
# Uso (como administrador): sudo bash aplicar-rangos-cloudflare.sh [lista]
# Por defecto lee rangos-cloudflare.txt de la misma carpeta, la misma lista que usa Laravel.
#
# Permite 80 y 443/tcp desde cada rango y elimina las reglas de rangos que ya no están en la
# lista. Solo toca las reglas con el comentario «cloudflare»: la regla de SSH no cambia.
# Funciona también con ufw todavía inactivo (primera puesta en marcha).
set -euo pipefail

COMENTARIO='cloudflare'
PUERTOS='80,443'

if [[ ${EUID} -ne 0 ]]; then
    echo "Ejecuta el script con sudo." >&2
    exit 1
fi

carpeta="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
lista="${1:-${carpeta}/rangos-cloudflare.txt}"

if [[ ! -s ${lista} ]]; then
    echo "La lista de rangos no existe o está vacía: ${lista}" >&2
    exit 1
fi

mapfile -t rangos < <(tr -d '\r' < "${lista}" | grep -Ev '^[[:space:]]*$')

for rango in "${rangos[@]}"; do
    if [[ ! ${rango} =~ ^[0-9a-fA-F:.]+/[0-9]{1,3}$ ]]; then
        echo "Rango con formato inválido, no se aplicó ningún cambio: ${rango}" >&2
        exit 1
    fi
done

for rango in "${rangos[@]}"; do
    ufw allow proto tcp from "${rango}" to any port "${PUERTOS}" comment "${COMENTARIO}" > /dev/null
done

mapfile -t actuales < <(ufw show added \
    | sed -n "s/^ufw allow proto tcp from \([^ ]*\) to any port ${PUERTOS} comment '${COMENTARIO}'\$/\1/p")

eliminados=0
for actual in "${actuales[@]}"; do
    if ! printf '%s\n' "${rangos[@]}" | grep -Fxq -- "${actual}"; then
        ufw delete allow proto tcp from "${actual}" to any port "${PUERTOS}" > /dev/null
        echo "Regla eliminada: ${actual}"
        eliminados=$((eliminados + 1))
    fi
done

echo "Listo: ${#rangos[@]} rangos de Cloudflare con acceso a ${PUERTOS}/tcp; ${eliminados} reglas eliminadas."
