# Implementation Plan: Postulación y expediente del postulante

**Branch**: `005-postulacion-expediente` | **Date**: 2026-11-30 | **Spec**: [spec.md](./spec.md)

**Input**: Feature specification from `/specs/005-postulacion-expediente/spec.md`

## Summary

La 005 cubre el tramo que va desde que un postulante con correo verificado abre una convocatoria «En postulación» hasta que su expediente queda fijo al cierre y visible para RRHH y el comité. El postulante avanza por un asistente (Puesto → Datos → Declaraciones → Expediente → Revisión → Confirmación). En el camino arma una ficha por requisito del puesto, apoyada en su perfil de la 001, sube sus sustentos en PDF directo a R2, declara las bonificaciones de ley y acepta las declaraciones juradas y el consentimiento de datos. Al enviar recibe una constancia con código único, huella y sello verificables. Hasta el cierre puede corregir, cambiar de puesto, retirarse y volver a enviar. Antes del cierre RRHH solo ve conteos; después, RRHH y el comité ven la lista y los expedientes en solo lectura y pueden exportarlos a CSV.

Enfoque técnico:

- **Plazo**: `ConfirmarPostulacion` decide con una sola sentencia `INSERT ... SELECT ... WHERE` que compara con `CURRENT_TIMESTAMP(6)` del Primary, en una transacción `READ COMMITTED`. Así no deja candados sobre la convocatoria y el último instante antes del cierre queda incluido (R-84).
- **Unicidad**: `UNIQUE (convocatoria_id, postulante_id)` desde el borrador, con `createOrFirst`. El envío es idempotente gracias a `UNIQUE (postulacion_id, revision)` (R-83).
- **Versiones**: cada envío inserta una versión inmutable con la foto del expediente en JSON. La huella es el SHA-256 canónico de esa foto; el SHA-256 de cada PDF lo declara el navegador y lo confirma el job. El sello suma código, número, hora de la BD y huella (R-85, R-86).
- **Archivos**: se reutiliza el flujo de la 004: URL prefirmada, `PUT` directo a R2 y verificación en cola con un `InspectorDePdf` extraído de `VerificarDocumento`. Las descargas son redirecciones a URL temporales `inline` (T370) (R-87).
- **Constancia**: un job en cola genera una sola vez el PDF con dompdf y el QR con `bacon/bacon-qr-code`, detrás de `FirmadorDocumental` y `SelloIntegridadFirmador`. Hay una página pública de verificación sin datos personales (R-88).
- **Lectura entre municipalidades**: «Mis postulaciones» se lee con un solo servicio nuevo, `PostulacionesDelPostulante` (ADR-10). Ese servicio también reemplaza el adaptador `SinPostulaciones` de los puertos de la 001 y la 002 (R-91).
- **Sin caché de datos personales**: ningún dato personal pasa por Redis (la única cifra nueva en caché es el total de bytes del aviso de almacenamiento, R-92) y todas las respuestas llevan `no-store` (R-93).
- **Respaldo**: se cierra el pendiente de la 004 sobre el respaldo de `municas-archivos`, con `rclone copy` hacia un remoto `crypt` de rclone (R-95).

Una dependencia nueva aprobada: `barryvdh/laravel-dompdf`. `bacon/bacon-qr-code`, que ya está instalado, se declara en `composer.json`.

## Technical Context

**Language/Version**: PHP 8.3+, TypeScript (React 19)

**Primary Dependencies**: las de la 001 a la 004 (Laravel 13, Fortify, Inertia v3 + React 19 con SSR, Wayfinder, Tailwind v4 + shadcn/ui, Pest v4, Larastan nivel 7, Pint, Vite+, `league/flysystem-aws-s3-v3`). **Nueva**: `barryvdh/laravel-dompdf` ^3 (admite `illuminate/support ^13`), aprobada por el usuario el 2026-11-30. **Declarada sin instalar nada**: `bacon/bacon-qr-code` ^3 (hoy transitiva de Fortify). En el frontend, nada nuevo: la huella usa Web Crypto.

**Storage**: MySQL 8 (Primary-Replica; pruebas en `municas_test`), con 6 tablas nuevas y 1 pivote. Bucket privado `municas-archivos` de R2 para sustentos y constancias (local en desarrollo, `Storage::fake` en pruebas). Redis para colas y sesiones; la única caché nueva es el total de bytes por municipalidad del aviso de almacenamiento (R-92, R-93).

