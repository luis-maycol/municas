# Implementation Plan: Evaluación, resultados y reclamos

**Branch**: `006-evaluacion-resultados-reclamos` | **Date**: 2026-12-07 | **Spec**: [spec.md](./spec.md)

**Input**: Feature specification from `/specs/006-evaluacion-resultados-reclamos/spec.md`

## Summary

La 006 cubre el tramo que va desde el cierre de la postulación hasta el resultado final:

1. **Evaluación curricular**: el comité vigente marca «cumple» o «no cumple» por requisito sobre la versión congelada de cada postulación, con observación obligatoria si no cumple, y decide las bonificaciones. La postulación queda apta o no apta, y el apto recibe el máximo de la etapa.
2. **Entrevista**: el comité registra cuatro criterios para los aptos.
3. **Resultados finales**: el sistema calcula el puntaje total, las bonificaciones de ley (15 % y 10 % sobre el total), el desempate, el orden de mérito, los ganadores y los accesitarios.
4. **Actas y publicación**: cada etapa se publica con su acta en PDF y el escaneo firmado a mano. Los resultados aparecen en una página pública con `noindex` y en «Mis postulaciones».
5. **Reclamos**: el postulante reclama en un plazo que decide la hora de la BD. El comité resuelve y, si el reclamo es fundado, corrige y se vuelve a publicar; el plazo nuevo es solo para los afectados.
6. **Cierre**: RRHH concluye la convocatoria (finalizada o desierta).

Enfoque técnico (reutilizar al máximo la 004 y la 005, sin dependencias nuevas):

- **Cálculo puro** (`CalculadoraDeResultados`): sin BD, reloj ni configuración, en centésimas enteras con un solo redondeo, y con pruebas unitarias de casos hechos a mano (R-102, SC-003).
- **Concurrencia**:
    - Una fila por convocatoria en `procesos_seleccion` actúa de candado (`lockForUpdate()`) para toda escritura de la feature. Nunca se bloquea la convocatoria (Regla 2).
    - Bloqueo optimista con `evaluaciones.version` (FR-039, R-100).
- **Ventanas de cada etapa** con `RelojDeBaseDeDatos::expresionAhora()` dentro de las consultas (R-101).
- **Vigencia del acta por contenido**: la huella SHA-256 de la instantánea canónica de la etapa (`HuellaDeExpediente::canonica`, ya existente) debe coincidir con la del acta para publicar (R-103).
- **Actas en PDF** con el mismo dompdf y las mismas opciones de la constancia, extraídas a `RenderizadorDePdf`. Se generan en la cola `constancias` y se guardan en R2 (R-104).
- **Escaneo firmado**: es un `DocumentoConvocatoria` de tipo nuevo, `acta_firmada`, con la subida prefirmada y la verificación en cola de la 004 sin cambios de flujo. Nunca es descargable en público (R-105).
- **Publicaciones congeladas** (`publicaciones` y `resultados_publicados`): la página pública, «Mis postulaciones» y los reclamos leen la misma foto. `puede_reclamar` sale de comparar con la publicación anterior (R-106).
- **Reclamos** con `INSERT ... SELECT ... WHERE CURRENT_TIMESTAMP(6)` en `READ COMMITTED`, idempotentes por `UNIQUE` (R-108), como el envío de la 005. `RegistrarReclamo` ya es la excepción prevista en la Regla 1.
- **Página pública** sin sesión con `noindex` doble (meta y `X-Robots-Tag`), `no-store` y sin caché compartida de datos personales (R-107).
- **Fases**: base → US1 → US2 → US3 → US4 (el flujo P1 cierra de punta a punta) → US5 (**punto de despliegue**, decisión del 2026-12-07) → US6 (opcional) → cierre (R-117).

## Technical Context

**Language/Version**: PHP 8.3+, TypeScript (React 19)

**Primary Dependencies**: las de la 001 a la 005 (Laravel 13, Fortify, Inertia v3 + React 19 con SSR, Wayfinder, Tailwind v4 + shadcn/ui, Pest v4, Larastan nivel 7, Pint, Vite+, `league/flysystem-aws-s3-v3`, `barryvdh/laravel-dompdf`, `bacon/bacon-qr-code`). **Ninguna nueva.**

**Storage**:

