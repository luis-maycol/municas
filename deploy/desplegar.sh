#!/usr/bin/env bash
# Activa una versión de MuniCAS en el servidor (spec 003: FR-016 a FR-020, FR-022, FR-023;
# research R-39 y R-41). Lo ejecuta el usuario deploy, sin sudo: desde el CI o a mano en una
# emergencia (docs/operacion.md).
#
# Uso: bash desplegar.sh <versión>
#   <versión> es la carpeta ya extraída en releases/, con formato AAAAMMDD-HHMMSS-sha7.
#
# Orden: bloqueo → enlaces a shared → cachés → migraciones → cambio atómico de current →
# reinicio de colas y SSR → salud por la URL pública → limpieza. Si algo falla antes del
# cambio, current no se toca. Si falla la salud, vuelve a la versión anterior y sale con error.
# La salida queda en shared/storage/logs/despliegues/<versión>.log.
set -euo pipefail
shopt -s nullglob

# Sigue aunque se corte la conexión SSH (R-39).
trap '' HUP

RAIZ="${MUNICAS_RAIZ:-/var/www/municas}"
PHP="${MUNICAS_PHP:-php}"
CONSERVAR=5
INTENTOS_DE_SALUD=12
ESPERA_DE_SALUD=5

version="${1:-}"
if [[ ! ${version} =~ ^[0-9]{8}-[0-9]{6}-[0-9a-f]{7}$ ]]; then
    echo "Uso: bash desplegar.sh <AAAAMMDD-HHMMSS-sha7>" >&2
    exit 2
fi

releases="${RAIZ}/releases"
shared="${RAIZ}/shared"
current="${RAIZ}/current"
nueva="${releases}/${version}"
registros="${shared}/storage/logs/despliegues"

# Archivos nuevos con permiso de grupo: PHP-FPM, colas y deploy comparten storage (R-41).
umask 0002

mkdir -p "${registros}"
exec > >(tee -p -a "${registros}/${version}.log") 2>&1

paso() {
    printf '[%s] %s\n' "$(date -u '+%Y-%m-%d %H:%M:%S')" "$*"
}

artisan() {
    local carpeta="$1"
    shift
    (cd "${carpeta}" && "${PHP}" artisan "$@" --no-interaction)
}

# Cambio atómico: un enlace temporal que reemplaza a current con un solo rename(2).
activar() {
    ln -sfn "$1" "${RAIZ}/current.nuevo"
    mv -Tf "${RAIZ}/current.nuevo" "${current}"
}

# Las colas terminan el trabajo en curso y Supervisor las levanta desde current; el SSR se
# detiene y Supervisor lo levanta igual (R-41). Sin SSR la página se dibuja en el navegador.
reiniciar_procesos() {
    artisan "$1" queue:restart
    artisan "$1" inertia:stop-ssr --graceful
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

# La salud se pide por la URL pública, pasando por Cloudflare, para detectar también errores
# del certificado o del borde (R-49). Máximo 60 segundos (FR-019).
salud_correcta() {
    local url intento
    url="$(url_publica)/up"
    for ((intento = 1; intento <= INTENTOS_DE_SALUD; intento++)); do
        if curl -fsS -o /dev/null --max-time 5 -H 'Cache-Control: no-cache' "${url}"; then
            paso "Salud correcta en ${url} (intento ${intento})."
            return 0
        fi
        paso "Salud aún no responde (intento ${intento} de ${INTENTOS_DE_SALUD})."
        sleep "${ESPERA_DE_SALUD}"
    done
    return 1
}

# Un despliegue a la vez, también entre el CI y uno manual (FR-022).
exec 9> "${RAIZ}/.desplegar.lock"
if ! flock -w 600 9; then
    paso "Otro despliegue sigue en curso después de 10 minutos; se cancela este."
    exit 1
fi

paso "Desplegando ${version}."

if [[ ! -f "${nueva}/artisan" ]]; then
    paso "No existe la versión ${nueva} (¿se extrajo el artefacto?)."
    exit 1
fi

anterior=""
if [[ -L ${current} ]]; then
    anterior="$(readlink -f "${current}")"
fi

# Restos de despliegues que no terminaron: versiones nunca publicadas y artefactos sueltos.
for carpeta in "${releases}"/*/; do
    carpeta="${carpeta%/}"
    if [[ ${carpeta} != "${nueva}" && ${carpeta} != "${anterior}" && ! -f "${carpeta}/.publicada" ]]; then
        paso "Se elimina una versión a medias: $(basename "${carpeta}")."
        rm -rf -- "${carpeta}"
    fi
done
find "${releases}" -maxdepth 1 -name '*.tar.gz' ! -name "${version}.tar.gz" -delete

paso "Enlazando .env y storage compartidos."
rm -rf -- "${nueva}/storage"
ln -sfn "${shared}/storage" "${nueva}/storage"
ln -sfn "${shared}/.env" "${nueva}/.env"
chgrp -R www-data "${nueva}/bootstrap/cache"
chmod 2775 "${nueva}/bootstrap/cache"

paso "Cachés de configuración, rutas, vistas y eventos."
artisan "${nueva}" config:cache
artisan "${nueva}" route:cache
artisan "${nueva}" view:cache
artisan "${nueva}" event:cache

# Antes de activar: si fallan, la versión no se activa (FR-017). Deben ser compatibles con la
# versión anterior, porque la vuelta atrás no las revierte (FR-021).
paso "Migraciones."
artisan "${nueva}" migrate --force --isolated

paso "Activando ${version}."
activar "${nueva}"
reiniciar_procesos "${nueva}"

if ! salud_correcta; then
    if [[ -n ${anterior} && -d ${anterior} ]]; then
        paso "La salud falló: se vuelve a $(basename "${anterior}")."
        activar "${anterior}"
        reiniciar_procesos "${anterior}"
    else
        paso "La salud falló y no hay versión anterior a la que volver (primer despliegue)."
    fi
    paso "Despliegue de ${version} FALLIDO."
    exit 1
fi

touch "${nueva}/.publicada"

# Se conservan las últimas versiones publicadas para volver atrás; la activa nunca se borra
# (FR-023).
mapfile -t publicadas < <(find "${releases}" -mindepth 2 -maxdepth 2 -name .publicada -printf '%h\n' | sort -r)
for carpeta in "${publicadas[@]:${CONSERVAR}}"; do
    if [[ ${carpeta} != "$(readlink -f "${current}")" ]]; then
        paso "Se elimina la versión antigua $(basename "${carpeta}")."
        rm -rf -- "${carpeta}"
    fi
done
find "${registros}" -name '*.log' -mtime +90 -delete

paso "Despliegue de ${version} publicado."
