#!/usr/bin/env bash
# Respaldo diario cifrado de la base de datos, de los archivos del servidor y del bucket de
# expedientes en Cloudflare R2 (spec 003: FR-030 a FR-033; research R-50 y R-51; spec 005: R-95). Lo ejecuta el usuario de sistema respaldos desde /etc/cron.d/municas,
# a las 03:30 de Lima.
#
# mysqldump consistente (sin bloquear) → gzip → age con la llave PÚBLICA → archivo temporal →
# rclone a diario/ (y a semanal/ los domingos de Lima). El servidor no tiene la llave privada:
# no puede leer sus propios respaldos. Las reglas de ciclo de vida de R2 borran lo vencido.
# En la misma corrida, shared/storage/app (los logos) va como tar | gzip | age a los mismos
# prefijos (FR-030a); el tar corre como www-data gracias a sudoers-respaldos.
# Al final copia el bucket municas-archivos (documentos y expedientes) con rclone copy
# --immutable: solo sube lo nuevo y nunca borra en el destino. El destino, archivos-cifrados, es
# un remoto crypt de rclone (cifra contenido y nombres) sobre r2:municas-respaldos/archivos. A
# diferencia de age, crypt es simétrico: el servidor sí puede leer esa copia, igual que ya lee el
# bucket original. Los objetos pasan en flujo por el servidor, sin escribirse en disco.
# Si algo falla, avisa por correo el mismo día (FR-033).
#
# Configuración, fuera del repositorio:
#   /etc/municas/respaldo.env (600, respaldos): AGE_RECIPIENT, AVISO_CORREO, AVISO_REMITENTE y
#     RESEND_API_KEY_RESPALDOS (clave de Resend solo para estos avisos).
#   /etc/municas/respaldo.cnf (600, respaldos): usuario de MySQL de solo lectura.
#   ~respaldos/.config/rclone/rclone.conf (600, respaldos), tres remotos:
#     r2: token de lectura y escritura SOLO en municas-respaldos.
#     r2-archivos: token de SOLO LECTURA y SOLO en municas-archivos (origen de la copia).
#     archivos-cifrados: remoto crypt sobre r2:municas-respaldos/archivos (destino).
#     Las contraseñas del crypt viven solo en ese archivo, fuera del repositorio, y en una copia
#     fuera del servidor junto a la llave privada de age: sin ellas no se puede restaurar.
#     Creación y restauración: docs/operacion.md.
#   MUNICAS_RESPALDO_ARCHIVOS_REMOTO: otro destino para la copia del bucket (por omisión,
#     archivos-cifrados:).
#   /etc/sudoers.d/municas-respaldos: el único tar que respaldos ejecuta como www-data.
#
# MUNICAS_RESPALDO_SIMULAR_FALLO=1 fuerza un fallo, sin tocar MySQL ni R2, para probar el aviso.
set -euo pipefail

# El temporal y el mensaje solo los lee el usuario respaldos.
umask 077

CONFIGURACION="${MUNICAS_RESPALDO_ENV:-/etc/municas/respaldo.env}"
CREDENCIALES_MYSQL="${MUNICAS_RESPALDO_CNF:-/etc/municas/respaldo.cnf}"
BASE_DE_DATOS="${MUNICAS_BD:-municas}"
REMOTO="${MUNICAS_RESPALDO_REMOTO:-r2:municas-respaldos}"
REMOTO_ARCHIVOS="${MUNICAS_RESPALDO_ARCHIVOS_REMOTO:-archivos-cifrados:}"
SMTP='smtp://smtp.resend.com:587'
# Debe coincidir exactamente con la regla de sudoers-respaldos.
ALMACENAMIENTO='/var/www/municas/shared/storage'

AGE_RECIPIENT=""
AVISO_CORREO=""
AVISO_REMITENTE=""
RESEND_API_KEY_RESPALDOS=""

paso_actual="lectura de la configuración"
temporal=""
temporal_archivos=""

registrar() {
    printf '[%s] %s\n' "$(date -u '+%Y-%m-%d %H:%M:%S')" "$*"
}

# Correo de texto por SMTP con STARTTLS. La clave va por la entrada estándar de curl (-K -),
# nunca como argumento: los argumentos se ven en la lista de procesos.
avisar_fallo() {
    local estado="$1" mensaje asunto
    if [[ -z ${AVISO_CORREO} || -z ${AVISO_REMITENTE} || -z ${RESEND_API_KEY_RESPALDOS} ]]; then
        registrar "No se puede avisar: faltan AVISO_CORREO, AVISO_REMITENTE o RESEND_API_KEY_RESPALDOS en ${CONFIGURACION}."
        return 1
    fi

    mensaje="$(mktemp)"
    asunto="$(printf '%s' 'Falló el respaldo de MuniCAS' | base64 -w 0)"
    {
        printf 'From: MuniCAS <%s>\r\n' "${AVISO_REMITENTE}"
        printf 'To: <%s>\r\n' "${AVISO_CORREO}"
        printf 'Subject: =?UTF-8?B?%s?=\r\n' "${asunto}"
        printf 'Date: %s\r\n' "$(date -R)"
        printf 'MIME-Version: 1.0\r\n'
        printf 'Content-Type: text/plain; charset=UTF-8\r\n'
        printf 'Content-Transfer-Encoding: 8bit\r\n\r\n'
        printf 'El respaldo de hoy de MuniCAS falló.\r\n\r\n'
        printf 'Servidor: %s\r\nPaso: %s\r\nCódigo de salida: %s\r\n\r\n' "$(hostname)" "${paso_actual}" "${estado}"
        printf 'Detalle en el servidor: journalctl -t municas-respaldo --since today\r\n'
    } > "${mensaje}"

    if curl --silent --show-error --ssl-reqd --max-time 60 --url "${SMTP}" \
        --mail-from "${AVISO_REMITENTE}" --mail-rcpt "${AVISO_CORREO}" \
        --upload-file "${mensaje}" -K - <<< "user = \"resend:${RESEND_API_KEY_RESPALDOS}\""; then
        registrar "Aviso enviado a ${AVISO_CORREO}."
    else
        registrar "No se pudo enviar el aviso por correo."
    fi
    rm -f -- "${mensaje}"
}

