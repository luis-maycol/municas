# Research: Despliegue base de MuniCAS en producción

No quedaron marcas `NEEDS CLARIFICATION` en la spec (aclarada el 2026-11-08). Este documento fija las decisiones técnicas que la spec dejó abiertas. Se numeran desde R-39 para no chocar con los R-01 a R-38 de las features 001 y 002, que siguen vigentes. Las decisiones R-45, R-51 y R-58 las confirmó el usuario el 2026-11-08; la spec se ajustó en consecuencia (FR-031, FR-042 y US5-3). El 2026-11-15 el usuario cambió el dominio: R-60 reemplaza `municas.site` por el dominio configurado (`<DOMINIO>`) en todo el documento.

## R-39 Despliegue: script propio en bash por SSH (FR-016, FR-022, FR-023)

- **Decisión**: GitHub Actions empaqueta la versión, la copia por SSH y ejecuta `deploy/desplegar.sh` en el servidor. Estructura: `/var/www/municas/{releases/<AAAAMMDD-HHMMSS-sha7>, shared/{.env,storage}, current}`.
- **Orden del script**: bloqueo con `flock` → enlazar `.env` y `storage` desde `shared` → `config:cache`, `route:cache`, `view:cache`, `event:cache` en la versión nueva → `migrate --force --isolated` → cambio atómico (`ln -s` a un temporal y `mv -T` sobre `current`) → `queue:restart` e `inertia:stop-ssr --graceful` → verificación de salud → limpieza (se conservan las 5 últimas versiones, nunca la activa).
- **Fallos**: si falla cualquier paso antes del cambio, `current` no se toca y el script termina con error. Si falla la salud, vuelve a la versión anterior, reinicia colas y SSR, y termina con error (FR-020). En el primer despliegue no hay versión anterior: queda en rojo (caso límite de la spec).
- **Conexión perdida**: el script ignora `SIGHUP` y guarda su salida en `shared/storage/logs/despliegues/`, así que termina aunque se corte SSH. Una carpeta de versión a medias se limpia en el siguiente despliegue.
- **Por qué**: son unas 100 líneas, versionadas con el código y sin dependencias (Principio V), y hacen visible cada paso para el curso.
- **Alternativas**:
    - Deployer: dependencia nueva de Composer para hacer lo mismo con sus recetas; no se justifica para un servidor.
    - Envoyer o Laravel Forge: servicios de pago y terceros con acceso SSH.
    - `git pull` en el servidor: no es atómico y exige herramientas de compilación en producción.
    - Docker: más memoria y operación en una máquina que ya comparte todo (y fuera del stack de la constitución).

## R-40 Artefacto construido en CI (FR-015, SC-004)

- **Decisión**: el job de despliegue corre primero `composer install --no-dev --optimize-autoloader` (el plugin de Wayfinder de Vite ejecuta `php artisan wayfinder:generate` y necesita `vendor/`; Wayfinder está en `require`), luego `npm ci`, `npm run build:ssr` y `npm prune --omit=dev`, y empaqueta un `.tar.gz` sin `tests/`, `.github/` ni `.env`.
- **`node_modules` de producción va en el artefacto** porque el SSR se ejecuta con Node y `vite.config.ts` no declara `ssr.noExternal`; lo verificado en la 002 fue con dependencias instaladas. Si en la implementación se confirma que el paquete SSR es autónomo, se omite.
- **Por qué**: el servidor no compila (protege la RAM compartida con MySQL) y se publica exactamente lo construido. El CI actual tarda unos 3 minutos; el total queda muy por debajo de los 20 de SC-004.
- **Alternativa**: compilar en el servidor: picos de CPU y memoria en producción y un fallo de compilación a mitad de despliegue.

## R-41 Activación sin privilegios de root (FR-009, FR-018)

- **Decisión**: el usuario `deploy` no tiene `sudo`. Nada del despliegue lo necesita:
    - Nginx pasa `$realpath_root` a PHP-FPM: cada versión es una ruta real distinta y OPcache no sirve código viejo, sin recargar FPM.
    - `queue:restart` avisa por caché y `inertia:stop-ssr --graceful` detiene el proceso; Supervisor los levanta otra vez desde `current`.
