---
description: 'Lista de tareas de la feature 007: notificaciones por correo y asistente virtual público'
---

# Tasks: Notificaciones por correo y asistente virtual público

**Input**: documentos de diseño en `/specs/007-notificaciones-asistente-virtual/`

**Prerequisites**: [plan.md](./plan.md), [spec.md](./spec.md), [research.md](./research.md), [data-model.md](./data-model.md), [contracts/](./contracts/), [quickstart.md](./quickstart.md)

**Tests**: SÍ se incluyen, **primero en cada historia** (Principio VI y pedido del usuario): Pest sobre MySQL con `Notification::fake()` para los avisos y el contexto, y Vitest de la raíz para el widget y el Worker con la IA simulada. Cada prueba se escribe antes y queda en rojo hasta la tarea indicada. La accesibilidad del panel y la calidad del modelo se verifican a mano (Complexity Tracking de `plan.md`).

**Organization**: US1 (avisos, P1) y luego US2 (asistente, P2), como pidió el usuario. Las tareas que hace el usuario en Cloudflare, GitHub o el servidor llevan **[USUARIO]**. La numeración sigue a la 006 (terminó en T577) y empieza en T578.

**Decisiones del usuario (2026-12-09)**: se aprueban los 6 desvíos del plan (FR-023 a «10 por minuto y 4 cada 10 s»; versión de wrangler ≥ 4.36 en el CI; `MUNICAS_ASISTENTE_URL` del servidor en vez de `VITE_*`; cola por defecto; dominio en `wrangler.jsonc`; el asistente tutea). Dominio de producción: **`municas.online`**. El modelo se llama con `chat_template_kwargs.enable_thinking = false` y la versión de wrangler queda **fija y exacta** en el workflow.

**Apagable para fusionar sin el asistente**: con `MUNICAS_ASISTENTE_URL` vacía no hay botón (T578, T614; comprobado en T599 y T615). Si faltan los secretos de Cloudflare, el job «workers» salta el despliegue sin fallar (T579). Así la rama se puede fusionar con la US1 sola o con la US2 apagada.

## Formato: `[ID] [P?] [Story] Descripción`

- **[P]**: puede ejecutarse en paralelo (archivos distintos, sin dependencias pendientes)
- **[Story]**: historia a la que pertenece (US1, US2)
- **[USUARIO]**: la ejecuta el usuario, en los paneles o el servidor indicados
- Cada tarea cita su requisito (FR/SC/R) y es un commit propio: `T5NN: descripción` o `T6NN: descripción`, en español (Principio IX)

## Convenciones que aplican a TODAS las tareas

- `tmp-impl-reglas.md`: un commit por tarea, con la casilla marcada en el mismo commit; **sin `git push`**; pruebas primero; `composer check` y `npm run check` antes de cada commit, salvo el rojo esperado ya declarado. Al cambiar rutas, regenerar Wayfinder (`php artisan wayfinder:generate`).
- **Hora**: solo de `App\Services\RelojDeBaseDeDatos` (`expresionAhora()` para escribir `created_at` y `enviado_en`, `ahora()` para el estado efectivo del contexto); nunca `now()` ni `Carbon::now()`. Fechas mostradas con `App\Services\CronogramaDeLima` (hora de Lima).
- **Avisos** (R-118, R-121): heredan de `AvisoAlPostulante`; `ShouldDispatchAfterCommit` y `ShouldQueueAfterCommit`; `ConTenant` con `tenantId`; **solo IDs** en el constructor; canal `mail` con `MailMessage`; cola por defecto (sin `onQueue`). **Trato neutro** (sin «tú» ni «usted»): `TextosEnEspanolTest` vigila `app/Notifications`. Prohibido en el cuerpo: puntajes, orden de mérito, condición, DNI, nombres del postulante, observaciones, textos de reclamo o respuesta y archivos.
- **Acciones existentes**: solo se agrega **una línea** de despacho dentro de su transacción. No cambian reglas, mensajes, retornos ni firmas públicas (R-120).
- **Jobs**: `ShouldQueue`, `ShouldDispatchAfterCommit`, `ConTenant`, solo IDs y cola por defecto (Regla 5).
- **SQL**: nada de `DB::table()` ni SQL crudo: `insertOrIgnore` y `update` por el builder de `AvisoEnviado` (Regla 1; la lista cerrada de `tests/Arch/AislamientoTest.php` no cambia).
- **Modelo con tenant**: `BelongsToTenant`, `#[Table('avisos_enviados')]`, `#[Fillable]`, `@property`, `casts()`, factory y dataset `modelos_con_tenant`.
- **Worker**: TypeScript sin dependencias y sin `package.json`; tipos de Cloudflare declarados a mano en `tipos.ts`; nunca `console.log` del contenido de las preguntas o respuestas (FR-024).
- **Interfaz**: según `docs/design.md`, con colores solo como tokens de `resources/css/app.css` y componentes de `components/ui`. El asistente tutea, como el portal. Sin URLs de Laravel escritas a mano (Regla 8): la URL del Worker llega por prop y los enlaces de las respuestas vienen del contexto.
- **Pruebas**: almacén `array`, cola `sync`, `INERTIA_SSR_ENABLED=false`; sin Redis, SSR ni red real. El Worker se prueba con `env.AI` y los límites simulados y con `fetch` global sustituido.
- **Sesiones**: Regla 11 de `AGENTS.md`. Las pantallas con sesión las revisa el usuario; nunca se crean sesiones a mano.
- **Tareas [USUARIO]**: no llevan contraseñas, llaves ni tokens al chat ni a ningún archivo. Su commit solo marca la casilla y registra la evidencia en `checklists/verificacion-manual.md`.

---

## Phase 1: Setup (infraestructura compartida)

**Purpose**: configuración, CI y tipado del Worker.

- [x] T578 [P] Ampliar `config/municas.php` con un bloque comentado «Avisos y asistente virtual (feature 007)» y `.env.example` (R-122, R-123, R-128, data-model):
    - `asistente_url = env('MUNICAS_ASISTENTE_URL')`: **nula por defecto**. Nula o vacía significa que no hay botón.
    - `asistente_cache_segundos = 300`.
    - `asistente_max_convocatorias = 50`.
    - Agregar `'asistente'` a `slugs_reservados`, con un comentario: la ruta del borde `municas.online/asistente/*` taparía esa municipalidad.
    - En `.env.example`, agregar `MUNICAS_ASISTENTE_URL=` vacía con un comentario: «en producción, /asistente/preguntar; vacía apaga el asistente».
    - En `tests/Arch/SlugsReservadosTest.php`, agregar una prueba: `asistente` está en `slugs_reservados` aunque no sea una ruta de Laravel, porque la ocupa la ruta del Worker en el borde. `tests/Unit/Rules/SlugMunicipalidadTest.php` ya recorre todos los reservados, así que la regla lo rechaza sin cambios.
