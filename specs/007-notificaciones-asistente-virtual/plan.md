# Implementation Plan: Notificaciones por correo y asistente virtual público

**Branch**: `007-notificaciones-asistente-virtual` | **Date**: 2026-12-09 | **Spec**: [spec.md](./spec.md)

**Input**: Feature specification from `/specs/007-notificaciones-asistente-virtual/spec.md`

## Summary

La 007 agrega dos cosas, la última antes de la presentación del 15 de diciembre:

1. **Avisos por correo al postulante (US1, P1)**: cuatro avisos, uno por hito: postulación recibida, resultados publicados (y republicados solo a quienes cambió el resultado), reclamo resuelto y convocatoria concluida. Sin puntajes, DNI ni datos del expediente; en segundo plano, después del commit y exactamente una vez por postulación y hecho.
2. **Asistente virtual público (US2, P2)**: un chat en el catálogo, el detalle de convocatoria y la página de la municipalidad. Responde solo con la información pública del portal, rechaza preguntas sobre datos de personas y no guarda conversaciones. Corre en un Cloudflare Worker con Workers AI, dentro del plan gratuito.

Enfoque técnico (reutilizar lo existente, sin dependencias nuevas en la aplicación):

- **Avisos**:
    - Cuatro `Notification` con canal `mail` que heredan de una base `AvisoAlPostulante`. Siguen el patrón ya aprobado: `ShouldDispatchAfterCommit`, `ShouldQueueAfterCommit`, `ConTenant`, solo IDs y la cola por defecto (R-118).
    - Se disparan con una línea en `ConfirmarPostulacion`, `PublicarEtapa`, `ResolverReclamo`, `ConcluirConvocatoria` y `DeclararDesierta`, sin cambiar sus reglas ni su firma (R-120).
    - Publicación y conclusión despachan un job de reparto que encola una notificación por persona.
- **Idempotencia**:
    - Tabla aditiva `avisos_enviados` con `UNIQUE (postulacion_id, tipo, referencia)`.
    - `shouldSend()` reclama la fila con el UUID de la notificación antes de enviar, y un listener de `NotificationSent` la marca como enviada.
    - Un duplicado (otro UUID) se ignora; un reintento del mismo job tras una falla (mismo UUID) vuelve a intentar (R-119).
- **Contexto del asistente**:
    - `GET /convocatorias/contexto-asistente`, público y de solo lectura, sin sesión ni cookies, con `noindex` y caché de 5 minutos en Laravel más 5 en el borde (un cambio llega al asistente en hasta 10 minutos, FR-021).
    - Se arma sobre las cachés del catálogo de la 004, con fechas ya formateadas en hora de Lima y preguntas frecuentes fijas (R-122).
- **Worker** (`workers/asistente/`):
    - TypeScript sin dependencias, en la ruta `<DOMINIO>/asistente/*`, del mismo origen y sin DNS nuevo (R-123).
    - Modelo `@cf/google/gemma-4-26b-a4b-it`, sin razonamiento y con `rejectIfBusy`: unas 280 preguntas al día dentro de las 10 000 neuronas gratuitas (R-124).
    - Límites por IP con el binding de Rate Limiting (R-125).
    - Filtro determinista de datos personales **antes** de la IA. El Worker arma los enlaces él mismo desde el contexto: la IA nunca escribe URLs (R-126).
- **Widget**:
    - Botón montado solo en el navegador; el panel se carga con `React.lazy` al primer clic, usando el `Sheet` accesible de shadcn/ui (R-128).
    - Se enciende con `MUNICAS_ASISTENTE_URL`, del servidor, para poder apagarlo sin reconstruir.
- **Pruebas**:
    - Pest sobre MySQL con `Notification::fake()`.
    - Vitest de la raíz para el widget y para el Worker con la IA simulada.
    - Batería de 45 preguntas en el repositorio y un script de medición sin dependencias para producción (R-127).
- **Fases**: base → US1 → **despliegue intermedio** → US2 → cierre con despliegue y recorrido en producción en `demoproduccion` (R-129).

## Technical Context

**Language/Version**: PHP 8.3+ y TypeScript (React 19; Worker en el runtime de Cloudflare Workers)

**Primary Dependencies**:

