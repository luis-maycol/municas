# Implementation Plan: Despliegue base de MuniCAS en producción

**Branch**: `003-despliegue-produccion` | **Date**: 2026-11-08 | **Spec**: [spec.md](./spec.md)

**Input**: Feature specification from `/specs/003-despliegue-produccion/spec.md`

## Summary

Publicar MuniCAS en el dominio configurado (`https://<DOMINIO>`, un subdominio de un dominio que el usuario ya tiene, fijado en `APP_URL`) detrás de Cloudflare, en un VPS de Contabo con Nginx, PHP-FPM 8.3, MySQL 8.4 y Redis, y hacer que cada fusión a `main` que pase el CI se despliegue sola, sin cortar el servicio y con vuelta atrás automática. Incluye colas y programador siempre activos, secretos fuera del repositorio, respaldos cifrados en R2, correo real con SPF, DKIM y DMARC, caché medible del catálogo de planes, una nueva medición de Lighthouse y el cierre del registro de postulantes en producción hasta que exista un acuerdo de tratamiento de datos.

Enfoque técnico: un script propio en bash activa cada versión con un enlace simbólico atómico; el artefacto se construye en GitHub Actions y el usuario `deploy` no necesita privilegios de root. En la aplicación hay cuatro cambios pequeños, con pruebas Pest: IP real con `trustProxies` limitado a los rangos de Cloudflare, salud con `DiagnosingHealth`, caché del catálogo con invalidación después del commit, y el interruptor `MUNICAS_REGISTRO_POSTULANTES`. Sin dependencias nuevas de Composer ni npm. Las decisiones y sus alternativas están en [research.md](./research.md).

**Decisiones confirmadas por el usuario el 2026-11-08**: R-45 (sesiones en Redis; FR-042 y US5-3 se limitan a la caché), R-51 (7 diarios y 4 semanales, máximo 30 días) y R-58 (carpeta base `deploy/` aprobada). **El 2026-11-15**: R-60 (subdominio de un dominio existente en lugar de comprar `municas.site`; el dominio es solo configuración).

## Technical Context

**Language/Version**: PHP 8.3, TypeScript (React 19) y bash para scripts de operación.

**Primary Dependencies**: las de la 001 y 002 (Laravel 13, Fortify, Inertia v3 + React 19, Wayfinder, Pest v4, Larastan nivel 7, Pint, Vite+). **Sin dependencias nuevas de Composer ni npm**. En el servidor: Nginx, PHP-FPM 8.3 con `phpredis`, MySQL 8.4, Redis, Node 22 (solo para el SSR), Supervisor, ufw, fail2ban, rclone y `age`.

**Storage**: MySQL 8.4 sin cambios de esquema; Redis para caché, colas y sesiones en producción (las pruebas siguen con `array` y `sync`); R2 solo para respaldos.

**Testing**: Pest sobre MySQL para los cambios de la aplicación (matriz en [quickstart.md](./quickstart.md)); `shellcheck` en el CI para los scripts; lista de verificación manual para lo que vive en el servidor y en paneles externos (Complexity Tracking).

**Target Platform**: Contabo Cloud VPS 4 (4 vCPU, 8 GB de RAM, 100 GB SSD, Estados Unidos Este), Ubuntu 24.04 LTS, detrás de Cloudflare (plan gratuito). Dominio: un subdominio de un dominio del usuario con DNS en Cloudflare (R-60); el código no lo menciona: lo leen `APP_URL`, los scripts (desde el `.env` del servidor) y la plantilla de Nginx (marcador `__DOMINIO__`).

**Project Type**: Aplicación web monolítica (Laravel + Inertia/React) más scripts de operación.

**Performance Goals**: fusión a producción en menos de 20 minutos (SC-004); 0 peticiones fallidas con una por segundo durante un despliegue (SC-005); vuelta atrás en menos de 2 minutos (SC-006); procesos recuperados en menos de 1 minuto (SC-007); metas de la landing de la 002: contenido útil en menos de 3 s en 3G lenta y menos de 500 KB sin tipografías (se mide y registra, SC-012).