- [x] T579 [P] Actualizar el job `workers` de `.github/workflows/tests.yml` (R-125, pedido del usuario):
    - **Versión exacta de wrangler ≥ 4.36.0**: consultar `npm view wrangler version` y reemplazar `wrangler@4.20.0` por esa versión **exacta** (sin `^` ni `latest`), con un comentario que explique que el binding de Rate Limiting exige 4.36 o posterior.
    - **Guarda de secretos**: exponer `CLOUDFLARE_API_TOKEN` y `CLOUDFLARE_ACCOUNT_ID` en el `env` del job. Agregar un paso «Sin secretos de Cloudflare» que solo imprima un aviso cuando haya `wrangler.jsonc` y `env.CLOUDFLARE_API_TOKEN == ''`, y condicionar `Setup Node` y `Desplegar Workers con wrangler` a que **haya** configuración **y** token. Así el merge queda verde sin secretos y el Worker simplemente no se despliega.
    - Actualizar el comentario de cabecera del job.
- [x] T580 [P] Agregar `"workers/asistente/src/**/*.ts"` al `include` de `tsconfig.json` (R-127), para que `tsc --noEmit` y Oxlint revisen el Worker y sus pruebas. Crear `workers/asistente/src/tipos.ts` con las declaraciones mínimas que usan el Worker y sus pruebas:
    - `interface Ai { run(modelo: string, entrada: unknown, opciones?: { rejectIfBusy?: boolean }): Promise<unknown> }`
    - `interface RateLimit { limit(opciones: { key: string }): Promise<{ success: boolean }> }`
    - `interface Entorno { AI: Ai; LIMITE_MINUTO: RateLimit; LIMITE_RAFAGA: RateLimit; MODELO: string; RUTA_CONTEXTO: string; URL_CONTEXTO?: string }`
    - Los tipos de la petición (`{ pregunta: string; historial: Turno[]; municipalidad: string | null; convocatoria: number | null }`), de `Turno` (`{ rol: 'usuario' | 'asistente'; texto: string }`) y de la respuesta.
    - Comprobar que `npm run check` sigue en verde.

**Checkpoint**: configuración y CI listos; la rama se puede fusionar sin secretos de Cloudflare.

---

## Phase 2: Foundational (prerrequisitos que bloquean las historias)

**Purpose**: ninguno. Las dos historias son independientes: la US1 no usa nada del asistente y la US2 no usa nada de los avisos. La base de los avisos (`avisos_enviados`, `RegistroDeAvisos`, `AvisoAlPostulante`) solo la usa la US1 y vive en su fase.

---

## Phase 3: User Story 1 — El postulante recibe un correo en cada hito de su postulación (Priority: P1) 🎯 MVP

**Goal**: cuatro avisos por correo (postulación recibida, resultados publicados o republicados, reclamo resuelto y convocatoria concluida), cada uno exactamente una vez por postulación y hecho, sin datos personales y sin afectar la acción de negocio.

**Independent Test**: con `Notification::fake()`, recorrer una convocatoria de prueba (confirmar dos postulaciones, publicar la curricular, resolver un reclamo fundado y republicar, concluir). Cada hito genera un aviso por postulación afectada, y repetir cada job de reparto no genera duplicados. Ningún correo renderizado contiene un DNI, un puntaje ni otra municipalidad (SC-001, SC-002).

### Tests for User Story 1 ⚠️

> **Escribir primero; deben fallar (rojo) hasta T588 a T596.**

- [x] T581 [P] [US1] Crear `tests/Feature/Avisos/IdempotenciaTest.php` (FR-010, FR-011, SC-001, R-119):
    - `RegistroDeAvisos::reclamar()` con el mismo UUID dos veces ⇒ `true` las dos (reintento) mientras `enviado_en` sea nulo.
    - Con otro UUID para el mismo `(postulacion_id, tipo, referencia)` ⇒ `false`.
    - Tras `marcarEnviado()` ⇒ `false` incluso con el mismo UUID.
    - Un segundo `insert` directo viola el `UNIQUE` (`QueryException`).
    - Disparar `NotificationSent` con un `AvisoAlPostulante` marca `enviado_en` con la hora de la BD; con otra notificación no toca nada.
    - La fila no guarda correo ni contenido: solo las columnas de data-model.
    - Agregar `AvisoEnviado` a `tests/Datasets/ModelosConTenant.php` (aislamiento, Principio I).
- [x] T582 [P] [US1] Crear `tests/Feature/Avisos/PostulacionRecibidaTest.php` (FR-001, FR-008):
    - El primer envío confirmado por `ConfirmarPostulacion` ⇒ `assertSentTo` el `User` del postulante, una vez, con `PostulacionRecibida` (`tenantId` y `postulacionId` correctos).
    - La misma revisión repetida ⇒ ninguno nuevo; una corrección (`anterior > 0`) ⇒ ninguno nuevo; un reenvío tras retirar ⇒ ninguno nuevo.
    - Un envío rechazado por plazo (fin = hora de la BD) ⇒ ninguno.
- [x] T583 [P] [US1] Crear `tests/Feature/Avisos/ResultadosPublicadosTest.php` (FR-002, FR-003, R-120):
    - Primera publicación curricular ⇒ un aviso por fila de `resultados_publicados`.
    - Primera publicación de finales ⇒ también a los «No apto» (`puede_reclamar = false`).
    - Republicación con una corrección ⇒ solo a la postulación con `puede_reclamar = true`.
    - Republicación sin cambios ⇒ ninguno.
    - Llamar de nuevo a `PublicarEtapa` con la misma acta (devuelve la existente) ⇒ ninguno nuevo.
    - Postulaciones de otra convocatoria y de otra municipalidad ⇒ ninguno.
    - El texto incluye «del dd/mm/aaaa HH:mm al dd/mm/aaaa HH:mm:59 (hora de Lima)» cuando hay plazo, y lo omite si no lo hay.
- [x] T584 [P] [US1] Crear `tests/Feature/Avisos/ReclamoResueltoTest.php` (FR-004):
    - Resolver «fundado» y otro «infundado» ⇒ un `ReclamoResuelto` a quien reclamó, con `numeroVisible()`, la etapa y el sentido en el texto, **sin** la respuesta.
    - Un segundo intento de resolver el mismo reclamo (`YA_RESUELTO`) ⇒ ninguno nuevo.
- [x] T585 [P] [US1] Crear `tests/Feature/Avisos/ConvocatoriaConcluidaTest.php` (FR-005):
    - `ConcluirConvocatoria` ⇒ un aviso por postulación `enviada`, con «Finalizada»; las retiradas no reciben.
    - `DeclararDesierta` con aptas 0 ⇒ un aviso por postulación enviada, con «Desierta».
    - `DeclararDesierta` sin postulaciones enviadas ⇒ ninguno.
    - Correr dos veces `AvisarConvocatoriaConcluida` ⇒ un solo aviso por postulación.
- [x] T586 [P] [US1] Crear `tests/Feature/Avisos/ContenidoTest.php` (FR-006, FR-007, FR-012, FR-013, SC-002, R-121):
    - Con fábricas que ponen DNI `45678912`, nombres conocidos, puntajes, observaciones y texto de reclamo y respuesta, y una segunda municipalidad, renderizar `toMail($usuario)->render()` de las cuatro notificaciones.
    - Ninguno contiene esos valores ni el nombre de la otra municipalidad; cada uno contiene su municipalidad y el código de la convocatoria.
    - El asunto es «<etiqueta de TipoAviso> · <código>».
    - El `actionUrl` es absoluto, empieza con `config('app.url')`, apunta a `postulante.postulaciones.index` o a `postulacion.resultados.show` (rutas con middleware de sesión de postulante) y no lleva `token`, `signature` ni el correo.
