# Quickstart: primera puesta en marcha de MuniCAS en producción

Guía para preparar el servidor por primera vez, en orden. Cada fase indica **dónde** se hace.

## Antes de empezar

- **Ninguna contraseña, llave privada o token va al chat, al repositorio ni a un archivo de esta guía.** Los escribes solo en los paneles, en tu gestor de contraseñas o directamente en el servidor. Los comandos generan varias claves sin mostrarlas. Las llaves **públicas** (SSH y `age`) no son secretas.
- Reemplaza `<IP_DEL_VPS>`, `<ADMIN>` (tu usuario de administración, por ejemplo `luis`) y `<DOMINIO>` (el nombre completo donde se publica MuniCAS). `<DOMINIO>` puede ser un **subdominio** de un dominio que ya tienes (por ejemplo `municas.<tu-dominio>`) o un **dominio raíz** propio, que lleva además su registro `www`; las fases 3, 7 y 9 indican qué cambia en cada caso. El dominio no está escrito en el código: vive en `APP_URL` y en la plantilla de Nginx, que lleva el marcador `__DOMINIO__`.
- Necesitas un gestor de contraseñas y Git Bash en tu PC. Los comandos marcados **PC** van en Git Bash; los marcados **Servidor**, por SSH.
- Las fases 1 a 3 se pueden hacer ya. Desde la fase 4 hacen falta los archivos de `deploy/servidor/`, que crea la implementación de la 003.
- **No fusiones la rama a `main` antes de la fase 11**: la fusión dispara el despliegue.

## Fase 1. Llaves en tu PC

**PC**:

```bash
ssh-keygen -t ed25519 -f ~/.ssh/municas_admin -C "admin municas"     # con frase de paso
ssh-keygen -t ed25519 -f ~/.ssh/municas_deploy -N "" -C "github-actions municas"
winget install FiloSottile.age
age-keygen -o municas-respaldos.key   # imprime la llave pública (age1...): anótala
```

Guarda el contenido de `municas-respaldos.key` en tu gestor de contraseñas, haz una copia fuera de línea y **borra el archivo** de la PC. Sin esa llave los respaldos no se pueden leer.

## Fase 2. Contabo

**Panel de Contabo**:

1. Contrata Cloud VPS 4, región Estados Unidos Este, imagen Ubuntu 24.04.
2. Define la contraseña de root desde tu gestor; si el pedido lo permite, agrega el contenido de `~/.ssh/municas_admin.pub`.
3. Anota la IP.

## Fase 3. Cloudflare: el dominio

`<DOMINIO>` es el nombre completo donde se publica MuniCAS. Hay dos casos:

- **Subdominio** de un dominio que ya tienes (por ejemplo `municas.<tu-dominio>`): no se compra nada y la zona puede tener otros sitios tuyos.
- **Dominio raíz** propio (un dominio comprado solo para MuniCAS): la zona es solo de MuniCAS y lleva también `www.<DOMINIO>`, que Nginx redirige a `<DOMINIO>` (spec FR-002).

### Caso A: subdominio

**Panel de Cloudflare**:

1. **Si tu dominio ya está en Cloudflare**: entra a su zona y, en DNS, crea un registro A con proxy activado (nube naranja) con el nombre del subdominio (`municas`) y el contenido `<IP_DEL_VPS>`. No crees `www`: en un subdominio no se usa (spec FR-002).
2. **Si tu dominio aún no está en Cloudflare**: agrégalo en el plan gratuito, revisa que Cloudflare haya importado **todos** los registros actuales (correo, otros sitios) antes de seguir y anota sus dos nameservers. En el panel de tu registrador, reemplaza los nameservers por los dos de Cloudflare. Luego crea el registro A del punto 1.

**PC**: `nslookup -type=NS <tu-dominio>` debe mostrar los nameservers de Cloudflare, y `nslookup <DOMINIO>` debe responder con IP de Cloudflare (no la del VPS).

**Panel de Cloudflare** (ajustes; el SSL va en la fase 8). La zona puede tener otros sitios tuyos: donde se puede, el ajuste se limita al subdominio con una regla cuyo filtro es «Hostname equals `<DOMINIO>`».

- Rules → Configuration Rules, una regla para `<DOMINIO>`: **Email Address Obfuscation apagado** y **Rocket Loader apagado**.
- Security → Bots: **Bot Fight Mode apagado**. Es un ajuste de toda la zona (no admite reglas por nombre); afecta también a tus otros sitios del dominio.
- Rules → Cache Rules, una regla para `<DOMINIO>`: Browser TTL «Respect origin» (o, si toda la zona ya usa «Respect Existing Headers», no hace falta). No crees reglas de «Cache Everything».
- Rules → Compression Rules: una regla para `<DOMINIO>` con la acción **Enable Brotli and Gzip Compression** (el plan gratuito usa Zstandard por defecto).

### Caso B: dominio raíz