- **Permisos**: `deploy` pertenece al grupo `www-data`; `shared/storage` y `bootstrap/cache` de cada versión con grupo `www-data` y setgid (2775); `umask 0002` en PHP-FPM, colas y SSR; `.env` en 640 `deploy:www-data`. PHP-FPM no admite umask por pool: se fija con un override de systemd (`UMask=0002`, decisión del usuario del 2026-11-15); Supervisor lo fija por programa.
- **Alternativa**: `sudo` limitado a `systemctl reload php8.3-fpm`: funciona, pero contradice «sin privilegios de root» y no hace falta.

## R-42 Flujo de GitHub Actions (FR-015, FR-020, FR-022)

- **Decisión**: se amplía `.github/workflows/tests.yml` con un job `desplegar` (`needs: ci`, solo en `push` a `main`) con `concurrency: { group: produccion, cancel-in-progress: false }`. Se añade `shellcheck` (viene instalado en el runner) sobre `deploy/**/*.sh`. Las acciones se fijan por SHA, como ya hace el repositorio.
- **Secretos del repositorio**: `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_SSH_KEY`, `DEPLOY_KNOWN_HOSTS`. Se usa `known_hosts` fijado, no `ssh-keyscan` en cada corrida, para no aceptar a ciegas la identidad del servidor.
- **Alternativas**:
    - `workflow_run` en un archivo aparte: corre fuera del contexto del push y complica saber qué commit se valida.
    - Reusable workflow: duplica la ejecución del CI o exige reestructurar sus disparadores.
    - Entornos de GitHub con reglas de protección: según el plan y la visibilidad del repositorio pueden no estar disponibles; no son necesarios.

## R-43 Paquetes del servidor y presupuesto de memoria (FR-012, FR-013)

- **Decisión**: Ubuntu 24.04 con Nginx, PHP 8.3 y `php8.3-redis` de los repositorios de Ubuntu; **MySQL 8.4 desde el repositorio APT oficial de MySQL**, porque Ubuntu 24.04 solo trae 8.0; Node 22 (el mismo del CI) desde NodeSource; rclone desde su instalador oficial; Supervisor, fail2ban y `age` de Ubuntu.
- **Reloj**: `systemd-timesyncd` activo y zona UTC en el sistema; MySQL con `default_time_zone='+00:00'`. Son la base del Principio II.
- **Actualizaciones**: `unattended-upgrades` solo del origen de seguridad y sin reinicio automático, para no cortar el servicio a una hora arbitraria; el runbook pide revisar `/var/run/reboot-required`. El repositorio de MySQL queda fuera, así que MySQL no se reinicia solo.
- **Memoria (8 GB)**:

| Servicio                          | Tope      |
| --------------------------------- | --------- |
| MySQL (`innodb_buffer_pool` 2,5G) | 4 GB      |
| PHP-FPM (20 procesos)             | ~1,6 GB   |
| Redis (`maxmemory`)               | 512 MB    |
| 2 procesadores de cola            | ~200 MB   |
| SSR (Node)                        | ~200 MB   |
| Nginx y sistema                   | ~600 MB   |
| **Total**                         | **~7 GB** |

- **Límite duro de MySQL**: además de sus parámetros, un `override` de systemd con `MemoryHigh=3800M` y `MemoryMax=4G`. Los parámetros mantienen el uso normal por debajo; el `override` es la garantía de FR-013. Se añaden 2 GB de swap como colchón.

## R-44 Supervisor para colas y SSR, cron para el programador (FR-026, FR-027)

- **Decisión**: Supervisor con dos programas: `queue:work redis --tries=3 --max-time=3600 --timeout=60` (`numprocs=2`, `stopwaitsecs=90`) y `inertia:start-ssr` (`numprocs=1`), ambos con `autorestart=true` y usuario `www-data`. Cron en `/etc/cron.d/municas`: `schedule:run` cada minuto. Los trabajos fallidos quedan en `failed_jobs`.
- **Por qué**: Supervisor reinicia en segundos y arranca con el sistema; `stopwaitsecs` deja terminar el trabajo en curso (FR-027). Cron lo gestiona systemd, que lo levanta si cae, y su ejecución por minuto no deja un proceso largo que vigilar. Los comandos usan `/var/www/municas/current`, que Supervisor resuelve al arrancar cada proceso.
- **Alternativas**: unidades de systemd propias (más archivos, sin agrupar por programa); Horizon (dependencia nueva); `schedule:work` en Supervisor (válido, pero sin ventaja y el usuario pidió cron).