**Testing**: Pest v4 sobre MySQL con la matriz de [quickstart.md](./quickstart.md). Las pruebas de plazo fijan las fechas respecto de `SELECT CURRENT_TIMESTAMP(6)` y comprueban que `travelTo()` no altera el resultado. Vitest para la huella en el navegador. Pruebas de arquitectura ampliadas (R-96). k6 (`tests/carga/postulacion.js`) para SC-003, que se ejecuta en la sesión de carga con la 006. Accesibilidad y aspecto de la constancia por revisión manual.

**Target Platform**: el VPS de la 003 (Nginx, PHP-FPM 8.3 con 20 procesos, MySQL 8.4 con binlog `ROW`, Redis, Supervisor, scheduler, SSR) detrás de Cloudflare; navegador móvil con conexión lenta.

**Project Type**: aplicación web monolítica (Laravel + Inertia/React).

**Performance Goals**: con 500 envíos en el último minuto, p95 < 2 s hasta tener el código y 0 envíos perdidos o duplicados (SC-003, SC-004); 95 % de los sustentos verificados en < 2 min fuera del pico (SC-009); asistente usable en conexión móvil lenta.

**Constraints**:

- La decisión de plazo solo sale de `CURRENT_TIMESTAMP(6)` en la sentencia del envío, con intervalo [inicio, cierre); nunca de `now()` ni del navegador; nunca `lockForUpdate()` sobre convocatorias (Regla 2, Principio II).
- Los PDF nunca pasan por PHP (Regla 4), salvo la constancia, que la genera el propio sistema en un job (Complexity Tracking).
- Jobs con `ShouldDispatchAfterCommit`, `ConTenant` y solo IDs en la carga (Regla 5, R-93).
- Acceso cruzado ⇒ 404; rol insuficiente o antes del cierre ⇒ 403.
- Ningún dato personal en cachés compartidas, en la auditoría (salvo el código) ni en el almacenamiento del navegador.
- Fechas en UTC en la BD y en `America/Lima` en pantalla y en la constancia; tuteo con el postulante.
- Migraciones compatibles con la versión anterior (R-78 de la 004).
- Las pruebas no usan Redis, SSR ni R2 (restricción de la 003).

**Scale/Scope**: cientos de municipalidades, unas 10 convocatorias por año cada una, de decenas a algunos miles de postulantes por convocatoria, hasta 40 sustentos (50 MB) por expediente, y picos de cientos de envíos en el último minuto. Son 7 historias, 6 tablas nuevas más 1 pivote y unas 6 pantallas (asistente con 6 pasos, confirmación, «Mis postulaciones», verificación pública, y lista y expediente de selección).

## Constitution Check

_GATE: debe pasar antes de la Fase 0. Se reevaluó tras el diseño de la Fase 1._

