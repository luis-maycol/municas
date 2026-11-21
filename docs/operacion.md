# Operación de MuniCAS en producción

Procedimientos del servidor de producción (spec 003, [contrato de operación](../specs/003-despliegue-produccion/contracts/operacion.md)). La primera puesta en marcha está en el [quickstart de la 003](../specs/003-despliegue-produccion/quickstart.md).

- `<DOMINIO>` es el dominio configurado en `APP_URL` (research R-60).
- Las contraseñas, llaves y tokens nunca se escriben aquí: solo se nombran (FR-028, FR-029).
- **Servidor** indica un comando por SSH; **PC**, uno en Git Bash de tu computadora.

## Despliegue manual de emergencia

Para cuando GitHub Actions no está disponible (FR-024). Se publica exactamente lo mismo que el CI: el artefacto se construye en tu PC, nunca en el servidor (research R-40). La llave de despliegue vive solo en GitHub, así que se copia con tu llave de administración.

1. **PC**, en Git Bash, en una carpeta aparte (no en tu copia de trabajo, para no perder sus dependencias de desarrollo):

    ```bash
    git clone --branch main <URL_DEL_REPOSITORIO> municas-emergencia && cd municas-emergencia
    composer install --no-dev --optimize-autoloader --no-interaction
    npm ci && npm run build:ssr && npm prune --omit=dev
    VERSION="$(date -u +%Y%m%d-%H%M%S)-$(git rev-parse --short=7 HEAD)"
    tar -czf "../${VERSION}.tar.gz" --exclude=./.git --exclude=./.github --exclude=./tests --exclude=./.env .
    scp -i ~/.ssh/municas_admin "../${VERSION}.tar.gz" <ADMIN>@<IP_DEL_VPS>:/tmp/
    echo "${VERSION}"
    ```

2. **Servidor**, como administrador, con el nombre que imprimió el paso anterior:

    ```bash
    V=<VERSION>
    sudo -u deploy mkdir /var/www/municas/releases/$V
    sudo -u deploy tar -xzf /tmp/$V.tar.gz -C /var/www/municas/releases/$V && rm /tmp/$V.tar.gz
    sudo -u deploy bash /var/www/municas/releases/$V/deploy/desplegar.sh $V
    ```

3. El script hace lo mismo que en el CI: migraciones, cambio atómico, salud y vuelta atrás si la salud falla. Su salida queda en `/var/www/municas/shared/storage/logs/despliegues/<VERSION>.log`.

## Vuelta atrás

Vuelve a una versión anterior con el mismo cambio atómico, sin compilar nada (FR-024). Se conservan las 5 últimas versiones publicadas. **No revierte migraciones** (ver la regla siguiente).

**Servidor**, como administrador:

```bash
ls /var/www/municas/releases                        # versiones disponibles, AAAAMMDD-HHMMSS-sha7
readlink -f /var/www/municas/current                # la activa
sudo -u deploy bash /var/www/municas/current/deploy/revertir.sh               # a la anterior
sudo -u deploy bash /var/www/municas/current/deploy/revertir.sh <VERSION>     # a una en particular
```

El script reinicia colas y SSR y comprueba `/up`; termina con 0 si la salud responde. Su salida queda en `shared/storage/logs/despliegues/reversiones.log`. El siguiente despliegue desde `main` vuelve a publicar la versión nueva: corrige antes el problema en `main` (o revierte el commit).

## Migraciones compatibles con la versión anterior

Las migraciones corren **antes** de activar la versión nueva, y la vuelta atrás no las revierte (FR-017, FR-021). Durante unos segundos, y después de cualquier vuelta atrás, la versión anterior trabaja con el esquema nuevo. Por eso cada migración MUST funcionar con el código de la versión anterior:

- **Permitido en un despliegue**: crear tablas, agregar columnas que acepten `NULL` o tengan valor por defecto, agregar índices, ampliar un tipo (por ejemplo, más caracteres).
- **En dos despliegues** (primero agregar, después quitar):
    - Renombrar una columna: (1) agregar la nueva, escribir en ambas y copiar los datos; (2) cuando ningún código lea la vieja, eliminarla.
    - Eliminar una columna o tabla: (1) quitar todo uso en el código; (2) eliminarla en un despliegue posterior.
    - Volver obligatoria una columna: (1) agregarla con valor por defecto y llenarla; (2) quitar el valor por defecto o agregar la restricción.
