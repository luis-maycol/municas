---
description: 'Lista de tareas de la feature 003: despliegue base de MuniCAS en producción'
---

# Tasks: Despliegue base de MuniCAS en producción

**Input**: documentos de diseño en `/specs/003-despliegue-produccion/`

**Prerequisites**: [plan.md](./plan.md), [spec.md](./spec.md), [research.md](./research.md), [data-model.md](./data-model.md), [contracts/](./contracts/), [quickstart.md](./quickstart.md)

**Tests**: SÍ se incluyen para lo que vive en la aplicación (Principio VI; FR-038c y la matriz de [quickstart.md](./quickstart.md)). Se escriben primero y en rojo hasta la tarea indicada. La infraestructura se verifica a mano en `checklists/verificacion-manual.md` (Complexity Tracking de `plan.md`).

**Organization**: las Fases 3 a 8 agrupan por historia el código, los scripts y las plantillas. La Fase 10 reúne, en el orden del quickstart, todo lo que hace el usuario fuera del código, con la etiqueta de su historia. La numeración sigue a la 002 (T134–T222) y empieza en T223.

## Formato: `[ID] [P?] [Story] Descripción`

- **[P]**: puede ejecutarse en paralelo (archivos distintos, sin dependencias pendientes)
- **[Story]**: historia a la que pertenece (US1…US6)
- **🧑 USUARIO**: la ejecuta el usuario, en los paneles o el servidor indicados
- Cada tarea cita su requisito (FR/SC/R) y es un commit propio: `T2NN: descripción` en español (Principio IX)

## Convenciones que aplican a TODAS las tareas

- `tmp-impl-reglas.md`: un commit por tarea, marcar la casilla en el mismo commit, sin `git push`, pruebas primero, `composer check` y `npm run check` antes de cada commit (salvo el rojo esperado ya declarado).
- Sin dependencias nuevas de Composer ni npm (FR-046). Sin SQL crudo nuevo en `app/` y sin `now(` de PHP: `tests/Arch/AislamientoTest.php` no se amplía.
- Las pruebas no requieren Redis, SSR ni R2 (FR-047): `array`, `sync` e `INERTIA_SSR_ENABLED=false` de `phpunit.xml`.
- Los archivos de `deploy/` no contienen secretos (FR-028, FR-029). Los scripts usan `set -euo pipefail`, se invocan con `bash` y mensajes en español. `.gitattributes` ya fuerza LF.
- Interfaz según `docs/design.md`, colores solo como tokens, rutas solo con Wayfinder y tuteo en lo público.
- Las tareas 🧑 USUARIO no llevan contraseñas, llaves ni tokens al chat ni a ningún archivo. Su commit solo marca la casilla y registra la evidencia.

---

## Phase 1: Setup (infraestructura compartida)

**Purpose**: fuente única de rangos, configuración y documentos de trabajo.

- [x] T223 [P] Crear `deploy/servidor/rangos-cloudflare.txt` con los rangos oficiales de https://www.cloudflare.com/ips-v4 e https://www.cloudflare.com/ips-v6, uno por línea, sin comentarios (FR-007, FR-008, R-46).
- [x] T224 Ampliar `config/municas.php` con: `registro_postulantes_abierto` (`match (env('MUNICAS_REGISTRO_POSTULANTES'))`: `'abierto'` ⇒ `true`, `'cerrado'` ⇒ `false`, y por defecto `in_array(env('APP_ENV'), ['local', 'testing'], true)`), `cache_planes` = `(bool) env('MUNICAS_CACHE_PLANES', true)`, `cache_planes_segundos` = `3600` y `rangos_cloudflare` (líneas no vacías de `deploy/servidor/rangos-cloudflare.txt`). Documentar las dos variables en `.env.example` y agregar `<env name="MUNICAS_CACHE_PLANES" value="false"/>` a `phpunit.xml` (FR-038, FR-043, R-53, R-55; depende de T223).
- [x] T225 [P] Crear `specs/003-despliegue-produccion/checklists/verificacion-manual.md` con las 28 comprobaciones de la tabla de validación de `quickstart.md` y columnas Resultado, Evidencia y Fecha. Las capturas no van al repositorio; se citan por nombre (SC-001 a SC-014, R-59).
- [x] T226 [P] Crear `docs/operacion.md` con un título por cada procedimiento listado en `contracts/operacion.md`, para completarlos en las historias (FR-024, R-58).