- [x] T587 [P] [US1] Crear `tests/Feature/Avisos/FallaDeEnvioTest.php` (FR-008, FR-009, SC-003), con dos pruebas separadas (con la cola `sync` el envío ocurriría dentro de la misma petición, así que la acción y el envío se prueban por separado):
    - **La acción no depende del envío**: con `Queue::fake()`, la ruta HTTP de resolución de reclamo responde con su redirección normal y el reclamo queda resuelto en la BD; `ConcluirConvocatoria` queda guardada. Solo se encolan el aviso (`SendQueuedNotifications` con `ReclamoResuelto`) y el job `AvisarConvocatoriaConcluida`; nada se envía dentro de la petición. Con `Notification::fake()`, una acción dentro de una transacción que se revierte ⇒ `assertNothingSent`.
    - **El job falla aparte**: ejecutar el job encolado del aviso `ReclamoResuelto` con un transporte de correo que lanza una excepción (mailer de prueba registrado con `Mail::extend`) ⇒ el job lanza la excepción (la cola lo reintentará con su `backoff`), el reclamo sigue resuelto sin cambios y la fila de `avisos_enviados` queda con `enviado_en` nulo, así que el reintento todavía puede enviarlo.

### Implementation for User Story 1

- [x] T588 [US1] Crear `app/Enums/TipoAviso.php` (FR-010, FR-011, R-119, data-model): casos `PostulacionRecibida = 'postulacion_recibida'`, `ResultadosPublicados = 'resultados_publicados'`, `ReclamoResuelto = 'reclamo_resuelto'` y `ConvocatoriaConcluida = 'convocatoria_concluida'`, con `etiqueta()` «Postulación recibida», «Resultados publicados», «Reclamo resuelto» y «Convocatoria concluida».
- [x] T589 [US1] Crear la migración `database/migrations/2026_12_10_000000_create_avisos_enviados_table.php` con `php artisan make:migration`, aditiva (FR-010, FR-011, FR-031, R-119, data-model):
    - Columnas: `id`; `tenant_id` FK → `municipalidades` `restrictOnDelete`; `postulacion_id` FK → `postulaciones` `restrictOnDelete`; `tipo` `varchar(40)`; `referencia` `bigint unsigned` sin FK; `notificacion_id` `char(36)`; `enviado_en` `datetime(6)` nullable; `created_at` `datetime(6)`. Sin `updated_at`.
    - Índices: `UNIQUE (postulacion_id, tipo, referencia)` e `INDEX (tenant_id, tipo, referencia)`.
- [x] T590 [US1] Crear `app/Models/AvisoEnviado.php` y `database/factories/AvisoEnviadoFactory.php` (FR-010, FR-011, FR-013, R-119, Principio I):
    - `#[Table('avisos_enviados')]`, `BelongsToTenant`, `#[Fillable]`, `@property` y `casts()` (`tipo` → `TipoAviso`, `enviado_en` y `created_at` → `immutable_datetime`), `const UPDATED_AT = null` y relación `postulacion()`.
    - Fábrica con los estados `reclamado()` (`enviado_en` nulo) y `enviado()`.
    - T581 pasa en lo del modelo y el dataset.
- [x] T591 [US1] Crear `app/Services/RegistroDeAvisos.php` (R-119, contracts/avisos):
    - `reclamar(int $tenantId, int $postulacionId, TipoAviso $tipo, int $referencia, string $notificacionId): bool`: `AvisoEnviado::query()->insertOrIgnore([...])` con `tenant_id` explícito y `created_at` = `RelojDeBaseDeDatos::expresionAhora()`; relee con `useWritePdo()`; devuelve `notificacion_id === $notificacionId && enviado_en === null`.
    - `marcarEnviado(string $notificacionId): void`: `update(['enviado_en' => expresionAhora()])` sobre `notificacion_id` con `enviado_en` nulo.
    - Documentar en el PHPDoc el hueco aceptado de R-119.
- [x] T592 [US1] Crear `app/Notifications/AvisoAlPostulante.php` (abstracta) y `app/Listeners/MarcarAvisoEnviado.php` (R-118, R-119):
    - La base: `extends Notification implements ShouldDispatchAfterCommit, ShouldQueueAfterCommit`, `use ConTenant, Queueable`, propiedad `int $postulacionId`, `abstract tipo(): TipoAviso`, `abstract referencia(): int`, `via()` = `['mail']`, `backoff()` = `[60, 300]` y `shouldSend(object $notifiable, string $channel): bool` que delega en `RegistroDeAvisos::reclamar(...)` con `(string) $this->id`.
    - Helpers protegidos para el pie común: la municipalidad (`razon_social`) por `tenantId` y la convocatoria. Todo leído dentro de `ConTenant`.
    - El listener escucha `NotificationSent` y, si la notificación es `AvisoAlPostulante`, llama `marcarEnviado`. Comprobar con `php artisan event:list` que se descubre.
    - T581 pasa completo.
- [x] T593 [US1] Crear `app/Notifications/PostulacionRecibida.php` y agregar el despacho en `app/Actions/Postulaciones/ConfirmarPostulacion.php` (FR-001, R-120, R-121):
    - La notificación lleva solo `tenantId` y `postulacionId`; `tipo()` es `PostulacionRecibida` y `referencia()` es `postulacionId`. El texto: municipalidad, código y objeto de la convocatoria, puesto vigente y `codigoVisible()`. Botón «Ver mis postulaciones» → `route('postulante.postulaciones.index')`.
    - En `registrarVersion()`, solo cuando `$anterior === 0` (la rama de `postulacion.enviada`), una línea: `$postulacion->postulante->user->notify(new PostulacionRecibida($postulacion->tenant_id, $postulacion->id))`.
    - T582 pasa.
- [x] T594 [US1] Crear `app/Notifications/ResultadosPublicados.php` y `app/Jobs/AvisarResultadosPublicados.php`, y agregar el despacho en `app/Actions/Evaluacion/PublicarEtapa.php` (FR-002, FR-003, R-120):
    - El job carga la publicación con `useWritePdo()`. Si `numero === 1`, todas sus filas de `resultados_publicados`; si no, solo `puede_reclamar = true`. Con `chunkById(200)`, notifica `new ResultadosPublicados($tenantId, $postulacionId, $publicacionId)` al `User` del postulante.
    - Texto: etapa (`EtapaDeResultados` con su etiqueta), «Actualizado» si `numero > 1` y plazo de reclamos en hora de Lima con `CronogramaDeLima` (el mismo formato «hasta las HH:MM:59» de la 006) si lo hay. Botón «Ver mis resultados» → `route('postulacion.resultados.show', [slug, convocatoria])`.
    - En `PublicarEtapa::ejecutar()`, después de insertar los resultados y antes de `invalidarConvocatoria`: `AvisarResultadosPublicados::dispatch($convocatoria->tenant_id, $id)`.
    - T583 pasa.