**Constraints**: tráfico web solo desde Cloudflare; SSH solo con llave; usuario de despliegue sin root; MySQL con un máximo de 4 GB; ningún secreto en el repositorio ni en el chat; pruebas sin Redis, SSR ni R2; sin SQL crudo nuevo ni `now(` en `app/` (pruebas de arquitectura); ningún dato personal real de postulantes hasta el acuerdo de tratamiento de datos.

**Scale/Scope**: un servidor; decenas de correos al día; base de datos pequeña en esta etapa. La réplica y las pruebas de carga llegan después.

## Constitution Check

_GATE: debe pasar antes de la Fase 0. Se reevaluó tras el diseño de la Fase 1._

| Principio                         | Estado | Evidencia                                                                                                                                                                                                                                                                                               |
| --------------------------------- | ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| I. Aislamiento multitenant        | ✅     | Sin modelos nuevos ni consultas nuevas por tenant. El catálogo en caché contiene solo `Plan`, dato de plataforma. Los límites por IP distinguen visitantes (FR-007).                                                                                                                                    |
| II. Fuente única de tiempo        | ✅     | El servidor sincroniza por NTP y opera en UTC, y MySQL fija `default_time_zone` (FR-012). La caché usa un vencimiento en segundos, sin hora de negocio.                                                                                                                                                 |
| III. Expedientes fuera de PHP     | ✅ N/A | Sin PDF. R2 solo guarda respaldos en esta feature; es compatible con S3, como pide el stack.                                                                                                                                                                                                            |
| IV. Integridad en BD              | ✅     | Sin cambios de esquema. Las migraciones deben ser compatibles con la versión anterior (FR-021).                                                                                                                                                                                                         |
| V. Monolito y simplicidad         | ✅     | Sin dependencias nuevas; script propio de unas 100 líneas. El correo sigue detrás del mailer de Laravel y cambiar de proveedor solo requiere variables.                                                                                                                                                 |
| Stack fijo (Primary-Replica)      | ⚠️     | Un solo nodo de base de datos, temporal. Justificado en Complexity Tracking; la conexión de lectura y escritura ya está separada en la configuración.                                                                                                                                                   |
| VI. Pruebas primero               | ⚠️     | Lo de la aplicación lleva Pest (IP real, salud, caché, registro). La infraestructura se verifica a mano. Justificado en Complexity Tracking.                                                                                                                                                            |
| VII. Seguridad y datos personales | ✅     | Cabeceras de seguridad de RNF-10 en Nginx (FR-005a, R-61). Registro cerrado en producción hasta el acuerdo, mínimo privilegio, respaldos cifrados con la llave fuera del servidor, secretos fuera del repositorio. El flujo transfronterizo se evalúa dentro del acuerdo antes de admitir datos reales. |
| VIII. Accesibilidad               | ✅     | La única pantalla nueva, `auth/registro-cerrado`, usa el diseño de autenticación existente, tokens de `docs/design.md` y tuteo. Los avisos se anuncian como texto de la página.                                                                                                                         |
| IX. Trazabilidad SDD              | ✅     | `tasks.md` (siguiente paso) referenciará FR-xxx por tarea, un commit por tarea.                                                                                                                                                                                                                         |

**Re-evaluación post-diseño**: sin violaciones nuevas. Tres puntos revisados con cuidado: (1) la ruta de salud y la caché no usan SQL crudo ni `now(`, así que no amplían las listas cerradas de las pruebas de arquitectura; (2) el registro cerrado es una excepción temporal a `AGENTS.md`, registrada en R-55, y no toca la constitución; (3) las sesiones en Redis cumplen el stack, y FR-042 se limita a la falla de la caché del catálogo (R-45).

## Project Structure

### Documentation (this feature)

```text
specs/003-despliegue-produccion/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md                  # guía de la primera puesta en marcha y validación
├── contracts/
│   ├── rutas-http.md
│   └── operacion.md
├── checklists/
│   ├── requirements.md
│   └── verificacion-manual.md     # lo crea /speckit-tasks o la implementación
└── tasks.md                       # lo genera /speckit-tasks
```

### Source Code (repository root)