- **Aplicación**: las de la 001 a la 006 (Laravel 13.37, Fortify, Inertia v3 + React 19 con SSR, Wayfinder, Tailwind v4 + shadcn/ui, Pest v4, Larastan nivel 7, Pint, Vite+). **Ninguna nueva.**
- **Worker**: ninguna en ejecución; sin `package.json`. Se despliega con `npx wrangler@<versión fijada>` en el job «workers» del CI. La versión fijada sube de 4.20.0 a una ≥ 4.36.0, porque el binding de Rate Limiting la exige (R-125).

**Storage**:

- MySQL 8.4 (Primary-Replica; pruebas en `municas_test`), con una tabla nueva, `avisos_enviados` ([data-model.md](./data-model.md)).
- Redis para colas y caché: el contexto del asistente se guarda 300 s y reutiliza las cachés del catálogo.
- Caché del borde de Cloudflare para la lectura del contexto desde el Worker.
- Sin D1, KV ni R2 nuevos.

**Testing**:

- Pest v4 sobre MySQL: avisos con `Notification::fake()`, idempotencia, contenido sin datos personales, falla de envío, contexto público y prop del portal. Aislamiento con el dataset `modelos_con_tenant`.
- Vitest de la raíz (`vite-plus/test`): `lib/asistente.ts`, el botón y el Worker con `env.AI` y los límites simulados, más la batería.
- Manual: accesibilidad del panel, latencia y calidad de las respuestas en producción con `medir.mjs`.

**Target Platform**:

- El VPS de la 003 (Nginx, PHP-FPM 8.3, MySQL 8.4, Redis, Supervisor con las colas `default`, `verificacion` y `constancias`, SSR) detrás de Cloudflare.
- Cloudflare Workers (plan gratuito) con Workers AI.
- Navegador móvil con conexión lenta.

**Project Type**: aplicación web monolítica (Laravel + Inertia/React) más un Worker de borde independiente.

**Performance Goals**:

- Las acciones de negocio no cambian de tiempo de respuesta por los avisos (SC-003): una línea de despacho, sin E/S de correo en la petición.
- Reparto de una publicación de 1 000 postulaciones encolado en menos de 30 s.
- Asistente: p95 < 5 s en la batería (SC-004).
- El widget cerrado suma menos de 5 KB a la carga de la página (SC-008).

**Constraints**:

- Correos sin datos personales más allá del hito, la municipalidad, la convocatoria, el puesto y los códigos (Ley 29733).
- Exactamente una vez por postulación y hecho, garantizado por la BD.
- Jobs y notificaciones con `ShouldDispatchAfterCommit`, `ConTenant` y solo IDs (Regla 5).
- Sin variables nuevas de correo.
- Asistente: sin guardar conversaciones; contexto solo de lo que ya muestra el portal; SSR intacto; WCAG 2.1 AA.
- Plan gratuito de Workers y Workers AI.
- Migraciones aditivas.
- **Desplegado antes del 15 de diciembre de 2026**; la US1 debe poder desplegarse sola.

**Scale/Scope**:

- 2 historias (P1 y P2), 1 tabla, 4 notificaciones, 2 jobs, 1 servicio de registro, 1 listener, 1 punto de consulta y su servicio.
- 1 Worker con unos 6 módulos y la batería, 1 widget con 2 componentes y su lógica.
- Cambios de una línea en 5 acciones, en `PortalController` y en 3 páginas del portal.

## Constitution Check

_GATE: debe pasar antes de la Fase 0. Se reevaluó tras el diseño de la Fase 1._

