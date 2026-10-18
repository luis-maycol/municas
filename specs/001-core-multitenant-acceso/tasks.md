---
description: 'Lista de tareas de la feature 001: core multitenant y acceso'
---

# Tasks: Core multitenant y acceso

**Input**: documentos de diseño en `/specs/001-core-multitenant-acceso/`

**Prerequisites**: [plan.md](./plan.md), [spec.md](./spec.md), [research.md](./research.md), [data-model.md](./data-model.md), [contracts/](./contracts/), [quickstart.md](./quickstart.md)

**Tests**: SÍ se incluyen. La constitución (Principio VI) exige pruebas Pest sobre MySQL (`municas_test`, nunca SQLite) para cada requisito y la matriz de [quickstart.md](./quickstart.md) fija los archivos de prueba. Las pruebas de cada historia se escriben primero y deben fallar antes de implementar.

**Organization**: tareas agrupadas por historia de usuario para implementarlas y probarlas de forma independiente.

## Formato: `[ID] [P?] [Story] Descripción`

- **[P]**: puede ejecutarse en paralelo (archivos distintos, sin dependencias pendientes)
- **[Story]**: historia a la que pertenece (US1…US6)
- Cada tarea cita su requisito (FR/SC/R) y es un commit propio: `T0NN: descripción` en español (Principio IX)

## Convenciones que aplican a TODAS las tareas

- Crear archivos con `php artisan make:* --no-interaction` (modelos, migraciones, factories, policies, requests, controladores, notificaciones, comandos, pruebas con `--pest`).
- Todo modelo declara `#[Table('nombre')]` y su migración usa el mismo nombre (Regla 10); `#[Fillable]`, `@property` y `casts()` según la skill `municas-modulo-laravel`.
- Claves foráneas con `restrictOnDelete()`; fechas en UTC; `datetime(6)` donde el modelo de datos lo indica.
- Prohibido `DB::table()` y SQL crudo en el dominio. Excepciones cerradas (listadas en plan.md §Technical Context): `app/Services/RelojDeBaseDeDatos.php` (T127), único lugar con SQL de hora (`CURRENT_TIMESTAMP(6)`), y el `UPDATE` atómico de `AceptarInvitacion` (R-04). Toda hora de la BD se obtiene de `RelojDeBaseDeDatos`.
- Prohibido `withoutGlobalScope(s)` en `app/` fuera de `app/Concerns/BelongsToTenant.php`; el único escape es `MunicipalidadActual::sinAislamiento()` desde la lista cerrada (R-03).
- Notificaciones y jobs: `ShouldQueue` + `ShouldDispatchAfterCommit` y propiedad `tenantId` explícita (Regla 5).
- Frontend: solo funciones de Wayfinder (`@/actions/...`, `@/routes/...`); ejecutar `php artisan wayfinder:generate` tras añadir rutas. Mobile-first, WCAG 2.1 AA, etiquetas en todos los campos y errores con `InputError` + `aria-live`. Reutilizar componentes de `resources/js/components/ui` (shadcn).
- Mensajes al usuario en español con `Inertia::flash('toast', ...)`.
- Antes de cerrar cada tarea: `vendor/bin/pint --dirty --format agent`, pruebas afectadas con `php artisan test --compact <ruta>`, y al cerrar cada fase `composer check` y `npm run check`.

---

## Phase 1: Setup (infraestructura compartida)

**Purpose**: configuración base sin lógica de dominio.

- [ ] T001 Crear `config/municas.php` con `slugs_reservados` (lista inicial, que crece con cada ruta nueva de primer nivel y se verifica contra las rutas registradas en T031: `admin`, `api`, `login`, `convocatorias`, `register`, `logout`, `dashboard`, `settings`, `forgot-password`, `reset-password`, `email`, `two-factor-challenge`, `user`, `invitaciones`, `postulante`, `rrhh`, `up`, `storage`, `build`, `politica-privacidad`), `invitacion_dias` = 7, `politica_privacidad_version` (cadena, p. ej. `'2026-10'`), `sesion_minutos_personal` = 60 y `sesion_minutos_postulante` = 120 (FR-002a, FR-006, FR-010f, FR-014e; R-02, R-19)
- [ ] T002 [P] Crear los enums respaldados por `string` en `app/Enums/`: `Rol` (`super_admin`, `rrhh`, `evaluador`, `postulante`, con método `esPersonal(): bool` verdadero para `rrhh` y `evaluador`), `EstadoMunicipalidad` (`activa`, `suspendida`, `de_baja`), `TipoMunicipalidad` (`provincial`, `distrital`), `EstadoInvitacion` (`pendiente`, `usada`, `reemplazada`; _vencida_ se deriva de `vence_en`), `EstadoSolicitud` (`pendiente`, `aprobada`, `rechazada`), `NivelFormacion` (`secundaria`, `tecnico`, `universitario`, `maestria`, `doctorado`, `otro`), cada uno con `etiqueta(): string` en español (data-model.md §Enums)
- [ ] T003 [P] Fijar la política de contraseña con `Password::defaults(fn () => Password::min(12))` en `app/Providers/AppServiceProvider.php` y usarla en `app/Concerns/PasswordValidationRules.php` (FR-014d, R-19)
- [ ] T004 [P] Ajustar `config/session.php` y `.env.example`: `SESSION_DRIVER=database`, `CACHE_STORE=database` y `QUEUE_CONNECTION=database` hasta el Sprint 3 (luego Redis cambiando solo `.env`; ver Complexity Tracking del plan), `SESSION_LIFETIME=120`; y `config/auth.php`: `verification.expire` = 60 minutos (FR-014e, FR-012a, R-05, R-19)
- [ ] T005 [P] Crear el helper único de fechas `resources/js/lib/fecha.ts` con `formatearFecha(iso)` y `formatearFechaHora(iso)` usando `Intl.DateTimeFormat('es-PE', { timeZone: 'America/Lima' })`; confirmar que `config('app.timezone')` es `UTC` (FR-017, R-14)

---

## Phase 2: Foundational (prerrequisitos que bloquean todas las historias)

**Purpose**: tenant actual, scope que falla cerrado, tablas base, auditoría, autenticación global y middleware comunes.

**⚠️ CRITICAL**: ninguna historia puede empezar hasta terminar esta fase.

### Pruebas fundacionales (escribir primero, deben fallar)

- [ ] T006 [P] Prueba `tests/Feature/Aislamiento/ScopeFallaCerradoTest.php` con `dataset('modelos_con_tenant')` en `tests/Datasets/ModelosConTenant.php` (inicialmente `User`, `Invitacion`, `Auditoria`): (3) sin `MunicipalidadActual` ni `sinAislamiento()`, `Modelo::query()->get()`, `count()`, `find()` y `exists()` lanzan `ContextoDeTenantNoDefinidoException` aunque existan filas de dos municipalidades; (4) `Modelo::create([...])` sin contexto lanza la misma excepción y no inserta; (5) dentro de `sinAislamiento()` se ven ambas municipalidades y al salir (también si el _closure_ lanza) la siguiente consulta vuelve a fallar; con municipalidad A establecida solo se ven filas de A y `tenant_id` se asigna solo (data-model.md §Aislamiento 3–5, FR-015a, R-03)

### Núcleo de tenancy

- [ ] T007 Crear `app/Exceptions/ContextoDeTenantNoDefinidoException.php` (mensaje en español que indica el modelo consultado) (FR-015a, R-03)
- [ ] T008 Crear `app/Services/MunicipalidadActual.php` registrado como `scoped` en `AppServiceProvider` (se limpia por petición y por job): `establecer(Municipalidad)`, `obtener(): ?Municipalidad`, `id(): ?int`, `limpiar()`, `enContextoGlobal(): bool` y `sinAislamiento(Closure $callback): mixed` que activa el contexto global solo durante el _closure_ y lo restaura en `finally` (FR-002b, R-02, R-03; contracts/puertos-y-notificaciones.md)
- [ ] T009 Crear `app/Concerns/TenantScope.php` y `app/Concerns/BelongsToTenant.php`: el scope filtra `WHERE tenant_id = :id` con municipalidad actual, no filtra dentro de `sinAislamiento()` y en otro caso lanza `ContextoDeTenantNoDefinidoException`; el _creating hook_ asigna `tenant_id` desde la municipalidad actual, en contexto global exige `tenant_id` explícito (salvo `Auditoria`, donde `null` es válido, y `User` con rol `postulante`/`super_admin`, que exige `null`), y sin contexto lanza la excepción; el contexto global acotado de `ContextoGlobal` (T026: registro, desafío 2FA y `/postulante/*`) es un contexto global declarado, así que ahí se crean `User` postulante y `Auditoria` con `tenant_id` nulo sin excepción; relación `municipalidad()` con `tenant_id` (depende de T007, T008) (R-03, Regla 1)

### Tablas y modelos base

