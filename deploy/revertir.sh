#!/usr/bin/env bash
# Vuelve a una versión anterior de MuniCAS (spec 003: FR-024; contracts/operacion.md). Lo
# ejecuta el usuario deploy, sin sudo, con el mismo cambio atómico que desplegar.sh.
#
# Uso: bash revertir.sh [versión]
#   Sin argumento, activa la versión publicada más reciente que no es la activa.
#
# No revierte migraciones: por eso deben ser compatibles con la versión anterior (FR-021).
# Sale con 0 si la salud responde después del cambio.
set -euo pipefail
shopt -s nullglob

trap '' HUP

RAIZ="${MUNICAS_RAIZ:-/var/www/municas}"
PHP="${MUNICAS_PHP:-php}"
INTENTOS_DE_SALUD=12
ESPERA_DE_SALUD=5

releases="${RAIZ}/releases"
shared="${RAIZ}/shared"
current="${RAIZ}/current"
registros="${shared}/storage/logs/despliegues"

umask 0002

mkdir -p "${registros}"
exec > >(tee -p -a "${registros}/reversiones.log") 2>&1

paso() {
    printf '[%s] %s\n' "$(date -u '+%Y-%m-%d %H:%M:%S')" "$*"
}

artisan() {
    local carpeta="$1"
    shift
    (cd "${carpeta}" && "${PHP}" artisan "$@" --no-interaction)
}

url_publica() {
    local url
    url="$(grep -E '^APP_URL=' "${shared}/.env" | tail -n 1 | cut -d= -f2- | tr -d "\"'[:space:]")"
    if [[ -z ${url} ]]; then
        echo "Falta APP_URL en ${shared}/.env" >&2
        return 1
    fi
    printf '%s' "${url%/}"
}

exec 9> "${RAIZ}/.desplegar.lock"
if ! flock -w 600 9; then
    paso "Un despliegue sigue en curso después de 10 minutos; no se revierte."
    exit 1
fi

activa=""
if [[ -L ${current} ]]; then
    activa="$(readlink -f "${current}")"
fi

if [[ -n ${1:-} ]]; then
    destino="${releases}/${1}"
else
    destino=""
    while IFS= read -r carpeta; do
        if [[ ${carpeta} != "${activa}" ]]; then
            destino="${carpeta}"
            break
        fi
    done < <(find "${releases}" -mindepth 2 -maxdepth 2 -name .publicada -printf '%h\n' | sort -r)
fi

if [[ -z ${destino} || ! -f "${destino}/artisan" ]]; then
    paso "No hay una versión a la que volver${1:+: ${1}}. Versiones disponibles:"
    for carpeta in "${releases}"/*/; do
        printf '  %s\n' "$(basename "${carpeta}")"
    done
    exit 1
fi

if [[ ${destino} == "${activa}" ]]; then
    paso "$(basename "${destino}") ya es la versión activa."
    exit 0
fi

paso "Volviendo de $(basename "${activa:-ninguna}") a $(basename "${destino}")."
ln -sfn "${destino}" "${RAIZ}/current.nuevo"
mv -Tf "${RAIZ}/current.nuevo" "${current}"

artisan "${destino}" queue:restart
artisan "${destino}" inertia:stop-ssr --graceful

url="$(url_publica)/up"
for ((intento = 1; intento <= INTENTOS_DE_SALUD; intento++)); do
    if curl -fsS -o /dev/null --max-time 5 -H 'Cache-Control: no-cache' "${url}"; then
        paso "Salud correcta: $(basename "${destino}") está activa."
        exit 0
    fi
    paso "Salud aún no responde (intento ${intento} de ${INTENTOS_DE_SALUD})."
    sleep "${ESPERA_DE_SALUD}"
done

paso "$(basename "${destino}") quedó activa, pero la salud no responde: revisa los registros."
exit 1