---

## Phase 2: Foundational (prerrequisitos que bloquean las historias)

**Purpose**: los scripts se validan en el CI desde el primer commit que los agregue.

- [x] T227 Agregar a `.github/workflows/tests.yml`, dentro del job `ci`, un paso que ejecute `find deploy -name '*.sh' -print0 | xargs -0 -r shellcheck` (viene instalado en el runner; FR-015, R-42).

**Checkpoint**: ya se puede trabajar cualquier historia.

---

## Phase 3: User Story 1 — MuniCAS publicado y protegido (Priority: P1) 🎯 MVP

**Goal**: IP real detrás de Cloudflare, registro cerrado por defecto en producción y plantillas del servidor endurecido.

**Independent Test**: las pruebas de T228 y T229 en verde; en producción, las comprobaciones de T268.

### Tests for User Story 1 ⚠️

- [x] T228 [P] [US1] `tests/Feature/Despliegue/IpRealDetrasDeCloudflareTest.php` (rojo hasta T230), según la tabla de `contracts/rutas-http.md`: con `REMOTE_ADDR` de un rango de Cloudflare (`withServerVariables`) y `X-Forwarded-For: 1.1.1.1, 203.0.113.9`, `ip()` es `203.0.113.9`; con otro `REMOTE_ADDR` la cabecera se ignora; `X-Forwarded-Host` no altera las URL generadas; `X-Forwarded-Proto: https` sí se respeta; dos IP de visitante tras Cloudflare no comparten el límite `throttle:demo` (FR-007).
- [x] T229 [P] [US1] `tests/Feature/Postulantes/RegistroCerradoTest.php` (rojo hasta T233), según `contracts/rutas-http.md`: resolución de la variable evaluando `config/municas.php` (`abierto`, `cerrado`, ausente y valor no reconocido, con `APP_ENV` `production`, `local` y `testing`); `GET /register` cerrado renderiza `auth/registro-cerrado`; `POST /register` cerrado redirige con 303 y no crea filas en `users` ni `postulantes`; con JSON responde 403 con «El registro de postulantes abrirá pronto»; el envío directo con datos inválidos no recibe errores de validación; login con `registroAbierto` en ambos estados; la landing no contiene «Crear cuenta»; `avisoDatosFicticios` solo abierto y en producción. Agregar `pages/auth/registro-cerrado.tsx` a la lista de pantallas en tuteo de `tests/Feature/Auth/TextosEnEspanolTest.php` (FR-038 a FR-038c, SC-013, R-55).

### Implementation for User Story 1