al_salir() {
    local estado=$?
    if [[ -n ${temporal} ]]; then
        rm -f -- "${temporal}"
    fi
    if [[ -n ${temporal_archivos} ]]; then
        rm -f -- "${temporal_archivos}"
    fi
    if ((estado != 0)); then
        registrar "Respaldo FALLIDO en el paso «${paso_actual}» (código ${estado})."
        avisar_fallo "${estado}" || true
    fi
}
trap al_salir EXIT

# Solo se aceptan estas claves; el archivo no se ejecuta como código.
if [[ ! -r ${CONFIGURACION} ]]; then
    registrar "No se puede leer ${CONFIGURACION}."
    exit 1
fi
while IFS='=' read -r clave valor || [[ -n ${clave} ]]; do
    clave="${clave//[[:space:]]/}"
    valor="${valor%$'\r'}"
    valor="${valor#\"}"
    valor="${valor%\"}"
    case "${clave}" in
        AGE_RECIPIENT) AGE_RECIPIENT="${valor}" ;;
        AVISO_CORREO) AVISO_CORREO="${valor}" ;;
        AVISO_REMITENTE) AVISO_REMITENTE="${valor}" ;;
        RESEND_API_KEY_RESPALDOS) RESEND_API_KEY_RESPALDOS="${valor}" ;;
        *) ;;
    esac
done < "${CONFIGURACION}"

if [[ ${AGE_RECIPIENT} != age1* ]]; then
    registrar "AGE_RECIPIENT no es una llave pública de age."
    exit 1
fi

if [[ ${MUNICAS_RESPALDO_SIMULAR_FALLO:-0} == 1 ]]; then
    paso_actual="fallo simulado (MUNICAS_RESPALDO_SIMULAR_FALLO=1)"
    registrar "Fallo simulado para probar el aviso; no se toca MySQL ni R2."
    exit 1
fi

paso_actual="comprobación de herramientas"
for herramienta in mysqldump gzip tar sudo age rclone curl; do
    command -v "${herramienta}" > /dev/null
done

fecha="$(date -u +%Y%m%d-%H%M%S)"
nombre="municas-${fecha}.sql.gz.age"
nombre_archivos="municas-archivos-${fecha}.tar.gz.age"
temporal="$(mktemp "${TMPDIR:-/tmp}/municas-respaldo.XXXXXX")"
temporal_archivos="$(mktemp "${TMPDIR:-/tmp}/municas-archivos.XXXXXX")"

# --single-transaction: copia consistente sin bloquear las tablas InnoDB (FR-030). Con
# pipefail, un mysqldump a medias hace fallar todo y no se sube nada truncado (R-50).
paso_actual="volcado, compresión y cifrado"
registrar "Volcando ${BASE_DE_DATOS}."
mysqldump --defaults-extra-file="${CREDENCIALES_MYSQL}" \
    --single-transaction --quick --routines --triggers --events \
    --set-gtid-purged=OFF --no-tablespaces "${BASE_DE_DATOS}" \
    | gzip -c \
    | age -r "${AGE_RECIPIENT}" > "${temporal}"

if [[ ! -s ${temporal} ]]; then
    paso_actual="comprobación del archivo"
    registrar "El respaldo cifrado quedó vacío."
    exit 1
fi

# Archivos del servidor (logos): solo lectura, como www-data, con la regla de sudoers.
paso_actual="archivos: empaquetado y cifrado"
registrar "Empaquetando ${ALMACENAMIENTO}/app."
sudo -n -u www-data /usr/bin/tar --create --file=- --directory="${ALMACENAMIENTO}" app \
    | gzip -c \
    | age -r "${AGE_RECIPIENT}" > "${temporal_archivos}"

if [[ ! -s ${temporal_archivos} ]]; then
    paso_actual="comprobación del archivo de archivos"
    registrar "El respaldo cifrado de los archivos quedó vacío."
    exit 1
fi

paso_actual="subida a R2 (diario)"
rclone copyto "${temporal}" "${REMOTO}/diario/${nombre}"
registrar "Subido diario/${nombre} ($(stat -c %s "${temporal}") bytes)."
rclone copyto "${temporal_archivos}" "${REMOTO}/diario/${nombre_archivos}"
registrar "Subido diario/${nombre_archivos} ($(stat -c %s "${temporal_archivos}") bytes)."

# Copia semanal de los domingos en hora de Lima (R-51), con la misma retención para ambos.
if [[ $(TZ=America/Lima date +%u) == 7 ]]; then
    paso_actual="subida a R2 (semanal)"
    rclone copyto "${temporal}" "${REMOTO}/semanal/${nombre}"
    rclone copyto "${temporal_archivos}" "${REMOTO}/semanal/${nombre_archivos}"
    registrar "Subidos semanal/${nombre} y semanal/${nombre_archivos}."
fi

# Documentos y expedientes (R-95). Va al final: si falla, los volcados ya están en R2. copy
# nunca borra en el destino, así que lo que la aplicación elimina se conserva en el respaldo.
paso_actual="archivos del bucket"
registrar "Copiando el bucket municas-archivos a ${REMOTO_ARCHIVOS}"
rclone copy --immutable r2-archivos:municas-archivos "${REMOTO_ARCHIVOS}"

registrar "Respaldo terminado."