**Panel de Cloudflare**: agrega `<DOMINIO>` en el plan gratuito y anota sus dos nameservers. En el panel de tu registrador, reemplaza los nameservers por los dos de Cloudflare. En DNS crea, ambos con proxy activado (nube naranja):

1. Un registro A con el nombre `@` (`<DOMINIO>`) y el contenido `<IP_DEL_VPS>`.
2. Un registro CNAME con el nombre `www` y el contenido `<DOMINIO>`.

**PC**: `nslookup -type=NS <DOMINIO>` debe mostrar los nameservers de Cloudflare, y `nslookup <DOMINIO>` y `nslookup www.<DOMINIO>` deben responder con IP de Cloudflare (no la del VPS).

**Panel de Cloudflare** (ajustes; el SSL va en la fase 8). Como la zona es solo de MuniCAS, los ajustes se hacen a nivel de zona, sin reglas por nombre:

- **Email Address Obfuscation apagado** y **Rocket Loader apagado**.
- Caching → Configuration: Browser Cache TTL **«Respect Existing Headers»**. No crees reglas de «Cache Everything».
- Security → Bots: **Bot Fight Mode apagado**.
- Rules → Compression Rules: una regla con la condición **«Default Content Types»** y la acción **«Enable Brotli and Gzip Compression»** (el plan gratuito usa Zstandard por defecto).

## Fase 4. Base del servidor y endurecimiento

**Si no puedes entrar como root**: Contabo puede dejar la contraseña de root inutilizable. La vía que funcionó fue reinstalar Ubuntu 24.04 desde el panel de Contabo con la llave `municas_admin.pub` ya cargada y entrar con `ssh -i ~/.ssh/municas_admin root@<IP_DEL_VPS>`. La reinstalación cambia la llave del servidor: antes de conectarte, en la **PC**, borra la anterior con `ssh-keygen -R <IP_DEL_VPS>`.

**Servidor**, como root (`ssh root@<IP_DEL_VPS>`):

```bash
apt update && apt full-upgrade -y
timedatectl set-timezone UTC && timedatectl set-ntp true
adduser <ADMIN>                  # te pide la contraseña de sudo: desde tu gestor
usermod -aG sudo <ADMIN>
adduser --disabled-password --gecos "" deploy
adduser --system --group --home /home/respaldos --shell /usr/sbin/nologin respaldos
install -d -m 700 -o <ADMIN> -g <ADMIN> /home/<ADMIN>/.ssh
nano /home/<ADMIN>/.ssh/authorized_keys        # pega municas_admin.pub
chown <ADMIN>:<ADMIN> /home/<ADMIN>/.ssh/authorized_keys && chmod 600 /home/<ADMIN>/.ssh/authorized_keys
install -d -m 700 -o deploy -g deploy /home/deploy/.ssh
nano /home/deploy/.ssh/authorized_keys         # pega: restrict <contenido de municas_deploy.pub>
chown deploy:deploy /home/deploy/.ssh/authorized_keys && chmod 600 /home/deploy/.ssh/authorized_keys
fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile
echo '/swapfile none swap sw 0 0' >> /etc/fstab
```

**PC**: en **otra ventana**, sin cerrar la sesión de root, comprueba que entras con `ssh -i ~/.ssh/municas_admin <ADMIN>@<IP_DEL_VPS>` y que `sudo whoami` responde `root`. **No sigas si esto falla**: podrías quedarte fuera. La consola de Contabo es el último recurso.

**PC**: agrega esta entrada a `~/.ssh/config` para entrar con `ssh municas`. Sin `ServerAliveInterval` la sesión se corta cuando queda inactiva:

```text
Host municas
    HostName <IP_DEL_VPS>
    User <ADMIN>
    IdentityFile ~/.ssh/municas_admin
    IdentitiesOnly yes
    ServerAliveInterval 30
    ServerAliveCountMax 4
```

**PC**, desde la raíz del repositorio: `scp -i ~/.ssh/municas_admin -r deploy/servidor <ADMIN>@<IP_DEL_VPS>:~/municas-servidor`

**Servidor**, como `<ADMIN>`:

```bash
cd ~/municas-servidor
sudo apt install -y fail2ban unattended-upgrades
sed -i "s/__ADMIN__/$USER/" ssh-00-municas.conf
sudo cp ssh-00-municas.conf /etc/ssh/sshd_config.d/00-municas.conf
sudo sshd -t && sudo systemctl restart ssh
sudo sshd -T | grep -Ei 'passwordauthentication|permitrootlogin'     # no y no
sudo ufw default deny incoming && sudo ufw default allow outgoing
sudo ufw allow 22/tcp
sudo bash aplicar-rangos-cloudflare.sh
sudo ufw enable
sudo cp fail2ban-municas.local /etc/fail2ban/jail.d/ && sudo systemctl restart fail2ban
sudo fail2ban-client status sshd
sudo dpkg-reconfigure -plow unattended-upgrades                      # responde Sí
```