- MySQL 8 (Primary-Replica; pruebas en `municas_test`), con 7 tablas nuevas ([data-model.md](./data-model.md)) y dos casos nuevos en enums existentes (`TipoDocumento::ActaFirmada`, `TipoComunicado::Desierta`).
- Bucket privado `municas-archivos` de R2 para el PDF del acta y el escaneo, con la ruta de la Regla 4 (local en desarrollo, `Storage::fake` en pruebas).
- Redis solo para colas y sesiones. No se cachea ningún resultado con datos personales (R-93, R-107); la única caché tocada es la invalidación del catálogo del portal de la 004.

**Testing**:

- Pest v4 sobre MySQL con la matriz de [quickstart.md](./quickstart.md).
- Prueba unitaria de la calculadora con casos hechos a mano.
- Pruebas de plazo y de ventana con la hora relativa a `SELECT CURRENT_TIMESTAMP(6)`.
- Aislamiento con el dataset `modelos_con_tenant` ampliado y prueba de arquitectura ampliada.
- Una prueba de punta a punta de las historias P1.
- Revisión manual de la accesibilidad y del aspecto del acta.

**Target Platform**: el VPS de la 003 (Nginx, PHP-FPM 8.3, MySQL 8.4, Redis, Supervisor con las colas `verificacion`, `constancias` y `default`, scheduler, SSR) detrás de Cloudflare; navegador móvil con conexión lenta.

**Project Type**: aplicación web monolítica (Laravel + Inertia/React).

**Performance Goals**:

- Evaluar una postulación de 8 requisitos en menos de 5 minutos (SC-001), sin recargas entre requisitos.
- Página pública de resultados: p95 < 1 s con 500 visitantes simultáneos (SC-008).
- Acta de hasta 1 000 filas generada en cola en menos de 1 minuto.
- Publicación (instantánea e inserción de filas) en menos de 5 s para 1 000 postulaciones.

**Constraints**:

- El plazo de los reclamos solo sale de `CURRENT_TIMESTAMP(6)` en la sentencia que los registra, con [inicio, fin). Las ventanas de evaluación y publicación usan la hora de la BD dentro de la consulta. Nunca `now()` ni `lockForUpdate()` sobre convocatorias (Regla 2).
- El escaneo nunca pasa por PHP (Regla 4); el PDF del acta lo genera el sistema en un job, como la constancia (Complexity Tracking).
- Jobs con `ShouldDispatchAfterCommit`, `ConTenant` y solo IDs (Regla 5).
- Acceso cruzado ⇒ 404; rol insuficiente o evaluador fuera del comité ⇒ 403.
- Los resultados publicados son inmutables: lo que se ve es lo que se firmó.
- Sin datos personales en la auditoría (solo el código de la postulación), en cachés compartidas ni en el almacenamiento del navegador.
- Fechas en UTC en la BD y en `America/Lima` en pantalla, en el acta y en los mensajes de plazo.
- Migraciones aditivas y compatibles con la versión anterior.
- **Desplegado a más tardar el 10 de diciembre de 2026**; las fases P1 deben poder desplegarse solas.

**Scale/Scope**:

- Cientos de municipalidades, unas 10 convocatorias por año cada una, de decenas a algunos miles de postulaciones por convocatoria y un comité de 3 o 4 personas.
- 6 historias (4 P1, 1 P2 y 1 P3 opcional), 7 tablas nuevas y unas 9 pantallas: panel de evaluación, lista y ficha curricular, entrevista, finales, reclamos del comité, resultados del postulante, página pública y cambios en «Mis postulaciones» y en el detalle del portal.

## Constitution Check

_GATE: debe pasar antes de la Fase 0. Se reevaluó tras el diseño de la Fase 1._

