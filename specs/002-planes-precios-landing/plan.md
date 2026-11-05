# Implementation Plan: Planes con precio, cambio de plan y landing comercial

**Branch**: `002-planes-precios-landing` | **Date**: 2026-10-31 | **Spec**: [spec.md](./spec.md)

**Input**: Feature specification from `/specs/002-planes-precios-landing/spec.md`

## Summary

Cara comercial de MuniCAS y su base de precios: planes con descripción, recomendado, visibilidad, orden y precios mensual, trimestral y anual en soles con IGV incluido, administrados y auditados por el Súper Admin; plan contratado de cada municipalidad (plan, periodo y precio pactado); landing pública en `/` según `docs/design.md` 1.4.0 y el prototipo v2, con planes leídos de la BD y ahorro calculado; solicitud de demostración con límite de envíos y anti-spam propio, atención, descarte y anonimización a los 12 meses; solicitud de cambio de plan de RRHH aprobada o rechazada por el Súper Admin; resumen del Súper Admin con indicadores agregados; e inicio de sesión rediseñado sin cambiar su comportamiento.

Enfoque técnico: se amplían `planes` y `municipalidades` y se añaden `solicitudes_cambio_plan` (con `BelongsToTenant`, que falla cerrado) y `solicitudes_demo` (dato de plataforma). Las reglas que no pueden fallar quedan en MySQL: un solo recomendado y una sola solicitud pendiente por municipalidad con columnas generadas `UNIQUE`, `CHECK` de precios y de anonimización. Las carreras se resuelven sin bloquear filas: bloqueo optimista por `version` en planes y sentencias condicionales (`WHERE estado = 'pendiente'`, `WHERE estado = 'activa'`) para resolver solicitudes y aplicar el plan. La hora de negocio sale de `RelojDeBaseDeDatos`; la marca anti-spam usa la hora de PHP (`REQUEST_TIME`), igual que la inactividad de sesión de R-19. La anonimización de demos es un comando del scheduler de Laravel. Una sola dependencia nueva, aprobada: `@fontsource/instrument-serif`.

## Technical Context

**Language/Version**: PHP 8.3+, TypeScript (React 19)

**Primary Dependencies**: las de la 001 (Laravel 13, Fortify, Inertia v3 + React 19, Wayfinder, Tailwind v4 + shadcn/ui con Radix ya instalado, Pest v4, Larastan nivel 7, Pint, Vite+). **Una dependencia nueva**: `@fontsource/instrument-serif` (npm), para la fuente de acento autoalojada que pide `docs/design.md`; aprobada por el usuario el 2026-10-31. Sin paquetes de dinero, anti-spam, CAPTCHA, gráficos ni pruebas de navegador.

**Storage**: MySQL 8 (pruebas en `municas_test`); drivers `database` para sesión, caché (limitadores) y colas como en la 001. Sin archivos nuevos.

**Testing**: Pest v4 sobre MySQL con la matriz requisito → prueba de [quickstart.md](./quickstart.md); `vp test` para `moneda.ts`; las pruebas de conservación fijan la antigüedad con la BD (no con `travelTo()`); accesibilidad, diseño y peso de la landing por revisión manual con Lighthouse, teclado y lector de pantalla (R-31).

**Target Platform**: Servidor Linux con PHP-FPM y el scheduler de Laravel (`schedule:run` cada minuto en cron); navegador móvil primero con conexiones lentas.

**Project Type**: Aplicación web monolítica (Laravel + Inertia/React).

**Performance Goals**: landing con contenido útil en < 3 s en 3G y < 500 KB sin contar fuentes (SC-003); nuevo precio visible en la siguiente carga (SC-004: sin caché de la lista de planes); nuevos límites desde la siguiente operación tras aprobar (SC-006). Nada de esta feature está en la ruta del pico de cierre.