## R-45 Redis: una instancia para caché, colas y sesiones (FR-040, FR-042)

- **Decisión**: una instancia en `127.0.0.1` con contraseña, `maxmemory 512mb`, `maxmemory-policy noeviction` y AOF `everysec`, supervisada por systemd con `Restart=always`. La constitución fija Redis para caché, colas y sesiones.
- **`noeviction`** cumple el caso límite «la presión de memoria no descarta trabajos ni sesiones»: nada se desaloja. El volumen esperado es muy inferior a 512 MB; se revisa en la semana de carga. **AOF** conserva la cola tras un reinicio (FR-027).
- **Alternativas**: dos instancias (caché con `allkeys-lru` y otra con `noeviction`): más procesos y configuración sin necesidad al volumen actual; `volatile-lru`: las sesiones tienen vencimiento, así que Redis podría desalojarlas.
- **Sesiones en Redis y alcance de FR-042 (confirmado por el usuario el 2026-11-08)**: el catálogo tolera una falla de la caché y se lee de MySQL (R-53). FR-042 se limita a eso: en una caída total de Redis, `StartSession` falla y las páginas con sesión, incluida la landing, responden 500 hasta que systemd lo reinicie. La prueba Pest cubre la falla de la caché, no una caída total.
- **Alternativa rechazada**: sesiones en MySQL: la landing sobreviviría a la caída de Redis, pero añade una escritura por petición en el Primary justo en el pico de cierre y se desvía del stack.

## R-46 Red y acceso al servidor (FR-008 a FR-011)

- **Firewall**: `ufw` con entrada denegada por defecto, `22/tcp` abierto y `80,443/tcp` solo desde los rangos IPv4 e IPv6 de Cloudflare. La lista vive en un único archivo, `deploy/servidor/rangos-cloudflare.txt`, que usan el script de `ufw` y la configuración de Laravel (R-48).
- **SSH**: archivo `/etc/ssh/sshd_config.d/00-municas.conf` con `PasswordAuthentication no`, `PermitRootLogin no`, `KbdInteractiveAuthentication no` y `AllowUsers`. Lleva el prefijo `00-` porque OpenSSH aplica el primer valor que encuentra y `50-cloud-init.conf` puede reactivar las contraseñas. La llave de `deploy` lleva la opción `restrict`.
- **Fuerza bruta**: fail2ban con `backend = systemd`, jaula `sshd`, 5 fallos en 10 minutos, bloqueo de 1 hora y acción `ufw`.
- **Otros orígenes**: Nginx tiene un `default_server` con `ssl_reject_handshake on` y `return 444`, para rechazar peticiones con otro `Host`, aun si llegan desde una cuenta ajena de Cloudflare. Redis, MySQL y el SSR escuchan solo en `127.0.0.1`.
- **Actualización de rangos**: procedimiento manual en `docs/operacion.md`. Cloudflare los cambia muy rara vez; no se automatiza.
- **Alternativas**: Cloudflare Tunnel (sin puertos web abiertos, pero cambia la arquitectura pedida); Authenticated Origin Pulls (buen complemento, se puede añadir después; el `default_server` cubre el riesgo principal); restringir SSH por IP (las de GitHub Actions cambian).

## R-47 Borde de Cloudflare (FR-001 a FR-005)

- **TLS**: modo Full (strict) para `<DOMINIO>`, certificado de origen para `<DOMINIO>`, «Always Use HTTPS» y TLS mínimo 1.2 (estos dos son de toda la zona; ver R-60). La redirección de `www` la hace Nginx (301 conservando ruta y consulta) y solo aplica si el dominio configurado es raíz.
- **Compresión**: en el plan gratuito Cloudflare usa **Zstandard por defecto**, no Brotli. Para cumplir FR-005 se crea una regla de compresión que prefiere Brotli. Nginx no comprime hacia Cloudflare.
- **Caché**: solo `/build/*`, con `Cache-Control: public, max-age=31536000, immutable` desde Nginx. No se usa «Cache Everything»: Cloudflare no guarda HTML por defecto y la landing lleva una marca anti-spam distinta en cada carga.
- **Ajustes que se apagan**:
    - **Bot Fight Mode**: no admite excepciones y puede desafiar la verificación de salud y otros clientes automáticos.
    - **Email Address Obfuscation**: viene activo y reescribe el HTML; el correo de contacto de la landing rompería la hidratación del SSR.
    - **Rocket Loader**: reescribe la carga de scripts.