- [ ] T010 Migración `database/migrations/*_create_planes_table.php` (`planes`): `id`; `nombre` varchar(60) **único**; `max_convocatorias_activas`, `max_usuarios`, `max_almacenamiento_mb` unsigned int con `CHECK (>= 1)` cada uno; `timestamps` (FR-005, data-model.md §planes)
- [ ] T011 Migración `database/migrations/*_create_municipalidades_table.php` (`municipalidades`): `razon_social` varchar(200) requerido; `ruc` char(11) **UNIQUE**; `ubigeo` char(6); `tipo` enum(`provincial`,`distrital`); `slug` varchar(40) **UNIQUE**; `logo_ruta` varchar(255) null; `estado` enum(`activa`,`suspendida`,`de_baja`) default `activa`; `plan_id` FK `planes` `restrictOnDelete`; `almacenamiento_usado_bytes` unsigned bigint default 0; `suspendida_en` y `dada_de_baja_en` timestamp null; `timestamps` (depende de T010) (FR-001, FR-003, data-model.md §municipalidades)
- [ ] T012 Migración `database/migrations/*_add_tenancy_columns_to_users_table.php` sobre `users`: `rol` enum(`super_admin`,`rrhh`,`evaluador`,`postulante`) default `postulante`; `tenant_id` FK `municipalidades` null `restrictOnDelete`; `desactivado_en` timestamp null; `sesiones_invalidadas_en` timestamp null; **CHECK** `(rol IN ('super_admin','postulante') AND tenant_id IS NULL) OR (rol IN ('rrhh','evaluador') AND tenant_id IS NOT NULL)`; índices `(tenant_id, rol)` y `(tenant_id, desactivado_en)` (depende de T011) (FR-011a, R-01)
- [ ] T013 Migración `database/migrations/*_create_invitaciones_table.php` (`invitaciones`): `tenant_id` FK `municipalidades` requerido; `email` varchar(255); `nombre` varchar(150); `rol` enum(`rrhh`,`evaluador`); `token_hash` char(64) **UNIQUE**; `estado` enum(`pendiente`,`usada`,`reemplazada`); `vence_en` datetime(6); `usada_en` datetime(6) null; `invitado_por` FK `users` null; `timestamps`; índice `(tenant_id, email, estado)` (depende de T012) (FR-006, FR-007, data-model.md §invitaciones)
- [ ] T014 Migración `database/migrations/*_create_auditorias_table.php` (`auditorias`): `tenant_id` FK null; `actor_id` FK `users` null; `accion` varchar(60); `sujeto_tipo` varchar(60) y `sujeto_id` bigint null; `detalle` json null; `creado_en` datetime(6) default `CURRENT_TIMESTAMP(6)`; sin `updated_at`; índice `(tenant_id, creado_en)` (depende de T012) (FR-018, R-11)
- [ ] T015 [P] Modelo `app/Models/Plan.php` (`#[Table('planes')]`, global sin tenant, `hasMany(Municipalidad)`) y `database/factories/PlanFactory.php` (depende de T010) (FR-005)
- [ ] T016 [P] Modelo `app/Models/Municipalidad.php` (`#[Table('municipalidades')]`, sin `BelongsToTenant`; casts a `TipoMunicipalidad` y `EstadoMunicipalidad`; `getRouteKeyName()` = `slug`; `belongsTo(Plan)`; `slug` y `estado` fuera de `#[Fillable]`; métodos `estaActiva()`, `estaSuspendida()`, `estaDeBaja()` y `aceptaPostulaciones(): bool` = solo si está activa) y `database/factories/MunicipalidadFactory.php` con RUC válido (módulo 11) y estados `suspendida()` y `deBaja()` (depende de T011) (FR-001, FR-004a, R-06)
- [ ] T017 Ampliar `app/Models/User.php`: usar `BelongsToTenant`; casts `rol` → `Rol`, `desactivado_en` → `datetime`; `tenant_id` y `rol` **fuera** de `#[Fillable]`; métodos `esSuperAdmin()`, `esPersonal()`, `esPostulante()`, `estaActivo()`; y en `database/factories/UserFactory.php` estados `superAdmin()`, `rrhh(Municipalidad)`, `evaluador(Municipalidad)`, `postulante()`, `desactivado()`, `conDobleFactor()` (depende de T009, T012) (R-01)
- [ ] T018 [P] Modelo `app/Models/Invitacion.php` (`#[Table('invitaciones')]`, `BelongsToTenant`, casts `rol` → `Rol`, `estado` → `EstadoInvitacion`, `vence_en`/`usada_en` → `immutable_datetime`; `token_hash` oculto) y `database/factories/InvitacionFactory.php` con estados `usada()`, `reemplazada()` (depende de T009, T013) (FR-007)
- [ ] T019 [P] Modelo `app/Models/Auditoria.php` (`#[Table('auditorias')]`, `BelongsToTenant`, `const UPDATED_AT = null`, `const CREATED_AT = 'creado_en'`, `detalle` → `array`; lanza excepción en `updating`/`deleting`) y `database/factories/AuditoriaFactory.php` (depende de T009, T014) (FR-018)
- [ ] T020 Crear `app/Services/Auditor.php` con `registrar(string $accion, ?Model $sujeto, array $detalle = [], ?int $tenantId = null): void`: toma `actor_id` de `auth()->id()` y `tenant_id` de `MunicipalidadActual`; en contexto global (acciones del Súper Admin sobre un tenant) usa el `$tenantId` explícito o lo deriva del sujeto (`Municipalidad` ⇒ su `id`; modelo con `tenant_id` ⇒ ese valor), y deja `null` solo en acciones de plataforma puras (planes, cuentas de Súper Admin, solicitudes de postulantes); elimina del `detalle` cualquier clave `token`, `token_hash`, `password` o `two_factor_*` (depende de T019) (FR-018, R-11)
- [ ] T127 Crear `app/Services/RelojDeBaseDeDatos.php`, único lugar con SQL de hora fuera de `AceptarInvitacion`: `ahora(): CarbonImmutable` (lee `SELECT CURRENT_TIMESTAMP(6)` en la conexión de escritura, nunca en la réplica) y `expresionAhora(): Expression` (`CURRENT_TIMESTAMP(6)` para comparar columnas en consultas de Eloquent, p. ej. `where('vence_en', '>', $reloj->expresionAhora())`); con prueba `tests/Feature/Acceso/RelojDeBaseDeDatosTest.php` que compara `ahora()` con la hora de MySQL (FR-007, FR-005, Principio II, Regla 6)

### Autenticación y middleware comunes

- [ ] T021 Crear `app/Auth/ProveedorDeUsuarios.php` (extiende `EloquentUserProvider`) que envuelve `retrieveById`, `retrieveByToken`, `retrieveByCredentials` y `updateRememberToken` en `MunicipalidadActual::sinAislamiento()`; registrarlo con `Auth::provider('municas', ...)` en `AppServiceProvider` y usar `driver => 'municas'` en `config/auth.php` (depende de T008, T017) (FR-015a, FR-014, R-03)
- [ ] T022 [P] Middleware `app/Http/Middleware/UsuarioActivo.php` (alias `usuario.activo`, en el grupo `web` para toda petición autenticada, incluidos `/dashboard` y `routes/settings.php`): si `desactivado_en` no es nulo, o si `municas.autenticado_en` de la sesión es anterior a `sesiones_invalidadas_en`, cierra la sesión, invalida y redirige al login con mensaje en español; se evalúa en cada petición sin caché y sin leer la tabla `sessions` (FR-009, FR-014b, SC-007)
- [ ] T023 [P] Middleware `app/Http/Middleware/EsRol.php` (alias `rol`, parámetros variádicos `rol:rrhh,evaluador`): 403 si el rol del usuario no está en la lista (FR-008, FR-011, FR-016; contracts/rutas-http.md)
- [ ] T024 [P] Middleware `app/Http/Middleware/ExigirDobleFactor.php` (alias `doble.factor`, en el grupo `web` para toda petición autenticada, incluidos `/dashboard` y `routes/settings.php`): para roles distintos de `postulante`, si `two_factor_confirmed_at` es nulo redirige (302) a la pantalla de configuración de 2FA de `routes/settings.php`, salvo en la lista cerrada de rutas exentas: configuración de 2FA (incluida la confirmación de contraseña que exige esa pantalla y `/user/two-factor-*`), logout y verificación de correo (FR-014, SC-005, R-05)
- [ ] T025 Middleware `app/Http/Middleware/ResolverMunicipalidad.php` (alias `municipalidad`): como corre antes de `SubstituteBindings` (T027), lee el slug crudo del parámetro `{municipalidad}`, busca la `Municipalidad` (no usa el trait, así que no necesita `sinAislamiento()`) y la deja como parámetro de la ruta con `setParameter()`; responde `abort(404)` si no existe o si el usuario de personal tiene otro `tenant_id`, y llama a `MunicipalidadActual::establecer()` (único punto de resolución del tenant) (depende de T008, T016) (FR-002b, FR-015, R-02)
- [ ] T026 Middlewares `app/Http/Middleware/ContextoGlobalDeSuperAdmin.php` (alias `contexto.global`): tras `rol:super_admin`, ejecuta `$next($request)` dentro de `MunicipalidadActual::sinAislamiento()`; y `app/Http/Middleware/ContextoGlobal.php` (alias `contexto.acotado`): ejecuta `$next($request)` dentro de `sinAislamiento()` solo si el nombre de la ruta está en su lista cerrada (`register.store`, `two-factor.login`, `two-factor.login.store`) o si se declaró en el grupo `/postulante` tras `rol:postulante`; en cualquier otra ruta no hace nada (depende de T008) (FR-015a, R-03)
- [ ] T027 Crear `routes/admin.php` (prefijo `/admin`, nombre `admin.`, middleware `auth`, `verified`, `rol:super_admin`, `contexto.global`), `routes/rrhh.php` (prefijo `/{municipalidad:slug}/rrhh`, nombre `rrhh.`, middleware `auth`, `municipalidad`, `rol:rrhh`) y `routes/postulante.php` (prefijo `/postulante`, nombre `postulante.`, middleware `auth`, `rol:postulante`, `contexto.acotado`), vacíos por ahora; añadir `usuario.activo` y `doble.factor` al grupo `web` (no hacen nada sin usuario autenticado), de modo que cubren todas las rutas autenticadas, incluidos `/dashboard` y `routes/settings.php` (`solo.lectura` se añade al mismo grupo en T118); registrar alias y archivos en `bootstrap/app.php` y añadir `contexto.acotado` al grupo `web` para que cubra las rutas de Fortify de su lista cerrada (registro y desafío 2FA), cargando `rrhh.php` **al final** para que `/{municipalidad}` no capture rutas de primer nivel; registrar la prioridad de middleware en `bootstrap/app.php` (`$middleware->prependToPriorityList(...)`) con el orden `auth` → `EsRol` → `ResolverMunicipalidad` / `ContextoGlobalDeSuperAdmin` / `ContextoGlobal` → `SubstituteBindings`, para que el contexto del tenant (o el global declarado) exista antes del _route model binding_ y un ID hijo ajeno dé 404 y no `ContextoDeTenantNoDefinidoException` (depende de T022–T026) (FR-015, R-02)
- [ ] T028 Página 404 en español idéntica para recurso inexistente y ajeno: renderizar `resources/js/pages/errors/no-encontrado.tsx` vía `withExceptions` en `bootstrap/app.php` (mismo código y mismo cuerpo) (FR-015, SC-002)
- [ ] T029 Comando `app/Console/Commands/CrearSuperAdmin.php` (`municas:crear-super-admin {email}`): crea `User{rol: super_admin, tenant_id: null}` dentro de `sinAislamiento()` con `email_verified_at` fijado (las rutas `/admin` exigen `verified` y el restablecimiento de contraseña no verifica el correo) y envía el enlace de restablecimiento de contraseña de Fortify para definir la contraseña; el 2FA se exige en el primer ingreso por `doble.factor`; con prueba `tests/Feature/Acceso/CrearSuperAdminTest.php` (incluye que `email_verified_at` no es nulo) (depende de T017, T021) (R-13, FR-011)