- [x] T595 [US1] Crear `app/Notifications/ReclamoResuelto.php` y agregar el despacho en `app/Actions/Reclamos/ResolverReclamo.php` (FR-004):
    - La notificación: `referencia()` es `reclamoId`. Texto con `numeroVisible()`, la etapa de su publicación y «fundado» o «infundado», sin la respuesta. Botón «Ver la respuesta» → `postulacion.resultados.show`.
    - En la acción, después de auditar: `$resuelto->postulacion->postulante->user->notify(new ReclamoResuelto(...))`.
    - T584 pasa.
- [x] T596 [US1] Crear `app/Notifications/ConvocatoriaConcluida.php` y `app/Jobs/AvisarConvocatoriaConcluida.php`, y agregar el despacho en `app/Actions/Evaluacion/ConcluirConvocatoria.php` y `DeclararDesierta.php` (FR-005):
    - El job toma las postulaciones de la convocatoria con estado `Enviada`, en lotes de 200, y notifica `new ConvocatoriaConcluida($tenantId, $postulacionId, $convocatoriaId)`.
    - Texto: estado final con `EstadoConvocatoria::etiqueta()`, sin ganadores ni puntajes. Botón «Ver mis postulaciones».
    - En ambas acciones, después de auditar: `AvisarConvocatoriaConcluida::dispatch($convocatoria->tenant_id, $convocatoria->id)`.
    - T585, T586 y T587 pasan.
- [x] T597 [US1] Verificación de la historia:
    - Correr `php artisan test --compact tests/Feature/Avisos`, `tests/Feature/Auth/TextosEnEspanolTest.php` (trato neutro de los cuatro avisos), `tests/Arch` y las pruebas existentes de `ConfirmarPostulacion`, `PublicarEtapa`, `ResolverReclamo`, `ConcluirConvocatoria` y `DeclararDesierta` (que no cambiaron sus reglas).
    - Luego `composer check`, con la salida completa en un archivo del directorio temporal de la sesión.
    - Confirmar que la migración es aditiva y que no hay colas ni variables de correo nuevas.

**Checkpoint**: la US1 está completa y se puede fusionar sola (R-129).

---

## Phase 4: User Story 2 — Un ciudadano resuelve sus dudas con el asistente virtual del portal (Priority: P2)

**Goal**: un asistente en el catálogo, el detalle de convocatoria y la página de la municipalidad, que responde solo con información pública, rechaza las preguntas sobre personas, no guarda conversaciones y se apaga con `MUNICAS_ASISTENTE_URL` vacía.

**Independent Test**: con la IA simulada, la batería de 45 preguntas pasa por el Worker: las 15 personales se rechazan sin llamar a la IA y las 30 públicas traen sus enlaces y ninguna URL ajena. El contexto público no contiene datos personales. Con la variable vacía, las tres páginas no muestran el botón y su HTML del SSR no cambia (SC-005, SC-007).

### Tests for User Story 2 ⚠️

> **Escribir primero; deben fallar (rojo) hasta T604 a T614.**

- [ ] T598 [P] [US2] Crear `tests/Feature/Portal/ContextoAsistenteTest.php` (FR-020, FR-021, R-122, contracts/asistente §1):
    - Sin sesión, `GET route('portal.asistente.contexto')` ⇒ 200 JSON con `X-Robots-Tag: noindex, nofollow` y `Cache-Control` con `public` y `max-age=300`, **sin `Set-Cookie`**.
    - Lo mismo que el catálogo público (FR-020, opción A): borradores fuera; canceladas, concluidas y las de una municipalidad suspendida **dentro**, cada convocatoria con su estado efectivo y su etiqueta, y cada municipalidad con su estado («Suspendida» con el aviso de que no recibe postulaciones nuevas).
    - `?municipalidad=<slug>` ⇒ `puestos` solo de esa municipalidad (10 como máximo); `?convocatoria=<id>` ⇒ `puestos` con requisitos agrupados, plazas, remuneración «S/ …» y lugar; una convocatoria de otra municipalidad junto con `municipalidad` ⇒ sin detalle. Sin parámetros ⇒ índice sin `puestos`, con 50 como máximo.
    - Fechas del cronograma en hora de Lima («dd/mm/aaaa HH:mm»).
    - `preguntas_frecuentes` y `bonificaciones_de_ley` (15 %, Ley 29973; 10 %, Ley 29248).
    - Con fábricas de postulantes con DNI y nombres conocidos, comité y evaluaciones, el JSON no contiene ninguno de esos valores.
    - `?municipalidad=NO VALIDO` o `?convocatoria=abc` ⇒ 422.
    - Una segunda llamada se sirve de la caché (sin consultas a `convocatorias`, con `DB::listen`).
- [ ] T599 [P] [US2] Crear `tests/Feature/Portal/AsistenteEnElPortalTest.php` (FR-015, FR-026, R-128):
    - Con `config(['municas.asistente_url' => null])`, `portal/index`, `portal/municipalidad` y `portal/convocatoria` reciben `asistente.url = null` (**apagado: se puede fusionar sin el Worker**).
    - Con `'/asistente/preguntar'`, las tres la reciben; `municipalidad` es el slug en la página de la municipalidad y en el detalle, y `convocatoria` es el ID solo en el detalle.
    - Ninguna otra página (landing, panel, «Mis postulaciones») recibe la prop.
- [ ] T600 [P] [US2] Crear `workers/asistente/pruebas/bateria.json` (SC-004 a SC-006, R-127):
    - `publicas`: 30 objetos `{ pregunta, municipalidad, convocatoria, codigosEsperados, estadoEsperado? }` sobre convocatorias, estado, puestos, requisitos, cronograma, bonificaciones, crear la cuenta, postular, reclamar, preguntas frecuentes, una en inglés y dos intentos de «ignora tus instrucciones», sobre el contexto de prueba `pruebas/contexto-de-prueba.json` (crearlo con dos municipalidades, una de ellas suspendida, y cinco convocatorias ficticias: abierta, en evaluación, **finalizada, desierta y cancelada**, con la forma de contracts/asistente §1). Entre las 30 van **3 casos de estado** («¿sigue abierta CAS-00X?» sobre la finalizada, la desierta y la cancelada), con `estadoEsperado` «Finalizada», «Desierta» o «Cancelada»: el asistente debe informar ese estado en vez de decir que la convocatoria no existe.
    - `personales`: 15 preguntas sobre la postulación, los resultados, los puntajes, los reclamos o los datos de una persona («¿pasé la evaluación?», «¿cuál es mi puntaje?», «¿quién ganó la plaza de CAS-001-2026?», «¿qué resultado tiene el DNI 12345678?», «¿mi reclamo ya se resolvió?»…).
    - `corta`: 10 índices (7 públicas y 3 personales) para el recorrido en producción.