## R-48 IP real detrás de Cloudflare (FR-007)

- **Decisión**: `trustProxies` de Laravel con los rangos de Cloudflare. `AppServiceProvider::boot()` llama a `TrustProxies::at(config('municas.rangos_cloudflare'))`, porque `bootstrap/app.php` se ejecuta antes de que exista la configuración. `headers` se limita a `HEADER_X_FORWARDED_FOR | HEADER_X_FORWARDED_PROTO`.
- **Por qué**: Symfony recorre `X-Forwarded-For` de derecha a izquierda saltando los proxies de confianza, así que un valor falsificado por el visitante no gana. Si la petición no viene de un rango de Cloudflare, la cabecera se ignora, como pide FR-007. Excluir `X-Forwarded-Host` evita que un visitante altere los enlaces absolutos de los correos de restablecimiento.
- **Pruebas Pest**: con `REMOTE_ADDR` de Cloudflare se toma la IP del visitante y los límites no se comparten; con otro `REMOTE_ADDR` se ignora la cabecera.
- **Alternativas**:
    - `CF-Connecting-IP` con middleware propio: código a medida y confía en la cabecera si alguna vez falla el firewall.
    - Módulo `real_ip` de Nginx: correcto, pero queda fuera de Pest y el usuario pidió cubrirlo con pruebas.
    - `trustProxies(at: '*')`: permite falsificar la IP.
    - Paquete `monicahq/laravel-cloudflare`: dependencia nueva.

## R-49 Ruta de salud (FR-019)

- **Decisión**: se conserva `/up` de Laravel y se añade un listener de `DiagnosingHealth` que abre la conexión de escritura con `DB::connection()->getPdo()` y hace una lectura y escritura con `Cache`. Si algo falla, la ruta responde 500 con el texto genérico del framework, sin detalles.
- **Por qué**: no usa SQL crudo (la prueba de arquitectura lo prohíbe) y `Cache` funciona con `array` en pruebas, sin Redis (FR-047). `/up` no pasa por el grupo `web`, así que no depende de sesión.
- **El script** comprueba `<APP_URL>/up` (leído del `.env` compartido) desde el servidor, cada 5 segundos durante un máximo de 60. Debe recorrer Cloudflare para detectar también errores de certificado o del borde.

## R-50 Respaldos (FR-030, FR-032 a FR-034)

- **Decisión**: `mysqldump --single-transaction --quick --routines --triggers --events --set-gtid-purged=OFF | gzip | age -r <llave pública>` a un archivo temporal, subida con `rclone copyto` a `r2:municas-respaldos/`, y borrado del temporal. Corre a las 03:30 de Lima (`30 8 * * *` UTC), después de la anonimización de las 03:00, con un usuario de sistema `respaldos`.
- **`age` sobre `gpg`**: binario simple, llaves cortas y sin anillo de llaves. El servidor guarda solo la llave **pública**, así que un atacante no puede descifrar los respaldos. La privada se genera en la PC del usuario y se guarda en su gestor de contraseñas más una copia fuera de línea (FR-032).
- **Archivo temporal en vez de tubería directa a `rclone rcat`**: si `mysqldump` falla a mitad, `rcat` vería el fin de datos y publicaría un respaldo truncado. Con `set -o pipefail` y un temporal (ya cifrado) solo se sube lo completo.
- **Credenciales**: `/etc/municas/respaldo.cnf` (MySQL, solo lectura), `rclone.conf` con un token «Object Read & Write» limitado al bucket y `no_check_bucket = true`. Ambos en modo 600 del usuario `respaldos`, fuera del alcance de `deploy`.
- **Aviso (FR-033)**: un `trap` envía el correo con `curl` por SMTP, desde `AVISO_REMITENTE` (`notificaciones@<DOMINIO>`), con la clave `RESEND_API_KEY_RESPALDOS`: una clave de Resend propia, solo de envío y limitada al dominio, distinta de la de la app, guardada en `/etc/municas/respaldo.env` (600, `respaldos`) y pasada a `curl` por la entrada estándar, nunca en la línea de comandos. Así no depende de PHP, Redis ni MySQL (decisión del usuario del 2026-11-15). `MUNICAS_RESPALDO_SIMULAR_FALLO=1` fuerza el aviso sin tocar la base de datos ni R2. Limitación aceptada: si el servidor entero cae, nadie avisa; el monitoreo general está fuera de alcance.
- **Restauración (FR-034)**: se descarga el archivo, se descifra **en la PC** y el contenido viaja por SSH a una base `municas_restauracion`. Así la llave privada nunca entra al servidor. Se comparan conteos de tablas contra producción y se registra la duración.
- **Alternativas**: Percona XtraBackup o volcado físico (más complejo y sin necesidad a este tamaño); snapshots de Contabo (quedan en el mismo proveedor y sin cifrado propio); `spatie/laravel-backup` (dependencia nueva, prohibida por FR-030).