Comprueba otra vez, desde una ventana nueva, que puedes entrar antes de cerrar la actual.

## Fase 5. Instalar el stack

**Servidor**:

```bash
sudo apt install -y nginx supervisor redis-server age unzip curl \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-redis php8.3-mbstring php8.3-xml \
  php8.3-curl php8.3-zip php8.3-bcmath php8.3-intl php8.3-gd
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash -
sudo apt install -y nodejs
curl -fsSL https://rclone.org/install.sh | sudo bash
```

Para MySQL 8.4 hace falta el repositorio oficial (Ubuntu 24.04 solo trae 8.0). En dev.mysql.com/downloads/repo/apt mira el nombre del paquete `mysql-apt-config` vigente y su **MD5** publicado (en la instalación fue `mysql-apt-config_0.8.40-1_all.deb`). Descárgalo de repo.mysql.com y compara la suma antes de instalarlo:

```bash
cd /tmp
curl -fsSLO https://repo.mysql.com/mysql-apt-config_<versión>_all.deb
md5sum mysql-apt-config_<versión>_all.deb          # debe ser igual al MD5 publicado; si no, no lo instales
sudo dpkg -i mysql-apt-config_<versión>_all.deb    # elige mysql-8.4-lts
sudo apt update && sudo apt install -y mysql-server
rm mysql-apt-config_<versión>_all.deb
mysql --version                                    # 8.4
sudo mysql -e "SELECT user,host,plugin FROM mysql.user WHERE user='root'"     # plugin auth_socket
```

Si el instalador de MySQL pide contraseña de root, déjala vacía: root queda con autenticación por socket (`auth_socket`), es decir, solo entra con `sudo mysql` desde el servidor.

## Fase 6. Configurar MySQL y Redis

**Servidor**. Las claves se generan en memoria y no aparecen en pantalla:

```bash
cd ~/municas-servidor
sudo cp mysql-municas.cnf /etc/mysql/mysql.conf.d/
sudo mkdir -p /etc/systemd/system/mysql.service.d
sudo cp mysql-memoria.conf /etc/systemd/system/mysql.service.d/
sudo systemctl daemon-reload && sudo systemctl restart mysql
sudo install -d -m 755 -o deploy -g www-data /var/www/municas
sudo -u deploy install -d /var/www/municas/releases
sudo usermod -aG www-data deploy
id deploy                        # debe incluir el grupo www-data
# storage compartido: grupo www-data con setgid (2775), así los archivos nuevos heredan el grupo
S=/var/www/municas/shared/storage
sudo install -d -m 2775 -o deploy -g www-data /var/www/municas/shared $S \
  $S/app $S/app/public $S/app/private \
  $S/framework $S/framework/cache $S/framework/sessions $S/framework/views $S/logs
sudo install -m 640 -o deploy -g www-data /dev/null /var/www/municas/shared/.env
sudo install -d -m 755 /etc/municas
sudo install -m 600 -o respaldos -g respaldos /dev/null /etc/municas/respaldo.cnf

CLAVE=$(openssl rand -hex 24)
sudo mysql <<SQL
CREATE DATABASE municas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'municas_app'@'127.0.0.1' IDENTIFIED BY '$CLAVE';
GRANT ALL PRIVILEGES ON municas.* TO 'municas_app'@'127.0.0.1';
SQL
echo "DB_PASSWORD=$CLAVE" | sudo -u deploy tee -a /var/www/municas/shared/.env > /dev/null

CLAVE=$(openssl rand -hex 24)
sudo mysql <<SQL
CREATE USER 'respaldo'@'127.0.0.1' IDENTIFIED BY '$CLAVE';
GRANT SELECT, SHOW VIEW, TRIGGER, EVENT ON municas.* TO 'respaldo'@'127.0.0.1';
GRANT PROCESS ON *.* TO 'respaldo'@'127.0.0.1';
SQL
printf '[client]\nuser=respaldo\nhost=127.0.0.1\npassword=%s\n' "$CLAVE" | sudo -u respaldos tee /etc/municas/respaldo.cnf > /dev/null

CLAVE=$(openssl rand -hex 32)
echo "requirepass $CLAVE" | sudo tee /etc/redis/municas-clave.conf > /dev/null
sudo chown redis:redis /etc/redis/municas-clave.conf && sudo chmod 640 /etc/redis/municas-clave.conf
echo "REDIS_PASSWORD=$CLAVE" | sudo -u deploy tee -a /var/www/municas/shared/.env > /dev/null
unset CLAVE

sudo cp redis-municas.conf /etc/redis/
echo 'include /etc/redis/redis-municas.conf' | sudo tee -a /etc/redis/redis.conf > /dev/null
sudo systemctl restart redis-server
echo "APP_KEY=base64:$(openssl rand -base64 32)" | sudo -u deploy tee -a /var/www/municas/shared/.env > /dev/null
stat -c '%a %U:%G %n' /var/www/municas/shared/storage     # 2775 deploy:www-data
```