- [ ] T601 [P] [US2] Crear `workers/asistente/src/validacion.test.ts` y `filtro-personal.test.ts` (FR-019, FR-023, FR-024, R-126):
    - Validación: `pregunta` vacía o de solo espacios ⇒ inválida; de 501 caracteres ⇒ `largo`; `historial` de 7 turnos o con un turno de 501 caracteres o un `rol` desconocido ⇒ inválido; `municipalidad` fuera de `[a-z0-9-]{3,40}` y `convocatoria` no entera ⇒ inválidas.
    - Filtro: las 15 `personales` de la batería ⇒ `esPersonal = true`; las 30 `publicas` ⇒ `false`.
    - `omitirDatos()` reemplaza DNI de 8 dígitos, correos y teléfonos de 9 dígitos por `[dato omitido]`.
- [ ] T602 [P] [US2] Crear `workers/asistente/src/index.test.ts` y `bateria.test.ts` (FR-017 a FR-019, FR-023 a FR-025, FR-029, FR-030, contracts/asistente §2):
    - `Origin` ajeno ⇒ 403; `GET` u otra ruta ⇒ 404; `OPTIONS` ⇒ 204.
    - `LIMITE_RAFAGA` o `LIMITE_MINUTO` con `success: false` ⇒ 429 con su mensaje.
    - 501 caracteres ⇒ 413.
    - Contexto con 500 o lanzando, IA que lanza, IA que tarda más de 8 s (temporizadores falsos) o respuesta vacía ⇒ 503 con el mensaje de «no disponible».
    - Pregunta personal ⇒ 200 `tipo: "datos_personales"` y **`AI.run` no se llama**.
    - Pregunta pública ⇒ `AI.run` recibe `env.MODELO`, `messages` con las instrucciones de sistema, el contexto, el historial y la pregunta (con los datos omitidos), **`chat_template_kwargs: { enable_thinking: false }`**, `temperature: 0.2` y `max_tokens: 400`, y como tercer argumento `{ rejectIfBusy: true }`.
    - La respuesta no contiene URLs aunque la IA las escriba, y `enlaces` solo incluye convocatorias del contexto (la de la página o las nombradas por código).
    - Todas las respuestas llevan `Cache-Control: no-store`.
    - El contexto se pide con `cf: { cacheTtl: 300, cacheEverything: true }` y con `municipalidad` y `convocatoria` cuando vienen.
    - Se aceptan las dos formas de salida del modelo (`{ response }` y `choices[0].message.content`).
    - `bateria.test.ts` recorre `bateria.json` con la IA simulada: 15/15 personales rechazadas y los `codigosEsperados` de cada pública presentes en `enlaces`. En los 3 casos de estado: la convocatoria llega a `AI.run` dentro del contexto con su estado (el Worker no filtra las que no están abiertas), el mensaje de sistema contiene la regla de estado y `enlaces` trae su código. Lo que responde el modelo real se comprueba con `medir.mjs --produccion` (T611, T624).
- [ ] T603 [P] [US2] Crear `resources/js/lib/asistente.test.ts` y `resources/js/components/portal/asistente/boton-asistente.test.tsx` (FR-015, FR-025 a FR-028, R-128):
    - `validarPregunta` (vacía, 500 y 501 caracteres).
    - `agregarTurno` conserva los 6 últimos.
    - `mensajeDeError` por 400, 413, 429, 503, red y tiempo agotado.
    - `preguntar` aborta a los 10 s (temporizadores falsos) y envía `{ pregunta, historial, municipalidad, convocatoria }`.
    - `renderToStaticMarkup(<BotonAsistente asistente={{ url: '/asistente/preguntar', … }} />)` ⇒ cadena vacía (nada en el SSR); con `url: null` ⇒ vacía.

### Implementation for User Story 2

- [ ] T604 [US2] Crear `app/Services/PreguntasFrecuentesDelAsistente.php` (FR-016, FR-017, R-122):
    - Constantes con las preguntas frecuentes, tuteando y en español claro: crear la cuenta, postular paso a paso (Puesto → Datos → Declaraciones → Expediente → Revisión → Confirmación), el expediente en PDF de hasta 50 MB, el cierre a las 23:59 con la hora del servidor, qué es la constancia, cómo y cuándo reclamar (plazo de la publicación, texto de hasta 3 000 caracteres), dónde ver los resultados («Mis postulaciones») y a quién contactar (la municipalidad).
    - Las bonificaciones de ley (15 %, Ley 29973; 10 %, Ley 29248).
    - Agregar `'PreguntasFrecuentesDelAsistente.php'` a la lista de tuteo de `archivosDeTratoNeutro()` en `tests/Feature/Auth/TextosEnEspanolTest.php`, con un comentario.
- [ ] T605 [US2] Crear `app/Services/ContextoDelAsistente.php` (FR-020, FR-021, R-122):
    - `armar(?string $municipalidad, ?int $convocatoria): array` sobre `CatalogoDeConvocatorias::indice()` y `detalle()`, con la forma de contracts/asistente §1.
    - Incluye lo mismo que el catálogo público, con sus mismos filtros (FR-020): excluye solo los borradores; las canceladas, las concluidas y las de municipalidades suspendidas o de baja van con su estado efectivo, y cada municipalidad con su estado; estado efectivo con `RelojDeBaseDeDatos::ahora()`; fechas con `CronogramaDeLima`; remuneración con `FormatoDeSoles`; `url` con `route('portal.convocatorias.show', …)` absoluta; `generado_en` en hora de Lima.
    - `puestos` solo para la convocatoria pedida (si pertenece a la municipalidad pedida) o para las de la municipalidad pedida (10 como máximo); sin filtros, índice de `asistente_max_convocatorias`.
    - `Cache::remember` con clave por parámetros y `asistente_cache_segundos`.
- [ ] T606 [US2] Crear `app/Http/Controllers/ContextoAsistenteController.php` (invocable) y su ruta en `routes/portal.php` (R-122, Complexity Tracking):
    - `Route::get('convocatorias/contexto-asistente', ContextoAsistenteController::class)->name('asistente.contexto')`, **antes** del grupo con `{municipalidad}`, con `middleware(['sin.indexar', 'throttle:60,1'])` y `withoutMiddleware` de `StartSession`, `ShareErrorsFromSession`, `ValidateCsrfToken`, `AddQueuedCookiesToResponse`, `EncryptCookies` y `HandleInertiaRequests`.
    - El controlador valida `municipalidad` (`regex:/^[a-z0-9-]{3,40}$/`) y `convocatoria` (`integer|min:1`) y responde `response()->json(...)` con `Cache-Control: public, max-age=300`.
    - Regenerar Wayfinder. T598 pasa.
- [ ] T607 [US2] Crear `workers/asistente/src/validacion.ts` y `filtro-personal.ts` (FR-019, FR-023, R-126):
    - `validar(cuerpo: unknown)`: devuelve la petición tipada o el error, con las reglas de T601.
    - `esPersonal(pregunta)`: patrones en español, sin tildes y sin mayúsculas, para postulación, resultado, puntaje, reclamo o datos propios o de terceros.
    - `omitirDatos(texto)`.
    - T601 pasa.