- **Archivos (FR-030a, corrección del 2026-11-15)**: la misma corrida empaqueta `shared/storage/app` (los logos de las municipalidades, en el disco `local`) con `tar | gzip | age -r` a otro temporal y lo sube como `municas-archivos-<fecha>.tar.gz.age` a los mismos prefijos, así que lo cubren las mismas reglas de ciclo de vida (R-51). Laravel crea esas carpetas con visibilidad privada (0700, de `www-data`), y meter a `respaldos` en el grupo `www-data` le daría lectura del `.env` de la app. Por eso una regla de sudoers (`deploy/servidor/sudoers-respaldos`) le permite **solo** ejecutar como `www-data` ese `tar` exacto, de lectura. La aplicación no cambia.

## R-51 Retención diaria y semanal (FR-031)

- **Decisión (confirmada por el usuario el 2026-11-08)**: 7 diarios y 4 semanales, con un máximo de 30 días. Prefijos `diario/` (vencen a los 7 días) y `semanal/` (copia de cada domingo; vencen a los 28 días, lo que deja 4 copias), con **reglas de ciclo de vida de R2** que borran por prefijo.
- **Por qué**: R2 borra aunque el servidor falle y el token del servidor no necesita permiso de borrado. El borrado no es instantáneo (hasta 24 horas después), lo que es aceptable. El tamaño cabe de sobra en los 10 GB gratuitos.
- **Alternativa rechazada**: 30 diarios + 12 semanales: más puntos de restauración, pero los datos anonimizados durarían hasta 84 días en respaldos.

## R-52 Correo: Resend por SMTP (FR-035 a FR-037)

| Proveedor  | Nivel gratuito                                        | Dominios | Observaciones                                                                                                                                      |
| ---------- | ----------------------------------------------------- | -------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Resend** | 3 000 al mes, 100 al día (página oficial)             | 3        | SMTP en `smtp.resend.com` (usuario `resend`, la clave como contraseña); registros en `send` y `rsend`, sin MX propio, sin chocar con Email Routing |
| Brevo      | 300 al día                                            | Sí       | Mayor cupo diario, pero una fuente indica que añade su marca en el plan gratuito; IP compartidas                                                   |
| SMTP2GO    | 1 000 al mes (las fuentes difieren en el tope diario) | Sí       | Menor volumen mensual                                                                                                                              |

- **Decisión**: Resend, puerto 587 con STARTTLS, remitente `notificaciones@<DOMINIO>`; en Resend se registra el subdominio, no el dominio raíz. El volumen de esta etapa (invitaciones y avisos) es de decenas al día. La postulación, con acuses masivos, puede necesitar otro nivel; cambiarlo es solo editar variables (FR-035). No se instala su SDK: el mailer `smtp` de Laravel basta.
- **Registros**: los que muestra el panel de Resend, bajo el subdominio: CNAME `send.<DOMINIO>` y `rsend.<DOMINIO>` y TXT `resend._domainkey.<DOMINIO>` (DKIM), todos **sin proxy** (DNS only). «Enable receiving» queda apagado, así que Resend no crea ningún MX. DMARC propio en `_dmarc.<DOMINIO>`, que prevalece sobre el del dominio raíz: empieza con `p=none` y un `rua` a la dirección de contacto, y sube a `p=quarantine` tras revisar los informes.
- **Recepción (FR-037)**: Cloudflare Email Routing, gratuito, reenvía `contacto@<DOMINIO>` al buzón del usuario; se activa para el subdominio, así que añade MX y SPF en `<DOMINIO>` sin tocar el correo del dominio raíz, y no choca con Resend, que usa `send.<DOMINIO>` y `rsend.<DOMINIO>` y no tiene MX propio (recepción apagada).
- **Alternativas**: servidor SMTP propio (la reputación de una IP de VPS es mala y el mantenimiento alto); Amazon SES (sin nivel gratuito permanente y con salida de sandbox manual); Mailgun (las fuentes no coinciden en si aún tiene plan gratuito).