El resto de variables de [contracts/operacion.md](./contracts/operacion.md) se agrega con un heredoc, sin editor. Reemplaza `<DOMINIO>` **antes** de pegarlo: con `'EOF'` entre comillas no se expande nada. `MAIL_PASSWORD` se agrega en la fase 9 y `DB_READ_HOST` queda sin definir:

```bash
sudo -u deploy tee -a /var/www/municas/shared/.env > /dev/null <<'EOF'
APP_NAME=MuniCAS
APP_ENV=production
APP_DEBUG=false
APP_URL=https://<DOMINIO>
APP_LOCALE=es
LOG_STACK=daily
LOG_DAILY_DAYS=14
LOG_LEVEL=warning
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=municas
DB_USERNAME=municas_app
SESSION_DRIVER=redis
SESSION_SECURE_COOKIE=true
CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
MAIL_MAILER=smtp
MAIL_HOST=smtp.resend.com
MAIL_PORT=587
MAIL_USERNAME=resend
MAIL_FROM_ADDRESS=notificaciones@<DOMINIO>
MAIL_FROM_NAME=MuniCAS
INERTIA_SSR_ENABLED=true
MUNICAS_CORREO_CONTACTO=contacto@<DOMINIO>
MUNICAS_PRECIOS_REFERENCIALES=true
MUNICAS_REGISTRO_POSTULANTES=cerrado
MUNICAS_CACHE_PLANES=true
EOF
sudo -u deploy cut -d= -f1 /var/www/municas/shared/.env | sort | uniq -d     # no debe imprimir nada
sudo -u deploy grep -c '=' /var/www/municas/shared/.env                     # 33 (34 tras la fase 9)
sudo -u deploy grep -c '<DOMINIO>' /var/www/municas/shared/.env             # 0
```

Si `uniq -d` muestra un nombre, está repetido: deja solo una línea. Si el conteo no coincide, revisa con `sudo -u deploy cut -d= -f1 /var/www/municas/shared/.env`, que lista los nombres sin mostrar los valores.

## Fase 7. PHP y Nginx con el certificado de origen

**Panel de Cloudflare**: SSL/TLS → Origin Server → Create Certificate con estos nombres:

- **Subdominio**: solo `<DOMINIO>`.
- **Dominio raíz**: `<DOMINIO>` y `www.<DOMINIO>`.

Se muestra una sola vez: deja la pestaña abierta.

**Servidor**. Cada archivo se guarda con `sudo tee`: pega el contenido, pulsa Enter para terminar en una línea nueva y luego **Ctrl+D**. No uses nano: en la terminal de VS Code, Ctrl+O no guarda.

```bash
cd ~/municas-servidor
sudo install -d -m 750 /etc/ssl/municas
sudo tee /etc/ssl/municas/origen.pem > /dev/null     # pega el certificado, Enter, Ctrl+D
sudo install -m 600 /dev/null /etc/ssl/municas/origen.key
sudo tee /etc/ssl/municas/origen.key > /dev/null     # pega la llave privada, Enter, Ctrl+D
# el certificado y la llave son pareja si las dos sumas son iguales
sudo openssl x509 -in /etc/ssl/municas/origen.pem -noout -pubkey | sha256sum
sudo openssl pkey -in /etc/ssl/municas/origen.key -pubout | sha256sum
sudo cp php-municas.ini /etc/php/8.3/fpm/conf.d/90-municas.ini
sudo cp php-fpm-municas.conf /etc/php/8.3/fpm/pool.d/zz-municas.conf
# PHP-FPM no tiene umask por pool: lo hereda de systemd (archivos 664, ver research R-41)
sudo mkdir -p /etc/systemd/system/php8.3-fpm.service.d
sudo cp php-fpm-umask.conf /etc/systemd/system/php8.3-fpm.service.d/umask.conf
sudo systemctl daemon-reload && sudo systemctl restart php8.3-fpm
grep Umask /proc/$(pgrep -f 'php-fpm: pool' | head -n1)/status     # Umask: 0002
sed -i "s/__DOMINIO__/<DOMINIO>/g" nginx-municas.conf
grep -c __DOMINIO__ nginx-municas.conf      # debe ser 0
sudo cp nginx-municas.conf /etc/nginx/sites-available/municas
sudo ln -s /etc/nginx/sites-available/municas /etc/nginx/sites-enabled/municas
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
```

## Fase 8. SSL en Cloudflare

**Panel de Cloudflare**:

- **Full (strict)** para `<DOMINIO>`: si la zona solo tiene a MuniCAS, en SSL/TLS → Overview; si tiene otros sitios con otro modo, en la Configuration Rule de la fase 3 (ajuste «SSL: Full (strict)»), para no cambiarlos.
- SSL/TLS → Edge Certificates: **Always Use HTTPS** y TLS mínimo 1.2. Ambos son de toda la zona: actívalos si tus otros sitios lo soportan. Si no, MuniCAS no depende de ellos: Nginx ya redirige HTTP a HTTPS.
- **PC**: `curl -sI https://<DOMINIO>` no debe dar error de certificado (el certificado universal del borde cubre el dominio raíz, `www` y los subdominios de primer nivel).

## Fase 9. Correo

**Panel de Resend**: crea la cuenta, agrega como dominio `<DOMINIO>` (en el caso subdominio, el subdominio, no tu dominio raíz) y una clave con permiso de envío limitada a ese dominio. El correo sale desde `notificaciones@<DOMINIO>`. Deja **«Enable receiving» apagado**: si se activa, Resend pide un MX en `<DOMINIO>` que choca con el de Email Routing.

**Panel de Cloudflare**, DNS de la zona: crea **sin proxy** (DNS only) los registros que indique Resend: los CNAME `send.<DOMINIO>` y `rsend.<DOMINIO>` y el TXT `resend._domainkey.<DOMINIO>` (DKIM). Si usas la configuración automática de Resend, revisa que todos hayan quedado DNS only.

El DMARC **no** lo crea la configuración automática: créalo a mano, sin proxy, como TXT en `_dmarc.<DOMINIO>` con el valor `v=DMARC1; p=none; rua=mailto:contacto@<DOMINIO>`. En el caso subdominio prevalece sobre el DMARC de tu dominio raíz, si existe. Espera a que Resend marque el dominio como verificado.

**Panel de Cloudflare**, Email → Email Routing:

- **Subdominio**: en Settings agrega el subdominio `<DOMINIO>` (crea sus MX y SPF en el subdominio, sin tocar el correo de tu dominio raíz).
- **Dominio raíz**: activa Email Routing en la zona; crea los MX, el SPF y el DKIM en `<DOMINIO>`.

En ambos casos verifica tu buzón personal y crea la dirección `contacto@<DOMINIO>` que reenvía a él.

**Servidor**: agrega `MAIL_PASSWORD` sin editor. `read -rs` no muestra lo que pegas:

```bash
read -rs CLAVE           # pega la clave de Resend y pulsa Enter
echo "MAIL_PASSWORD=$CLAVE" | sudo -u deploy tee -a /var/www/municas/shared/.env > /dev/null
unset CLAVE
sudo -u deploy cut -d= -f1 /var/www/municas/shared/.env | sort | uniq -d     # no debe imprimir nada
sudo -u deploy grep -c '=' /var/www/municas/shared/.env                     # 34
```

La clave de Resend para los avisos de respaldo es otra, distinta de la de la app; se crea en la fase 14.

## Fase 10. Secretos de GitHub

La línea de `DEPLOY_KNOWN_HOSTS` se toma del propio servidor. No uses `ssh-keyscan <IP_DEL_VPS> | ssh-keygen -lf -` en PowerShell 5: el pipe cambia la codificación y falla.

**Servidor**:

```bash
sudo ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub        # anota la huella SHA256:...
echo "<IP_DEL_VPS> $(cut -d' ' -f1,2 /etc/ssh/ssh_host_ed25519_key.pub)"     # esta línea es DEPLOY_KNOWN_HOSTS
```

**PC** (Git Bash): `ssh-keygen -lF <IP_DEL_VPS>` muestra la huella que guardó tu PC al conectarte; la de ED25519 debe ser igual a la anotada en el servidor.

**PC** (PowerShell): copia la llave privada de despliegue al portapapeles sin abrirla:

```powershell
Get-Content $env:USERPROFILE\.ssh\municas_deploy -Raw | Set-Clipboard
```

**GitHub**, Settings → Secrets and variables → Actions, crea los cuatro `DEPLOY_*` de [contracts/operacion.md](./contracts/operacion.md). En `DEPLOY_SSH_KEY` pega el portapapeles. **No borres todavía** `~/.ssh/municas_deploy`: se borra cuando el primer despliegue (fase 11) termine en verde.

## Fase 11. Primer despliegue

Fusiona la rama a `main` y observa la ejecución en la pestaña Actions. El job `desplegar` debe terminar en verde y `https://<DOMINIO>/up` debe responder 200. Con el job en verde, borra la llave privada de despliegue de la PC (`~/.ssh/municas_deploy`): ya vive solo en el secreto `DEPLOY_SSH_KEY`.

**Servidor**: comprueba que los archivos que crea PHP-FPM quedan con permiso de grupo. La página `/up` compila su vista con PHP-FPM, así que tras abrirla debe haber archivos de `www-data` en `framework/views` con escritura de grupo y grupo `www-data`. Laravel escribe las vistas compiladas con `Filesystem::replace`, que les da `0777 - umask`: con el umask `0002` de la fase 7 quedan en `775`, no en `664`. Lo que importa es la escritura de grupo (el segundo dígito, `7`) y el grupo `www-data`:

```bash
find /var/www/municas/shared/storage/framework/views -user www-data -printf '%m %u:%g %f\n' | head -n 3     # 775 www-data:www-data
stat -c '%a %G %n' /var/www/municas/current/bootstrap/cache     # 2775 www-data (lo fija desplegar.sh)
```

Si aparece `755` (sin escritura de grupo), revisa el override de la fase 7.

Si falla: en el primer despliegue no hay versión anterior. Revisa `/var/www/municas/shared/storage/logs/despliegues/`, corrige y vuelve a ejecutar el job.

## Fase 12. Colas y SSR

**Servidor**:

```bash
sudo cp ~/municas-servidor/supervisor-municas.conf /etc/supervisor/conf.d/municas.conf
sudo supervisorctl reread && sudo supervisorctl update
sudo supervisorctl status          # todos RUNNING
```

## Fase 13. Datos iniciales

**Servidor**. Solo los planes, nunca datos de prueba (FR-039):

```bash
cd /var/www/municas/current
sudo -u deploy php artisan db:seed --class=PlanSeeder --force
sudo -u deploy php artisan municas:crear-super-admin <TU_CORREO>
```

Te llega un enlace para definir la contraseña. El doble factor se exige en el primer ingreso.

## Fase 14. Respaldos en R2

**Panel de Cloudflare**, R2:

1. Crea el bucket privado `municas-respaldos`.
2. Agrega reglas de ciclo de vida: prefijo `diario/` con vencimiento a los 7 días y prefijo `semanal/` a los 28 días (research R-51).
3. Crea un token «Object Read & Write» limitado a ese bucket.

**Servidor**:

```bash
sudo install -d -m 700 -o respaldos -g respaldos /home/respaldos/.config/rclone
sudo -u respaldos nano /home/respaldos/.config/rclone/rclone.conf
```

Contenido, con tus valores:

```ini
[r2]
type = s3
provider = Cloudflare
access_key_id = <del token>
secret_access_key = <del token>
region = auto
endpoint = https://<ID_DE_CUENTA>.r2.cloudflarestorage.com
acl = private
no_check_bucket = true
```

```bash
sudo chmod 600 /home/respaldos/.config/rclone/rclone.conf
```

**Panel de Resend**, API Keys → Create API Key: nombre `municas-respaldos`, permiso **Sending access** y dominio `<DOMINIO>`. Es una clave aparte de la de la app: si se filtra, solo envía correo desde ese dominio y se revoca sin tocar la aplicación. Se muestra una sola vez: pégala directamente en el archivo del paso siguiente.

**Servidor**. `respaldo.env` es del usuario `respaldos`, modo 600; nadie más lo lee:

```bash
sudo install -m 600 -o respaldos -g respaldos /dev/null /etc/municas/respaldo.env
sudo -u respaldos nano /etc/municas/respaldo.env
```

Contenido, con tus valores:

```ini
AGE_RECIPIENT=<llave pública age1...>
AVISO_CORREO=<tu correo>
AVISO_REMITENTE=notificaciones@<DOMINIO>
RESEND_API_KEY_RESPALDOS=<clave municas-respaldos>
```

Los logos (`shared/storage/app`) los crea PHP con permiso solo para `www-data`. Esta regla permite a `respaldos` ejecutar como `www-data` **solo** el `tar` de lectura de esa carpeta (research R-50):

```bash
sudo install -m 440 -o root -g root /var/www/municas/current/deploy/servidor/sudoers-respaldos /etc/sudoers.d/municas-respaldos
sudo visudo -cf /etc/sudoers.d/municas-respaldos                     # parsed OK
stat -c '%a %U:%G' /etc/municas/respaldo.env      # 600 respaldos:respaldos
sudo -u respaldos -H bash /var/www/municas/current/deploy/servidor/respaldar.sh
```

En las pruebas manuales se usa `sudo -u respaldos -H`: `-H` pone `HOME=/home/respaldos`, así `rclone` encuentra su configuración en `~/.config/rclone/rclone.conf`, igual que cuando lo ejecuta el cron.

Deben aparecer dos archivos en `diario/`: `municas-<fecha>.sql.gz.age` (base de datos) y `municas-archivos-<fecha>.tar.gz.age` (logos). Luego comprueba el aviso con un fallo simulado, que no toca la base de datos ni R2:

```bash
sudo -u respaldos -H env MUNICAS_RESPALDO_SIMULAR_FALLO=1 bash /var/www/municas/current/deploy/servidor/respaldar.sh; echo "salida: $?"
```

Debe terminar con una salida distinta de 0 y, en unos minutos, llegarte a `<tu correo>` el aviso «Falló el respaldo de MuniCAS», enviado desde `notificaciones@<DOMINIO>`. Haz la prueba de restauración siguiendo `docs/operacion.md` (base de datos y archivos) y registra el resultado.