- [x] T230 [US1] Confiar en Cloudflare: en `bootstrap/app.php`, `$middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO)`; en `app/Providers/AppServiceProvider.php`, dentro de `boot()`, `TrustProxies::at(config('municas.rangos_cloudflare'))` (FR-007, R-48; deja en verde T228).
- [x] T231 [US1] Crear `app/Http/Middleware/RegistroAbierto.php`: con el registro cerrado, responde 403 con `message` si se espera JSON y, si no, redirige a `route('register')` con 303, antes de validar. Alias `registro.abierto` en `bootstrap/app.php` y agregarlo a `register.store` junto a `throttle:registro` en `app/Providers/FortifyServiceProvider.php` (FR-038a, R-55).
- [x] T232 [US1] En `app/Providers/FortifyServiceProvider.php`: `registerView` renderiza `auth/registro-cerrado` si está cerrado y agrega `avisoDatosFicticios` (abierto y `app()->isProduction()`); `loginView` agrega `registroAbierto`. No se toca `canRegister` (FR-038a, FR-038b, `contracts/rutas-http.md`).
- [x] T233 [US1] Crear `resources/js/pages/auth/registro-cerrado.tsx` con el diseño de autenticación existente: «El registro de postulantes abrirá pronto» y enlaces con Wayfinder a la landing y al inicio de sesión. Mostrar en `resources/js/pages/auth/register.tsx` el aviso «usa solo datos ficticios» si `avisoDatosFicticios`, y ocultar en `resources/js/pages/auth/login.tsx` la línea «¿Sin cuenta de postulante? Crear cuenta» si `registroAbierto` es falso (FR-038a, FR-038b; deja en verde T229).
- [x] T234 [P] [US1] Crear `deploy/servidor/nginx-municas.conf`: `default_server` con `ssl_reject_handshake on` y `return 444`; `server_name` con el marcador `__DOMINIO__` (sin dominios escritos); `www.__DOMINIO__` redirige con 301 a `https://__DOMINIO__$request_uri` (solo tiene efecto si el dominio es raíz, FR-002); HTTP a HTTPS; raíz `/var/www/municas/current/public`; `SCRIPT_FILENAME` y `DOCUMENT_ROOT` con `$realpath_root`; `/build/` con `Cache-Control: public, max-age=31536000, immutable`; sin compresión propia; certificado en `/etc/ssl/municas/origen.{pem,key}` (FR-001 a FR-006a, R-41, R-46, R-47, R-60).
- [x] T275 [US1] Agregar a `deploy/servidor/nginx-municas.conf` las cabeceras de seguridad de RNF-10 según `contracts/rutas-http.md` y R-61, con `always`: `Strict-Transport-Security: max-age=31536000` (sin `includeSubDomains` ni `preload`), `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Content-Security-Policy: frame-ancestors 'none'` y `Referrer-Policy: strict-origin-when-cross-origin`, también en el `location` de `/build/` (que no hereda `add_header`). Se verifica en la fila 27 de `quickstart.md` (FR-005a, SC-014, R-61; depende de T234).
- [x] T235 [P] [US1] Crear `deploy/servidor/ssh-00-municas.conf` (`PasswordAuthentication no`, `PermitRootLogin no`, `KbdInteractiveAuthentication no`, `AllowUsers __ADMIN__ deploy`) y `deploy/servidor/fail2ban-municas.local` (jaula `sshd`, `backend = systemd`, 5 fallos en 10 minutos, bloqueo de 1 hora, acción `ufw`) (FR-009, FR-011, R-46).
- [x] T236 [P] [US1] Crear `deploy/servidor/aplicar-rangos-cloudflare.sh`: permite `80,443/tcp` desde cada línea de `rangos-cloudflare.txt` y elimina las reglas de rangos que ya no estén, sin tocar la regla de SSH (FR-008, R-46).
- [x] T237 [P] [US1] Crear `deploy/servidor/php-municas.ini` (OPcache con `validate_timestamps=1`) y `deploy/servidor/php-fpm-municas.conf` (20 procesos como máximo) según el presupuesto de memoria de R-43, y `deploy/servidor/php-fpm-umask.conf` (override de systemd con `UMask=0002`, porque PHP-FPM no admite umask por pool; decisión del usuario del 2026-11-15), con su instalación en la fase 7 de `quickstart.md` y la comprobación de que un archivo creado por PHP-FPM queda 664 con grupo `www-data` (FR-013, FR-016, R-41).
- [x] T238 [P] [US1] Crear `deploy/servidor/mysql-municas.cnf` (`innodb_buffer_pool_size=2500M`, `default_time_zone='+00:00'`, `bind-address=127.0.0.1`), `deploy/servidor/mysql-memoria.conf` (`[Service]` con `MemoryHigh=3800M` y `MemoryMax=4G`) y `deploy/servidor/redis-municas.conf` (`bind 127.0.0.1`, `maxmemory 512mb`, `maxmemory-policy noeviction`, `appendonly yes`, `appendfsync everysec`, `include /etc/redis/municas-clave.conf`) (FR-010, FR-012, FR-013, R-43, R-45).
- [x] T239 [US1] Completar en `docs/operacion.md`: actualización de rangos de Cloudflare, en Laravel y `ufw` (FR-008); separar la base de datos (FR-014, R-56); abrir y volver a cerrar el registro para una demo, con `config:cache` (FR-038b); reinicios por actualizaciones de seguridad (R-43); migrar a un dominio propio sin cambiar código (FR-006a, R-60).

**Checkpoint**: la parte de código de US1 está lista. Falta el servidor (Fase 10).

---

## Phase 4: User Story 2 — Cada fusión a main se publica sola (Priority: P1)

**Goal**: flujo de despliegue sin corte, con salud y vuelta atrás automática.

**Independent Test**: la prueba de T240 en verde; en producción, las comprobaciones de T269.

### Tests for User Story 2 ⚠️