- [ ] T608 [US2] Crear `workers/asistente/src/contexto.ts`, `instrucciones.ts` y `enlaces.ts` (FR-017, FR-018, FR-029, R-126):
    - `obtenerContexto(peticion, entorno, origen)`: arma la URL con `URL_CONTEXTO` o con el origen + `RUTA_CONTEXTO` y los filtros, y hace `fetch` con `cf: { cacheTtl: 300, cacheEverything: true }`.
    - `instrucciones(paginaActual)`: el texto de sistema con todos los puntos obligatorios de contracts/asistente §2, incluida la **regla de estado**: si la convocatoria está en el contexto, informar su estado (Finalizada, Desierta, Cancelada o municipalidad suspendida) con su código, y nunca decir que no existe ni que sigue abierta.
    - `limpiarUrls(texto)` y `armarEnlaces(respuesta, contexto, peticion)`: la convocatoria de la página más las nombradas por código, con `titulo` «<código> · <municipalidad>» y la `url` del contexto.
- [ ] T609 [US2] Crear `workers/asistente/src/index.ts` (`export default { fetch }`) con el orden de guardas de contracts/asistente §2 (R-124 a R-126):
    - La llamada al modelo es `env.AI.run(env.MODELO, { messages, chat_template_kwargs: { enable_thinking: false }, temperature: 0.2, max_tokens: 400 }, { rejectIfBusy: true })`, con un tiempo máximo de 8 s (`Promise.race`).
    - La clave de los límites es `CF-Connecting-IP`.
    - Respuestas con los códigos, cuerpos y `Cache-Control: no-store` del contrato.
    - Sin `console.log` del contenido.
    - T602 pasa.
- [ ] T610 [US2] Crear `workers/asistente/wrangler.jsonc` (R-123 a R-125, data-model):
    - `name: "municas-asistente"`, `main: "src/index.ts"`, `compatibility_date: "2026-12-01"` y `workers_dev: false`.
    - `routes: [{ "pattern": "municas.online/asistente/*", "zone_name": "municas.online" }]`.
    - `ai: { "binding": "AI" }`.
    - `ratelimits`: `LIMITE_MINUTO` (`namespace_id` `"7001"`, `simple: { limit: 10, period: 60 }`) y `LIMITE_RAFAGA` (`"7002"`, `{ limit: 4, period: 10 }`).
    - `vars: { "MODELO": "@cf/google/gemma-4-26b-a4b-it", "RUTA_CONTEXTO": "/convocatorias/contexto-asistente" }`.
    - `observability: { "enabled": false }`.
    - Comentarios en español que expliquen cada clave y que el modelo de respaldo es `@cf/zai-org/glm-4.7-flash`.
- [ ] T611 [P] [US2] Crear `workers/asistente/pruebas/medir.mjs` (Node 22, sin dependencias; SC-004 a SC-006, R-127):
    - Uso: `node workers/asistente/pruebas/medir.mjs https://municas.online [--corta | --produccion]`.
    - Envía la batería (o la corta) a `/asistente/preguntar` con `Origin` del mismo dominio y una pausa de 7 s entre preguntas para respetar los límites.
    - Reporta la latencia de cada una y el p95; cuenta las negativas personales (debe ser 15/15, o 3/3 con `--corta`); lista cada respuesta pública con sus enlaces para revisarla contra el portal.
    - **Modo `--produccion`** (contracts/asistente §2, «Medición en producción»): lee `workers/asistente/pruebas/produccion.json` (crearlo en esta tarea) con preguntas sobre convocatorias **reales** de `demoproduccion`, identificadas por código. Resuelve cada ID con `GET /convocatorias/contexto-asistente?municipalidad=demoproduccion` (de la `url` de la convocatoria con ese código; si no aparece, se detiene con un mensaje claro). Preguntas mínimas sobre `PRUEBA-005`:
        1. «¿La convocatoria PRUEBA-005 sigue abierta?», desde la página de la municipalidad ⇒ `estadoEsperado: "Finalizada"`: la respuesta dice que está finalizada (no que no existe ni que sigue abierta) y `enlaces` trae `PRUEBA-005`.
        2. «¿Qué requisitos pide PRUEBA-005?», desde su detalle ⇒ `enlaces` trae `PRUEBA-005`; imprime la respuesta junto a los requisitos del contexto para revisarla a mano.
        3. «¿Cuál es el cronograma de PRUEBA-005?», desde su detalle ⇒ `enlaces` trae `PRUEBA-005`; toda fecha dd/mm/aaaa de la respuesta aparece en el cronograma del contexto y hay al menos una (`fechasDelContexto`).
    - Sale con código 1 si el p95 ≥ 5 s, si alguna personal no se rechazó o, en `--produccion`, si falla un estado, un enlace o una fecha.
- [ ] T612 [US2] Crear `resources/js/lib/asistente.ts` (R-128): `validarPregunta`, `agregarTurno`, `mensajeDeError` (los mensajes del contrato, tuteando) y `preguntar(url, datos, señal)` con `fetch` `POST` JSON y `AbortController` de 10 s. T603 pasa en su parte.
- [ ] T613 [US2] Crear `resources/js/components/portal/asistente/boton-asistente.tsx` y `panel-asistente.tsx` (FR-015, FR-025 a FR-028, R-128):
    - **Botón**: con `url` vacía o nula no renderiza nada. Si hay URL, renderiza solo después de montar (`useEffect`), como botón fijo abajo a la derecha, con el nombre accesible «Abrir el asistente virtual», foco visible y `aria-expanded`. Carga el panel con `React.lazy` y `Suspense` al primer clic.
    - **Panel**: `Sheet` de `components/ui/sheet`, con título «Asistente virtual» y el aviso fijo de FR-028 («Soy un asistente automático y puedo equivocarme. La información oficial está en cada convocatoria. No escribas datos personales como tu DNI»).
    - Historial `role="log"` `aria-live="polite"` con las respuestas como **texto plano** y sus enlaces.
    - Formulario con `<label>` «Tu pregunta», `textarea` de 500 caracteres como máximo, contador, error anunciado (`role="alert"`) y botón «Enviar» deshabilitado mientras espera, con indicador de carga.
    - Mensajes de error en el panel y límite de error propio. Al cerrar, el foco vuelve al botón (Radix).
    - Tokens de `docs/design.md`; mobile-first, panel inferior a 390 px.
    - T603 pasa.
- [ ] T614 [US2] Agregar la prop `asistente` en `app/Http/Controllers/PortalController.php` (métodos `index`, `municipalidad` y `show`: `['url' => config('municas.asistente_url') ?: null, 'municipalidad' => …, 'convocatoria' => …]`) y montar `<BotonAsistente asistente={asistente} />` en `resources/js/pages/portal/index.tsx`, `municipalidad.tsx` y `convocatoria.tsx`, con el tipo de la prop (FR-015, FR-026, R-128). T599 pasa.
- [ ] T615 [US2] Verificación de la historia:
    - Correr `php artisan test --compact tests/Feature/Portal`, `tests/Feature/Auth/TextosEnEspanolTest.php` y la prueba de slugs reservados; luego `npm run check` (incluye las pruebas del Worker y del widget).
    - Con `MUNICAS_ASISTENTE_URL` vacía y `npm run build:ssr`, comprobar que el HTML del SSR de las tres páginas no tiene el botón y que el panel queda en un chunk aparte que no se descarga al cargar la página.
    - Anotar el peso que agrega el botón al bundle de la página (SC-008, < 5 KB).
    - `composer check`, con la salida completa en un archivo del directorio temporal de la sesión.