| Principio                         | Estado                           | Evidencia                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| --------------------------------- | -------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| I. Aislamiento multitenant        | ✅                               | `AvisoEnviado` usa `BelongsToTenant` y entra a `modelos_con_tenant`; el `insertOrIgnore` fija `tenant_id` de forma explícita. Las notificaciones y los jobs llevan `tenantId` con `ConTenant`, y el texto se arma dentro del contexto de esa municipalidad: un aviso no puede leer ni nombrar otra (FR-007). No hay rutas nuevas con datos de tenant: el contexto del asistente es público y sale de `CatalogoDeConvocatorias`, el único punto de lectura pública entre municipalidades (ADR-09), sin `sinAislamiento()` nuevo fuera de él |
| II. Fuente única de tiempo        | ✅                               | Ninguna decisión de plazo nueva. `enviado_en` y `created_at` salen de la BD. El estado efectivo del contexto usa `RelojDeBaseDeDatos::ahora()` solo para mostrar, igual que el portal. El widget no muestra horas del dispositivo; las del contexto vienen del servidor en hora de Lima                                                                                                                                                                                                                                                    |
| III. Archivos fuera del servidor  | ✅                               | La feature no maneja archivos. Los correos no adjuntan PDF: enlazan a pantallas con sesión                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| IV. Integridad en BD              | ✅                               | `UNIQUE (postulacion_id, tipo, referencia)` es la garantía de «exactamente una vez». FK `restrictOnDelete` a `municipalidades` y `postulaciones`. Los despachos van dentro de las transacciones existentes y salen después del commit                                                                                                                                                                                                                                                                                                      |
| V. Monolito y simplicidad         | ✅ (1 desviación justificada)    | Sin dependencias nuevas en la aplicación ni en el Worker. El correo sigue detrás del canal `mail` de Laravel (puerto ya usado). El Worker es un componente de borde fuera del monolito, pedido por el usuario (Complexity Tracking)                                                                                                                                                                                                                                                                                                        |
| VI. Pruebas primero               | ✅ (2 desviaciones justificadas) | Matriz en [contracts/avisos.md](./contracts/avisos.md) y [contracts/asistente.md](./contracts/asistente.md): Pest sobre MySQL para todo lo de Laravel y Vitest para el widget y el Worker (los requisitos del Worker no pueden ser Pest: Complexity Tracking). La accesibilidad del panel y la calidad del modelo se revisan a mano (Complexity Tracking, como en la 001 a la 006)                                                                                                                                                         |
| VII. Seguridad y datos personales | ✅                               | Minimización en los correos (R-121) con pruebas que buscan DNI, puntajes y observaciones en el HTML renderizado. `avisos_enviados` no guarda correo ni contenido. El asistente: el contexto sin datos personales, el filtro previo que rechaza preguntas sobre personas y borra DNI, correos y teléfonos antes de la IA, sin registro de conversaciones (`observability` apagada), un modelo con retención cero de datos según Cloudflare, límites por IP y `noindex` en el contexto                                                       |
| VIII. Accesibilidad y uso real    | ✅                               | Panel con `Sheet` de Radix (foco atrapado, Escape, devolución del foco), `role="log"` con `aria-live`, etiquetas y errores anunciados, tokens de `docs/design.md`, mobile-first y carga diferida para conexiones lentas. Fechas del servidor en hora de Lima                                                                                                                                                                                                                                                                               |
| IX. Trazabilidad SDD              | ✅                               | `tasks.md` (siguiente paso) referenciará FR o R por tarea, con un commit por tarea                                                                                                                                                                                                                                                                                                                                                                                                                                                         |

**Re-evaluación post-diseño**: sin violaciones nuevas. Puntos revisados con cuidado:

1. `insertOrIgnore` y el `UPDATE` de `enviado_en` van por el builder de Eloquent de `AvisoEnviado`, no por `DB::table()` ni SQL crudo. No amplían la lista cerrada de excepciones de la Regla 1 ni tocan la prueba de arquitectura.
2. La ruta del contexto quita los middleware de sesión del grupo `web`. Es de solo lectura, no usa CSRF ni autenticación, y el `throttle` sigue activo con la IP real (proxies de confianza de Cloudflare de la 003).
3. El Worker vive en `workers/`, una carpeta de primer nivel que ya existe en el contrato del CI (job «workers» de la 003). No es una carpeta base nueva de la aplicación.

## Riesgos