- [x] T240 [P] [US2] `tests/Feature/Despliegue/RutaDeSaludTest.php` (rojo hasta T241), con `app.debug` en falso: `GET /up` responde 200 con todo activo; responde 500 si falla la base de datos o la caché; el cuerpo nunca contiene el mensaje de la excepción (FR-019, R-49).

### Implementation for User Story 2

- [x] T241 [US2] Crear con `php artisan make:listener` `app/Listeners/ComprobarDependencias.php` para `Illuminate\Foundation\Events\DiagnosingHealth`: abre la conexión con `DB::connection()->getPdo()` y comprueba una escritura y lectura con `Cache`; si algo falla, lanza la excepción (FR-019, R-49; deja en verde T240).
- [x] T242 [US2] Crear `deploy/desplegar.sh <versión>` según R-39: `flock`, ignora `SIGHUP`, registra en `shared/storage/logs/despliegues/`, enlaza `.env` y `storage`, `config:cache`, `route:cache`, `view:cache`, `event:cache`, `migrate --force --isolated`, cambio atómico con `mv -T`, `queue:restart`, `inertia:stop-ssr --graceful`, salud contra `<APP_URL>/up`, con `APP_URL` leído de `shared/.env` (sin dominio escrito en el script), cada 5 s durante 60 s como máximo. Si la salud falla, vuelve a la versión anterior, reinicia colas y SSR, y sale con error. Conserva las 5 últimas versiones y limpia carpetas a medias (FR-016 a FR-020, FR-023, R-39, R-41).
- [x] T243 [P] [US2] Crear `deploy/revertir.sh [versión]`: activa la versión indicada o la anterior con el mismo cambio atómico, reinicia colas y SSR y comprueba la salud (FR-024, `contracts/operacion.md`).
- [x] T244 [US2] Agregar a `.github/workflows/tests.yml` el job `desplegar` (`needs: ci`, solo `push` a `main`, `concurrency: { group: produccion, cancel-in-progress: false }`): construye según R-40 (`composer install --no-dev` antes de compilar, porque el plugin de Wayfinder ejecuta `php artisan`), empaqueta sin `tests/`, `.github/` ni `.env`, copia a `releases/` con `DEPLOY_SSH_KEY` y `DEPLOY_KNOWN_HOSTS`, y ejecuta `bash deploy/desplegar.sh`. Acciones fijadas por SHA (FR-015, FR-020, FR-022, R-40, R-42).
- [x] T245 [US2] Agregar a `.github/workflows/tests.yml` el job `workers`, inactivo si `hashFiles('workers/**/wrangler.*')` está vacío; si no, `npx wrangler@<versión exacta> deploy` con `CLOUDFLARE_API_TOKEN` y `CLOUDFLARE_ACCOUNT_ID`, sin tocar `package.json` (FR-025, R-57).
- [x] T246 [US2] Completar en `docs/operacion.md`: despliegue manual de emergencia, vuelta atrás y regla de migraciones compatibles con la versión anterior, en dos despliegues si es destructiva (FR-021, FR-024).

**Checkpoint**: la parte de código de US2 está lista. Falta la primera fusión (Fase 10).

---

## Phase 5: User Story 3 — Trabajos en segundo plano siempre activos (Priority: P2)

**Goal**: colas, SSR y programador supervisados.

**Independent Test**: comprobación de T270.

### Implementation for User Story 3

- [x] T247 [P] [US3] Crear `deploy/servidor/supervisor-municas.conf`: programas `municas-cola` (`queue:work redis --tries=3 --max-time=3600 --timeout=60`, `numprocs=2`, `stopwaitsecs=90`) y `municas-ssr` (`inertia:start-ssr`, `numprocs=1`), con `autorestart=true`, usuario `www-data`, `umask=002`, directorio `/var/www/municas/current` y rotación de registros (FR-004, FR-026, FR-027, R-44).
- [x] T248 [P] [US3] Crear `deploy/servidor/cron-municas`: `* * * * * www-data` con `schedule:run` en `/var/www/municas/current`, y `30 8 * * * respaldos` con `deploy/servidor/respaldar.sh` (FR-026, FR-030, R-44, R-50).
- [x] T249 [US3] Completar en `docs/operacion.md`: revisión y reintento de trabajos fallidos con `queue:failed` (FR-027).

---

## Phase 6: User Story 4 — Secretos, respaldos y correo real (Priority: P2)

**Goal**: respaldo diario cifrado con aviso y restauración documentada, sin secretos en el repositorio.