**Comprobación de los archivos** en la prueba de restauración. **Servidor**, justo después del respaldo: `sudo find /var/www/municas/shared/storage/app -type f | wc -l`. **PC**, con el `municas-archivos-<fecha>.tar.gz.age` descargado de R2:

```bash
age -d -i municas-respaldos.key municas-archivos-AAAAMMDD-HHMMSS.tar.gz.age | tar -tzf - | grep -vc '/$'
```

Ambos números deben coincidir (FR-030a).

## Fase 15. Programador y respaldo diario

**Servidor**:

```bash
sudo cp ~/municas-servidor/cron-municas /etc/cron.d/municas
sudo chmod 644 /etc/cron.d/municas
rm -rf ~/municas-servidor
```

**Comprobación del cron**. El diario de cron solo lo lee un administrador, por eso va con `sudo`. Un par de minutos después debe aparecer el programador de Laravel; al día siguiente, después de las 08:30 UTC, el respaldo y su salida:

```bash
sudo journalctl -u cron --since "5 min ago" | grep schedule:run          # una línea CMD por minuto, como www-data
sudo journalctl -u cron --since today | grep respaldar.sh                # una línea CMD, como respaldos
sudo journalctl -t municas-respaldo --since today                        # la salida del script
```

## Después: migrar a un dominio propio (sin cambiar código)

El dominio es solo configuración (spec FR-006a, research R-60). Para pasar de `<DOMINIO>` a un dominio nuevo `<NUEVO>`, sin tocar el repositorio:

1. **Cloudflare**: agrega `<NUEVO>` (o su zona) y crea su registro A con proxy al VPS; si `<NUEVO>` es un dominio raíz, también `www`. Repite los ajustes de las fases 3 y 8 para `<NUEVO>` y crea su certificado de origen (`<NUEVO>` y, si es raíz, `www.<NUEVO>`).
2. **Correo**: agrega `<NUEVO>` en Resend con sus registros DKIM, SPF y DMARC, y en Email Routing la dirección `contacto@<NUEVO>`. Espera la verificación antes del cambio.
3. **Servidor**: genera otra vez la plantilla con `sed "s/__DOMINIO__/<NUEVO>/g" deploy/servidor/nginx-municas.conf` (desde la versión activa) e instálala con el certificado nuevo. Agrega un bloque de servidor para el dominio anterior que solo responda `return 301 https://<NUEVO>$request_uri;` y mantenlo algunos meses.
4. **`.env`**: cambia `APP_URL`, `MAIL_FROM_ADDRESS` y `MUNICAS_CORREO_CONTACTO`; luego `php artisan config:cache`, `php artisan queue:restart` y `php artisan inertia:stop-ssr` desde `current`, como `deploy`. El script de despliegue y el de medición leen el dominio de `APP_URL`, así que no cambian.
5. **Efectos**: las sesiones abiertas se pierden (las cookies son del dominio anterior) y las llaves de acceso registradas dejan de servir, porque están ligadas al dominio de `APP_URL`: esas cuentas entran con contraseña y doble factor y registran otra. Avisa al personal antes del cambio.
6. **Validación**: repite las filas 1 a 6, 22 y 23 de la tabla de validación con `<NUEVO>`.

## Validación de la infraestructura

Se registra en `checklists/verificacion-manual.md`, con fecha y evidencia.

