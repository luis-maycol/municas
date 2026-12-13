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

## Respaldo del bucket `municas-archivos`

El mismo `respaldar.sh` de cada madrugada, después de subir los volcados, ejecuta `rclone copy --immutable r2-archivos:municas-archivos archivos-cifrados:` (spec 005, research R-95). Solo sube lo que falta en el destino y `rclone` nunca borra allí. Quien borra es una regla de ciclo de vida de R2 sobre el prefijo `archivos/`: cada copia vence a los 29 días y, si el archivo sigue vivo, el respaldo de esa madrugada lo vuelve a copiar ([regla de ciclo de vida](#regla-de-ciclo-de-vida-del-prefijo-archivos)). Si falla, llega el correo de siempre con el paso «archivos del bucket».

Usa dos tokens de R2, creados desde el panel, y tres remotos en el `rclone.conf` del usuario `respaldos`:

| Remoto              | Qué es                                           | Token y permiso                                       |
| ------------------- | ------------------------------------------------ | ----------------------------------------------------- |
| `r2`                | Destino de los volcados (ya existe desde la 003) | «Object Read & Write», **solo** `municas-respaldos`   |
| `r2-archivos`       | Origen de la copia del bucket                    | «Object Read only», **solo** `municas-archivos`       |
| `archivos-cifrados` | `crypt` sobre `r2:municas-respaldos/archivos`    | Sin token propio: escribe con el de `r2` y cifra todo |

El `crypt` va sobre `r2` y no sobre `r2-archivos` porque es el destino: ahí se escribe lo cifrado. Ningún token del servidor puede escribir ni borrar en `municas-archivos`.

### Preparación, una sola vez

Hazla **antes** de que el `respaldar.sh` nuevo llegue al servidor; si no, el respaldo avisará un fallo cada noche (los volcados se suben igual).

1. **Panel de Cloudflare**, R2 Object Storage → **Manage API tokens**. Comprueba el token que ya usa `r2` (creado en la fase 14 del quickstart de la 003): permiso **Object Read & Write** y, en los buckets, **solo** `municas-respaldos`. Si es así, no lo toques. Si cubre otro bucket o todos, crea uno nuevo con esos valores, ponlo en `[r2]` (paso 3) y borra el anterior después de la comprobación.
2. En la misma pantalla, **Create API token**:
    1. Nombre: `municas-respaldos-lectura-archivos`.
    2. Permissions: **Object Read only**.
    3. Specify bucket(s): **Apply to specific buckets only** → solo `municas-archivos`.
    4. TTL: **Forever**. Sin filtro de IP.
    5. **Create API token**. Deja abierta la pantalla: el **Access Key ID** y el **Secret Access Key** se muestran una sola vez. Se pegan directamente en el archivo del paso siguiente.
3. **Servidor**, como administrador: abre la configuración con `sudo -u respaldos nano /home/respaldos/.config/rclone/rclone.conf` y agrega al final este remoto, sin tocar `[r2]`. El `endpoint` es el mismo de `[r2]`.

    ```ini
    [r2-archivos]
    type = s3
    provider = Cloudflare
    access_key_id = <del token de solo lectura>
    secret_access_key = <del token de solo lectura>
    region = auto
    endpoint = https://<ID_DE_CUENTA>.r2.cloudflarestorage.com
    acl = private
    no_check_bucket = true
    ```

4. **Servidor**: crea el remoto cifrado con `sudo -u respaldos -H rclone config` y estas respuestas:

    | Pregunta de `rclone`         | Respuesta                                     |
    | ---------------------------- | --------------------------------------------- |
    | Menú inicial                 | `n` (New remote)                              |
    | `name>`                      | `archivos-cifrados`                           |
    | `Storage>`                   | `crypt`                                       |
    | `remote>`                    | `r2:municas-respaldos/archivos`               |
    | `filename_encryption>`       | `standard`                                    |
    | `directory_name_encryption>` | `true`                                        |
    | Password                     | `g` (generar), `128` bits, `y` para aceptarla |
    | Password2 (sal)              | `g` (generar), `128` bits, `y` para aceptarla |
    | `Edit advanced config?`      | `n`                                           |
    | `Keep this remote?`          | `y`, y después `q` para salir                 |

5. **Copia fuera del servidor**: guarda la sección `[archivos-cifrados]` completa junto a la llave privada de `age` (tu gestor de contraseñas). Léela del archivo con `sudo grep -A4 '^\[archivos-cifrados\]' /home/respaldos/.config/rclone/rclone.conf` (no uses `rclone config show`: tapa las contraseñas con `*** ENCRYPTED ***`). Es un secreto: no la pegues en el repositorio ni en un chat. **Sin ella el respaldo no se puede restaurar.**
6. Comprueba que el archivo sigue siendo privado: `sudo stat -c '%a %U' /home/respaldos/.config/rclone/rclone.conf` (`600 respaldos`).
7. **Comprueba los permisos** antes del primer respaldo. **Servidor**:

    ```bash
    sudo -u respaldos -H rclone lsf r2-archivos:municas-archivos    # lista (o vacío), sin error
    sudo -u respaldos -H rclone lsf r2:municas-respaldos            # diario/ y semanal/
    sudo -u respaldos -H rclone lsf r2-archivos:municas-respaldos   # debe fallar: AccessDenied
    sudo -u respaldos -H rclone lsf r2:municas-archivos             # debe fallar: AccessDenied
    echo x | sudo -u respaldos -H rclone rcat r2-archivos:municas-archivos/prueba-sin-permiso.txt   # debe fallar
    ```

    Si el último **no** falla, el token tiene escritura: borra ese objeto desde el panel y crea el token de nuevo con «Object Read only».

8. Crea la [regla de ciclo de vida del prefijo `archivos/`](#regla-de-ciclo-de-vida-del-prefijo-archivos).

### Regla de ciclo de vida del prefijo `archivos/`

Lo que la aplicación borra (sustentos reemplazados o sin enviar, postulaciones de cuentas eliminadas) sale así del respaldo sin que nadie intervenga: **en un máximo de 30 días**, que es lo que prometen la política de privacidad, el consentimiento y el diálogo de eliminar la cuenta. La regla es de **29 días** porque R2 borra un objeto vencido normalmente dentro de las 24 horas siguientes ([documentación](https://developers.cloudflare.com/r2/buckets/object-lifecycles/)).

En el panel de Cloudflare (los nombres de los campos pueden variar un poco):

1. **R2 object storage** → bucket **`municas-respaldos`** → **Settings**.
2. En **Object Lifecycle Rules**, **Add rule**.
3. Nombre: `vencer-copias-de-archivos`.
4. Alcance: solo el prefijo `archivos/`, con la barra final. **Nunca** el bucket entero.
5. Acción: borrar los objetos **29 días** después de subidos.
6. **Save changes**.
7. Comprueba que en la lista siguen las reglas de `diario/` (7 días) y `semanal/` (28 días) sin cambios, y que ninguna regla se aplica al bucket `municas-archivos`: ahí están los expedientes vivos.

La regla también alcanza a las copias que ya existían (pueden tardar algo más la primera vez).

Ten presente:

- Desde que una copia vence hasta el respaldo siguiente (menos de un día), ese archivo vivo no tiene copia.
- Cada archivo vivo vuelve a pasar por el servidor para cifrarse una vez cada 29 días.
- **Si el paso «archivos del bucket» falla, arréglalo pronto**: las copias siguen venciendo y a los 29 días no quedaría ninguna. Si no se puede arreglar a tiempo, desactiva la regla mientras tanto (y entonces el plazo de 30 días no se está cumpliendo).

### Comprobación

**Servidor**, al día siguiente del primer despliegue:

```bash
sudo journalctl -t municas-respaldo --since today              # termina en «Respaldo terminado.»
sudo -u respaldos -H rclone ls archivos-cifrados:              # nombres legibles: tenants/…
sudo -u respaldos -H rclone ls r2:municas-respaldos/archivos   # nombres cifrados
sudo -u respaldos -H rclone cryptcheck r2-archivos:municas-archivos archivos-cifrados: --one-way
```

### Restauración

Se hace desde tu PC, porque ningún token del servidor puede escribir en `municas-archivos`. En el panel crea un token temporal **Object Read & Write** limitado a `municas-archivos` y `municas-respaldos` (TTL de 24 horas), y arma en la PC un `rclone.conf` con el remoto `[r2]` (con ese token temporal) y la sección `[archivos-cifrados]` que guardaste. Luego:

```bash
rclone copy archivos-cifrados: r2:municas-archivos
```

La copia incluye objetos que la aplicación había borrado en los últimos 30 días (rechazados, reemplazados, sin enviar o de cuentas eliminadas): vuelven al bucket, pero la base de datos los sigue dando por borrados. Si además restauras un volcado anterior a la eliminación de una cuenta, esa cuenta reaparece: vuelve a aprobar las eliminaciones resueltas después de la fecha del volcado. Al terminar, revoca el token temporal y borra el `rclone.conf` de la PC.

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

- Antes de reintentar, revisa la causa en `shared/storage/logs/` y en `/var/log/supervisor/` (`municas-cola.log`, `municas-verificacion.log` y `municas-constancias.log`). Reintentar sin corregir solo vuelve a fallar.
- Una invitación cuyo enlace ya venció no se reintenta: se envía otra desde el panel.
- `php artisan queue:prune-failed --hours=720` borra los fallidos de más de 30 días. No uses `queue:flush` sin revisar antes la lista.
- Para ver si los procesadores trabajan: `sudo supervisorctl status` (todos `RUNNING`). Hay tres grupos de dos procesos: `municas-cola` (cola `default`: correos y avisos), `municas-verificacion` (PDF subidos) y `municas-constancias` (constancias en PDF).
- Si cambias `deploy/servidor/supervisor-municas.conf`, el despliegue no lo instala solo: cópialo a `/etc/supervisor/conf.d/municas.conf` y ejecuta `sudo supervisorctl reread && sudo supervisorctl update`.

## Reinicios por actualizaciones de seguridad

`unattended-upgrades` instala solo las actualizaciones de seguridad de Ubuntu y nunca reinicia solo (research R-43). MySQL viene del repositorio de Oracle, que queda fuera, así que no se actualiza ni se reinicia sin aviso.

1. **Servidor**, cada semana: `cat /var/run/reboot-required.pkgs 2>/dev/null` lista los paquetes que piden reinicio. `apt list --upgradable 2>/dev/null | grep -i mysql` muestra si hay versión nueva de MySQL.
2. Elige un momento sin cierres de convocatoria (nunca cerca de las 23:59 de Lima) y fuera de las 03:00 a 04:30 de Lima (anonimización, respaldo y limpiezas).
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

## Bucket de documentos `municas-archivos`

Los documentos de las convocatorias (bases, formatos, adjuntos de comunicados) viven en el bucket **privado** `municas-archivos` de Cloudflare R2, separado de `municas-respaldos` (spec 004, research R-67). Los PDF nunca pasan por PHP: el navegador sube con una URL prefirmada de 15 min y descarga con otra de 5 min. La configuración inicial está en las tareas manuales del [quickstart de la 004](../specs/004-convocatorias-portal/quickstart.md#tareas-manuales-de-infraestructura-producción).

- **Nunca** actives el acceso público del bucket ni un dominio público (`r2.dev` o propio): expondría borradores y documentos rechazados.
- No confundas el bucket con los archivos de respaldo `municas-archivos-<fecha>.tar.gz.age` del bucket `municas-respaldos`: son cosas distintas.

### CORS

Sin la regla CORS, el navegador bloquea la subida (el `PUT` directo). En el panel de Cloudflare, R2 → `municas-archivos` → **Settings → CORS Policy**, la política es exactamente:

```json
[
    {
        "AllowedOrigins": ["https://<DOMINIO>"],
        "AllowedMethods": ["PUT"],
        "AllowedHeaders": ["content-type"],
        "MaxAgeSeconds": 3600
    }
]
```

Al [migrar a un dominio propio](#migrar-a-un-dominio-propio), cambia `AllowedOrigins` por `https://<NUEVO>` en el mismo momento que `APP_URL`. Las descargas no necesitan CORS: son una redirección normal del navegador.

Si una subida falla en la consola del navegador con un error de CORS, revisa que el origen coincida con `APP_URL` (con `https://` y sin `/` final).

### Rotación del token de R2

El token es «Object Read & Write» limitado al bucket `municas-archivos`. Rótalo una vez al año, si se expuso o si alguien con acceso deja el proyecto:

1. **Panel de Cloudflare**, R2 → **Manage API tokens**: crea un token nuevo con el mismo permiso y el mismo bucket. No borres aún el anterior.
2. **Servidor**, como administrador, sin mostrar los valores en la terminal:

    ```bash
    ENV=/var/www/municas/shared/.env
    read -rs CLAVE; sudo -u deploy sed -i "s|^R2_ARCHIVOS_ACCESS_KEY_ID=.*|R2_ARCHIVOS_ACCESS_KEY_ID=$CLAVE|" $ENV
    read -rs CLAVE; sudo -u deploy sed -i "s|^R2_ARCHIVOS_SECRET_ACCESS_KEY=.*|R2_ARCHIVOS_SECRET_ACCESS_KEY=$CLAVE|" $ENV
    unset CLAVE
    cd /var/www/municas/current
    sudo -u deploy php artisan config:cache && sudo -u deploy php artisan queue:restart
    ```

3. Comprueba que sigue funcionando: abre una base publicada desde el portal (redirección y PDF) y sube un documento de prueba a un borrador (pasa a «Verificado»).
4. Recién entonces borra el token anterior en el panel de Cloudflare. Las URL ya firmadas con él dejan de servir, pero vencen en minutos de todos modos.

### Qué no se borra

- **Nunca** se borra a mano un objeto de una convocatoria que salió de borrador: los documentos `verificado` son la versión pública y los reemplazos dejan el anterior (marcado `reemplazado_en`). La aplicación tampoco los borra.
- La aplicación solo borra: los documentos `pendiente` de más de 24 h (tarea programada, abajo), los `rechazado` al verificarse y los de un borrador que se elimina o se quita.
- El bucket se respalda cada día aparte de los volcados: ver [Respaldo del bucket `municas-archivos`](#respaldo-del-bucket-municas-archivos).

## Tareas programadas de las convocatorias

Las ejecuta el `schedule:run` de cada minuto de la 003 (spec 004). Para ver que están registradas, **Servidor**, como `deploy`, desde `/var/www/municas/current`:

```bash
php artisan schedule:list | grep convocatorias
```

- **`municas:avanzar-convocatorias`**, cada minuto, sin solaparse (R-65). Mueve con la hora de la BD `publicada → en_postulacion → cerrada → en_evaluacion` según el cronograma, audita cada cambio (`convocatoria.transicion_automatica`) y borra la caché del portal si cambió algo. Es repetible: correrlo a mano (`php artisan municas:avanzar-convocatorias`) no hace daño y pone al día las convocatorias si el cron estuvo detenido. Mientras tanto, el portal ya muestra el estado correcto (estado efectivo, R-64); lo que se atrasa es el estado guardado y la auditoría.
- **`municas:limpiar-documentos-pendientes`**, diario a las 03:30 de Lima (R-67). Borra las filas `pendiente` de más de 24 h (subidas que nadie confirmó) y sus objetos del bucket. Es repetible; no toca documentos verificados ni rechazados.

Si una de las dos falla, el error queda en `shared/storage/logs/`. Corrige la causa y córrela a mano.

## Caché del portal de convocatorias

El portal (`/convocatorias`, el detalle y `/{slug}`) lee de la caché de Redis un índice de convocatorias y una entrada por detalle, que vencen a la hora y se borran después de cada cambio visible (R-69). Si Redis falla, el portal lee de MySQL sin caer.

El interruptor es `MUNICAS_CACHE_CONVOCATORIAS` en `shared/.env` (por defecto `true`). Apagarlo solo sirve para medir o para descartar la caché ante una sospecha de datos viejos; en el pico del cierre debe estar encendido.

**Medir con la caché apagada**, como `deploy`, desde `/var/www/municas/current`, fuera del horario de cierres:

```bash
sed -i 's/^MUNICAS_CACHE_CONVOCATORIAS=.*/MUNICAS_CACHE_CONVOCATORIAS=false/' /var/www/municas/shared/.env
php artisan config:cache
for i in 1 2 3 4 5; do curl -s -o /dev/null -w '%{time_starttransfer}\n' https://<DOMINIO>/convocatorias; done
```

Repite la medición con `true` (y `php artisan config:cache`) y compara los tiempos hasta el primer byte. Para una carga real, usa el script de k6 de la sesión de pruebas de carga (`tests/carga/portal.js`, P5 del quickstart de la 004) con cada valor. **Al terminar, deja el interruptor en `true`** y vuelve a correr `php artisan config:cache`.

## Sesión de pruebas de carga

Los scripts de k6 son `tests/carga/portal.js` (SC-003 de la 004, 1 000 visitantes) y `tests/carga/resultados.js` (SC-008 de la 006, 500 visitantes). La cabecera de cada uno explica sus variables y los datos que necesita.

**Nunca durante el cierre real de una convocatoria ni en horas de uso**: la carga compite con los postulantes por el mismo servidor. Antes de empezar, comprueba en `/convocatorias` que ninguna convocatoria real cierra ese día.

La página pública de resultados acepta 60 peticiones por minuto de cada IP (`MUNICAS_LIMITE_RESULTADOS`). Desde una sola PC, todos los visitantes de k6 comparten IP, así que hay que ampliar el límite durante la sesión. Solo hace falta para `resultados.js`: las páginas de `portal.js` no tienen límite.

1. **Ampliar el límite. Servidor**, como `deploy`. La primera línea agrega la variable si aún no existe:

    ```bash
    cd /var/www/municas/current
    grep -q '^MUNICAS_LIMITE_RESULTADOS=' /var/www/municas/shared/.env || printf '\nMUNICAS_LIMITE_RESULTADOS=60\n' >> /var/www/municas/shared/.env
    sed -i 's/^MUNICAS_LIMITE_RESULTADOS=.*/MUNICAS_LIMITE_RESULTADOS=20000/' /var/www/municas/shared/.env
    php artisan config:cache
    ```

    Con 500 visitantes, el script hace hasta unas 12 000 peticiones por minuto a esa página (unas 24 por visitante); 20 000 deja margen. Si subes `VUS`, sube el límite en proporción.

2. **Comprobarlo. PC**: la cabecera debe decir `20000`.

    ```bash
    curl -sI https://<DOMINIO>/<SLUG>/convocatorias/<ID>/resultados | grep -i x-ratelimit-limit
    ```

3. **Correr k6. PC**, desde la raíz del repositorio. Empieza con pocos visitantes y sigue solo si no hay errores:

    ```bash
    k6 run -e BASE_URL=https://<DOMINIO> -e SLUG=<SLUG> -e CONVOCATORIA_ID=<ID> -e VUS=50 -e RAMPA=1 tests/carga/resultados.js
    k6 run -e BASE_URL=https://<DOMINIO> -e SLUG=<SLUG> -e CONVOCATORIA_ID=<ID> -e RAMPA=1 tests/carga/resultados.js
    k6 run -e BASE_URL=https://<DOMINIO> -e SLUG=<SLUG> -e CONVOCATORIA_ID=<ID> -e RAMPA=1 tests/carga/portal.js
    ```

    `portal.js` necesita una convocatoria en postulación y `resultados.js`, una con resultados publicados: el `<ID>` no es el mismo. Si el sitio deja de responder, corta k6 con Ctrl+C.

4. **Restaurar el límite a 60. Servidor**, como `deploy`, siempre, también si la prueba falló o se cortó: con el límite ampliado, cualquiera puede descargar en masa los nombres publicados.

    ```bash
    cd /var/www/municas/current
    sed -i 's/^MUNICAS_LIMITE_RESULTADOS=.*/MUNICAS_LIMITE_RESULTADOS=60/' /var/www/municas/shared/.env
    php artisan config:cache
    ```

    Repite la comprobación del paso 2: la cabecera debe decir `60`.

5. Anota las cifras (p95, errores y visitantes) en la `checklists/verificacion-manual.md` de la 004 (P5) y de la 006 (T575).

## Avisos por correo y asistente virtual

Feature 007. Los avisos al postulante salen solos; el asistente del portal se enciende y se apaga con una variable del servidor, sin desplegar.

### Encender y apagar el asistente

El portal muestra el botón del asistente solo si `MUNICAS_ASISTENTE_URL` tiene valor (R-128). **Servidor**, como `deploy`, desde `/var/www/municas/current`:

```bash
# Encender
sed -i 's|^MUNICAS_ASISTENTE_URL=.*|MUNICAS_ASISTENTE_URL=/asistente/preguntar|' /var/www/municas/shared/.env
php artisan config:cache

# Apagar (por ejemplo, ante un incidente o la cuota agotada)
sed -i 's|^MUNICAS_ASISTENTE_URL=.*|MUNICAS_ASISTENTE_URL=|' /var/www/municas/shared/.env
php artisan config:cache
```

Si la línea no existe en `shared/.env`, agrégala a mano la primera vez. Apagado, el catálogo, la página de la municipalidad y el detalle no muestran el botón; el Worker sigue desplegado pero nadie lo llama desde el portal.

Comprobación, con el asistente encendido:

```bash
curl -sI https://<DOMINIO>/convocatorias/contexto-asistente     # 200, X-Robots-Tag: noindex, nofollow, Cache-Control: public, max-age=300, sin Set-Cookie
curl -s -X POST https://<DOMINIO>/asistente/preguntar \
  -H 'Origin: https://<DOMINIO>' -H 'Content-Type: application/json' \
  -d '{"pregunta":"¿Qué convocatorias hay abiertas?"}'           # 200 con respuesta y enlaces; con otro Origin, 403
```

### Cambiar de modelo

El modelo está en `workers/asistente/wrangler.jsonc`, en `vars.MODELO` (por defecto `@cf/google/gemma-4-26b-a4b-it`; respaldo `@cf/zai-org/glm-4.7-flash`, R-124). **PC**: cambia el valor en una rama, abre el PR y fusiónalo; el job `workers` del CI lo despliega con la versión fijada de wrangler. No hay que tocar código ni el servidor. Después, repite la batería: `node workers/asistente/pruebas/medir.mjs https://<DOMINIO>` (p95 < 5 s y 15/15 negativas personales).

Sin los secretos `CLOUDFLARE_API_TOKEN` y `CLOUDFLARE_ACCOUNT_ID` en el repositorio, el job `workers` avisa y no despliega: el cambio no llega a Cloudflare aunque el run quede verde.

### Uso de neuronas y cuota de Workers AI

El asistente usa el plan gratuito de Workers AI (10 000 neuronas al día, FR-030). Para ver el uso: panel de Cloudflare → _AI_ → _Workers AI_ → uso del día.

Al agotarse la cuota, la IA rechaza las llamadas y el Worker responde 503 con «El asistente no está disponible en este momento. Revisa la convocatoria o vuelve a intentarlo más tarde.». El resto del portal no se ve afectado y la cuota se renueva al día siguiente (00:00 UTC). Si se agota seguido, apaga el asistente en el pico de cierres. Los límites por IP (10 por minuto y 4 cada 10 segundos, respuesta 429) son aproximados y por ubicación del borde: frenan el abuso casual, pero el tope real es la cuota.

El Worker no guarda conversaciones ni registra las preguntas (`observability` desactivado, FR-024).

### Revisar los avisos enviados

Cada aviso deja una fila en `avisos_enviados` (sin correo ni contenido): `tipo`, `referencia`, `postulacion_id`, `created_at` (cuando se encoló) y `enviado_en` (cuando salió; nulo si aún no salió o falló). La `referencia` depende del tipo:

| `tipo`                   | `referencia`          |
| ------------------------ | --------------------- |
| `postulacion_recibida`   | ID de la postulación  |
| `resultados_publicados`  | ID de la publicación  |
| `reclamo_resuelto`       | ID del reclamo        |
| `convocatoria_concluida` | ID de la convocatoria |

**«¿A quiénes les llegó el aviso de esta publicación?»**, con la consola de MySQL del servidor (solo lectura):

```sql
SELECT a.postulacion_id, a.created_at, a.enviado_en
FROM avisos_enviados a
WHERE a.tipo = 'resultados_publicados' AND a.referencia = <ID de la publicación>
ORDER BY a.postulacion_id;
```

Para el ID de la publicación: `SELECT id, etapa, numero, publicada_en FROM publicaciones WHERE convocatoria_id = <ID> ORDER BY id;`. Resumen por tipo y estado:

```sql
SELECT tipo, referencia, COUNT(*) AS avisos, SUM(enviado_en IS NULL) AS sin_enviar
FROM avisos_enviados
GROUP BY tipo, referencia
ORDER BY tipo, referencia;
```

Las horas están en UTC (réstales 5 horas para la hora de Lima).

Los avisos van por la cola `default` (procesos `municas-cola` de Supervisor), con dos reintentos (a 1 y a 5 minutos). Una fila con `enviado_en` nulo después de varios minutos indica que el correo no salió: revisa `php artisan queue:failed` y sigue [Revisión de trabajos fallidos](#revisión-de-trabajos-fallidos). Reintentar un aviso fallido no lo duplica: solo sale si su fila sigue sin enviar.

### Cuota de correos de Resend

El plan gratuito de Resend permite **100 correos al día** (avisos, invitaciones y correos de la cuenta juntos). Alcanza para las pruebas y la presentación, pero una publicación con muchas postulaciones la agota: los correos que no caben fallan, quedan en `failed_jobs` y su fila de `avisos_enviados` queda con `enviado_en` nulo. Al día siguiente se pueden reintentar con `php artisan queue:retry`. Para una municipalidad real hace falta un plan de pago (fuera de alcance de la feature 007).

## Actualizar el catálogo de provincias del INEI

Los 25 departamentos y las 196 provincias se cargan desde `database/data/ubigeo-provincias.csv` con la migración `2026_11_26_000003_cargar_catalogo_ubigeo`, que hace `upsert` por código (R-62). Si el INEI crea o renombra una provincia:

1. **PC**: actualiza el CSV con la fuente del INEI (mismo formato y cabecera: `codigo_provincia,provincia,codigo_departamento,departamento`) y anota la fuente en el registro de R-62.
2. Crea una migración **nueva** (`php artisan make:migration actualizar_catalogo_ubigeo_<aaaa>`) que vuelva a leer el CSV y haga el mismo `upsert` que la original. **Nunca** edites la migración que ya corrió: en producción no se volvería a ejecutar.
3. Ajusta `Migraciones/CatalogoUbigeoTest` al nuevo total y corre `composer check`.
4. El despliegue corre la migración solo. Comprueba en el servidor: `sudo -u deploy php artisan tinker --execute 'echo App\Models\Provincia::count();'`.

No borres una provincia del catálogo: las municipalidades guardan su código. Si una desaparece, se decide aparte cómo reasignarlas.