- **Plazo (15 de diciembre)**: la US1 se despliega sola. Si la US2 no llega, el widget queda apagado con `MUNICAS_ASISTENTE_URL` vacía y el Worker no se despliega mientras no exista `wrangler.jsonc`.
- **Cuota de Resend (100 correos al día en el plan gratuito)**: el recorrido de prueba usa pocos. Una publicación masiva real los agotaría; queda anotado para producción real.
- **Calidad del modelo**: puede responder de forma imprecisa. Hay cuatro defensas: la temperatura baja, el contexto formateado, los enlaces armados por el Worker y la negativa determinista ante datos personales. Si la batería en producción falla, se cambia `MODELO` a `@cf/zai-org/glm-4.7-flash` sin tocar código (R-124).
- **Límites aproximados**: el binding de Rate Limiting cuenta por ubicación y admite ráfagas. Es suficiente para frenar abuso casual; el tope real es la cuota diaria de neuronas, que al agotarse produce el aviso de «no disponible».
- **Token de Cloudflare**: si `wrangler deploy` exige un permiso no previsto, el job «workers» falla sin afectar el despliegue de la aplicación, que es un job aparte. Se agrega solo el permiso que nombre el error.

## Project Structure

### Documentation (this feature)

```text
specs/007-notificaciones-asistente-virtual/
├── plan.md
├── research.md            # R-118 a R-129
├── data-model.md
├── quickstart.md          # validación local, matriz de pruebas, despliegue y recorrido en producción
├── contracts/
│   ├── avisos.md
│   └── asistente.md
├── checklists/requirements.md
└── tasks.md               # lo genera /speckit-tasks
```

### Source Code (repository root)

```text
app/
├── Enums/TipoAviso.php
├── Http/Controllers/ContextoAsistenteController.php      # invocable, público
├── Http/Controllers/PortalController.php                 # + prop `asistente` en index, municipalidad y show
├── Jobs/{AvisarResultadosPublicados,AvisarConvocatoriaConcluida}.php
├── Listeners/MarcarAvisoEnviado.php
├── Models/AvisoEnviado.php
├── Notifications/
│   ├── AvisoAlPostulante.php                             # base abstracta (shouldSend)
│   └── {PostulacionRecibida,ResultadosPublicados,ReclamoResuelto,ConvocatoriaConcluida}.php
├── Services/{RegistroDeAvisos,ContextoDelAsistente,PreguntasFrecuentesDelAsistente}.php
└── Actions/                                              # una línea de despacho en cada una:
    ├── Postulaciones/ConfirmarPostulacion.php
    ├── Evaluacion/{PublicarEtapa,ConcluirConvocatoria,DeclararDesierta}.php
    └── Reclamos/ResolverReclamo.php
config/municas.php                                        # asistente_url, asistente_cache_segundos,
                                                          # asistente_max_convocatorias; slug `asistente`
database/
├── migrations/2026_12_10_*_create_avisos_enviados_table.php
└── factories/AvisoEnviadoFactory.php
routes/portal.php                                         # GET convocatorias/contexto-asistente
resources/js/
├── components/portal/asistente/{boton-asistente,panel-asistente}.tsx
├── lib/asistente.ts
└── pages/portal/{index,municipalidad,convocatoria}.tsx   # montan <BotonAsistente />
workers/asistente/
├── wrangler.jsonc
├── src/{index,validacion,filtro-personal,contexto,instrucciones,enlaces,tipos}.ts
├── src/*.test.ts
└── pruebas/{bateria.json,medir.mjs}
tsconfig.json                                             # include + workers/asistente/src/**/*.ts
.github/workflows/<ci>.yml                                # wrangler fijado ≥ 4.36.0
tests/
├── Feature/Avisos/                                       # 7 archivos (contracts/avisos.md)
├── Feature/Portal/{ContextoAsistenteTest,AsistenteEnElPortalTest}.php
├── Feature/Auth/TextosEnEspanolTest.php                  # + PreguntasFrecuentesDelAsistente en la lista de tuteo
└── Datasets/ModelosConTenant.php                         # + AvisoEnviado
```

**Structure Decision**: el monolito Laravel existente con las carpetas por tipo de `app/`, sin subcarpetas nuevas salvo `components/portal/asistente/`. El Worker vive en `workers/asistente/`, la carpeta que el job «workers» del CI ya recorre buscando `wrangler.jsonc`. No hay `package.json` del Worker: el CI usa `npx wrangler` y las pruebas corren con el Vitest de la raíz.

### Orden de las fases (R-129)