| #   | Comprobación                                                                                      | Resultado esperado                                      | Requisito                   |
| --- | ------------------------------------------------------------------------------------------------- | ------------------------------------------------------- | --------------------------- |
| 1   | **PC**: `curl -sI https://<DOMINIO>`                                                              | 200, certificado válido                                 | FR-001, FR-003, SC-001      |
| 2   | **PC**: `curl -sIL "http://<DOMINIO>/login?x=1"` (y con `www.` si el dominio es raíz)             | Termina en `https://<DOMINIO>/login?x=1`                | FR-002, SC-001              |
| 3   | **PC**: `curl -s https://<DOMINIO>/ \| grep -c data-server-rendered`, también con `/login`        | Mayor que 0                                             | FR-004, SC-002              |
| 4   | **Servidor**: `sudo supervisorctl stop municas-ssr:*`; abrir la landing; volver a iniciarlo       | La página sigue funcionando                             | FR-004                      |
| 5   | **PC**: `curl -sI -H "Accept-Encoding: br"` a un archivo de `/build/`                             | `content-encoding: br`, `cf-cache-status` y `immutable` | FR-005                      |
| 6   | **PC**: `curl -sI https://<DOMINIO>/ \| grep -i cf-cache-status`                                  | No es `HIT`                                             | FR-005                      |
| 7   | **PC**: `curl -m 5 http://<IP_DEL_VPS>` y `https://` con `-k`                                     | Sin respuesta                                           | FR-008, SC-003              |
| 8   | **PC**: `ssh -o PubkeyAuthentication=no <ADMIN>@<IP_DEL_VPS>` y `ssh root@<IP_DEL_VPS>`           | Rechazados                                              | FR-009, SC-003              |
| 9   | **PC**: varios intentos fallidos desde otra red; **Servidor**: `sudo fail2ban-client status sshd` | IP bloqueada                                            | FR-011                      |
| 10  | **PC**: revisar con un escáner de puertos 3306, 6379 y 13714                                      | Cerrados                                                | FR-010                      |
| 11  | **Servidor**: `timedatectl`                                                                       | UTC y reloj sincronizado                                | FR-012                      |
| 12  | **Servidor**: `systemctl show mysql -p MemoryMax`                                                 | 4 GB                                                    | FR-013                      |
| 13  | Fusionar un cambio visible con una sonda de una petición por segundo a la landing                 | 0 fallos; publicado en menos de 20 min                  | FR-015, 016, SC-004, SC-005 |
| 14  | Fusionar una rama con el CI en rojo                                                               | No se despliega                                         | FR-015                      |
| 15  | Probar una versión con salud defectuosa en un despliegue controlado                               | Vuelve a la anterior en menos de 2 min                  | FR-020, SC-006              |
| 16  | Seguir el despliegue manual y la vuelta atrás de `docs/operacion.md`                              | Funcionan                                               | FR-024                      |
| 17  | **Servidor**: matar con `kill -9` un procesador, el SSR y Redis; reiniciar el servidor            | Todo vuelve en menos de 1 min                           | FR-026, SC-007              |
| 18  | Búsqueda de secretos en todo el historial                                                         | 0 hallazgos                                             | FR-028, SC-008              |
| 19  | Revisar 7 días en R2 (base y archivos); descargar uno e intentar leerlo sin la llave              | Dos por día, ilegibles                                  | FR-030, SC-009              |
| 20  | Forzar un fallo del respaldo (`MUNICAS_RESPALDO_SIMULAR_FALLO=1`, fase 14)                        | Llega el correo de aviso                                | FR-033                      |
| 21  | Restaurar en `municas_restauracion` y comparar conteos; contar los archivos del respaldo          | Coinciden; duración registrada                          | FR-030a, FR-034, SC-009     |
| 22  | Enviar una invitación a Gmail y Outlook; ver «Mostrar original»                                   | Bandeja de entrada; SPF, DKIM y DMARC aprobados         | FR-036, SC-010              |
| 23  | Escribir desde fuera a `contacto@<DOMINIO>`                                                       | Llega al buzón                                          | FR-037                      |
| 24  | Con registro cerrado, abrir `/register`, y `/login`                                               | Aviso visible; sin «Crear cuenta»                       | FR-038a                     |
| 25  | `sudo -u deploy bash deploy/medir-landing.sh` con y sin caché                                     | Mediana y p95 registrados                               | FR-044, SC-011              |
| 26  | Lighthouse móvil, Slow 3G, 390 px, mediana de 3 corridas                                          | Resultado registrado, cumpla o no                       | FR-045, SC-012              |
| 27  | **PC**: `curl -sI` a `https://<DOMINIO>/`, `/login`, `/no-existe` y un archivo de `/build/`       | Las 5 cabeceras de `contracts/rutas-http.md` en las 4   | FR-005a, SC-014             |
| 28  | **PC**: `curl -sI https://<DOMINIO>/up \| grep -i cf-cache-status`, dos veces seguidas            | Ausente o distinto de `HIT` en ambas                    | FR-005, FR-019              |

## Matriz requisito → prueba automática

| Requisito                        | Prueba Pest                               | Verifica                                                                                                                                                                                        |
| -------------------------------- | ----------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| FR-007                           | `Despliegue/IpRealDetrasDeCloudflareTest` | IP real desde un rango de Cloudflare; cabecera ignorada fuera de él; `X-Forwarded-Host` ignorado; límites separados por IP                                                                      |
| FR-019                           | `Despliegue/RutaDeSaludTest`              | 200 con todo activo; 500 sin detalles si falla la base de datos o la caché                                                                                                                      |
| FR-040, 041, 042, 043            | `Landing/CacheDelCatalogoTest`            | Sin consultas en la segunda carga; invalidación al crear, editar, ocultar, reordenar, recomendar y eliminar; solo tras el commit; fallo de caché lee de la base de datos; interruptor           |
| FR-038, 038a, 038b, 038c, SC-013 | `Postulantes/RegistroCerradoTest`         | Resolución de la variable por entorno, incluido valor no reconocido; `GET` y `POST` en ambos estados; envío directo no crea filas; login y landing sin «Crear cuenta»; aviso de datos ficticios |
| FR-047                           | La suite completa con `phpunit.xml`       | No requiere Redis, SSR ni R2                                                                                                                                                                    |

```bash
php artisan test --compact tests/Feature/Despliegue tests/Feature/Landing/CacheDelCatalogoTest.php tests/Feature/Postulantes/RegistroCerradoTest.php
```