**Independent Test**: comprobaciones de T271.

### Implementation for User Story 4

- [x] T250 [US4] Crear `deploy/servidor/respaldar.sh` según R-50 y R-51: lee `/etc/municas/respaldo.env` (600, `respaldos`: `AGE_RECIPIENT`, `AVISO_CORREO`, `AVISO_REMITENTE=notificaciones@<DOMINIO>` y `RESEND_API_KEY_RESPALDOS`, una clave de Resend propia, solo de envío y limitada al dominio; decisión del usuario del 2026-11-15); `mysqldump` con `--defaults-extra-file=/etc/municas/respaldo.cnf` y las opciones de R-50, comprimido y cifrado con `age -r` a un temporal; `rclone copyto` a `r2:municas-respaldos/diario/`; los domingos en hora de Lima, también a `semanal/`; en la misma corrida empaqueta `shared/storage/app` (logos) con `tar` como `www-data` mediante `deploy/servidor/sudoers-respaldos`, lo cifra con la misma llave y lo sube a los mismos prefijos como `municas-archivos-<fecha>.tar.gz.age` (FR-030a, corrección del 2026-11-15); borra los temporales; un `trap` envía el aviso por SMTP con `curl` y esa clave (por la entrada estándar, nunca en la línea de comandos) si algo falla; `MUNICAS_RESPALDO_SIMULAR_FALLO=1` fuerza el aviso. La fase 14 de `quickstart.md` documenta cómo crear la clave y probar el aviso con el fallo simulado (FR-030, FR-030a, FR-031, FR-033).
- [x] T251 [US4] Completar en `docs/operacion.md`: restauración descifrando en la PC y enviando por SSH a `municas_restauracion`, comparación de conteos y registro de la duración (FR-032, FR-034).
- [x] T252 [US4] Revisar todo el historial con `git log -p --all` en busca de claves y contraseñas, confirmar que `.env` está ignorado y registrar el resultado en la fila 18 de `specs/003-despliegue-produccion/checklists/verificacion-manual.md`, sin copiar ningún valor (FR-028, SC-008).

---

## Phase 7: User Story 5 — Catálogo de planes en caché (Priority: P3)

**Goal**: la landing lee el catálogo desde Redis y un cambio se ve en la siguiente carga.

**Independent Test**: la prueba de T253 en verde; en producción, la medición de T272.

### Tests for User Story 5 ⚠️

- [x] T253 [P] [US5] `tests/Feature/Landing/CacheDelCatalogoTest.php` (rojo hasta T256), con `municas.cache_planes` activo y driver `array`: la segunda carga no consulta `planes`; crear, editar precio, ocultar, reordenar, marcar recomendado y eliminar se ven en la siguiente carga; la clave solo se borra después del commit; un error de `Cache::get` o `Cache::put` lee de MySQL con 200; con el interruptor apagado no se usa la caché; «Mi plan» no usa la caché (FR-040 a FR-043, R-53).

### Implementation for User Story 5

- [x] T254 [US5] En `app/Services/CatalogoDePlanes.php`: agregar `visiblesParaLanding()` (clave `catalogo-planes:` + `basename(base_path())`, `cache_planes_segundos`, relleno con `useWritePdo()`, `Cache::get` y `Cache::put` en `try/catch` separados de la consulta y con `report`) y `olvidarCache()`. No usar `Cache::remember` (FR-040, FR-042, R-53).
- [x] T255 [US5] Usar `visiblesParaLanding()` en `app/Http/Controllers/LandingController.php` y actualizar su comentario, que hoy dice «sin caché» (FR-040).
- [x] T256 [US5] Invalidar con `DB::afterCommit` en `app/Actions/Planes/GuardarPlan.php` y `app/Actions/Planes/EliminarPlan.php`, y al terminar `database/seeders/PlanSeeder.php` (FR-041; deja en verde T253).
- [x] T257 [P] [US5] Crear `deploy/medir-landing.sh <etiqueta>`: 100 peticiones con `curl --insecure --resolve <host>:443:127.0.0.1` (solo en loopback: el certificado de origen no es de una CA pública y se mide tiempo, no seguridad), se ejecuta como `deploy`, con el host tomado de `APP_URL` en el `.env` de la versión activa, descarta la primera e imprime mediana y percentil 95 de `time_starttransfer` (FR-044, R-54, R-60).