**Constraints**: precios en céntimos enteros con IGV incluido, formato «S/ 2,900.00» como el SIAF (en la landing, «S/ 2,900» si los céntimos son 0); anti-spam con trampa y 3 s mínimos (configurable) y 3 envíos por hora por IP y por correo; conservación de demos de 12 meses (configurable); comentario, observación y nota de 1 000 caracteres como máximo; acceso cruzado ⇒ 404 idéntico; auditoría sin datos personales ni texto libre; fechas UTC en BD y `America/Lima` en pantalla; tuteo en lo público y trato neutro en el panel; colores solo como tokens de `resources/css/app.css`; sin SQL crudo nuevo en `app/` (las columnas generadas y los `CHECK` viven en migraciones) y sin `now(` de PHP (vigilado por la prueba de arquitectura de la 001).

**Scale/Scope**: decenas de planes como máximo, cientos de municipalidades, decenas de demos al mes. 6 historias, 2 modelos nuevos y 2 ampliados, ~10 pantallas (landing, login, resumen, planes, demos, cambios de plan, «Mi plan»).

## Constitution Check

_GATE: debe pasar antes de la Fase 0. Se reevaluó tras el diseño de la Fase 1._

| Principio                         | Estado | Evidencia                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| --------------------------------- | ------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| I. Aislamiento multitenant        | ✅     | `SolicitudCambioPlan` usa `BelongsToTenant` (falla cerrado) y entra al dataset `modelos_con_tenant`; su Policy recompara `tenant_id` y el _route model binding_ da 404 al ajeno (FR-032). `CambioPlanResuelto` usa `ConTenant` con `tenantId` explícito. `Plan` y `SolicitudDemo` son datos de plataforma sin tenant, solo para el Súper Admin. La lista cerrada de `sinAislamiento()` solo suma `App\Actions\Demos\RegistrarSolicitudDemo`, que envuelve únicamente la auditoría de `demo.recibida` (R-32); el comando de anonimización ya está en `Console/Commands/*`. «Mi plan» expone a RRHH solo su plan y los visibles, que ya son públicos (R-25). |
| II. Fuente única de tiempo        | ✅     | No decide plazos de postulación. Las fechas de negocio (envío y resolución de solicitudes, recepción y vencimiento de demos, límites del mes del resumen) salen de `RelojDeBaseDeDatos`. La marca anti-spam usa `REQUEST_TIME` de PHP porque no es hora de negocio (como R-19), sin `now(`. Ningún `lockForUpdate()`: las carreras se resuelven con sentencias condicionales y `UNIQUE`; nunca se bloquea una convocatoria.                                                                                                                                                                                                                                |
| III. Expedientes fuera de PHP     | ✅ N/A | Sin PDF ni subidas de archivos.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| IV. Integridad en BD              | ✅     | `UNIQUE` sobre columnas generadas (un recomendado; una pendiente por municipalidad), `CHECK` de precios > 0, de recomendado visible, de observación al rechazar y de anonimización; FK `restrictOnDelete` (un plan referido no se borra). Resolver, aprobar y descartar son transacciones; el correo se despacha después del commit.                                                                                                                                                                                                                                                                                                                       |
| V. Monolito y simplicidad         | ✅     | Una dependencia nueva, justificada y aprobada (`@fontsource/instrument-serif`, ver Complexity Tracking). Puerto nuevo `PostulacionesDelPeriodo` con adaptador por defecto. Anti-spam, límite y formato de soles con lo que ya trae Laravel.                                                                                                                                                                                                                                                                                                                                                                                                                |
| VI. Pruebas primero               | ✅     | Matriz requisito → prueba en [quickstart.md](./quickstart.md). Las pruebas de conservación fijan la hora con la BD. Lo visual y la accesibilidad se revisan a mano, como en la 001 (Complexity Tracking).                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| VII. Seguridad y datos personales | ✅     | Demo: aceptación de la política con fecha y versión, minimización (12 meses, descarte que anonimiza, anonimización manual), sin correo al solicitante, auditoría sin datos personales ni texto libre, límite de envíos y anti-spam sin terceros. El resumen solo muestra agregados (FR-035).                                                                                                                                                                                                                                                                                                                                                               |
| VIII. Accesibilidad               | ✅     | Landing, login y pantallas del panel según `docs/design.md` 1.4.0; colores nuevos de la landing como variables CSS; controles de Radix ya instalados con estado anunciado; 44 px; revisión a 390, 768 y 1024 px.                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| IX. Trazabilidad SDD              | ✅     | `tasks.md` (siguiente paso) referenciará FR-xxx por tarea, un commit por tarea.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |

**Re-evaluación post-diseño**: sin violaciones. Dos puntos revisados con cuidado: (1) la aprobación de un cambio de plan escribe en `municipalidades` desde el contexto global del Súper Admin con una sentencia condicional sobre el Primary, sin SQL crudo ni bloqueos; (2) la relajación de la regla de la 001 «RRHH no lee el catálogo global» se limita a planes visibles y al plan propio, y la prueba existente se ajusta para seguir prohibiendo `/admin/planes` y los planes ocultos.

## Project Structure

### Documentation (this feature)

```text
specs/002-planes-precios-landing/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
│   ├── rutas-http.md
│   └── puertos-y-notificaciones.md
├── checklists/requirements.md
└── tasks.md             # lo genera /speckit-tasks
```

### Source Code (repository root)

```text
app/
├── Actions/
│   ├── Planes/                        # GuardarPlan, EliminarPlan
│   ├── Municipalidades/               # + AsignarPlan; RegistrarMunicipalidad usa periodo
│   ├── CambiosDePlan/                 # SolicitarCambioPlan, RetirarCambioPlan, ResolverCambioPlan
│   └── Demos/                         # RegistrarSolicitudDemo, AtenderSolicitudDemo,
│                                      # DescartarSolicitudDemo, AnonimizarSolicitudDemo
├── Console/Commands/AnonimizarDemos.php   # municas:anonimizar-demos
├── Contracts/PostulacionesDelPeriodo.php
├── Enums/                             # + PeriodoContratado, EstadoSolicitudCambioPlan,
│                                      #   EstadoSolicitudDemo
├── Http/
│   ├── Controllers/
│   │   ├── LandingController.php      # GET /
│   │   ├── SolicitudDemoController.php    # POST /demo
│   │   ├── Admin/                     # + ResumenController, CambioPlanController,
│   │   │                              #   SolicitudDemoController; PlanController ampliado
│   │   └── Rrhh/MiPlanController.php  # Mi plan + solicitudes
│   ├── Middleware/InicioSegunRol.php  # generaliza PostulanteAlPerfil
│   └── Requests/                      # SolicitarDemoRequest; Admin/GuardarPlanRequest (ampliado),
│                                      # Admin/ResolverCambioPlanRequest, Admin/AtenderDemoRequest;
│                                      # Rrhh/SolicitarCambioPlanRequest
├── Models/                            # + SolicitudCambioPlan, SolicitudDemo; Plan y Municipalidad ampliados
├── Notifications/CambioPlanResuelto.php
├── Policies/                          # + SolicitudCambioPlanPolicy, SolicitudDemoPolicy; PlanPolicy (delete)
├── Providers/AppServiceProvider.php   # limitador `demo`; enlace del puerto PostulacionesDelPeriodo
└── Services/                          # + CatalogoDePlanes, FormatoDeSoles, ResumenDePlataforma;
                                       #   MetricasDeUso (limitesSuperados); SinPostulaciones (nuevo puerto)

config/municas.php                     # precios_referenciales, demo_*, correo_contacto, versión de la política, slug `demo`
database/migrations/                   # ampliar planes y municipalidades (con datos), solicitudes_cambio_plan, solicitudes_demo
database/seeders/PlanSeeder.php        # precios, descripciones, orden, recomendado
routes/{web.php,admin.php,rrhh.php,console.php}   # console.php: Schedule del comando
resources/css/app.css                  # tokens de color de la landing (la fuente la trae fontsource)
resources/js/
├── lib/moneda.ts (+ moneda.test.ts)
├── layouts/auth/auth-dos-columnas-layout.tsx
├── components/landing/                # barra, titular, franja de normas, vistas de ejemplo,
│                                      # selector de periodo, tarjeta de plan, preguntas, formulario de demo
└── pages/
    ├── landing.tsx                    # reemplaza welcome.tsx
    ├── auth/login.tsx                 # rediseño (FR-037)
    ├── admin/inicio.tsx               # resumen
    ├── admin/planes/{index,create,edit}.tsx   # ampliadas
    ├── admin/cambios-plan/index.tsx
    ├── admin/demos/index.tsx
    ├── rrhh/plan/show.tsx             # Mi plan
    └── legal/politica-privacidad.tsx  # + datos de la demo, plazo y correo de contacto
tests/
├── Feature/{Planes,Landing,Demos,CambiosDePlan,Resumen}/
├── Feature/{Municipalidades,Aislamiento,Auditoria,Auth}/   # se amplían (seeder, dataset, sin datos personales, login)
├── Unit/FormatoDeSolesTest.php
└── Arch/                              # sin listas nuevas; SlugsReservados incluye `demo`
```