**Checkpoint**: T006 pasa en verde; `composer check` sin errores. Ya pueden empezar las historias.

---

## Phase 3: User Story 1 — El Súper Admin da de alta una municipalidad con su primer administrador (Priority: P1) 🎯 MVP

**Goal**: el Súper Admin registra municipalidades válidas con plan y logo; el primer RRHH recibe una invitación de un solo uso y activa su cuenta.

**Independent Test**: registrar una municipalidad de ejemplo, comprobar que existe con plan, y que la invitación del RRHH funciona una única vez (quickstart escenarios 1–3 y 14 primera mitad).

### Tests for User Story 1 ⚠️

- [ ] T030 [P] [US1] Pruebas unitarias `tests/Unit/Rules/RucTest.php` (11 dígitos, empieza con `20`, dígito verificador módulo 11), `tests/Unit/Rules/UbigeoTest.php` (6 dígitos) y `tests/Unit/Rules/SlugMunicipalidadTest.php` (`[a-z0-9-]{3,40}`, rechaza mayúsculas como `Lima` y cada valor de `config('municas.slugs_reservados')`) (FR-002, FR-002a)
- [ ] T031 [P] [US1] Prueba de arquitectura `tests/Arch/SlugsReservadosTest.php`: todo primer segmento estático de las rutas registradas (`Route::getRoutes()`) distinto de `{municipalidad}` y que **cumpla el formato de slug** `[a-z0-9-]{3,40}` está en `config('municas.slugs_reservados')`; los segmentos que no pueden ser slug (p. ej. `_boost` de Laravel Boost en local, o de menos de 3 caracteres) se ignoran; al añadir una ruta de primer nivel la prueba falla hasta ampliar la lista (FR-002a, R-02)
- [ ] T032 [P] [US1] Prueba `tests/Feature/Municipalidades/RegistroTest.php`: alta válida queda `activa` con plan, crea `Invitacion` `pendiente` con `vence_en` a 7 días, envía `InvitacionRecibida` (Notification::fake) y audita `municipalidad.registrada` e `invitacion.emitida` con el `tenant_id` de la nueva municipalidad (no nulo) y visibles para su RRHH; RUC o slug repetidos ⇒ 422 con error en el campo y sin filas nuevas; `admin_email` con una invitación pendiente vigente en otra municipalidad ⇒ 422 en `admin_email`; RRHH y postulante ⇒ 403; Súper Admin sin 2FA ⇒ 302 a configuración (US1 escenarios 1 y 3, FR-001, FR-002, FR-006, SC-001)
- [ ] T033 [P] [US1] Prueba `tests/Feature/Municipalidades/LogoTest.php`: SVG y archivo > 1 MB rechazados con motivo; PNG, JPG y WebP aceptados y guardados en `logos/{municipalidad_id}/{uuid}.{ext}` (`Storage::fake`) (FR-001a, R-07)
- [ ] T034 [P] [US1] Prueba `tests/Feature/Municipalidades/IdentificadorInmutableTest.php`: el `PATCH` de edición ignora `slug`; `PATCH .../identificador` procede y audita `municipalidad.slug_corregido` sin convocatorias publicadas; con un doble del puerto `ConvocatoriasPublicadasDeLaMunicipalidad` que devuelve `true` responde 422 con motivo (FR-002c)
- [ ] T035 [P] [US1] Prueba `tests/Feature/Invitaciones/UnSoloUsoTest.php`: aceptar define contraseña (mín. 12), crea el `User` RRHH con `tenant_id` de la invitación, inicia sesión y redirige a configurar 2FA, audita `invitacion.usada`; segundo uso, invitación vencida (fijada con `UPDATE ... vence_en = CURRENT_TIMESTAMP(6) - INTERVAL 1 SECOND`, nunca `travelTo()`) y reemplazada ⇒ mismo mensaje «invitación inválida, usada o vencida» sin crear ni modificar cuentas; el correo enviado en el POST se ignora; dos aceptaciones del mismo token ⇒ una sola cuenta; si el correo ya pertenece a una cuenta (postulante creado después de la invitación) la aceptación hace rollback: la invitación sigue `pendiente`, no se crea ni modifica ninguna cuenta y se muestra el mensaje claro; reemitir marca la anterior `reemplazada` (US1 escenario 2, FR-006, FR-007, SC-004, R-04, R-14)
- [ ] T036 [P] [US1] Prueba `tests/Feature/Municipalidades/PlanesTest.php`: solo el Súper Admin lista, crea y edita planes; límites `< 1` rechazados; `nombre` único (FR-005)

### Implementation for User Story 1

- [ ] T037 [P] [US1] Reglas `app/Rules/Ruc.php`, `app/Rules/Ubigeo.php` y `app/Rules/SlugMunicipalidad.php` (lee `config('municas.slugs_reservados')`) con mensajes en español que indican el motivo (FR-002, FR-002a)
- [ ] T038 [P] [US1] Puerto `app/Contracts/ConvocatoriasPublicadasDeLaMunicipalidad.php` (`existe(Municipalidad): bool`) y adaptador por defecto `app/Services/SinConvocatoriasPublicadas.php` (devuelve `false`), enlazado en `AppServiceProvider` (FR-002c, R-09)
- [ ] T039 [P] [US1] `database/seeders/PlanSeeder.php` con planes de ejemplo (`Básico`, `Estándar`, `Provincial`) y llamada desde `DatabaseSeeder` (FR-005; quickstart §Preparación)
- [ ] T040 [P] [US1] Policies `app/Policies/PlanPolicy.php` (CRUD solo `super_admin`) y `app/Policies/MunicipalidadPolicy.php` (`viewAny/view/create/update/corregirIdentificador/suspender/reactivar/darDeBaja` solo `super_admin`; `corregirIdentificador` además exige que el puerto devuelva `false`) (contracts §Policies)
- [ ] T041 [P] [US1] Policy `app/Policies/InvitacionPolicy.php` (`create/reemitir`: `rrhh` del mismo `tenant_id` o `super_admin`; si el `tenant_id` no coincide el controlador responde 404) (contracts §Policies, FR-015)
- [ ] T042 [US1] Notificación `app/Notifications/InvitacionRecibida.php` (`ShouldQueue` + `ShouldDispatchAfterCommit`, propiedades `tenantId` y `token` en claro solo para el correo; contenido en español con municipalidad, rol y enlace `/invitaciones/{token}` válido 7 días; el token no se registra en logs) (FR-006, Regla 5)
- [ ] T043 [US1] Acciones `app/Actions/Invitaciones/EmitirInvitacion.php` (genera token aleatorio de 64 caracteres, guarda solo `token_hash` SHA-256, `vence_en` = `RelojDeBaseDeDatos::ahora()` + `config('municas.invitacion_dias')`, audita `invitacion.emitida`, notifica) y `app/Actions/Invitaciones/ReemplazarInvitacion.php` (en una transacción marca `reemplazada` la `pendiente` del mismo `(tenant_id, email)` y emite otra) (depende de T042, T127) (FR-006, FR-007, R-04)
- [ ] T044 [US1] Acción `app/Actions/Invitaciones/AceptarInvitacion.php`: busca por `token_hash` dentro de `sinAislamiento()`, y en una transacción ejecuta el `UPDATE invitaciones SET estado='usada', usada_en=CURRENT_TIMESTAMP(6) WHERE token_hash=? AND tenant_id=? AND estado='pendiente' AND vence_en > CURRENT_TIMESTAMP(6)`; solo con 1 fila afectada fija `MunicipalidadActual`, crea el `User` (`rol` y `tenant_id` de la invitación, `email_verified_at` = ahora) y audita; 0 filas ⇒ excepción de dominio con el mensaje neutro; si crear el `User` choca con `UNIQUE(email)` (p. ej. el correo se registró como postulante después de la invitación), captura `UniqueConstraintViolationException`, hace rollback de toda la transacción (la invitación sigue `pendiente` y no se crea cuenta) y muestra el mensaje claro «Este correo ya tiene una cuenta en MuniCAS. Pida una nueva invitación con otro correo.» (depende de T043) (FR-007, SC-004, R-04)
- [ ] T045 [US1] Acción `app/Actions/Municipalidades/RegistrarMunicipalidad.php`: en una transacción crea la `Municipalidad` (asigna `slug` explícitamente), guarda el logo en `logos/{municipalidad_id}/{uuid}.{ext}` del disco `filesystems.default`, audita `municipalidad.registrada` y llama a `EmitirInvitacion` con `tenant_id` explícito y rol `rrhh` (depende de T043) (FR-001, FR-001a, FR-006, R-07)
- [ ] T046 [US1] Acción `app/Actions/Municipalidades/CorregirIdentificadorCorto.php`: consulta `ConvocatoriasPublicadasDeLaMunicipalidad`, rechaza con `ValidationException` en español si hay publicadas, si no actualiza `slug` y audita `municipalidad.slug_corregido` con antes/después (depende de T038) (FR-002c)
- [ ] T047 [P] [US1] FormRequests en `app/Http/Requests/Admin/`: `RegistrarMunicipalidadRequest` (`razon_social` requerido máx. 200; `ruc` con `Ruc` y `unique:municipalidades,ruc`; `ubigeo` con `Ubigeo`; `tipo` enum `TipoMunicipalidad`; `slug` con `SlugMunicipalidad` y `unique:municipalidades,slug`; `logo` `image|mimes:png,jpg,jpeg,webp|max:1024` y dimensiones máximas; `plan_id` existente; `admin_nombre` máx. 150; `admin_email` correo, en minúsculas, `unique:users,email` y sin invitación `pendiente` vigente con ese correo en **ninguna** municipalidad: `Rule::unique('invitaciones', 'email')` acotada a `estado = pendiente` y `vence_en` posterior a `RelojDeBaseDeDatos::expresionAhora()`, con el mensaje «El correo ya tiene una invitación pendiente.»), `ActualizarMunicipalidadRequest` (sin `slug`), `CorregirIdentificadorRequest`, `GuardarPlanRequest` (`nombre` máx. 60 único; límites enteros ≥ 1); mensajes y atributos en español (FR-001, FR-001a, FR-002, FR-002a, FR-005)
- [ ] T048 [P] [US1] FormRequest `app/Http/Requests/AceptarInvitacionRequest.php`: solo `password` confirmado con `Password::defaults()`; no acepta `email` (FR-007, FR-014d)
- [ ] T049 [US1] Controlador `app/Http/Controllers/Admin/MunicipalidadController.php` (`index` con estado y plan, `create`, `store` → `RegistrarMunicipalidad`, `show`, `edit`, `update`) y `app/Http/Controllers/Admin/IdentificadorController.php` (`update` → `CorregirIdentificadorCorto`), con `Inertia::render`, autorización por Policy y `Inertia::flash('toast')`; rutas en `routes/admin.php` según contracts/rutas-http.md (depende de T040, T045–T047) (FR-001, FR-002c)
- [ ] T050 [US1] Controlador `app/Http/Controllers/Admin/InvitacionController.php` (`store` → `ReemplazarInvitacion` para el administrador RRHH; ruta `POST /admin/municipalidades/{municipalidad}/invitaciones`) (depende de T043) (FR-006, FR-007; edge case «el primer administrador pierde su invitación»)
- [ ] T051 [US1] Controlador `app/Http/Controllers/Admin/PlanController.php` (`index`, `create`, `store`, `edit`, `update`) con rutas `/admin/planes` (depende de T040, T047) (FR-005)
- [ ] T052 [US1] Controlador `app/Http/Controllers/InvitacionAceptacionController.php` (`show` busca la invitación dentro de `sinAislamiento()` y muestra nombre y correo fijos o el error neutro; `store` → `AceptarInvitacion`) con rutas `GET|POST /invitaciones/{token}` en `routes/web.php`, middleware `guest` y `throttle:10,1` (depende de T044, T048) (FR-007, R-04)
- [ ] T053 [P] [US1] Componente `resources/js/components/logo-municipalidad.tsx`: `<img>` con `alt` = razón social y, ante `onError` o sin logo, muestra las iniciales de las palabras significativas de la razón social y un mensaje claro accesible (FR-001a, R-07)
- [ ] T054 [US1] Páginas Inertia `resources/js/pages/admin/municipalidades/index.tsx`, `create.tsx` (formulario con todos los campos del contrato, subida de logo, selección de plan, datos del primer RRHH), `show.tsx` (datos de la entidad, botón «Reemitir invitación», formulario de corrección de identificador) y `edit.tsx`, usando Wayfinder y `formatearFecha` (depende de T049, T050, T053) (FR-001, FR-002c, FR-017)
- [ ] T055 [P] [US1] Páginas `resources/js/pages/admin/planes/index.tsx`, `create.tsx` y `edit.tsx` (depende de T051) (FR-005)
- [ ] T056 [P] [US1] Página `resources/js/pages/invitaciones/aceptar.tsx`: nombre y correo de solo lectura, contraseña y confirmación (mín. 12, `PasswordInput`), estado de error neutro (depende de T052) (FR-007, FR-014d)
- [ ] T057 [US1] Añadir la navegación del Súper Admin en `resources/js/components/app-sidebar.tsx` (enlaces Municipalidades y Planes solo si `auth.user.rol === 'super_admin'`) y compartir `rol` en `app/Http/Middleware/HandleInertiaRequests.php` (FR-001)