| Principio                         | Estado                       | Evidencia                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| --------------------------------- | ---------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| I. Aislamiento multitenant        | ✅                           | `Postulacion`, `VersionPostulacion`, `Sustento` y `Aceptacion` usan `BelongsToTenant` y entran al dataset `modelos_con_tenant`. Las rutas del postulante fijan el tenant con `ResolverMunicipalidad` y nunca llevan el ID de la postulación (R-82). `PostulacionPolicy` vuelve a comparar `tenant_id`. La única lectura entre municipalidades es `PostulacionesDelPostulante`, filtrada por el postulante en sesión (ADR-10, prueba de arquitectura). El SQL crudo del envío filtra `tenant_id` de forma explícita. `TextoLegal` es de plataforma y entra a la lista cerrada |
| II. Fuente única de tiempo        | ✅                           | El plazo se decide en el `INSERT ... SELECT` con `CURRENT_TIMESTAMP(6)` del Primary y con [inicio, cierre) (R-84). El retiro, las ediciones y el acceso de selección usan `expresionAhora()` dentro de la sentencia. No hay `lockForUpdate()` sobre convocatorias y `READ COMMITTED` evita incluso los candados compartidos. Las pruebas fijan la hora respecto de la BD                                                                                                                                                                                                     |
| III. Archivos fuera del servidor  | ✅ (1 excepción justificada) | Los sustentos se suben con URL prefirmada directo a R2 y se verifican en un job; MySQL guarda solo clave, tamaño, páginas y SHA-256; las descargas son redirecciones (R-87, R-90). La constancia la genera el propio sistema en un job y la guarda en R2 (Complexity Tracking)                                                                                                                                                                                                                                                                                               |
| IV. Integridad en BD              | ✅                           | `UNIQUE (convocatoria_id, postulante_id)`, `UNIQUE (postulacion_id, revision)`, `UNIQUE (postulacion_id, numero)`, `CHECK` de destino, tamaño y verificación de sustentos, `CHECK` de tipo de aceptación y estados, FK `restrictOnDelete`. Cada acción es una transacción y los jobs se despachan después del commit                                                                                                                                                                                                                                                         |
| V. Monolito y simplicidad         | ✅                           | Una dependencia nueva aprobada y justificada (Complexity Tracking). La firma va detrás de `FirmadorDocumental` y el almacenamiento detrás de `AlmacenDeDocumentos`. Se reutilizan el flujo de subida, la descarga `inline`, `cuenta-regresiva.ts`, la auditoría y el aislamiento de la 004 y la 001. No hay notificaciones (son de la 007) ni Firma Perú                                                                                                                                                                                                                     |
| VI. Pruebas primero               | ✅                           | Matriz requisito → prueba en [quickstart.md](./quickstart.md); Pest sobre MySQL y hora relativa a la BD; huella canónica con prueba unitaria; k6 preparado para SC-003. Lo visual y la accesibilidad se revisan a mano (Complexity Tracking)                                                                                                                                                                                                                                                                                                                                 |
| VII. Seguridad y datos personales | ✅                           | Antes del cierre RRHH solo ve conteos; después, solo RRHH y el comité vigente. Cada apertura de expediente o de sustento y cada exportación se audita. Hay consentimiento de la Ley 29733 con huella. En la constancia y en la auditoría el DNI aparece enmascarado. Nada se cachea (R-93), las URL duran 5 minutos y el CSV neutraliza fórmulas. El Súper Admin solo ve conteos                                                                                                                                                                                             |
| VIII. Accesibilidad y uso real    | ✅                           | Asistente mobile-first con los pasos de `AGENTS.md`, cuenta regresiva con la hora del servidor, errores y progreso anunciados, tuteo y tokens de `docs/design.md` (R-97). El borrador se guarda en el servidor por si se corta la conexión                                                                                                                                                                                                                                                                                                                                   |
| IX. Trazabilidad SDD              | ✅                           | `tasks.md` (siguiente paso) referenciará FR o R por tarea, con un commit por tarea                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |

**Re-evaluación post-diseño**: sin violaciones nuevas. Puntos revisados con cuidado:

1. `ConfirmarPostulacion` entra a la lista de SQL crudo y de `CURRENT_TIMESTAMP`, como ya prevé la Regla 1 de `AGENTS.md`. Ningún otro archivo nuevo usa SQL crudo.
2. `PostulacionesDelPostulante` es el único llamador nuevo de `sinAislamiento()`. La verificación pública no lo necesita porque lleva el slug en la ruta.
3. `READ COMMITTED` solo se aplica a la transacción del envío, y lo exige el binlog `ROW`, que se comprueba en la quickstart.

## Riesgos

- **Páginas de los PDF**: sin una librería de PDF, el conteo es de mejor esfuerzo y queda nulo en los PDF con objetos comprimidos (R-87). Si el comité necesita siempre el número de páginas, hará falta una dependencia nueva, que requiere aprobación.
- **Huella declarada por el navegador**: un navegador sin Web Crypto (un contexto que no es HTTPS o uno muy antiguo) no puede subir sustentos. En producción todo es HTTPS. El asistente lo detecta y lo explica.
- **Respaldo de `municas-archivos`**: va cifrado con `crypt`, pero la clave es simétrica y vive en el servidor; si se pierde la copia guardada fuera del servidor, el respaldo no se puede restaurar (R-95).
- **Carga**: SC-003 se mide recién en la sesión de carga con la 006. Hasta entonces, el diseño (envío corto, colas separadas, `READ COMMITTED`) es una hipótesis.

## Project Structure

### Documentation (this feature)