| Principio                         | Estado                       | Evidencia                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             |
| --------------------------------- | ---------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| I. Aislamiento multitenant        | ✅                           | Los 7 modelos nuevos usan `BelongsToTenant` y entran a `modelos_con_tenant`. `EvaluacionPolicy` y `ReclamoPolicy` vuelven a comparar `tenant_id`. Las rutas de selección usan `scopeBindings` (un ID ajeno ⇒ 404). La página pública y los resultados del postulante resuelven el tenant por el identificador (`municipalidad`), sin `sinAislamiento()` nuevo. «Mis postulaciones» sigue en `PostulacionesDelPostulante` (ADR-10). `RegistrarReclamo` filtra `tenant_id` de forma explícita en su SQL |
| II. Fuente única de tiempo        | ✅                           | Reclamos: `INSERT ... SELECT` con `CURRENT_TIMESTAMP(6)` y [inicio, fin) (R-108). Ventanas de evaluación, publicación y conclusión con `expresionAhora()` dentro de la consulta (R-101). `publicada_en`, `generada_en` y `resuelto_en` salen de la BD. El candado es sobre `procesos_seleccion`, nunca sobre la convocatoria. Las pruebas fijan la hora respecto de la BD                                                                                                                             |
| III. Archivos fuera del servidor  | ✅ (1 excepción justificada) | El escaneo se sube con URL prefirmada directo a R2 y se verifica en `VerificarDocumento`; MySQL guarda clave, tamaño y SHA-256 (R-105). El PDF del acta lo genera el sistema en un job y lo guarda en R2, como la constancia (Complexity Tracking)                                                                                                                                                                                                                                                    |
| IV. Integridad en BD              | ✅                           | `UNIQUE (postulacion_id)` en evaluaciones; `UNIQUE (evaluacion_id, requisito_id)`; `UNIQUE (publicacion_id, postulacion_id)` en resultados y en reclamos (un reclamo por publicación); `UNIQUE (convocatoria_id, etapa, numero)` en actas y publicaciones; `CHECK` de observación obligatoria, de entrevista coherente, de plazo y de resolución; FK `restrictOnDelete`. Cada acción es una transacción y los jobs se despachan después del commit                                                    |
| V. Monolito y simplicidad         | ✅                           | Sin dependencias nuevas. Se reutilizan la subida y la verificación de documentos, dompdf (extraído a `RenderizadorDePdf`), `HuellaDeExpediente`, `Auditor`, `RelojDeBaseDeDatos`, `enLecturaConfirmada`, la cola `constancias` y `CronogramaDeLima`. Sin Firma Perú ni correo (007)                                                                                                                                                                                                                   |
| VI. Pruebas primero               | ✅                           | Matriz requisito → prueba en [quickstart.md](./quickstart.md); la calculadora con casos hechos a mano; las pruebas de plazo relativas a la BD; la prueba de punta a punta de las P1. La accesibilidad y el aspecto del acta se revisan a mano (Complexity Tracking, como en la 001 a la 005)                                                                                                                                                                                                          |
| VII. Seguridad y datos personales | ✅                           | DNI parcialmente oculto en la página pública y en el acta. Los nombres se publican por decisión del usuario (Q2), con `noindex` y `X-Robots-Tag`, `no-store` y sin caché compartida. Las observaciones solo las ve el dueño. Los escaneos nunca son públicos. Se audita cada cambio de puntaje y de marca, con su autor (requisito explícito del principio). La auditoría lleva solo el código. La retención se extiende a los resultados y reclamos (R-114)                                          |
| VIII. Accesibilidad y uso real    | ✅                           | Pantallas mobile-first con tokens de `docs/design.md` y shadcn/ui, errores anunciados, foco visible y tuteo con el postulante. Plazos en hora de Lima con «hasta las HH:MM:59» y `hora_servidor`, nunca el reloj del dispositivo (R-116)                                                                                                                                                                                                                                                              |
| IX. Trazabilidad SDD              | ✅                           | `tasks.md` (siguiente paso) referenciará FR o R por tarea, con un commit por tarea                                                                                                                                                                                                                                                                                                                                                                                                                    |

**Re-evaluación post-diseño**: sin violaciones nuevas. Puntos revisados con cuidado:

1. `RegistrarReclamo` es la única clase nueva con SQL crudo y `CURRENT_TIMESTAMP`, ya prevista en la Regla 1 de `AGENTS.md`. Se agrega a la lista cerrada de la prueba de arquitectura.
2. `lockForUpdate()` se usa solo sobre `procesos_seleccion`, una tabla de la propia feature. La Regla 2 lo prohíbe sobre la convocatoria, y esta fila existe precisamente para no tocarla.
3. `PostulacionPolicy::esDelComite()` (005) solo reconoce evaluadores. La 006 no la cambia: `EvaluacionPolicy` reconoce a todo miembro vigente, incluido un RRHH (R-112).

## Riesgos

- **Plazo del 10 de diciembre**: el trabajo es grande para tres días. La mitigación es el corte de R-117: si la US5 no llega, se despliega con las fases hasta la US4, sin la interfaz de reclamos. En ese caso, durante el plazo de la curricular, los reclamos se presentarían por mesa de partes, fuera del sistema, y el comité no podría corregir una evaluación ya publicada (FR-003). Es aceptable para la presentación del 15, pero no para producción real.
- **Acta de muchas páginas en dompdf**: con miles de filas, dompdf consume memoria (las tablas grandes son su punto débil). Como medida, el acta pagina por puesto y el job corre con el `memory_limit` de la cola. Si una prueba con 1 000 filas supera 256 MB, se parte el acta por puesto (un PDF por puesto), sin dependencia nueva.
- **Nombres en una página pública**: el `noindex` lo respetan los buscadores, pero no impide que alguien copie la página. Es la decisión del usuario (Q2), coherente con la práctica de las publicaciones CAS.
- **Empates persistentes**: si el comité no los resuelve, el acta de finales no se genera. La pantalla de finales debe señalarlos de forma visible para no trabar la publicación el día previsto.