```text
.github/workflows/tests.yml        # + jobs desplegar y workers, + shellcheck
deploy/                            # NUEVA carpeta base, aprobada por el usuario (R-58)
├── desplegar.sh                   # activa una versión, salud y vuelta atrás
├── revertir.sh                    # vuelta atrás manual
├── medir-landing.sh               # medición con y sin caché
└── servidor/
    ├── rangos-cloudflare.txt      # fuente única para ufw y Laravel
    ├── aplicar-rangos-cloudflare.sh
    ├── respaldar.sh
    ├── nginx-municas.conf         # marcador __DOMINIO__; cabeceras de seguridad (R-61)
    ├── php-municas.ini            # OPcache y límites
    ├── php-fpm-municas.conf
    ├── mysql-municas.cnf
    ├── mysql-memoria.conf         # override de systemd
    ├── redis-municas.conf
    ├── ssh-00-municas.conf
    ├── fail2ban-municas.local
    ├── supervisor-municas.conf
    └── cron-municas
docs/operacion.md                  # runbook (procedimientos en contracts/operacion.md)

app/
├── Http/Controllers/LandingController.php     # usa el catálogo en caché
├── Http/Middleware/RegistroAbierto.php        # NUEVO: cierra POST /register
├── Listeners/ComprobarDependencias.php        # NUEVO: DiagnosingHealth
├── Actions/Planes/{GuardarPlan,EliminarPlan}.php  # invalidan después del commit
├── Providers/AppServiceProvider.php           # TrustProxies::at(rangos)
├── Providers/FortifyServiceProvider.php       # vistas de registro y login; middleware
└── Services/CatalogoDePlanes.php              # + visiblesParaLanding, olvidarCache

bootstrap/app.php                  # alias registro.abierto; cabeceras de confianza
config/municas.php                 # registro, caché y rangos
database/seeders/PlanSeeder.php    # invalida al terminar
phpunit.xml                        # MUNICAS_CACHE_PLANES=false
.env.example                       # variables nuevas documentadas
resources/js/pages/auth/
├── registro-cerrado.tsx           # NUEVA
├── register.tsx                   # aviso de datos ficticios
└── login.tsx                      # oculta «Crear cuenta» si está cerrado
tests/Feature/
├── Despliegue/{IpRealDetrasDeCloudflareTest,RutaDeSaludTest}.php
├── Landing/CacheDelCatalogoTest.php
└── Postulantes/RegistroCerradoTest.php
```

**Structure Decision**: monolito Laravel existente. Las piezas de la aplicación siguen las carpetas por tipo de la 001 y 002; `app/Listeners` se crea dentro de `app/`, con el nombre estándar de Laravel. Los archivos de operación van en `deploy/`, una carpeta base nueva aprobada por el usuario, como exige `AGENTS.md` (R-58).

## Complexity Tracking

| Desviación                                                                                       | Por qué es necesaria                                                                                                                                                                                                                                                                                                                                                                                                                                                                 | Alternativa más simple rechazada porque                                                                                                                                                                                                                     |
| ------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Un solo nodo de base de datos en lugar del Primary-Replica del stack de la constitución          | Temporal, hasta la semana de carga, que está fuera del alcance de esta spec. Hoy no hay carga real que justifique un segundo servidor. La regla «cierre y unicidad en el Primary» se cumple trivialmente, y `config/database.php` ya separa lectura y escritura con `sticky`: añadir la réplica solo requiere variables (FR-014, R-56).                                                                                                                                              | Montar la réplica ahora: duplica el costo del servidor y la operación (replicación, monitoreo, conmutación) antes de tener una medición que la justifique. Meter dos instancias de MySQL en la misma máquina no aporta disponibilidad y reparte la memoria. |
| Verificación manual de la infraestructura en lugar de pruebas Pest (desviación del Principio VI) | Firewall, SSH, certificados, DNS, cabeceras de seguridad de Nginx (FR-005a), Supervisor, respaldos en R2 y entrega de correo viven fuera de la aplicación: Pest no puede observarlos y la regla del proyecto prohíbe que las pruebas usen Redis, SSR o R2 (FR-047). Se verifican con una lista manual con evidencia y fecha, como en la 001 y 002. **Lo que vive en la aplicación sí lleva Pest**: IP real, salud, caché e interruptor del registro. Los scripts pasan `shellcheck`. | Herramientas de pruebas de infraestructura (Testinfra, Goss, Molecule): dependencias nuevas y más código de pruebas que de operación para un solo servidor. Simular el servidor en CI no demuestra el estado real de producción.                            |