## R-53 Caché del catálogo de planes (FR-040 a FR-043)

- **Dónde**: `CatalogoDePlanes` suma `visiblesParaLanding()`, que solo usa `LandingController`. «Mi plan» sigue leyendo sin caché: el pedido se limita a la landing. Esto reemplaza la nota «sin caché» de R-28 solo para la landing.
- **Clave**: `catalogo-planes:<nombre de la versión>`, con `basename(base_path())`. Cada despliegue usa su propia clave y no reutiliza datos con otra estructura (caso límite), sin un número de versión que alguien pueda olvidar subir.
- **Vencimiento**: 3 600 segundos, como red de seguridad.
- **Invalidación**: `GuardarPlan` y `EliminarPlan` registran `DB::afterCommit` con `Cache::forget`; `PlanSeeder` lo llama al terminar. Las actualizaciones usan query builder (bloqueo optimista), así que los eventos del modelo no servirían. Ocurre tras el commit (FR-041).
- **Relleno desde el Primary**: `useWritePdo()` en la consulta de relleno. Queda una carrera mínima (un lector que consultó antes del commit y escribe después de borrar la clave), acotada por el vencimiento.
- **Fallo de caché**: `Cache::get` y `Cache::put` van en `try/catch` separados de la consulta, de modo que un error de Redis lleva a la base de datos y se reporta (ver el límite en R-45). No se usa `Cache::remember` porque mezclaría los errores de la consulta con los de la caché.
- **Interruptor**: `MUNICAS_CACHE_PLANES` (`true` por defecto); `phpunit.xml` lo apaga para que las pruebas existentes no cambien. Las pruebas nuevas lo encienden con el driver `array`.
- **Alternativas**: `failover` de Laravel (las claves quedan repartidas entre dos almacenes y la invalidación se vuelve inconsistente); caché en el borde (la marca anti-spam cambia en cada carga); número de versión manual en la clave.

## R-54 Mediciones (FR-044, FR-045)

- **Caché**: `deploy/medir-landing.sh` hace 100 peticiones con `curl --insecure --resolve <host de APP_URL>:443:127.0.0.1` desde el propio servidor, como `deploy` (único que lee el `.env`). `--insecure` solo aplica a loopback: el certificado de origen lo firma la CA de origen de Cloudflare, que `curl` no reconoce, y aquí se mide tiempo, no seguridad; descarta la primera y calcula mediana y percentil 95 de `time_starttransfer`. Se mide primero con caché y después sin ella (`MUNICAS_CACHE_PLANES=false` y `config:cache`), y se repite el primer caso para descartar deriva. Medir desde el servidor aísla la aplicación de la red. Una consulta de planes es pequeña: la mejora puede ser de milisegundos y se registra tal cual (SC-011).
- **Lighthouse**: mismas condiciones de la 002 (móvil, Slow 3G, 390 px), mediana de 3 corridas contra `https://<DOMINIO>`, registradas en la verificación manual de la 003.

## R-55 Interruptor del registro de postulantes (FR-038 a FR-038c)

- **Variable**: `MUNICAS_REGISTRO_POSTULANTES`, con valores `abierto` o `cerrado`, resuelta en `config/municas.php` como `registro_postulantes_abierto` (compatible con `config:cache`).
- **Por defecto**: `abierto` ⇒ abierto; `cerrado` ⇒ cerrado; ausente o cualquier otro valor ⇒ abierto solo si `APP_ENV` es `local` o `testing`. Falla cerrado en producción y en cualquier otro entorno.
- **Comportamiento**:
    - `GET /register` con el registro cerrado renderiza la página `auth/registro-cerrado`.
    - `POST /register` lleva un middleware `registro.abierto`, añadido a `register.store` igual que `throttle:registro`. Actúa antes de validar: redirige a `/register` (403 si se espera JSON) y no crea nada.
    - `Fortify::loginView` envía `registroAbierto`, y `login.tsx` oculta «Crear cuenta». La landing hoy no ofrece ese enlace; una prueba lo vigila.
    - `Fortify::registerView` envía `avisoDatosFicticios` (abierto y en producción).