## Project Structure

### Documentation (this feature)

```text
specs/006-evaluacion-resultados-reclamos/
├── plan.md
├── research.md            # R-99 a R-117
├── data-model.md
├── quickstart.md          # validación manual, matriz de pruebas y despliegue
├── contracts/
│   ├── rutas-http.md
│   └── servicios-y-trabajos.md
├── checklists/requirements.md
└── tasks.md               # lo genera /speckit-tasks
```

### Source Code (repository root)

```text
app/
├── Actions/
│   ├── Evaluacion/                    # GuardaDeEvaluacion, GuardarEvaluacionCurricular, GuardarEntrevista,
│   │                                  # FijarDesempate, GenerarActa, ConfirmarEscaneoDeActa, PublicarEtapa,
│   │                                  # ConcluirConvocatoria, DeclararDesierta
│   └── Reclamos/                      # RegistrarReclamo (SQL crudo, Regla 1), ResolverReclamo
├── Console/Commands/SuprimirPostulaciones.php   # ampliado (R-114)
├── Enums/                             # EtapaDeResultados, EstadoCurricular, EstadoEntrevista,
│                                      # CriterioEntrevista, CondicionFinal, EstadoReclamo;
│                                      # TipoDocumento y TipoComunicado ampliados
├── Http/
│   ├── Controllers/
│   │   ├── Seleccion/                 # EvaluacionController, CurricularController, EntrevistaController,
│   │   │                              # FinalesController, ActaController, EscaneoController,
│   │   │                              # PublicacionController, ReclamoController, ConclusionController
│   │   ├── Postulacion/ResultadoController.php  # resultados del postulante y reclamo
│   │   └── ResultadosPublicosController.php     # página pública
│   ├── Middleware/SinIndexar.php      # alias sin.indexar
│   └── Requests/{Evaluacion,Reclamos}/
├── Jobs/GenerarActa.php               # VerificarDocumento: máximo según el tipo
├── Models/                            # ProcesoSeleccion, Evaluacion, MarcaRequisito, Acta, Publicacion,
│                                      # ResultadoPublicado, Reclamo
├── Policies/                          # EvaluacionPolicy, ReclamoPolicy
└── Services/                          # CalculadoraDeResultados (+ objetos de valor), ResultadosDeEtapa,
                                       # RenderizadorDePdf, GeneradorDeActa; GeneradorDeConstancia,
                                       # PostulacionesDelPostulante y CatalogoDeConvocatorias ampliados

bootstrap/app.php                      # alias sin.indexar
config/municas.php                     # acta_max_bytes, horas por defecto del plazo, resultados_por_pagina
database/
├── migrations/2026_12_07_*            # 7 tablas
└── factories/                         # Evaluacion, MarcaRequisito, ProcesoSeleccion, Acta, Publicacion,
                                       # ResultadoPublicado, Reclamo (con estados)
routes/{seleccion.php,postulacion.php,portal.php}
resources/
├── views/pdf/acta.blade.php
└── js/
    ├── components/evaluacion/         # tarjeta de requisito, criterios, avance por etapa, plazo de reclamos
    └── pages/
        ├── seleccion/evaluacion/{index,curricular,postulacion,entrevista,finales}.tsx
        ├── seleccion/reclamos/index.tsx
        ├── postulacion/resultados.tsx
        └── portal/resultados.tsx
tests/
├── Unit/CalculadoraDeResultadosTest.php
├── Feature/{Evaluacion,Reclamos}/
├── Feature/Portal/ResultadosPublicosTest.php
├── Feature/Postulaciones/ResultadosTest.php
├── Feature/Console/SuprimirPostulacionesTest.php   # ampliado
├── Datasets/ModelosConTenant.php      # 7 modelos más
├── Arch/AislamientoTest.php           # RegistrarReclamo en la lista de SQL crudo
└── carga/resultados.js                # k6: SC-008
```