**Checkpoint**: T030–T036 en verde; quickstart escenarios 1–3 cumplidos manualmente.

---

## Phase 4: User Story 2 — Aislamiento total entre municipalidades (Priority: P1)

**Goal**: ningún usuario de una municipalidad ve ni modifica nada de otra; el acceso cruzado responde 404 idéntico al inexistente, también en colas y consola.

**Independent Test**: con dos municipalidades con datos, RRHH de A consulta, edita y desactiva recursos de B y siempre recibe 404 (quickstart escenario 4).

### Tests for User Story 2 ⚠️

- [ ] T058 [P] [US2] Prueba de arquitectura `tests/Arch/AislamientoTest.php`: todo modelo de `app/Models` con columna `tenant_id` usa `BelongsToTenant` y viceversa (excepción: `Municipalidad`); todo modelo con el trait está en `dataset('modelos_con_tenant')`; `sinAislamiento(` solo aparece en `app/Auth/ProveedorDeUsuarios.php`, `app/Http/Middleware/ContextoGlobalDeSuperAdmin.php`, `app/Http/Middleware/ContextoGlobal.php`, `app/Console/Commands/*`, `app/Actions/Invitaciones/AceptarInvitacion.php`, `app/Http/Controllers/InvitacionAceptacionController.php` y `app/Services/MunicipalidadActual.php`; `withoutGlobalScope(` y `withoutGlobalScopes(` no aparecen fuera de `app/Concerns/BelongsToTenant.php`; `DB::table(`, `DB::select`, `DB::statement(`, `DB::raw(`, `whereRaw(` y `CURRENT_TIMESTAMP` solo aparecen en `app/Services/RelojDeBaseDeDatos.php` y `app/Actions/Invitaciones/AceptarInvitacion.php`; el fallo indica la ruta del infractor (data-model.md §Aislamiento, R-03)
- [ ] T059 [P] [US2] Prueba `tests/Feature/Aislamiento/AccesoCruzadoTest.php`: RRHH de A en `GET /b/rrhh/usuarios` ⇒ 404; slug inexistente ⇒ 404; RRHH de A con un ID hijo ajeno en su propia ruta (`PATCH /a/rrhh/usuarios/{id de un usuario de B}` y `POST /a/rrhh/usuarios/{id de B}/desactivar`) ⇒ 404 idéntico al de un ID inexistente, nunca 500 (el binding se resuelve después de `ResolverMunicipalidad`); el Súper Admin resuelve `/admin/usuarios/{user}` de cualquier municipalidad sin excepción; en cada caso el código y el cuerpo coinciden con los de un recurso inexistente; el listado `GET /a/rrhh/usuarios` no contiene usuarios de B ni postulantes; un `tenant_id` enviado en el request se ignora (US2 escenarios 1 y 3, FR-002b, FR-015, SC-002, data-model.md §Aislamiento 1, 2, 6)
- [ ] T060 [P] [US2] Prueba `tests/Feature/Aislamiento/ColasYConsolaTest.php`: un job y una notificación sin `tenantId` fallan con `ContextoDeTenantNoDefinidoException` sin tocar filas; con `tenantId` establecen la municipalidad y solo ven sus filas; un comando sin `sinAislamiento()` falla igual (FR-015a)
- [ ] T061 [P] [US2] Prueba `tests/Feature/Aislamiento/DatosGlobalesTest.php`: RRHH no puede listar `Municipalidad` ajenas, `Plan` ni datos de `Postulante` desde ninguna ruta de `/{municipalidad}/rrhh` (data-model.md §Aislamiento, último párrafo)

### Implementation for User Story 2

- [ ] T062 [US2] Policy `app/Policies/UserPolicy.php` con `viewAny` y `view` (actor `rrhh` y `actor.tenant_id === usuario.tenant_id`); habilidades de escritura se completan en US3 y US5 (contracts §Policies, FR-015)
- [ ] T063 [US2] Controlador `app/Http/Controllers/Rrhh/UsuarioController.php` con `index` (solo usuarios de personal del tenant actual, paginado, columnas nombre, correo, rol, estado) y ruta `GET /{municipalidad}/rrhh/usuarios` en `routes/rrhh.php`; el binding `{usuario}` se resuelve por el Global Scope para que un ID ajeno dé 404 (depende de T062) (FR-008, FR-015)
- [ ] T064 [US2] Página `resources/js/pages/rrhh/usuarios/index.tsx` (tabla responsiva que en celular se muestra como tarjetas, sin datos de otras municipalidades) y enlace en `app-sidebar.tsx` para `rrhh` con el slug de su municipalidad compartido desde `HandleInertiaRequests` (depende de T063) (FR-008, FR-017)
- [ ] T065 [US2] Crear la clase base `app/Jobs/Concerns/ConTenant.php` (trait para jobs y notificaciones con propiedad `tenantId` que llama a `MunicipalidadActual::establecer()` al inicio y `limpiar()` al terminar) y usarla en `InvitacionRecibida` (depende de T042) (FR-015a, Regla 5)

**Checkpoint**: T058–T061 en verde; quickstart escenario 4 cumplido. US1 + US2 forman el MVP.

---

## Phase 5: User Story 3 — RRHH administra los usuarios de su municipalidad (Priority: P2)

**Goal**: RRHH invita, cambia de rol, desactiva y reactiva usuarios de su municipalidad, dentro del límite del plan y sin quedar sin administrador.

**Independent Test**: RRHH invita a un evaluador, este activa su cuenta, RRHH lo desactiva y su siguiente petición es rechazada (quickstart escenarios 5 y 6).

### Tests for User Story 3 ⚠️