```text
specs/005-postulacion-expediente/
├── plan.md
├── research.md            # R-82 a R-97 y ADR-10
├── data-model.md
├── quickstart.md          # validación, matriz de pruebas e infraestructura manual
├── contracts/
│   ├── rutas-http.md
│   └── servicios-y-trabajos.md
├── checklists/requirements.md
└── tasks.md               # lo genera /speckit-tasks
```

### Source Code (repository root)

```text
app/
├── Actions/Postulaciones/             # IniciarPostulacion, GuardarBorrador, IniciarSubidaDeSustento,
│                                      # ConfirmarSubidaDeSustento, QuitarSustento, ConfirmarPostulacion,
│                                      # RetirarPostulacion
├── Console/Commands/LimpiarSustentos.php
├── Contracts/FirmadorDocumental.php
├── Enums/                             # EstadoPostulacion, EstadoSustento, TipoBonificacion,
│                                      # TipoAceptacion, ClaveTextoLegal
├── Http/
│   ├── Controllers/
│   │   ├── Postulacion/               # AsistenteController, SustentoController, EnvioController,
│   │   │                              # ConstanciaController
│   │   ├── Postulante/PostulacionController.php      # «Mis postulaciones»
│   │   ├── ConstanciaPublicaController.php           # verificación
│   │   └── Seleccion/                 # ConvocatoriaController, PostulacionController,
│   │                                  # ExportacionController, SustentoController
│   └── Requests/Postulacion/          # uno por paso y por acción
├── Jobs/                              # VerificarSustento, GenerarConstancia; VerificarDocumento usa InspectorDePdf
├── Models/                            # Postulacion, VersionPostulacion, Sustento, Aceptacion, TextoLegal
├── Policies/PostulacionPolicy.php
├── Providers/AppServiceProvider.php   # puertos → PostulacionesDelPostulante; FirmadorDocumental
└── Services/                          # InspectorDePdf, HuellaDeExpediente, PostulacionesDelPostulante,
                                       # UsoDeAlmacenamiento, ExportadorDePostulaciones,
                                       # TextosLegalesVigentes, SelloIntegridadFirmador,
                                       # GeneradorDeConstancia; AlmacenDeDocumentos y MetricasDeUso ampliados

bootstrap/app.php                      # grupos postulacion y seleccion (antes del portal)
config/municas.php                     # límites, avisos y días de limpieza
database/
├── data/textos-legales/*.md           # declaraciones de ley y consentimiento, versionados
├── migrations/                        # 6 tablas + pivote, FK version_vigente_id, carga de textos legales
└── factories/                         # Postulacion (borrador, enviada, retirada), VersionPostulacion,
                                       # Sustento (pendiente, subido, verificado, rechazado), Aceptacion
deploy/servidor/{respaldar.sh,supervisor-municas.conf}   # R-95, colas verificacion y constancias
routes/{postulacion.php,seleccion.php,portal.php,postulante.php,console.php}
resources/
├── views/pdf/constancia.blade.php
└── js/
    ├── lib/huella-de-archivo.ts (+ .test.ts)
    ├── components/archivos/           # subida con progreso (movida desde components/convocatorias)
    ├── components/postulacion/        # pasos del asistente, ficha por requisito, resumen de revisión
    └── pages/
        ├── postulacion/asistente.tsx
        ├── postulante/postulaciones/index.tsx
        ├── portal/constancia.tsx
        └── seleccion/{index,postulaciones/index,postulaciones/show}.tsx
tests/
├── Feature/{Postulaciones,Seleccion}/
├── Feature/{Aislamiento,Postulantes,Console}/   # se amplían
├── Unit/{HuellaDeExpedienteTest,InspectorDePdfTest}.php
├── carga/postulacion.js               # k6: SC-003
└── Arch/AislamientoTest.php           # listas ampliadas y prueba sin Cache::
```

**Structure Decision**: el monolito Laravel existente con la estructura de las features anteriores: carpetas por tipo dentro de `app/` (subcarpetas nuevas solo bajo `Actions/Postulaciones`, `Http/Controllers/Postulacion` y `Http/Controllers/Seleccion`) y rutas por área en sus archivos (`routes/postulacion.php` y `routes/seleccion.php` son nuevos, como lo fue `routes/portal.php`). Hay dos carpetas nuevas fuera de `app/`, ambas dentro de carpetas que ya existen: `database/data/textos-legales/`, bajo `database/data/` (aprobada en la 004), y `resources/views/pdf/` para la plantilla de la constancia (aprobada por el usuario el 2026-11-30).