**Structure Decision**: el monolito Laravel existente con la estructura de las features anteriores: carpetas por tipo dentro de `app/`, con subcarpetas nuevas solo bajo `Actions/Evaluacion`, `Actions/Reclamos` y las de FormRequests. Los controladores van en `Http/Controllers/Seleccion` y `Http/Controllers/Postulacion`, que ya existen, y las rutas en los archivos por área que ya existen (`seleccion.php`, `postulacion.php`, `portal.php`). No hay carpetas nuevas fuera de `app/`: la plantilla del acta va en `resources/views/pdf/`, aprobada en la 005.

### Orden de las fases (R-117)

| Fase | Contenido                                                                                                                                                                                                      | Desplegable                                  |
| ---- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------- |
| 1    | Base: migraciones, enums, modelos, fábricas, dataset, `ProcesoSeleccion`/`GuardaDeEvaluacion`, `EvaluacionPolicy`, `CalculadoraDeResultados` y sus pruebas unitarias, `ResultadosDeEtapa`, `RenderizadorDePdf` | —                                            |
| 2    | US1: evaluación curricular (P1)                                                                                                                                                                                | —                                            |
| 3    | US2: actas, escaneo, publicación, página pública y resultados del postulante (P1)                                                                                                                              | —                                            |
| 4    | US3: entrevista (P1)                                                                                                                                                                                           | —                                            |
| 5    | US4: finales, desempate, conclusión y desierta; prueba de punta a punta (P1)                                                                                                                                   | —                                            |
| 6    | US5: reclamos, corrección y nueva publicación (P2)                                                                                                                                                             | **Sí: corte mínimo para el 10 de diciembre** |
| 7    | US6: publicación separada de la entrevista (P3, **opcional**)                                                                                                                                                  | Sí, si se hace (opcional)                    |
| 8    | Cierre: accesibilidad, k6, quickstart y despliegue                                                                                                                                                             | Sí                                           |

## Complexity Tracking

| Decisión                                                                                                    | Por qué es necesaria                                                                                                                                                                                                                | Alternativa más simple rechazada porque                                                                                                                          |
| ----------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| SQL crudo en `RegistrarReclamo` (Regla 1)                                                                   | La Regla 2 y el Principio II exigen decidir el plazo de los reclamos en la sentencia que los registra (`INSERT ... SELECT ... WHERE CURRENT_TIMESTAMP(6)`). Ya está previsto en `AGENTS.md` y filtra `tenant_id` de forma explícita | Leer la hora y luego insertar: entre ambas sentencias puede vencer el plazo                                                                                      |
| `READ COMMITTED` en `RegistrarReclamo`                                                                      | Igual que el envío de la 005: con `REPEATABLE READ`, el `INSERT ... SELECT` pone candados compartidos en `publicaciones` y `resultados_publicados`                                                                                  | `REPEATABLE READ` por defecto (candados que harían esperar a otras escrituras en el último minuto del plazo)                                                     |
| Tabla `procesos_seleccion` como candado (`lockForUpdate()`)                                                 | La publicación debe ver exactamente lo que el acta firmó, sin una marca a medio guardar (R-100). La Regla 2 prohíbe bloquear la convocatoria                                                                                        | Bloquear la convocatoria (prohibido y bloquearía el portal); confiar solo en la huella (carrera entre calcularla y guardar)                                      |
| El PDF del acta pasa por PHP (Principio III, Regla 4)                                                       | Lo genera el propio sistema en un job de la cola `constancias`, no lo sube un usuario; se guarda en R2, nunca en MySQL ni en disco, y se descarga por redirección, como la constancia de la 005                                     | Generarlo en el navegador (sin garantía de que coincida con la instantánea); generarlo en cada descarga (no sería inmutable y ocuparía PHP-FPM)                  |
| Nombres de los postulantes en una página pública (Principio VII)                                            | Decisión del usuario en la clarificación (Q2), según la práctica de las publicaciones CAS. El DNI va parcialmente oculto, como exige el principio                                                                                   | Solo el código o el DNI parcial (opciones A y C de la clarificación, descartadas por el usuario). Mitigación: `noindex` doble, `no-store` y sin caché compartida |
| Vencimiento de las URL temporales con `REQUEST_TIME` de PHP                                                 | El mismo criterio que la 004 y la 005 (R-67): no es hora de negocio y evita una consulta a la BD por descarga                                                                                                                       | `RelojDeBaseDeDatos::ahora()`: una consulta extra sin beneficio                                                                                                  |
| Accesibilidad y aspecto del acta por revisión manual (desviación del Principio VI, como en la 001 a la 005) | Son propiedades del DOM y del PDF renderizado; Pest ve la respuesta de Inertia y los bytes, no el contraste ni los anuncios                                                                                                         | Pest Browser con Playwright o axe-core: dependencias no aprobadas                                                                                                |