---

## Phase 8: User Story 6 — Rendimiento real de la landing (Priority: P3)

**Goal**: dejar lista la plantilla de la medición.

**Independent Test**: comprobación de T273.

### Implementation for User Story 6

- [x] T258 [US6] Agregar a `specs/003-despliegue-produccion/checklists/verificacion-manual.md` la tabla de Lighthouse: 3 corridas y mediana, móvil, Slow 3G y 390 px; metas de SC-003 de la spec 002 (contenido útil < 3 s y < 500 KB sin tipografías), con la nota de que su verificación manual lo llama SC-002 (FR-045, R-54).

---

## Phase 9: Polish (antes de la puesta en marcha)

**Purpose**: cerrar el código antes de tocar el servidor.

- [x] T259 Ejecutar `composer check` y `npm run check` completos, con la salida a un archivo; confirmar en local con `npm run build:ssr` que el paquete SSR arranca con dependencias de producción, y ajustar R-40 si es autónomo (FR-046, FR-047).

---

## Phase 10: Puesta en marcha y validación (tareas del usuario)

**Purpose**: preparar el servidor y validar, en el orden de [quickstart.md](./quickstart.md). **La fusión a `main` es parte de T266: no hacerla antes.** Instalación real del VPS (fases 1 a 15 de `quickstart.md`) terminada entre el 16 y el 20 de noviembre de 2026.

- [x] T260 🧑 USUARIO [US1] **PC**: generar las llaves SSH y la llave de `age` (Fase 1 de `quickstart.md`; FR-009, FR-032).
- [x] T261 🧑 USUARIO [US1] **Contabo**: contratar el VPS (Fase 2 de `quickstart.md`; FR-001, FR-013).
- [x] T262 🧑 USUARIO [US1] **Cloudflare**: registro A con proxy para el subdominio en la zona del dominio existente (o, si el dominio aún no está en Cloudflare, agregarlo y mover sus nameservers en su registrador), y ajustes limitados al subdominio con reglas por nombre de host (filtro «Hostname equals `<DOMINIO>`»): Configuration Rule con Email Obfuscation y Rocket Loader apagados (y SSL Full (strict) si la zona tiene otros sitios), Cache Rule con Browser TTL «Respect origin» y Compression Rule que prefiera Brotli; apagar Bot Fight Mode, que es de toda la zona y afecta a los otros sitios del dominio (Fase 3 de `quickstart.md`; FR-001 a FR-005, R-60).
- [x] T263 🧑 USUARIO [US1] **Servidor**: base, endurecimiento, stack, MySQL, Redis y `.env` (Fases 4, 5 y 6 de `quickstart.md`; FR-008 a FR-014, FR-028; requiere T234–T238 y T275).
- [x] T264 🧑 USUARIO [US1] **Cloudflare y servidor**: certificado de origen, Nginx y Full (strict) (Fases 7 y 8 de `quickstart.md`; FR-001, FR-003, FR-005a).
- [x] T265 🧑 USUARIO [US4] **Resend, Cloudflare y servidor**: dominio, claves, SPF, DKIM, DMARC, Email Routing y `MAIL_PASSWORD` (Fase 9 de `quickstart.md`; FR-035 a FR-037).
- [x] T266 🧑 USUARIO [US2] **GitHub**: secretos `DEPLOY_*`, y luego `git push`, pull request y fusión a `main` para el primer despliegue (Fases 10 y 11 de `quickstart.md`; FR-015, FR-028; requiere T259 y T263–T264).
- [x] T267 🧑 USUARIO [US3] **Servidor, Cloudflare R2 y PC**: Supervisor, planes y Súper Admin, bucket, reglas de 7 y 28 días, token, `rclone`, primer respaldo y cron (Fases 12 a 15 de `quickstart.md`; FR-026, FR-030 a FR-034, FR-039; requiere T265–T266).
- [x] T268 🧑 USUARIO [US1] Validar y registrar las filas 1 a 12, 24, 27 y 28 en `specs/003-despliegue-produccion/checklists/verificacion-manual.md` (FR-001 a FR-013, FR-005a, FR-038a, SC-001 a SC-003, SC-014).
- [x] T269 🧑 USUARIO [US2] Validar y registrar las filas 13 a 16: sonda durante una fusión, CI en rojo, versión con salud defectuosa, despliegue manual y vuelta atrás (FR-015 a FR-024, SC-004 a SC-006).
- [x] T270 🧑 USUARIO [US3] Validar y registrar la fila 17 y la ejecución de `municas:anonimizar-demos` (FR-026, FR-027, FR-042, SC-007).
- [x] T271 🧑 USUARIO [US4] Validar y registrar las filas 19 a 23: 7 días de respaldos, aviso de fallo, restauración, correo a Gmail y Outlook, y buzón de contacto (FR-030 a FR-037, SC-009, SC-010).
- [x] T272 🧑 USUARIO [US5] **Servidor**: ejecutar como `deploy` (`sudo -u deploy bash deploy/medir-landing.sh`) con caché, sin caché y otra vez con caché, y registrar la fila 25 (FR-044, SC-011).
- [x] T273 🧑 USUARIO [US6] **Navegador**: medir Lighthouse con 3 corridas sobre `https://<DOMINIO>` y registrar la fila 26, cumpla o no (FR-045, SC-012).
- [ ] T274 Cerrar la feature: revisar que `specs/003-despliegue-produccion/checklists/verificacion-manual.md` esté completa, correr `composer check` y `npm run check`, y resumir resultados y pendientes (SC-001 a SC-014). **Pendiente**: la verificación manual no está completa; se completará en una sesión de verificación.
- [ ] T276 SSR escuchando solo en 127.0.0.1 (hallazgo fila 10).
- [ ] T277 Optimizar LCP de la landing: render-blocking, fuentes y JS sin usar (hallazgo fila 26).

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: sin dependencias.
- **Foundational (Phase 2)**: T227; no bloquea el trabajo local, pero debe existir antes del primer script.
- **US1 y US2 (Phases 3 y 4)**: tras Setup. US2 no depende del código de US1.
- **US3 y US4 (Phases 5 y 6)**: tras Setup. T248 referencia el script de T250.
- **US5 (Phase 7)**: solo depende de T224.
- **US6 (Phase 8)**: depende de T225.
- **Polish (Phase 9)**: tras todas las fases de código.
- **Puesta en marcha (Phase 10)**: T260–T262 se pueden hacer ya. Desde T263 hacen falta las plantillas de `deploy/servidor/`.