- **Nunca** en una migración: borrar datos que la versión anterior necesita, ni cambiar el significado de una columna existente.
- Una migración que falla deja la versión anterior activa (el script se detiene antes del cambio). Corrige con una migración nueva; no edites una que ya corrió en producción.

## Actualización de los rangos de Cloudflare

Cloudflare publica sus rangos en https://www.cloudflare.com/ips-v4 e https://www.cloudflare.com/ips-v6. La lista del repositorio, `deploy/servidor/rangos-cloudflare.txt`, alimenta a la vez el firewall (`ufw`) y los proxies de confianza de Laravel (FR-007, FR-008). Si Cloudflare agrega un rango y no se actualiza, el tráfico que llegue por ese rango no entra al servidor.

1. **PC**, una vez al mes o ante un aviso de Cloudflare, compara la lista con la publicada:

    ```bash
    diff <({ curl -s https://www.cloudflare.com/ips-v4; echo; curl -s https://www.cloudflare.com/ips-v6; echo; } | sed '/^$/d') deploy/servidor/rangos-cloudflare.txt
    ```

2. Si hay diferencias, reemplaza el archivo (un rango por línea, sin comentarios) en una rama, abre un pull request y fusiónalo. El despliegue regenera la configuración en caché de Laravel con la lista nueva.
3. **Servidor**, como administrador, cuando el despliegue termine:

    ```bash
    sudo bash /var/www/municas/current/deploy/servidor/aplicar-rangos-cloudflare.sh
    sudo ufw status numbered | grep -c cloudflare     # una regla por rango y por familia
    ```

4. Comprueba que `https://<DOMINIO>/up` responde 200.

## Separar la base de datos

`config/database.php` ya separa la conexión de escritura (`DB_HOST`) y la de lectura (`DB_READ_HOST`, con `sticky`), así que separar MySQL a otra máquina no cambia código (FR-014, research R-56).

1. **Servidor nuevo**: MySQL 8.4 con `mysql-municas.cnf`, pero `bind-address` en su IP de la red privada de Contabo, TLS activo y `ufw` que permita `3306/tcp` solo desde la IP privada del servidor de aplicación.
2. Crea `municas_app` y `respaldo` para la IP privada del servidor de aplicación (no `%`) con `REQUIRE SSL`, con los mismos permisos de la fase 6 del quickstart.
3. **Servidor de aplicación**, en una ventana sin convocatorias por cerrar: `php artisan down` desde `current`, como `deploy`; vuelca la base con el procedimiento de respaldo y cárgala en el servidor nuevo; compara conteos como en la restauración.
4. Edita `/var/www/municas/shared/.env`: `DB_HOST` con la IP privada, `MYSQL_ATTR_SSL_CA` con la ruta del certificado de la CA y, cuando exista réplica, `DB_READ_HOST`. Actualiza `host=` en `/etc/municas/respaldo.cnf`.
5. Como `deploy`, desde `current`: `php artisan config:cache`, `php artisan queue:restart`, `php artisan inertia:stop-ssr` y `php artisan up`.
6. Comprueba `/up`, un inicio de sesión y un respaldo manual. Deja el MySQL local detenido (no borrado) hasta validar una semana.

## Restauración de un respaldo

Se prueba al menos una vez en una base separada de producción, registrando resultado y duración (FR-034, SC-009), y es el mismo camino si se pierde el servidor. El respaldo se descifra **en tu PC**: la llave privada de `age` nunca entra al servidor (FR-032, research R-50).

**Preparación, una sola vez. Servidor**, como administrador. Crea la base de prueba y un usuario de MySQL que solo puede tocarla, para cargar datos por SSH sin `sudo`:

```bash
CLAVE=$(openssl rand -hex 24)
sudo mysql <<SQL
CREATE DATABASE municas_restauracion CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'restauracion'@'localhost' IDENTIFIED BY '$CLAVE';
GRANT ALL PRIVILEGES ON municas_restauracion.* TO 'restauracion'@'localhost';
SQL
printf '[client]\nuser=restauracion\npassword=%s\n' "$CLAVE" > ~/.my.cnf && chmod 600 ~/.my.cnf
unset CLAVE
```

**Prueba**:

1. **Servidor**: para comparar contra datos que no cambian, haz un respaldo justo antes, en un momento tranquilo, y anota los conteos de producción:

    ```bash
    sudo -u respaldos -H bash /var/www/municas/current/deploy/servidor/respaldar.sh
    sudo mysql -N municas -e "SHOW TABLES" | while read -r t; do echo "$t $(sudo mysql -N municas -e "SELECT COUNT(*) FROM \`$t\`")"; done > ~/conteos-produccion.txt
    ```