| Fase | Contenido                                                                                                                                                                                                                             | Desplegable                       |
| ---- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------- |
| 1    | Base: `TipoAviso`, migración, `AvisoEnviado` y su fábrica, dataset, `RegistroDeAvisos`, `AvisoAlPostulante`, `MarcarAvisoEnviado` y prueba de idempotencia                                                                            | —                                 |
| 2    | US1: las cuatro notificaciones, los dos jobs, las cinco líneas de despacho, contenido y falla de envío (P1)                                                                                                                           | **Sí: despliegue intermedio**     |
| 3    | US2-a: `ContextoDelAsistente`, preguntas frecuentes, ruta pública y slug reservado                                                                                                                                                    | Sí (sin efecto visible)           |
| 4    | US2-b: Worker (`wrangler.jsonc`, módulos, pruebas, batería, `medir.mjs`) y wrangler ≥ 4.36 en el CI                                                                                                                                   | Sí (Worker desplegado, sin botón) |
| 5    | US2-c: widget, prop `asistente` y montaje en las tres páginas (P2)                                                                                                                                                                    | Sí (se enciende con la variable)  |
| 6    | Cierre: accesibilidad manual, `composer check` y `npm run check`, pasos del usuario en Cloudflare, despliegue, medición con la batería y recorrido en producción en `demoproduccion`; registro en `checklists/verificacion-manual.md` | Sí                                |

## Complexity Tracking

| Decisión                                                                                                                | Por qué es necesaria                                                                                                                                                                                                                                                                                                                                               | Alternativa más simple rechazada porque                                                                                                                                                               |
| ----------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Worker de Cloudflare fuera del monolito (Principio V)                                                                   | Lo pidió el usuario: atender el asistente en el borde, para que una oleada de preguntas no ocupe PHP-FPM durante el pico de postulaciones, y usar Workers AI dentro del plan gratuito. No tiene estado ni base de datos; solo lee un JSON público en caché                                                                                                         | Un endpoint de Laravel que llame a un proveedor de IA: ocupa PHP-FPM varios segundos por pregunta (justo el recurso escaso del pico) y exige una dependencia o un cliente HTTP con clave de API nueva |
| La ruta del contexto quita los middleware de sesión del grupo `web`                                                     | Sin `Set-Cookie`, la respuesta se puede cachear en el borde y en el Worker, y no crea sesiones para un cliente que es una máquina                                                                                                                                                                                                                                  | Dejarla con sesión: cada consulta del Worker crearía una sesión en Redis y no se cachearía en el borde                                                                                                |
| `<DOMINIO>` escrito en `wrangler.jsonc`                                                                                 | La ruta del Worker se publica desde el repositorio en cada despliegue y no se desincroniza                                                                                                                                                                                                                                                                         | Crear la ruta en el panel: `wrangler deploy` no la conoce y puede dejarla huérfana; la documentación sigue usando `<DOMINIO>`                                                                         |
| Accesibilidad del panel y calidad del modelo por revisión manual (desviación del Principio VI, como en la 001 a la 006) | Son propiedades del DOM en el navegador y de un modelo probabilístico. Lo determinista (validación, filtro personal, enlaces, errores, idempotencia) sí tiene pruebas automáticas                                                                                                                                                                                  | Pest Browser, axe-core o la IA real en el CI: dependencias no aprobadas y costo de neuronas en cada ejecución                                                                                         |
| Requisitos del Worker probados con Vitest (desviación del Principio VI)                                                 | FR-016 a FR-019, FR-022 a FR-025, FR-029 y FR-030 viven en el Worker, que es TypeScript fuera de Laravel: Pest no puede ejecutarlo. Se prueban con el Vitest de la raíz y la IA simulada (validación, filtro de datos personales, guardas, enlaces, errores y la batería), y lo de Laravel que los alimenta (contexto y prop del portal) sí tiene Pest sobre MySQL | Pest con un servidor del Worker levantado (`wrangler dev`): dependencia y proceso extra en el CI, y gastaría neuronas reales                                                                          |
| Límite por IP aproximado y sin tope por hora                                                                            | El binding de Rate Limiting solo admite 10 o 60 s y cuenta por ubicación; la spec se ajustó (FR-023)                                                                                                                                                                                                                                                               | Durable Objects o KV para un límite exacto: excluidos por la pauta y fuera del alcance para el 15 de diciembre                                                                                        |