## Complexity Tracking

| Decisión                                                                                                            | Por qué es necesaria                                                                                                                                                                                                                                                | Alternativa más simple rechazada porque                                                                                                                                                                                               |
| ------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Dependencia nueva `barryvdh/laravel-dompdf` (Principio V)                                                           | FR-024 y FR-026 piden una constancia descargable en PDF. dompdf convierte una vista Blade en PDF sin binarios externos ni servicios, admite SVG (para el QR) y fuentes con tildes, y su integración con Laravel es la más usada. Aprobada por el usuario            | Escribir el PDF a mano (reimplementa un formato complejo); `wkhtmltopdf` o Chromium sin interfaz (binarios en el servidor, más memoria y otra superficie de ataque); un servicio externo (integración nueva y datos personales fuera) |
| `bacon/bacon-qr-code` declarado en `composer.json`                                                                  | El QR de la constancia lo usa directamente. Hoy llega como dependencia de Fortify y podría desaparecer si Fortify deja de usarla                                                                                                                                    | Depender de la dependencia transitiva (frágil); otra librería de QR (el usuario pidió reutilizar esta)                                                                                                                                |
| SQL crudo en `ConfirmarPostulacion` (Regla 1)                                                                       | La Regla 2 exige decidir el plazo en un `INSERT ... SELECT ... WHERE` con `CURRENT_TIMESTAMP(6)`, y el constructor de consultas no admite valores enlazados en ese `SELECT` sin `selectRaw`. Ya está previsto en `AGENTS.md`; filtra `tenant_id` de forma explícita | Dos sentencias (leer la hora y luego insertar): entre ambas puede pasar el cierre                                                                                                                                                     |
| `READ COMMITTED` en la transacción del envío                                                                        | Con `REPEATABLE READ`, el `INSERT ... SELECT` pone candados compartidos en la convocatoria y la municipalidad; una prórroga o una suspensión esperaría a los envíos del pico                                                                                        | `REPEATABLE READ` por defecto (candados en la fila de la convocatoria, contra el espíritu del Principio II); `lockForUpdate()` (prohibido)                                                                                            |
| `PostulacionesDelPostulante` lee varias municipalidades con `sinAislamiento()` (ADR-10)                             | «Mis postulaciones» muestra en una sola lista las postulaciones del ciudadano en todas las municipalidades (FR-027), y los puertos de la 001 y la 002 necesitan saber si hay alguna abierta o cuántas hubo en el mes                                                | Fijar una municipalidad por petición (no sirve para una lista global); una tabla índice sin tenant (duplica datos personales fuera del aislamiento)                                                                                   |
| La constancia en PDF pasa por PHP (Principio III, Regla 4)                                                          | La genera el propio sistema (unos 50 KB) en un job de la cola, no la sube un usuario; se guarda en R2, nunca en MySQL ni en disco, y se descarga por redirección                                                                                                    | Generarla en el navegador (no tendría el sello del servidor); generarla en cada descarga (ocupa PHP-FPM en el pico)                                                                                                                   |
| El navegador calcula el SHA-256 de cada sustento                                                                    | La huella del expediente debe cubrir los bytes de cada PDF en el momento del envío, aunque la verificación en cola termine después (FR-015, FR-025)                                                                                                                 | Esperar a la verificación para aceptar el envío (el postulante dependería de la cola en el último minuto); dejar los PDF fuera de la huella (no cumple SC-008)                                                                        |
| Vencimiento de las URL temporales con `REQUEST_TIME` de PHP                                                         | El mismo criterio que la 004 (R-67): no es hora de negocio y evita una consulta a la BD por descarga                                                                                                                                                                | `RelojDeBaseDeDatos::ahora()`: una consulta extra sin beneficio                                                                                                                                                                       |
| Accesibilidad y aspecto de la constancia por revisión manual (desviación del Principio VI, como en la 001 a la 004) | Son propiedades del DOM y del PDF renderizado; Pest ve la respuesta de Inertia y los bytes, no el contraste ni los anuncios                                                                                                                                         | Pest Browser con Playwright o axe-core: dependencias no aprobadas                                                                                                                                                                     |