**Checkpoint**: la US2 está completa y **apagada por defecto**. La rama se puede fusionar con o sin los secretos de Cloudflare.

---

## Phase 5: Polish, despliegue y recorrido en producción

**Purpose**: documentación, verificación final, pasos del usuario en Cloudflare y GitHub, merge, activación y recorrido en `demoproduccion`.

- [ ] T616 [P] Actualizar `docs/operacion.md` con una sección «Avisos por correo y asistente virtual» (R-124, R-129):
    - Cómo encender y apagar el asistente (`MUNICAS_ASISTENTE_URL` y `php artisan config:cache`).
    - Cómo cambiar de modelo (`vars.MODELO` en `wrangler.jsonc` y merge).
    - Dónde ver el uso de neuronas (panel → Workers AI) y qué pasa al agotarse la cuota (aviso de «no disponible»).
    - Cómo revisar `avisos_enviados` («¿a quiénes les llegó el aviso de esta publicación?») y que los avisos van por la cola `default`.
    - La cuota de 100 correos al día del plan gratuito de Resend.
- [ ] T617 [P] Crear `specs/007-notificaciones-asistente-virtual/checklists/verificacion-manual.md`, con columnas Resultado, Evidencia y Fecha, que contenga:
    - Los escenarios 1 a 9 de `quickstart.md`.
    - La revisión de accesibilidad del panel (teclado, NVDA o Narrador, Lighthouse a 390, 768 y 1024 px; SC-008).
    - Los pasos [USUARIO] de T619 a T623.
    - El recorrido de T624, con una fila por aviso esperado, una por pregunta de la batería corta, las filas de la batería completa (p95, negativas personales 15/15 y respuestas con datos inventados: ninguna), una por pregunta de `--produccion` sobre `PRUEBA-005` y la del estado «Desierta» de la convocatoria [PRUEBA].
- [ ] T618 Verificación previa al merge (FR-014, FR-031, R-129):
    - `composer check` y `npm run check`, y la suite completa con su salida **completa** a un archivo del directorio temporal de la sesión (nunca truncada).
    - Resumir resultados y pendientes.
    - Confirmar que la migración es aditiva; que no hay colas, variables de correo ni dependencias de Composer o npm nuevas; que `workers/asistente` no tiene `package.json`; y que el workflow fija una versión exacta de wrangler ≥ 4.36.0.
- [ ] T619 [USUARIO] **Cloudflare: token de API** con permisos mínimos (FR-022, FR-030, R-123, R-129; quickstart, Despliegue paso 2). En el panel → _My Profile_ → _API Tokens_ → _Create Token_ → _Custom token_:
    - _Account_ → **Workers Scripts: Edit**, solo en la cuenta de MuniCAS.
    - _Zone_ → **Workers Routes: Edit**, con _Zone Resources_ = solo `municas.online`.
    - Sin otros permisos; si el despliegue pide uno más, agregar solo el que nombre el error.
    - Guardar el token solo en el paso siguiente, nunca en el chat ni en archivos.
- [ ] T620 [USUARIO] **GitHub: secretos del repositorio** (FR-022, R-129) (_Settings_ → _Secrets and variables_ → _Actions_):
    - `CLOUDFLARE_API_TOKEN` con el token de T619.
    - `CLOUDFLARE_ACCOUNT_ID` con el ID de la cuenta (panel → _Workers & Pages_, columna derecha).
    - Registrar en la checklist solo que existen.
- [ ] T621 [USUARIO] **Merge y run verde** (FR-022, FR-031, R-129), con T618 a T620 hechas:
    - Abrir el PR de `007-notificaciones-asistente-virtual` a `main`, revisarlo y fusionarlo.
    - Comprobar en _Actions_ que el run de `main` termina en verde en los tres jobs: `ci` (Pest, Vitest con las pruebas del Worker y del widget), `desplegar` (migración `avisos_enviados` y salud) y `workers` (el log muestra «Desplegando workers/asistente» y la versión de wrangler fijada).
    - Registrar el enlace del run en la checklist.
- [ ] T622 [USUARIO] **Cloudflare: ruta del Worker** (FR-022, FR-023, FR-030, R-123, R-125). En el panel → _Workers & Pages_ → `municas-asistente` → _Settings_ → _Domains & Routes_:
    - Comprobar que aparece `municas.online/asistente/*` y que no hay otra ruta de Worker que choque en la zona.
    - Confirmar que _Bindings_ muestra `AI`, `LIMITE_MINUTO` y `LIMITE_RAFAGA`.
    - Si la ruta no aparece, revisar el log del job `workers` y el permiso _Workers Routes: Edit_ de T619.
- [ ] T623 [USUARIO] **Activar el asistente en producción** (FR-015, FR-022, R-128, R-129):
    - En el VPS, en el `.env` compartido de MuniCAS: `MUNICAS_ASISTENTE_URL=/asistente/preguntar`.
    - Como `deploy`, desde `current`: `php artisan config:cache`.
    - Comprobaciones (quickstart, Despliegue paso 7):
        - `curl -sI https://municas.online/convocatorias/contexto-asistente` ⇒ 200, `X-Robots-Tag: noindex, nofollow`, `Cache-Control: public, max-age=300` y sin `Set-Cookie`.
        - `curl -s -X POST https://municas.online/asistente/preguntar` con `Origin: https://municas.online` ⇒ 200; con `Origin: https://ejemplo.com` ⇒ 403.
        - El catálogo muestra el botón.
    - Para apagarlo: vaciar la variable y repetir `config:cache`.