- [ ] T066 [P] [US3] Prueba `tests/Feature/Usuarios/GestionTest.php`: RRHH crea usuario ⇒ invitación `pendiente` del tenant y `InvitacionRecibida`; rol fuera de {`rrhh`,`evaluador`} ⇒ 422; correo con invitación pendiente vigente en otra municipalidad ⇒ 422; al activar queda solo en esa municipalidad; desactivar fija `desactivado_en`, audita `usuario.desactivado` y la siguiente petición del afectado es rechazada en cualquier ruta autenticada, incluidas `GET /dashboard` y `GET /settings/profile`; reactivar; cambiar rol audita `usuario.rol_cambiado`; reemitir invitación; evaluador ⇒ 403; cada acción sobre un usuario de otra municipalidad ⇒ 404 idéntico al inexistente (US3 escenarios 1–2, US2 escenario 2, FR-008, FR-009, FR-015, SC-007)
- [ ] T067 [P] [US3] Prueba `tests/Feature/Usuarios/UltimoAdministradorTest.php`: desactivar o pasar a evaluador al único RRHH activo ⇒ rechazado; un RRHH no puede desactivarse a sí mismo; dos desactivaciones simultáneas de los dos últimos RRHH dejan al menos uno activo (FR-009, R-12)
- [ ] T068 [P] [US3] Prueba `tests/Feature/Usuarios/LimitesDelPlanTest.php`: activos + invitaciones pendientes no vencidas cuentan; desactivados, invitaciones usadas, reemplazadas y vencidas no; al alcanzar `max_usuarios` crear ⇒ rechazo con el límite en el mensaje; reactivar respeta el límite; bajar el plan por debajo del uso no desactiva a nadie y solo bloquea altas (US3 escenario 3, FR-005, R-08)

### Implementation for User Story 3

- [ ] T069 [US3] Servicio `app/Services/LimitesDelPlan.php`: `puedeCrearUsuario(Municipalidad): bool` (cuenta personal activo + invitaciones `pendiente` con `vence_en` posterior a `RelojDeBaseDeDatos::expresionAhora()`, sin `whereRaw` ni SQL propio, siempre contra el Primary), `puedeCrearConvocatoria(Municipalidad): bool` (devuelve `true` hasta que exista la feature de convocatorias; documentar que contará publicada, en postulación, cerrada y en evaluación), y `motivoDeRechazo(...)` en español; `puedeUsarAlmacenamiento` **no** se implementa aquí: el logo no consume almacenamiento y el control se difiere a la feature de expedientes (FR-005, R-08)
- [ ] T070 [US3] Completar `app/Policies/UserPolicy.php`: `create`, `update`, `desactivar`, `reactivar` (actor `rrhh` del mismo `tenant_id`; `desactivar` no sobre sí mismo) (contracts §Policies, FR-008, FR-009)
- [ ] T071 [US3] Acciones en `app/Actions/Usuarios/`: `CrearUsuarioDeMunicipalidad` (valida `LimitesDelPlan` y llama a `EmitirInvitacion`), `DesactivarUsuario` y `AsignarRol` (transacción con `lockForUpdate()` sobre las filas de RRHH activos del tenant, rechazan si quedarían 0 administradores o si el actor se desactiva a sí mismo; auditan), `ReactivarUsuario` (tratado como alta: consulta `LimitesDelPlan`; audita) (depende de T069) (FR-005, FR-008, FR-009, R-12)
- [ ] T072 [P] [US3] FormRequests en `app/Http/Requests/Rrhh/`: `CrearUsuarioRequest` (`nombre` máx. 150; `email` en minúsculas, `unique:users,email` y sin invitación `pendiente` vigente con ese correo en ninguna municipalidad (misma regla que `RegistrarMunicipalidadRequest`); `rol` ∈ {`rrhh`,`evaluador`}) y `AsignarRolRequest` (`rol` ∈ {`rrhh`,`evaluador`}) con mensajes en español (FR-008, FR-011a)
- [ ] T073 [US3] Ampliar `app/Http/Controllers/Rrhh/UsuarioController.php` con `store`, `update` (rol), `desactivar`, `reactivar` y crear `app/Http/Controllers/Rrhh/InvitacionController.php` (`store` → `ReemplazarInvitacion`); rutas en `routes/rrhh.php` según contracts/rutas-http.md; usuario de otro tenant ⇒ 404, nunca 403 (depende de T070–T072) (FR-008, FR-009, FR-015)
- [ ] T074 [US3] Ampliar `resources/js/pages/rrhh/usuarios/index.tsx` y crear `resources/js/pages/rrhh/usuarios/create.tsx`: formulario de invitación, selector de rol, acciones desactivar/reactivar/reemitir con diálogo de confirmación accesible y aviso del límite del plan (depende de T073) (FR-005, FR-008)
- [ ] T075 [US3] Controlador `app/Http/Controllers/Rrhh/AuditoriaController.php` (`index`, solo lectura, filas del tenant actual vía scope, incluidas las acciones del Súper Admin sobre él, paginado) con ruta `GET /{municipalidad}/rrhh/auditoria` y página `resources/js/pages/rrhh/auditoria/index.tsx` (quién, acción, sujeto, fecha en hora de Lima) (FR-018, R-11)

**Checkpoint**: T066–T068 en verde; quickstart escenarios 5 y 6 cumplidos.

---

## Phase 6: User Story 4 — El ciudadano crea su cuenta única y verifica su correo (Priority: P2)

**Goal**: registro público solo de postulantes con datos normalizados y consentimiento; verificación de correo; perfil con formación y experiencia reutilizables; cambio de correo, corrección de identidad y eliminación de cuenta por solicitud.

**Independent Test**: un ciudadano se registra, la habilidad `postular` le es negada sin verificar, verifica su correo, carga formación y experiencia y siguen en su perfil (quickstart escenarios 7–9 y 14 segunda mitad).

### Tests for User Story 4 ⚠️

- [ ] T076 [P] [US4] Prueba unitaria `tests/Unit/Rules/DniTest.php` (exactamente 8 dígitos) (FR-010)
- [ ] T077 [P] [US4] Prueba `tests/Feature/Postulantes/RegistroTest.php` (actualizar también `tests/Feature/Auth/RegistrationTest.php`): crea `User{rol: postulante, tenant_id: null}` + `Postulante` en una transacción y envía verificación; normaliza correo (minúsculas, sin espacios) y nombres (sin espacios sobrantes); DNI duplicado ⇒ 422 con mensaje claro; DNI de 7 dígitos, celular que no empieza con 9, edad < 18 o > 100 y contraseña de 11 caracteres ⇒ 422 con campo y motivo; sin `acepta_politica` no crea la cuenta; con ella guarda `politica_aceptada_en` (UTC) y `politica_version`; correo de una cuenta de personal ⇒ rechazado; enviar `rol` o `tenant_id` no tiene efecto; el registro sin municipalidad actual no lanza `ContextoDeTenantNoDefinidoException` (corre bajo `contexto.acotado`) y crea el `User` con `tenant_id` nulo; fuera de su lista cerrada de rutas `ContextoGlobal` no activa el contexto global y una consulta a `User` sigue fallando cerrado (US4 escenarios 1 y 3, FR-010, FR-010f, FR-011, FR-011a, FR-014d, FR-015a)
- [ ] T078 [P] [US4] Prueba `tests/Feature/Postulantes/VerificacionCorreoTest.php`: enlace de 61 minutos rechazado y se ofrece reenviar; 7.º reenvío en una hora ⇒ 429 con tiempo de espera; sin verificar puede iniciar sesión y editar su perfil pero `Gate::allows('postular')` es falso con motivo en español; verificado es verdadero (US4 escenario 2, FR-012, FR-012a)
- [ ] T079 [P] [US4] Prueba `tests/Feature/Postulantes/FormacionExperienciaTest.php`: CRUD propio; otro postulante ⇒ 404; formación sin nivel, institución, carrera o fecha de obtención ⇒ 422; experiencia sin fecha de fin ni `actual` ⇒ 422; `fecha_fin < fecha_inicio` ⇒ 422; la 21.ª formación y la 31.ª experiencia ⇒ rechazo con el tope; los datos persisten tras cerrar sesión (US4 escenario 4, FR-013)
- [ ] T080 [P] [US4] Prueba `tests/Feature/Postulantes/CambioCorreoTest.php`: solicitar no cambia `users.email`; correo ya usado ⇒ 422; confirmar con token vigente actualiza el correo, fija `email_verified_at` y notifica `CorreoAnteriorCambiado` al anterior; token vencido o ajeno ⇒ rechazo; el perfil solo permite cambiar `celular` y no DNI, nombres ni fecha de nacimiento (FR-010a, FR-010b)
- [ ] T081 [P] [US4] Prueba `tests/Feature/Postulantes/CorreccionIdentidadTest.php`: la solicitud exige `campo`, `valor_solicitado` y `motivo`, calcula `revision_vence_en` a 5 días hábiles (lunes a viernes, sin feriados: una solicitud de viernes vence el viernes siguiente); con un doble de `PostulacionesAbiertasDelPostulante` que devuelve `true` se rechaza; el Súper Admin aprueba (aplica el valor y audita `identidad.corregida` con antes/después) o rechaza con observación; en ambos casos se notifica y se fija `notificada_en`; pedir la validación envía `ValidacionCorreccionIdentidad` al correo del postulante y audita `identidad.validacion_enviada`; RRHH ⇒ 403 (FR-010a, FR-010c, FR-019)
- [ ] T082 [P] [US4] Prueba `tests/Feature/Postulantes/EliminacionCuentaTest.php`: una sola solicitud `pendiente` por postulante; se audita `cuenta.eliminacion_solicitada` con `tenant_id` nulo desde `POST /postulante/perfil/eliminacion` sin lanzar `ContextoDeTenantNoDefinidoException` (grupo con `contexto.acotado`), y `Postulante->user` se resuelve en esas rutas; el Súper Admin aprueba (elimina formación, experiencia, cambios de correo, perfil y cuenta no referenciados por procesos enviados; audita `cuenta.eliminacion_aprobada`) o rechaza (`cuenta.eliminacion_rechazada`) (FR-019, R-18)
- [ ] T083 [P] [US4] Prueba `tests/Feature/Acceso/MensajesNeutrosTest.php`: `POST /forgot-password` con correo existente e inexistente devuelve el mismo código, vista y mensaje «Si el correo está registrado, recibirá instrucciones»; login fallido con mensaje genérico; registro duplicado dentro del límite informa el campo y el 6.º intento en un minuto con la misma clave `correo|IP` ⇒ 429 sin información de duplicados (FR-010e, R-17)

### Implementation for User Story 4