**Structure Decision**: Monolito Laravel existente con la estructura de la 001: carpetas por tipo dentro de `app/` (subcarpetas nuevas solo bajo `Actions/`), rutas por rol en sus archivos y componentes de la landing agrupados en `resources/js/components/landing/`. No se crean carpetas base nuevas en `app/`; la única carpeta base nueva es `tests/Migraciones` (pruebas con `DatabaseMigrations`), aprobada por el usuario en T218.

## Complexity Tracking

| Decisión                                                                                                                                                                                       | Por qué es necesaria                                                                                                                                                                                                                        | Alternativa más simple rechazada porque                                                                                                                                                                  |
| ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Dependencia nueva `@fontsource/instrument-serif` (Principio V)                                                                                                                                 | `docs/design.md` 1.4.0 pide Instrument Serif cursiva como acento de la landing y exige fuentes autoalojadas, sin CDN. Se importa solo `400-italic.css` desde las páginas públicas, para no cargarla en el panel. Aprobada por el usuario    | Copiar a mano el `.woff2` a `resources/fonts` como Public Sans: funciona, pero pierde la licencia y las actualizaciones del paquete; cargarla desde Google Fonts contradice el diseño y añade un tercero |
| Columnas generadas con `UNIQUE` (`recomendado_unico`, `pendiente_por_tenant`) en lugar de validar solo en PHP                                                                                  | Principio IV: «uno como máximo» debe resistir peticiones simultáneas; MySQL no tiene índices parciales y la columna generada es su equivalente                                                                                              | Validar en la acción con `lockForUpdate()`: más bloqueos y una carrera si alguien olvida el bloqueo                                                                                                      |
| Marca anti-spam con hora de PHP (`REQUEST_TIME`)                                                                                                                                               | No es hora de negocio: solo mide segundos entre cargar y enviar un formulario; leer la BD en cada carga de la landing pública la haría más lenta. Mismo criterio que R-19 de la 001, sin usar `now(`, que la prueba de arquitectura prohíbe | `RelojDeBaseDeDatos` en la landing: una consulta extra en cada visita sin beneficio para una medida de 3 s                                                                                               |
| Accesibilidad, diseño, peso y desplazamiento de la landing verificados por **revisión manual** con Lighthouse, teclado y lector de pantalla (desviación del Principio VI, igual que en la 001) | Son comportamientos del DOM renderizado en el navegador; Pest ve la respuesta de Inertia pero no el contraste, el foco ni los anuncios. Automatizarlos exige Pest Browser con Playwright o axe-core, dependencias que el usuario no aprobó  | Pest Browser o axe-core ahora: dependencias e infraestructura de navegador en CI no aprobadas; se reevaluará con la feature de postulaciones                                                             |
| Se elimina `welcome.tsx` y `/` deja de ser `Route::inertia`                                                                                                                                    | FR-011: la landing reemplaza la portada actual y necesita props del servidor (planes, marca anti-spam, destino de «Ir a mi panel»)                                                                                                          | Mantener `welcome` y enlazar a otra ruta: la spec pide la landing en `/`                                                                                                                                 |