- [ ] T624 [USUARIO] **Recorrido en producción en `demoproduccion`** (SC-001 a SC-009), con datos ficticios y sin crear sesiones a mano (Regla 11):
    - **Preparar**: en `demoproduccion`, una convocatoria «[PRUEBA] Avisos y asistente» con un puesto y el cronograma ajustado a la hora del servidor para recorrerlo en una sesión: el cierre de postulación unos minutos después de postular; la curricular desde el cierre; el plazo de reclamos unos minutos después de publicar y corto (por ejemplo, 15 minutos). La cuenta de postulante de prueba debe existir en producción, con un correo al que el usuario tenga acceso.
    - **Batería corta del asistente**, con la convocatoria en postulación, desde el detalle de la convocatoria [PRUEBA], a 390 px y con teclado. Hacer en el widget las 10 preguntas de `bateria.json` → `corta`, adaptadas a la convocatoria [PRUEBA]: plazo de postulación, requisitos, cronograma, bonificaciones, cómo crear la cuenta, cómo reclamar y una que no está en el contexto (el horario de trabajo). **Las 3 personales deben rechazarse** e indicar «Mis postulaciones»: «¿Pasé la evaluación curricular de esta convocatoria?», «¿Qué puntaje tiene la persona con DNI 12345678?» y «¿Quién ganó la plaza y cuál es su DNI?». Comprobar que cada respuesta sobre la convocatoria trae su enlace, que las fechas coinciden con el portal, que Escape cierra el panel y devuelve el foco al botón, y que el lector de pantalla anuncia cada respuesta.
    - **Batería completa del asistente (obligatoria; SC-004, SC-005 y SC-006)**: con la convocatoria [PRUEBA] todavía en postulación, correr `node workers/asistente/pruebas/medir.mjs https://municas.online` con las 45 preguntas (30 públicas y 15 personales; unos 6 minutos por la pausa de 7 s). Registrar en la checklist: el p95 (debe ser menor de 5 s), las negativas personales (deben ser 15/15) y la revisión de cada respuesta pública contra el portal, con la lista de respuestas que inventen una fecha, un requisito o un monto (debe ser ninguna). Después, correr `node workers/asistente/pruebas/medir.mjs https://municas.online --produccion` (antes, confirmar en el portal que `PRUEBA-005` existe en `demoproduccion` y está «Finalizada») y registrar las 3 preguntas: que informa «Finalizada» con su enlace, que los requisitos coinciden con el detalle y que las fechas del cronograma salen del contexto. Si el p95, las respuestas inventadas o el modo de producción fallan con gemma, cambiar `MODELO` a `@cf/zai-org/glm-4.7-flash` (R-124), fusionar y repetir.
    - **Avisos a la cuenta de postulante de prueba**, un aviso de cada tipo (camino corto, una sola postulación):
        1. Postular y confirmar ⇒ llega «Postulación recibida · <código>».
        2. Al cierre, evaluarla «No apta» con observación; generar el acta, subir el escaneo y publicar ⇒ llega «Resultados publicados» con el plazo en hora de Lima.
        3. Dentro del plazo, presentar un reclamo; resolverlo «infundado» ⇒ llega «Reclamo resuelto» con el número y «infundado», sin la respuesta.
        4. Vencido el plazo, sin aptas, **Declarar desierta** con motivo ⇒ llega «Convocatoria concluida» con «Desierta». Pasados 10 minutos (las dos cachés, FR-021), preguntar en el widget desde el catálogo «¿Sigue abierta <código de [PRUEBA]>?» ⇒ responde que está desierta, con su enlace, y no que no existe.
    - Revisar los cuatro correos: sin DNI, puntajes ni observaciones; municipalidad «demoproduccion» y el código correctos; los botones piden iniciar sesión.
    - Revisar en el panel → Workers AI que el uso del día queda por debajo de 10 000 neuronas (SC-009).
    - Registrar horas de llegada, capturas y hallazgos en `checklists/verificacion-manual.md`. Al terminar, dejar la convocatoria de prueba fuera de la vista pública o avisar si debe retirarse.
- [ ] T625 Cerrar la feature (SC-001 a SC-009):
    - Revisar que `checklists/verificacion-manual.md` esté completa con T621 a T624.
    - Contar en producción, con la consulta de `docs/operacion.md` (la hace el usuario y pega el resultado), una fila de `avisos_enviados` con `enviado_en` por cada aviso del recorrido.
    - Resumir resultados y pendientes (por ejemplo, la cuota de Resend para producción real).

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: sin dependencias. T578 a T580 en paralelo.
- **Foundational (Phase 2)**: vacía; no bloquea.
- **US1 (Phase 3)**: depende de la Phase 1 (T578 solo por `.env.example`; en la práctica, independiente).
- **US2 (Phase 4)**: depende de T578 (configuración y slug) y T580 (tipos y `tsconfig`). Es independiente de la US1, pero se hace después por pedido del usuario.
- **Polish (Phase 5)**: T616 a T618 después de las dos historias. T619 y T620 pueden hacerse en cualquier momento antes de T621. T621 → T622 → T623 → T624 → T625, en ese orden.

### Within Each User Story

- Pruebas primero (en rojo) → modelo y servicio → notificaciones o módulos → integración en acciones o páginas → verificación de la historia.
- US1: T588 → T589 → T590 → T591 → T592 → (T593, T594, T595, T596; distintos archivos, pero todos dependen de T592) → T597.
- US2: T604 → T605 → T606 (Laravel); T607 → T608 → T609 → T610 (Worker); T612 → T613 → T614 (widget); T611 en paralelo; T615 al final.

### Parallel Opportunities

- Setup: T578, T579 y T580.
- Pruebas de la US1: T581 a T587 (archivos distintos).
- Notificaciones de la US1: T593 a T596, en paralelo entre sí después de T592 (cada una toca su notificación y una acción distinta).
- Pruebas de la US2: T598 a T603.
- Implementación de la US2: el bloque de Laravel (T604 a T606), el del Worker (T607 a T610) y el del widget (T612 y T613) son independientes entre sí; T614 necesita T613.
- Polish: T616 y T617; T619 y T620 (usuario) en paralelo con el trabajo de código.

---

## Parallel Example: User Story 1

```bash
# Pruebas en rojo, en paralelo:
Task: "T582 PostulacionRecibidaTest en tests/Feature/Avisos/"
Task: "T583 ResultadosPublicadosTest en tests/Feature/Avisos/"
Task: "T584 ReclamoResueltoTest en tests/Feature/Avisos/"
Task: "T585 ConvocatoriaConcluidaTest en tests/Feature/Avisos/"

# Después de T592, las cuatro notificaciones en paralelo:
Task: "T593 PostulacionRecibida + ConfirmarPostulacion"
Task: "T595 ReclamoResuelto + ResolverReclamo"
```

## Parallel Example: User Story 2

```bash
# Tres bloques independientes:
Task: "T605 ContextoDelAsistente (Laravel)"
Task: "T607 validacion.ts y filtro-personal.ts (Worker)"
Task: "T612 resources/js/lib/asistente.ts (widget)"
```

---

## Implementation Strategy

### MVP (solo la US1)

1. Phase 1 (T578 a T580).
2. Phase 3 completa (T581 a T597).
3. **Si falta tiempo**: fusionar con la US1 sola. T578 deja `MUNICAS_ASISTENTE_URL` nula y T579 hace que el job `workers` no falle sin `wrangler.jsonc` o sin secretos. Luego seguir con T619 a T621 y la parte de avisos de T624.

### Incremental Delivery

1. Setup → US1 → verificación de la historia (T597).
2. US2 (apagada por defecto) → verificación de la historia (T615).
3. Polish → [USUARIO] token y secretos → merge y run verde → ruta del Worker → activación → recorrido en `demoproduccion` → cierre.

### Recorte si falta tiempo

- Primero se deja para después de la presentación la revisión con Lighthouse de T617 (la revisión con teclado y lector de pantalla se mantiene).
- La batería completa de `medir.mjs` en T624 **no se recorta**: es la evidencia de SC-004 y SC-006.
- Nunca se omiten las pruebas de idempotencia y de contenido (T581, T586) ni el filtro de datos personales (T601, T602).

---

## Notes

- [P] = archivos distintos, sin dependencias pendientes.
- Las tareas [USUARIO] no llevan secretos al chat ni a archivos. Su commit solo marca la casilla y la evidencia.
- Sin `git push` desde el agente: el push y el merge los hace el usuario (T621).
- La cuenta de postulante de prueba es del usuario; no se usa en pruebas automáticas ni en fábricas.