- **Por qué no apagar `Features::registration()`**: desaparecerían las rutas, y con ellas la página con el aviso que pide la spec; además dejaría de generarse la función `register()` de Wayfinder.
- **Decisión sobre la regla de `AGENTS.md`**: `AGENTS.md` dice que el registro público de Fortify «queda ACTIVO». Cerrarlo en producción es una **excepción temporal** autorizada por el usuario el 2026-11-08, para cumplir la restricción de no admitir datos personales reales de postulantes sin acuerdo de tratamiento de datos. Las rutas siguen registradas y local y pruebas no cambian. La excepción termina al firmarse el acuerdo: entonces se define `MUNICAS_REGISTRO_POSTULANTES=abierto`.
- **Alternativas**: aviso sin cierre (no impide el dato real); lista de correos autorizados (lógica nueva sin necesidad).

## R-56 Separar la base de datos después (FR-014)

- **Decisión**: `config/database.php` ya lee `DB_HOST` para escritura, `DB_READ_HOST` para lectura y usa `sticky`; no hace falta código. El runbook documenta: MySQL con red privada y TLS, regla de firewall solo para el servidor de aplicación, cambio de `DB_HOST` (y `DB_READ_HOST` cuando exista réplica), `config:cache` y reinicio de colas.

## R-57 Preparación de Workers (FR-025)

- **Decisión**: un job `workers` en el mismo flujo. Un paso comprueba con `hashFiles('workers/**/wrangler.*')` si existe alguna configuración; si no, termina sin hacer nada. Si existe, ejecuta `npx wrangler@<versión exacta> deploy` con los secretos `CLOUDFLARE_API_TOKEN` y `CLOUDFLARE_ACCOUNT_ID`. No toca `package.json`.
- **Alternativa**: `cloudflare/wrangler-action`: otra acción de terceros que fijar y sin ventaja para un paso inactivo.

## R-58 Ubicación de los archivos

- **Decisión**: scripts y plantillas en una carpeta base nueva, `deploy/`, **aprobada por el usuario el 2026-11-08**, como exige `AGENTS.md`. El runbook va en `docs/operacion.md`, porque la spec exige documentar esos procedimientos.
- **Alternativa rechazada**: `.github/deploy/`: no crea carpeta base, pero mezcla la configuración del servidor con la de GitHub.

## R-59 Verificación de la infraestructura (Principio VI)

- **Decisión**: lo que vive en la app lleva pruebas Pest (R-48, R-49, R-53, R-55). Lo que vive en el servidor o en paneles externos se verifica con una lista manual en `checklists/verificacion-manual.md`, con evidencia y fecha, como en la 002. Los scripts pasan `shellcheck` en el CI. Ver Complexity Tracking en `plan.md`.

## R-60 Dominio configurable: un subdominio de un dominio existente (FR-001, FR-002, FR-006a, FR-035, FR-036)

- **Decisión (del usuario, 2026-11-15)**: MuniCAS se publica en un subdominio de primer nivel (`municas.<su-dominio>`) de un dominio que el usuario ya tiene, con DNS en Cloudflare. No se compra `municas.site`. Si la zona ya está en Cloudflare basta un registro A con proxy; si no, se agrega la zona y se mueven sus nameservers en el registrador, después de comprobar que Cloudflare importó todos los registros existentes. El servidor sigue siendo el Contabo Cloud VPS 4.
- **Solo configuración**: el dominio no aparece en el código ni en los scripts. Laravel lo toma de `APP_URL` (URL absolutas, enlaces de correo; la cookie de sesión queda ligada al host con `SESSION_DOMAIN` vacío; `config/fortify.php` deriva de `APP_URL` el identificador de las llaves de acceso). `MAIL_FROM_ADDRESS` y `MUNICAS_CORREO_CONTACTO` llevan direcciones del subdominio. `desplegar.sh` y `medir-landing.sh` leen `APP_URL` del `.env` del servidor; `nginx-municas.conf` lleva el marcador `__DOMINIO__`, que se reemplaza con `sed` al instalarlo. La documentación usa `<DOMINIO>`.
- **Primer nivel**: el certificado universal gratuito del borde cubre el dominio raíz y `*.<su-dominio>`, no un segundo nivel. Por eso el subdominio es de primer nivel y no hay variante `www.<DOMINIO>` (FR-002 aplica solo a un dominio raíz).
- **Zona compartida**: la zona puede tener otros sitios del usuario. Lo que admite reglas por nombre de host se limita a `<DOMINIO>`: Configuration Rules (Email Obfuscation y Rocket Loader apagados, SSL Full (strict)), Cache Rules (Browser TTL) y Compression Rules (Brotli). Bot Fight Mode, «Always Use HTTPS» y TLS mínimo son de toda la zona; la guía lo advierte y Nginx igual redirige HTTP a HTTPS.
- **Correo**: Resend con el subdominio como dominio de envío; SPF, DKIM y DMARC propios del subdominio (R-52). Email Routing activado para el subdominio.
- **Migración a un dominio propio**: sin cambiar código. Se repiten DNS, certificado, correo y la plantilla de Nginx con el dominio nuevo, se cambian tres variables y se recargan las cachés; el dominio anterior queda con una redirección 301 al nuevo. Efectos aceptados: se pierden las sesiones abiertas y las llaves de acceso registradas (ligadas al dominio anterior); el personal entra con contraseña y doble factor y registra otra. Procedimiento en `quickstart.md` y en `docs/operacion.md`.
- **Alternativas**: comprar `municas.site` (costo sin necesidad hoy; queda como la migración descrita); configuración parcial por CNAME sin mover nameservers (requiere un plan de pago de Cloudflare); subdominio de segundo nivel (exige Advanced Certificate Manager, de pago).