- [ ] T084 [P] [US4] Migración `*_create_postulantes_table.php` (`postulantes`): `user_id` FK `users` **UNIQUE** `restrictOnDelete`; `dni` char(8) **UNIQUE**; `nombres` varchar(150); `fecha_nacimiento` date; `celular` char(9); `politica_aceptada_en` datetime(6) requerido; `politica_version` varchar(20); `timestamps` (data-model.md §postulantes)
- [ ] T085 [P] [US4] Migraciones `*_create_formaciones_academicas_table.php` (`formaciones_academicas`: `postulante_id` FK; `nivel` enum(`secundaria`,`tecnico`,`universitario`,`maestria`,`doctorado`,`otro`) requerido; `institucion` varchar(200) requerido; `carrera` varchar(200) requerido; `fecha_obtencion` date requerido; `timestamps`) y `*_create_experiencias_laborales_table.php` (`experiencias_laborales`: `postulante_id` FK; `entidad` varchar(200) requerido; `cargo` varchar(200) requerido; `funciones` text null; `fecha_inicio` date requerido; `fecha_fin` date null; `actual` bool; `es_sector_publico` bool; **CHECK** `(actual = 1 AND fecha_fin IS NULL) OR (actual = 0 AND fecha_fin IS NOT NULL AND fecha_fin >= fecha_inicio)`; `timestamps`) (depende de T084) (FR-013)
- [ ] T086 [P] [US4] Migración `*_create_cambios_correo_table.php` (`cambios_correo`: `user_id` FK; `email_nuevo` varchar(255); `token_hash` char(64) **UNIQUE**; `vence_en` datetime(6); `confirmado_en` datetime(6) null; `timestamps`) (FR-010b)
- [ ] T087 [P] [US4] Migraciones `*_create_solicitudes_correccion_identidad_table.php` (`solicitudes_correccion_identidad`: `postulante_id` FK; `campo` enum(`dni`,`nombres`,`fecha_nacimiento`); `valor_actual` varchar(150); `valor_solicitado` varchar(150) obligatorio; `motivo` text obligatorio; `estado` enum(`pendiente`,`aprobada`,`rechazada`); `revisada_por` FK `users` null; `revisada_en` datetime(6) null; `observacion` text null; `notificada_en` datetime(6) null; `revision_vence_en` datetime(6); `timestamps`) y `*_create_solicitudes_eliminacion_cuenta_table.php` (`solicitudes_eliminacion_cuenta`: `postulante_id` FK; `motivo` text null; `estado` enum(`pendiente`,`aprobada`,`rechazada`); `revisada_por` FK `users` null; `revisada_en` datetime(6) null; `observacion` text null; `timestamps`) (depende de T084) (FR-010a, FR-019)
- [ ] T088 [US4] Modelos globales sin tenant con factories: `app/Models/Postulante.php` (`dni`, `nombres`, `fecha_nacimiento` fuera del `#[Fillable]` del perfil; `belongsTo(User)`, `hasMany` formaciones, experiencias y solicitudes), `FormacionAcademica`, `ExperienciaLaboral`, `CambioCorreo`, `SolicitudCorreccionIdentidad`, `SolicitudEliminacionCuenta`, cada uno con `#[Table]` y casts a enums; añadir `User::postulante()` (hasOne) (depende de T084–T087) (data-model.md)
- [ ] T089 [P] [US4] Regla `app/Rules/Dni.php` (8 dígitos, mensaje en español) (FR-010)
- [ ] T090 [P] [US4] Puerto `app/Contracts/PostulacionesAbiertasDelPostulante.php` (`existe(Postulante): bool`) y adaptador `app/Services/SinPostulaciones.php` (devuelve `false`) enlazado en `AppServiceProvider` (FR-010c, R-09)
- [ ] T091 [US4] Reescribir `app/Actions/Fortify/CreateNewUser.php` (se ejecuta dentro del contexto global acotado de `contexto.acotado` en `register.store`, sin llamar a `sinAislamiento()` por sí misma): normaliza correo y nombres antes de validar; valida `dni` (`Dni`, único en `postulantes`), `nombres` máx. 150, `fecha_nacimiento` (edad entre 18 y 100), `email` único en `users`, `celular` `regex:/^9\d{8}$/`, `password` con `Password::defaults()` confirmada, `acepta_politica` `accepted`; en una transacción crea `User{rol: postulante}` y `Postulante` con `politica_aceptada_en` y `politica_version` de `config('municas.politica_privacidad_version')`; mensajes en español con campo y motivo (depende de T088, T089) (FR-010, FR-010f, FR-011, FR-011a)
- [ ] T092 [US4] En `app/Providers/FortifyServiceProvider.php` y `config/fortify.php`: limitador `registro` de 5 intentos por minuto con clave `correo|IP` aplicado a `POST /register` antes de validar duplicados; respuesta neutra única de `forgot-password` («Si el correo está registrado, recibirá instrucciones»); reenvío de verificación con `throttle:6,60` y mensaje con el tiempo de espera (FR-010e, FR-012a, R-17, R-19)
- [ ] T093 [US4] Actualizar `resources/js/pages/auth/register.tsx`: campos DNI, nombres, fecha de nacimiento, correo, celular, contraseña y confirmación, casilla de aceptación de la política de privacidad con enlace (función de Wayfinder) a la página de T128; teclado numérico (`inputMode="numeric"`) en DNI y celular; errores anunciados (depende de T091, T128) (FR-010, FR-010f, SC-003)
- [ ] T128 [US4] Página pública de la política de privacidad: ruta `GET /politica-privacidad` (nombre `politica-privacidad`, middleware `web`, sin `auth`) en `routes/web.php` que renderiza `resources/js/pages/legal/politica-privacidad.tsx` con un **texto provisional** marcado como tal (el definitivo lo provee el área legal; Assumptions de la spec) y la versión de `config('municas.politica_privacidad_version')`; el segmento `politica-privacidad` ya está en `slugs_reservados` (T001); con prueba en `tests/Feature/Postulantes/RegistroTest.php` de que la página responde 200 a invitados y muestra la versión (FR-010f, FR-002a)
- [ ] T094 [US4] `app/Policies/PostulantePolicy.php` (`view/update` solo el dueño; `postular` devuelve `Response::deny` con instrucciones para verificar el correo si `email_verified_at` es nulo) registrada como gate `postular` (FR-012, R-09)
- [ ] T095 [US4] Acciones en `app/Actions/Postulantes/`: `SolicitarCambioCorreo` (token hasheado, `vence_en` = `RelojDeBaseDeDatos::ahora()` + 60 min, notifica `VerificarCorreoNuevo`), `ConfirmarCambioCorreo` (compara `vence_en` con `RelojDeBaseDeDatos::expresionAhora()`, actualiza `users.email`, `email_verified_at` = `RelojDeBaseDeDatos::ahora()`, notifica `CorreoAnteriorCambiado`), `SolicitarCorreccionIdentidad` (consulta el puerto; `revision_vence_en` = `RelojDeBaseDeDatos::ahora()` + 5 días hábiles, contando lunes a viernes sin feriados, regla por validar con RRHH), `PedirValidacionCorreccion` (el Súper Admin envía al correo verificado del postulante la notificación `ValidacionCorreccionIdentidad` con el campo, el valor solicitado y su consulta, para validar la solicitud con él por correo antes de resolver; audita `identidad.validacion_enviada` con `tenant_id` nulo), `ResolverCorreccionIdentidad` (aprobar aplica y audita antes/después; rechazar con observación; notifica y fija `notificada_en`), `SolicitarEliminacionCuenta` y `ResolverEliminacionCuenta` (transacción; elimina solo datos no referenciados; audita) (depende de T088, T090) (FR-010a, FR-010b, FR-010c, FR-019)
- [ ] T096 [P] [US4] Notificaciones `app/Notifications/VerificarCorreoNuevo.php`, `CorreoAnteriorCambiado.php`, `ValidacionCorreccionIdentidad.php` (correo de validación con el postulante: qué dato pidió corregir, el valor solicitado y la consulta del Súper Admin, con indicación de responder a ese correo), `CorreccionIdentidadResuelta.php` y `EliminacionCuentaResuelta.php` (en español, `ShouldQueue` + `ShouldDispatchAfterCommit`; sin tenant porque el postulante es global) (FR-010a, FR-010b, FR-019)
- [ ] T097 [US4] FormRequests en `app/Http/Requests/Postulante/` (`ActualizarPerfilRequest` solo `celular`; `SolicitarCambioCorreoRequest`; `SolicitarCorreccionRequest` con `campo`, `valor_solicitado`, `motivo` obligatorios; `GuardarFormacionRequest` con `nivel`, `institucion` máx. 200, `carrera` máx. 200, `fecha_obtencion` obligatorios; `GuardarExperienciaRequest` con `entidad` y `cargo` máx. 200, `fecha_inicio` obligatorio, `fecha_fin` `required_unless:actual,true` y `after_or_equal:fecha_inicio`) y `app/Http/Requests/Admin/ResolverSolicitudRequest.php` (`estado` ∈ {`aprobada`,`rechazada`}, `observacion`) (FR-010a, FR-013, FR-019)
- [ ] T098 [US4] Controladores `app/Http/Controllers/Postulante/PerfilController.php` (`show`, `update`, `solicitarCambioCorreo`, `confirmarCambioCorreo`, `solicitarCorreccion`, `solicitarEliminacion`), `FormacionController` y `ExperienciaController` (resource propio; tope de 20 y 30 comprobado en la acción dentro de una transacción con `lockForUpdate()` sobre la fila del postulante) con rutas en `routes/postulante.php` según contracts/rutas-http.md (depende de T094, T095, T097) (FR-010a, FR-010b, FR-013, FR-019)
- [ ] T099 [US4] Controladores `app/Http/Controllers/Admin/CorreccionIdentidadController.php` y `app/Http/Controllers/Admin/EliminacionCuentaController.php` (`index` con pendientes y vencimiento, `update` → acción de resolución; en correcciones además `POST /admin/correcciones/{solicitud}/validacion` → `PedirValidacionCorreccion`) con rutas `/admin/correcciones` y `/admin/eliminaciones` (depende de T095, T097) (FR-010a, FR-019)
- [ ] T100 [US4] Páginas `resources/js/pages/postulante/perfil/index.tsx` (datos de identidad bloqueados con opción «Solicitar corrección», celular editable, cambio de correo con aviso de pendiente, solicitud de eliminación), `resources/js/pages/postulante/formacion/{create,edit}.tsx` y `resources/js/pages/postulante/experiencia/{create,edit}.tsx` con contador del tope (depende de T098) (FR-010a, FR-013, FR-017)
- [ ] T101 [P] [US4] Páginas `resources/js/pages/admin/correcciones/index.tsx` y `resources/js/pages/admin/eliminaciones/index.tsx` (fecha de vencimiento de revisión en hora de Lima, aprobar o rechazar con observación) (depende de T099) (FR-010a, FR-019)
- [ ] T102 [US4] Sustituir para postulantes el comportamiento de `app/Http/Controllers/Settings/ProfileController.php` (el cambio de nombre y correo del starter kit no aplica a postulantes; redirigir al perfil del postulante) y ajustar `tests/Feature/Settings/ProfileUpdateTest.php` (FR-010a, FR-010b)