2. **Panel de Cloudflare**, R2 → `municas-respaldos` → `diario/`: descarga el archivo más reciente (`municas-AAAAMMDD-HHMMSS.sql.gz.age`).
3. **PC**: copia la llave privada de tu gestor de contraseñas a `municas-respaldos.key`, descifra y envía el contenido por SSH, midiendo la duración:

    ```bash
    time ( age -d -i municas-respaldos.key municas-AAAAMMDD-HHMMSS.sql.gz.age \
      | gunzip -c \
      | sed -E 's/DEFINER=`[^`]+`@`[^`]+`//g' \
      | ssh -i ~/.ssh/municas_admin <ADMIN>@<IP_DEL_VPS> "mysql municas_restauracion" )
    rm municas-respaldos.key
    ```

    El `sed` quita los `DEFINER` de rutinas o disparadores, si los hubiera, que el usuario `restauracion` no puede asignar. Sin la llave el archivo es ilegible: compruébalo una vez con `age -d` sin `-i` o con otra llave (fila 19).

4. **Servidor**: compara las tablas y las filas:

    ```bash
    mysql -N municas_restauracion -e "SHOW TABLES" | while read -r t; do echo "$t $(mysql -N municas_restauracion -e "SELECT COUNT(*) FROM \`$t\`")"; done > ~/conteos-restauracion.txt
    diff ~/conteos-produccion.txt ~/conteos-restauracion.txt && echo "Coinciden"
    ```

5. **Archivos (logos)**. **Servidor**, justo después del respaldo del paso 1: `sudo find /var/www/municas/shared/storage/app -type f | wc -l`. **PC**, con el `municas-archivos-AAAAMMDD-HHMMSS.tar.gz.age` del mismo día descargado de R2 (y la llave en `municas-respaldos.key`, antes de borrarla):

    ```bash
    age -d -i municas-respaldos.key municas-archivos-AAAAMMDD-HHMMSS.tar.gz.age | tar -tzf - | grep -vc '/$'
    ```

    Ambos números deben coincidir (FR-030a).

6. Registra en la fila 21 de la verificación manual: fecha, archivos restaurados, número de tablas, si coinciden las filas y los archivos, y la duración que mostró `time`.
7. **Limpieza**: la base restaurada tiene datos personales. Vacíala con `mysql -e "DROP DATABASE municas_restauracion; CREATE DATABASE municas_restauracion CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"` y borra `~/conteos-*.txt` y el archivo descargado.

**Si se perdió el servidor**: prepara uno nuevo con el quickstart (fases 4 a 8) y, en el paso 3, envía el contenido a la base `municas` con un usuario con permisos sobre ella. Los archivos se recuperan descifrando en la PC (`age -d -i municas-respaldos.key municas-archivos-<fecha>.tar.gz.age > archivos.tar.gz`), copiando `archivos.tar.gz` con `scp` a `/tmp/` del servidor y, en una sesión SSH normal, con `sudo -u www-data tar -xzf /tmp/archivos.tar.gz -C /var/www/municas/shared/storage && rm /tmp/archivos.tar.gz`; después borra `archivos.tar.gz` de la PC. Se pierden como máximo los datos desde el último respaldo (SC-009).

## Abrir y volver a cerrar el registro de postulantes

Producción no admite datos personales reales de postulantes hasta el acuerdo de tratamiento de datos: el registro está cerrado (FR-038). Para una demostración se abre de forma temporal y se vuelve a cerrar al terminar (FR-038b).

**Abrir**, como `deploy`:

```bash
cd /var/www/municas/current
sed -i 's/^MUNICAS_REGISTRO_POSTULANTES=.*/MUNICAS_REGISTRO_POSTULANTES=abierto/' /var/www/municas/shared/.env
php artisan config:cache
```

Comprueba que `/register` muestra el formulario con el aviso «usa solo datos ficticios» y que el inicio de sesión ofrece «Crear cuenta».

**Cerrar**, al terminar la demostración: igual, con `cerrado`, y `php artisan config:cache`. Comprueba que `/register` muestra «El registro de postulantes abrirá pronto». Las cuentas creadas en la demostración siguen existiendo y pueden iniciar sesión; si deben eliminarse, se hace desde su propia cuenta o con el procedimiento de eliminación de la 001.