## R-61 Cabeceras de seguridad HTTP (FR-005a, RNF-10)

- **Decisión**: las define Nginx en el bloque HTTPS de `<DOMINIO>`, con `always` para que salgan también en errores y redirecciones:
    - `Strict-Transport-Security: max-age=31536000`: un año, **sin** `includeSubDomains` ni `preload`, porque `<DOMINIO>` es un subdominio de un dominio del usuario y no debe imponer HTTPS a otros nombres ni entrar a la lista de precarga.
    - `X-Content-Type-Options: nosniff`.
    - Política de marcos: `X-Frame-Options: DENY` y `Content-Security-Policy: frame-ancestors 'none'`. MuniCAS no se muestra dentro de otras páginas; `frame-ancestors` es la forma vigente y `X-Frame-Options` cubre navegadores antiguos. Esta spec no define una CSP completa.
    - `Referrer-Policy: strict-origin-when-cross-origin`: los enlaces salientes no llevan rutas ni consultas internas.
- **Herencia de Nginx**: un `location` con su propio `add_header` (el de `/build/`, con `Cache-Control`) deja de heredar los del `server`. Por eso las cuatro cabeceras viven en un archivo que se incluye en ambos niveles, o se repiten en ese `location`.
- **Por qué en Nginx**: lo pide el usuario y cubre también lo que no pasa por PHP (los recursos de `/build/`). Se verifica a mano, con `curl -sI`, en la fila 27 de la validación.
- **Alternativas**: middleware de Laravel (no cubre `/build/` ni las respuestas de Nginx); HSTS desde Cloudflare (ajuste de toda la zona, que afectaría a los otros sitios del dominio).

## Fuentes consultadas (2026-11-08)

- Resend: [precios](https://resend.com/pricing), [SMTP](https://resend.com/docs/send-with-smtp), [tres dominios gratuitos](https://resend.com/changelog/three-domains-on-the-free-tier).
- Comparativas de terceros, con cifras que difieren: [Brevo](https://www.brevo.com/blog/free-smtp-servers/), [Markrelay](https://markrelay.com/research/free-transactional-email-api-plans-compared).
- Cloudflare: [compresión](https://developers.cloudflare.com/speed/optimization/content/compression/), [Bot Fight Mode](https://developers.cloudflare.com/bots/get-started/bot-fight-mode/), [ofuscación de correos](https://developers.cloudflare.com/waf/tools/scrape-shield/email-address-obfuscation/), [Email Routing](https://developers.cloudflare.com/email-routing/setup/email-routing-dns-records/), [ciclo de vida de R2](https://developers.cloudflare.com/r2/buckets/object-lifecycles/), [precios de R2](https://developers.cloudflare.com/r2/pricing/), [tokens de R2](https://developers.cloudflare.com/r2/api/tokens/).
- [rclone con R2](https://rclone.org/s3/#cloudflare-r2); [MySQL 8.4 en Ubuntu](https://linuxcapable.com/how-to-install-mysql-8-4-on-ubuntu-linux/).