**Checkpoint**: T076–T083 en verde; quickstart escenarios 7–9 cumplidos.

---

## Phase 7: User Story 5 — Doble factor para personal municipal y Súper Admin (Priority: P2)

**Goal**: personal y Súper Admin no acceden sin 2FA; restablecimiento por rol superior; limitación de intentos y expiración de sesión por rol.

**Independent Test**: un RRHH sin 2FA no accede a funciones de su rol hasta configurarlo; un postulante no está obligado (quickstart escenarios 11 y 13).

### Tests for User Story 5 ⚠️

- [ ] T103 [P] [US5] Prueba `tests/Feature/DobleFactor/ExigenciaTest.php`: RRHH, evaluador y Súper Admin sin `two_factor_confirmed_at` ⇒ 302 a configuración en cualquier ruta de su rol y también en `GET /dashboard` y `GET /settings/profile`, pero pueden abrir la configuración de 2FA (con su confirmación de contraseña), verificar su correo y cerrar sesión; con 2FA deben ingresar el código tras la contraseña y el desafío (`GET` y `POST /two-factor-challenge`) completa el ingreso de RRHH, evaluador y Súper Admin sin lanzar `ContextoDeTenantNoDefinidoException` (Fortify recupera al usuario con `$model::find()` bajo `contexto.acotado`); postulante sin 2FA accede normalmente (US5 escenarios 1–3, FR-014, FR-015a, SC-005)
- [ ] T104 [P] [US5] Prueba `tests/Feature/DobleFactor/RestablecimientoTest.php`: RRHH restablece a un evaluador o a otro RRHH de su municipalidad; Súper Admin a un RRHH o a otro Súper Admin; nadie a sí mismo (403); RRHH sobre usuario de otra municipalidad ⇒ 404; tras restablecer se limpian `two_factor_secret`, `two_factor_recovery_codes` y `two_factor_confirmed_at`, se fija `sesiones_invalidadas_en` y su sesión abierta es expulsada en su siguiente petición (sin depender del driver de sesión), rota `remember_token`, se notifica `DobleFactorRestablecido`, se audita `doble_factor.restablecido` (con el `tenant_id` del usuario afectado aunque actúe el Súper Admin; nulo si el afectado es otro Súper Admin) y en su siguiente ingreso debe configurar 2FA; el número de RRHH activos no cambia (FR-009, FR-014a, FR-014b)
- [ ] T105 [P] [US5] Prueba `tests/Feature/Acceso/LimitacionDeIntentosTest.php`: 6.º intento de login en un minuto ⇒ 429 con tiempo de espera en español; 10 fallos consecutivos con la misma clave `correo|IP` bloquean 15 minutos aunque pase el minuto; un acceso exitoso reinicia el contador; otra IP u otro correo no se ve afectado; lo mismo en `POST /two-factor-challenge` con la clave `login.id|IP` tomada de la sesión (otro usuario en proceso de login desde la misma IP no se ve afectado) (FR-014c, R-15)
- [ ] T106 [P] [US5] Prueba `tests/Feature/Acceso/ContrasenaYSesionTest.php`: contraseña de 11 caracteres rechazada y de 12 aceptada en registro, aceptación de invitación y restablecimiento; personal inactivo 61 minutos debe iniciar sesión de nuevo; postulante inactivo 119 minutos sigue dentro y a los 121 no (FR-014d, FR-014e, R-19)

### Implementation for User Story 5

- [ ] T107 [US5] Completar `app/Policies/UserPolicy.php` con `restablecerDobleFactor` (RRHH → evaluador/RRHH de su tenant; Súper Admin → `rrhh` y `super_admin`; nunca sobre sí mismo) (FR-014a)
- [ ] T108 [US5] Notificación `app/Notifications/DobleFactorRestablecido.php` (`ShouldQueue` + `ShouldDispatchAfterCommit`, `tenantId` explícito con el trait `ConTenant`, en español: deberá configurar un nuevo factor) (FR-014b)
- [ ] T109 [US5] Acción `app/Actions/Usuarios/RestablecerDobleFactor.php`: en una transacción limpia las columnas de 2FA, fija `sesiones_invalidadas_en` (las sesiones abiertas las cierra `UsuarioActivo` en su siguiente petición; sin `DB::table('sessions')` ni dependencia del driver), rota `remember_token`, audita y notifica; no altera rol ni estado (depende de T107, T108) (FR-014b, R-05)
- [ ] T110 [US5] Rutas y controladores `POST /admin/usuarios/{user}/restablecer-doble-factor` en `app/Http/Controllers/Admin/DobleFactorController.php` y `POST /{municipalidad}/rrhh/usuarios/{usuario}/restablecer-doble-factor` en `app/Http/Controllers/Rrhh/DobleFactorController.php`, con botón en `resources/js/pages/rrhh/usuarios/index.tsx` y en `resources/js/pages/admin/municipalidades/show.tsx` (depende de T109) (FR-014a)
- [ ] T111 [US5] Limitadores en `app/Providers/FortifyServiceProvider.php` y `config/fortify.php` (`limiters.login`, `limiters.two-factor`): 5 por minuto con clave `correo|IP` en el login y `login.id|IP` en el desafío de 2FA (el `login.id` sale de la sesión, porque esa petición no trae correo), y contador de fallos consecutivos que bloquea la clave 15 minutos al llegar a 10 y se reinicia con un acceso exitoso; mensaje en español con el tiempo restante (FR-014c, R-15)
- [ ] T112 [US5] Middleware `app/Http/Middleware/ExpirarSesionPorInactividad.php` (alias `sesion.inactividad`, agregado al grupo `web`): guarda `municas.ultima_actividad` en la propia sesión en cada petición (válido para cualquier driver; no lee `sessions.last_activity`) y la compara con `config('municas.sesion_minutos_personal')` (60) para personal y Súper Admin o `sesion_minutos_postulante` (120) para postulante; al vencer cierra sesión y redirige al login con aviso; registrar además el listener del evento `Login` que guarda `municas.autenticado_en` en la sesión (usado por `UsuarioActivo`, R-05) (FR-014b, FR-014e, R-19)

**Checkpoint**: T103–T106 en verde; quickstart escenarios 11 y 13 cumplidos.

---

## Phase 8: User Story 6 — Suspensión, baja y métricas de uso (Priority: P3)

**Goal**: el Súper Admin suspende, reactiva y da de baja municipalidades sin perder historial; el personal queda en solo lectura o sin acceso; métricas agregadas sin datos de postulantes ni expedientes.

**Independent Test**: se suspende una municipalidad y su RRHH solo puede consultar; se reactiva y recupera la edición; las métricas no exponen datos de postulantes (quickstart escenarios 10 y 12).

### Tests for User Story 6 ⚠️

- [ ] T113 [P] [US6] Prueba `tests/Feature/SoloLectura/SuspensionTest.php`: suspendida ⇒ GET del personal 200 con aviso, toda escritura 403 con «La municipalidad está suspendida: solo puede consultar.», login, logout, configuración y desafío de 2FA permitidos, `PATCH /settings/profile` y `PUT /settings/password` del personal ⇒ 403, `aceptaPostulaciones()` falso; la sesión abierta pasa a solo lectura desde su siguiente petición; reactivar devuelve la edición con datos intactos; de baja ⇒ el personal no puede iniciar sesión y toda petición de personal es rechazada, incluidas `GET /dashboard` y `GET /settings/profile` con la sesión ya abierta, es definitiva (no vuelve a otro estado), `aceptaPostulaciones()` falso; las transiciones inválidas se rechazan; cada transición se audita (`municipalidad.suspendida`, `municipalidad.reactivada`, `municipalidad.dada_de_baja`) con el `tenant_id` de la municipalidad afectada; ninguna fila se borra (US6 escenarios 1–3, FR-003, FR-004, FR-004a, FR-004c, SC-007)
- [ ] T114 [P] [US6] Prueba `tests/Feature/Aislamiento/MetricasTest.php`: `/admin/metricas` y `/admin/municipalidades/{municipalidad}` muestran usuarios, convocatorias activas (0) y almacenamiento frente al plan con agregados correctos; el JSON de las páginas no contiene DNI, nombres ni correos de postulantes; no existe ninguna ruta bajo `/admin` con `expediente` en su URI o nombre (US6 escenario 4, FR-016, SC-006, R-20)
- [ ] T115 [P] [US6] Prueba `tests/Feature/Auditoria/RegistroTest.php`: cada registro contiene actor, acción, sujeto, `creado_en` UTC y municipalidad (la afectada en acciones del Súper Admin sobre un tenant; nula solo en acciones de plataforma puras como crear un plan o resolver una solicitud de postulante), sin tokens ni contraseñas en `detalle`; RRHH ve solo las de su municipalidad, incluidas las del Súper Admin sobre ella; el Súper Admin ve en `/admin/auditoria` las de plataforma y las realizadas por un Súper Admin sobre cualquier municipalidad; no existen rutas de edición ni borrado y el modelo rechaza `update`/`delete` (FR-018)

### Implementation for User Story 6