Sin la variable, o con un valor no reconocido, el registro queda cerrado en producción. Cuando exista el acuerdo, el valor definitivo es `abierto`.

## Revisión de trabajos fallidos

Las colas reintentan cada trabajo hasta 3 veces (`--tries=3`). Los que fallan las 3 quedan en la tabla `failed_jobs` con su excepción, sin perderse (FR-027). Un correo que no sale (proveedor caído, clave revocada) termina aquí.

**Servidor**, como `deploy`, desde `/var/www/municas/current`, al menos una vez por semana y siempre después de un incidente:

```bash
php artisan queue:failed                  # lista: identificador, cola, clase y fecha
php artisan queue:retry <ID>              # reintenta uno, ya corregida la causa
php artisan queue:retry all               # reintenta todos
php artisan queue:forget <ID>             # descarta uno que ya no tiene sentido reintentar
```

- Antes de reintentar, revisa la causa en `shared/storage/logs/` y en `/var/log/supervisor/municas-cola.log`. Reintentar sin corregir solo vuelve a fallar.
- Una invitación cuyo enlace ya venció no se reintenta: se envía otra desde el panel.
- `php artisan queue:prune-failed --hours=720` borra los fallidos de más de 30 días. No uses `queue:flush` sin revisar antes la lista.
- Para ver si los procesadores trabajan: `sudo supervisorctl status municas-cola:*` (todos `RUNNING`).

## Reinicios por actualizaciones de seguridad

`unattended-upgrades` instala solo las actualizaciones de seguridad de Ubuntu y nunca reinicia solo (research R-43). MySQL viene del repositorio de Oracle, que queda fuera, así que no se actualiza ni se reinicia sin aviso.

1. **Servidor**, cada semana: `cat /var/run/reboot-required.pkgs 2>/dev/null` lista los paquetes que piden reinicio. `apt list --upgradable 2>/dev/null | grep -i mysql` muestra si hay versión nueva de MySQL.
2. Elige un momento sin cierres de convocatoria (nunca cerca de las 23:59 de Lima) y fuera de las 03:00 a 04:00 de Lima (anonimización y respaldo).
3. Para MySQL, actualiza con `sudo apt install --only-upgrade mysql-server` justo después de un respaldo correcto.
4. Reinicia con `sudo reboot`. Al volver: `sudo supervisorctl status` (todo `RUNNING`), `systemctl is-active mysql redis-server php8.3-fpm nginx` y `curl -sI https://<DOMINIO>/up`.

## Migrar a un dominio propio

El dominio es solo configuración (FR-006a, research R-60). Pasos para cambiar de `<DOMINIO>` a `<NUEVO>`, sin tocar el repositorio:

1. **Cloudflare**: zona y registro A con proxy para `<NUEVO>` (y `www` si es dominio raíz); Configuration, Cache y Compression Rules como en la fase 3 del quickstart; certificado de origen para `<NUEVO>` (y `www.<NUEVO>` si es raíz) en `/etc/ssl/municas/`.
2. **Correo**: `<NUEVO>` en Resend con DKIM, SPF y DMARC; `contacto@<NUEVO>` en Email Routing. Espera la verificación.
3. **Nginx**, como administrador:

    ```bash
    sed "s/__DOMINIO__/<NUEVO>/g" /var/www/municas/current/deploy/servidor/nginx-municas.conf | sudo tee /etc/nginx/sites-available/municas > /dev/null
    ```

    Agrega al final un bloque para el dominio anterior que solo redirija (`server_name <DOMINIO>;` con `listen 443 ssl`, su certificado de origen y `return 301 https://<NUEVO>$request_uri;`) y mantenlo algunos meses. `sudo nginx -t && sudo systemctl reload nginx`.

4. **`.env`**: `APP_URL`, `MAIL_FROM_ADDRESS` y `MUNICAS_CORREO_CONTACTO` con `<NUEVO>`; como `deploy`, desde `current`: `php artisan config:cache`, `php artisan queue:restart` y `php artisan inertia:stop-ssr`. Los scripts de despliegue y de medición leen el dominio de `APP_URL`.
5. **Efectos**: se pierden las sesiones abiertas, y las llaves de acceso registradas dejan de servir porque están ligadas al dominio de `APP_URL`. Esas cuentas entran con contraseña y doble factor y registran otra llave. Avisa al personal antes.
6. Repite las filas 1 a 6, 22, 23 y 27 de la verificación manual con `<NUEVO>`.