### Within Each User Story

- Pruebas primero, en rojo hasta la tarea indicada; luego el código, las plantillas y el runbook.
- `bootstrap/app.php` lo tocan T230 y T231; `FortifyServiceProvider.php`, T231 y T232; `.github/workflows/tests.yml`, T227, T244 y T245; `deploy/servidor/nginx-municas.conf`, T234 y T275; `docs/operacion.md`, T226, T239, T246, T249 y T251: no se hacen en paralelo entre sí.

### Parallel Opportunities

- Setup: T223, T225 y T226.
- US1: T228 y T229; T234 a T238.
- US2: T240 y T243.
- US3: T247 y T248.
- US5: T253 y T257.

---

## Parallel Example: User Story 1

```bash
# Pruebas de US1 juntas:
Task: "T228 IpRealDetrasDeCloudflareTest en tests/Feature/Despliegue/"
Task: "T229 RegistroCerradoTest en tests/Feature/Postulantes/"

# Plantillas del servidor juntas:
Task: "T234 nginx-municas.conf en deploy/servidor/"
Task: "T235 ssh-00-municas.conf y fail2ban-municas.local en deploy/servidor/"
Task: "T238 mysql-municas.cnf, mysql-memoria.conf y redis-municas.conf en deploy/servidor/"
```

---

## Implementation Strategy

### MVP First (US1 + US2)

1. Fases 1 y 2.
2. Fases 3 y 4, y T259.
3. T260–T264 y T266.
4. **Validar**: T268 y T269.

### Incremental Delivery

1. Con el MVP en producción, cada fusión a `main` publica lo siguiente.
2. US3 y US4: colas, respaldos y correo. Hacen falta antes de crear el Súper Admin, cuyo enlace llega por correo.
3. US5 y US6: caché y mediciones.

---

## Notes

- [P] = archivos distintos, sin dependencias pendientes.
- Producción no admite datos personales reales de postulantes hasta el acuerdo de tratamiento de datos.
- Nunca crear sesiones, tokens ni marcas de 2FA a mano para revisar una pantalla (regla 11 de `AGENTS.md`).