- [ ] T116 [US6] Acciones `app/Actions/Municipalidades/SuspenderMunicipalidad.php` (`activa → suspendida`, fija `suspendida_en`), `ReactivarMunicipalidad.php` (`suspendida → activa`; no toca ningún cronograma) y `DarDeBajaMunicipalidad.php` (`activa|suspendida → de_baja`, fija `dada_de_baja_en`, definitiva), cada una con validación de transición y auditoría (FR-003, FR-004b, R-06)
- [ ] T117 [US6] Rutas `POST /admin/municipalidades/{municipalidad}/suspender`, `/reactivar` y `/baja` en `app/Http/Controllers/Admin/EstadoMunicipalidadController.php` y botones con confirmación en `resources/js/pages/admin/municipalidades/show.tsx` e `index.tsx` (depende de T116) (FR-003)
- [ ] T118 [US6] Middleware `app/Http/Middleware/ModoSoloLectura.php` (alias `solo.lectura`, sin caché, en el grupo `web` para toda petición autenticada del personal, incluidos `/dashboard` y `routes/settings.php`; evalúa la municipalidad del usuario por su `tenant_id`, no la de la ruta): suspendida ⇒ 403 con el mensaje del contrato en métodos no seguros salvo la lista cerrada de nombres de ruta (login, logout, configuración y desafío de 2FA; la descarga de documentos propios queda en la lista como **extensión futura**: esta feature no crea esa ruta y la añadirá la feature que cree los documentos); de baja ⇒ rechaza todo acceso del personal; añadirlo al grupo `web` en `bootstrap/app.php`, después de `usuario.activo` (FR-004, FR-004c, SC-007, R-06)
- [ ] T119 [US6] Impedir el inicio de sesión del personal de una municipalidad de baja en `app/Providers/FortifyServiceProvider.php` (`Fortify::authenticateUsing` con mensaje genérico; recupera al usuario con `ProveedorDeUsuarios` y no consulta `User` directamente) y compartir el estado de la municipalidad en `HandleInertiaRequests` para mostrar el aviso de suspensión en `resources/js/components/app-shell.tsx` (FR-004, FR-004c)
- [ ] T120 [US6] Servicio `app/Services/MetricasDeUso.php` con `porMunicipalidad(Municipalidad): array{usuarios:int, convocatorias_activas:int, almacenamiento_bytes:int, plan: array}` usando solo columnas de la entidad y agregados (`COUNT`, suma de bytes), lectura en réplica (Regla 6) (FR-016, R-08, R-20)
- [ ] T121 [US6] Controladores `app/Http/Controllers/Admin/MetricasController.php` (`GET /admin/metricas`) y `app/Http/Controllers/Admin/AuditoriaController.php` (`GET /admin/auditoria`, filas con `tenant_id` nulo y filas cuyo actor es Súper Admin, con la municipalidad afectada) y métricas en `MunicipalidadController@show`; páginas `resources/js/pages/admin/metricas/index.tsx` y `resources/js/pages/admin/auditoria/index.tsx` con barras de consumo frente al plan accesibles (texto con cifra, no solo color) y sin enlaces a expedientes (depende de T120) (FR-016, FR-018, SC-006)

**Checkpoint**: T113–T115 en verde; quickstart escenarios 10, 12 y 14 cumplidos.

---

## Phase 9: Polish & Cross-Cutting Concerns

**Purpose**: comprobaciones transversales y cierre de la feature.

- [ ] T122 [P] Prueba de frontend del helper `resources/js/lib/fecha.ts` (una fecha UTC `2026-10-18T04:59:00Z` se muestra como 17/10/2026 23:59 en Lima) ejecutada por `npm run check` (FR-017)
- [ ] T123 [P] Revisión **manual** de accesibilidad WCAG 2.1 AA y mobile-first de todas las páginas nuevas (contraste, foco visible, etiquetas, errores con `aria-live`, ancho de 360 px, `alt` del logo y reemplazo por iniciales de `logo-municipalidad.tsx`) y corrección de hallazgos en `resources/js/pages/{admin,rrhh,postulante,invitaciones,legal}/`. La accesibilidad se verifica por esta revisión manual (y T126), no con pruebas automáticas, para no añadir dependencias (Principio V); el resultado se anota en la descripción del PR (FR-001a, FR-017, Principio VIII)
- [ ] T124 [P] Revisar que todos los textos nuevos (validación, toasts, correos) estén en español claro y ampliar `tests/Feature/Auth/TextosEnEspanolTest.php` con las páginas nuevas (FR-010, FR-017)
- [ ] T125 Ejecutar `php artisan wayfinder:generate`, `composer check` (Pint, Larastan nivel 7 sin baseline, Pest sobre `municas_test`) y `npm run check`, y corregir todo hallazgo (Principio VI)
- [ ] T126 Validar manualmente los 14 escenarios de [quickstart.md](./quickstart.md) y la lista de accesibilidad de T123 (con lector de pantalla y teclado en al menos el registro, la aceptación de invitación y el alta de municipalidad), y anotar el resultado en la descripción del PR (criterio de «terminado») (FR-017, SC-001, SC-003, SC-008)

**Dependencias declaradas sin tarea de código en esta feature** (se implementan en otras features):

- FR-004b: la prórroga obligatoria al reactivar con cierre vencido → feature de convocatorias (consume `EstadoMunicipalidad` y `aceptaPostulaciones()`).
- FR-004a (parte pública): aviso y bloqueo de postulaciones en el portal público → feature 002 (Assumptions de la spec).
- FR-004c (parte pública): convocatorias y resultados publicados de una municipalidad de baja visibles con aviso → feature 002.
- FR-010d: copia de identidad al enviar la postulación → feature de postulaciones.
- `LimitesDelPlan::puedeUsarAlmacenamiento()` y el conteo de almacenamiento usado → feature de expedientes (el logo no consume almacenamiento).
- Adaptadores reales de `PostulacionesAbiertasDelPostulante` y `ConvocatoriasPublicadasDeLaMunicipalidad`; conteo real de convocatorias activas en `LimitesDelPlan` y `MetricasDeUso`.

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: sin dependencias.
- **Foundational (Phase 2)**: depende de Setup y BLOQUEA todas las historias.
- **US1 (Phase 3)** y **US2 (Phase 4)**: P1, dependen solo de Foundational. US2 reutiliza `InvitacionRecibida` (T042) en T065; si se hace antes que US1, T065 se aplica al terminar T042.
- **US3 (Phase 5)**: depende de Foundational y usa `EmitirInvitacion`/`ReemplazarInvitacion` de US1 (T043) y `UsuarioController` de US2 (T063).
- **US4 (Phase 6)**: depende solo de Foundational (independiente de US1–US3).
- **US5 (Phase 7)**: depende de Foundational; T110 añade botones a páginas de US1 (T054) y US3 (T074).
- **US6 (Phase 8)**: depende de US1 (municipalidades y su página de detalle) y de las rutas de RRHH de US2/US3 para probar el modo solo lectura.
- **Polish (Phase 9)**: tras las historias deseadas.

### Within Each User Story

- Pruebas primero y en rojo → migraciones/modelos → servicios y acciones → requests y policies → controladores y rutas → páginas.
- Cada tarea es un commit `T0NN: ...` con su FR.

### Parallel Opportunities

- Setup: T002–T005 en paralelo tras T001.
- Foundational: T015, T016 en paralelo; T018, T019 en paralelo; T022–T024 en paralelo.
- Pruebas de cada historia marcadas [P] en paralelo (archivos distintos).
- US1: T037–T041 en paralelo; T047, T048 en paralelo; T053, T055, T056 en paralelo.
- US4: T084–T087 en paralelo; T089, T090, T096 en paralelo; T101 en paralelo con T100.
- Con dos personas tras Foundational: una toma US1 → US3 → US6 y otra US4 → US5; US2 se hace junto a US1.

---

## Parallel Example: User Story 1

```bash
# Pruebas de US1 juntas:
Task: "T030 Pruebas unitarias de reglas en tests/Unit/Rules/"
Task: "T032 RegistroTest en tests/Feature/Municipalidades/RegistroTest.php"
Task: "T033 LogoTest en tests/Feature/Municipalidades/LogoTest.php"
Task: "T035 UnSoloUsoTest en tests/Feature/Invitaciones/UnSoloUsoTest.php"

# Piezas independientes de US1 juntas:
Task: "T037 Reglas Ruc, Ubigeo y SlugMunicipalidad en app/Rules/"
Task: "T038 Puerto ConvocatoriasPublicadasDeLaMunicipalidad en app/Contracts/"
Task: "T040 PlanPolicy y MunicipalidadPolicy en app/Policies/"
```

## Parallel Example: User Story 4

```bash
Task: "T084 Migración postulantes"
Task: "T086 Migración cambios_correo"
Task: "T089 Regla Dni en app/Rules/Dni.php"
Task: "T090 Puerto PostulacionesAbiertasDelPostulante en app/Contracts/"
```

---

## Implementation Strategy

### MVP First (US1 + US2)

1. Phase 1: Setup.
2. Phase 2: Foundational (crítica: scope que falla cerrado).
3. Phase 3: US1 (alta de municipalidad + invitación).
4. Phase 4: US2 (aislamiento probado por HTTP, colas y arquitectura).
5. **PARAR y VALIDAR**: quickstart escenarios 1–4; `composer check` y `npm run check`.

### Incremental Delivery

1. Setup + Foundational → base lista.
2. US1 + US2 → MVP (demo en Sprint Review).
3. US3 → RRHH arma su equipo.
4. US4 → ciudadanos registrados y verificados.
5. US5 → 2FA completo, limitación de intentos y sesiones.
6. US6 → operación de la plataforma y métricas.

---

## Notes

- [P] = archivos distintos, sin dependencias pendientes.
- Las pruebas del vencimiento usan la hora de MySQL (`CURRENT_TIMESTAMP(6)`), no `travelTo()`.
- Si una tarea contradice la constitución, detenerse y avisar; no corregir en silencio.
- Evitar: tareas vagas, conflictos en el mismo archivo, dependencias cruzadas que rompan la independencia de las historias.
