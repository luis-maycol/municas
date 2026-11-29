# Implementation Plan: Convocatorias CAS y portal público

**Branch**: `004-convocatorias-portal` | **Date**: 2026-11-25 | **Spec**: [spec.md](./spec.md)

**Input**: Feature specification from `/specs/004-convocatorias-portal/spec.md`

## Summary

Ciclo de vida de la convocatoria CAS del lado municipal y su vitrina pública. RRHH arma un borrador con código, objeto, puestos y requisitos verificables por ítem, cronograma de ocho etapas en hora de Lima, evaluación (pesos, mínimos y bonificaciones de ley), comité con su resolución, y bases y formatos en PDF. Luego lo publica, respetando el orden del cronograma, la difusión de 10 días hábiles en Talento Perú y el límite de convocatorias activas del plan. Después de publicar solo hay cambios con fe de erratas, y ninguno desde el inicio de la postulación. Hay prórroga con sustento, comunicados inmutables, cancelación y copia de una convocatoria anterior. El portal público en `/convocatorias` y la página de cada municipalidad en `/{slug}` muestran el catálogo con filtros, el detalle, las descargas y una cuenta regresiva con la hora del servidor.

Enfoque técnico:

- **Datos**: 8 tablas con `BelongsToTenant` y 2 de catálogo geográfico del INEI (departamentos y provincias). El cronograma vive como columnas de `convocatorias` con `CHECK` de orden en MySQL; el comité tiene columnas generadas `UNIQUE`.
- **Estados**: un comando cada minuto mueve los estados con sentencias condicionales sobre `RelojDeBaseDeDatos`. Lo que se muestra es un estado efectivo derivado de la hora de la BD, así que no depende del cron.
- **Concurrencia**: cada escritura empieza con un `UPDATE` condicional (versión, estado y hora de la BD), sin bloquear la convocatoria. El límite del plan reutiliza el bloqueo de la fila de la municipalidad.
- **Archivos**: van al bucket privado `municas-archivos` de R2 con URL prefirmadas y un job de verificación (Regla 4). La descarga pública es una redirección a una URL temporal de 5 minutos.
- **Portal**: `CatalogoDeConvocatorias` copia el patrón de `CatalogoDePlanes` (caché, invalidación después del commit, lectura de MySQL si la caché falla, interruptor) y es el único lector público entre municipalidades.

Una sola dependencia nueva, aprobada: `league/flysystem-aws-s3-v3`.

## Technical Context

**Language/Version**: PHP 8.3+, TypeScript (React 19)

**Primary Dependencies**: las de la 001 a la 003 (Laravel 13, Fortify, Inertia v3 + React 19 con SSR, Wayfinder, Tailwind v4 + shadcn/ui, Pest v4, Larastan nivel 7, Pint, Vite+). **Una dependencia nueva**: `league/flysystem-aws-s3-v3` (Composer), adaptador S3 de Flysystem para el disco `archivos` contra Cloudflare R2; aprobada por el usuario. Sin paquetes de ubigeo, de estados, de calendario ni de subida de archivos.

**Storage**: MySQL 8 (Primary; pruebas en `municas_test`); Redis en producción para la caché del portal (en local y en pruebas, `database` o `array`); bucket privado `municas-archivos` en Cloudflare R2 para bases, formatos y sustentos (disco local en desarrollo, `Storage::fake` en pruebas).

**Testing**: Pest v4 sobre MySQL con la matriz de [quickstart.md](./quickstart.md): aislamiento por tenant, transiciones y estado efectivo, inmutabilidad del cierre, prórroga, límite del plan con publicaciones simultáneas, caché e invalidación, filtros. Las fechas de plazo son relativas a `SELECT CURRENT_TIMESTAMP(6)`. Vitest (`vp test`) para la cuenta regresiva y el formato de fin de plazo. k6 (aprobado el 2026-11-14) para el script de carga de SC-003 en `tests/carga/portal.js`, que se ejecuta contra producción en la sesión de pruebas de carga. Pruebas de arquitectura ampliadas (R-79). Accesibilidad, diseño, SSR y peso del portal por revisión manual con Lighthouse, teclado y lector de pantalla.

**Target Platform**: el VPS de la 003 (Nginx, PHP-FPM 8.3, MySQL 8.4, Redis, Supervisor con colas, scheduler cada minuto, SSR) detrás de Cloudflare; navegador móvil primero con conexión lenta.

**Project Type**: aplicación web monolítica (Laravel + Inertia/React).

**Performance Goals**: catálogo y detalle con p95 < 1 s y 1 000 visitantes simultáneos en el último minuto antes de un cierre (SC-003); cambios visibles en la siguiente carga (SC-004); transiciones a lo sumo 1 minuto tarde y nunca una convocatoria mostrada abierta después del cierre (SC-005); cuenta regresiva a menos de 2 s de la hora del servidor con el dispositivo desfasado 24 h (SC-006); portal con contenido útil en < 3 s en conexión móvil lenta y < 500 KB sin tipografías (SC-010).

**Constraints**:

- Hora de negocio y de estado solo de `RelojDeBaseDeDatos`, nunca `now()`; sin `lockForUpdate()` sobre convocatorias.
- PDF que nunca pasan por PHP, de hasta 10 MB, en `tenants/{tenant_id}/convocatorias/{convocatoria_id}/{uuid}.pdf`, con tamaño y SHA-256 en MySQL.
- Jobs con `ShouldDispatchAfterCommit` y `tenant_id` explícito.
- Acceso cruzado ⇒ 404; rol insuficiente ⇒ 403.
- Fechas en UTC en la BD y en `America/Lima` en pantalla; tuteo en lo público y trato neutro en el panel.
- Colores solo como tokens; Wayfinder sin URLs a mano.
- Migraciones compatibles con la versión anterior (`docs/operacion.md`).
- Las pruebas no usan Redis, SSR ni R2 (restricción de la 003).

**Scale/Scope**: cientos de municipalidades, unas 10 convocatorias por año cada una (la visita: 5 el año anterior), 1 a 10 puestos y 5 a 20 requisitos por puesto; picos de miles de visitas al portal en el último minuto de un cierre. 7 historias, 10 tablas nuevas y 1 ampliada, ~10 pantallas (portal, municipalidad, detalle; panel: lista, alta, ficha con pestañas).

## Constitution Check

_GATE: debe pasar antes de la Fase 0. Se reevaluó tras el diseño de la Fase 1._

| Principio                         | Estado | Evidencia                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             |
| --------------------------------- | ------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| I. Aislamiento multitenant        | ✅     | Los 8 modelos de negocio nuevos (`Convocatoria`, `Puesto`, `Requisito`, `EtapaEvaluacion`, `ComiteMiembro`, `DocumentoConvocatoria`, `Comunicado`, `Prorroga`) usan `BelongsToTenant` y entran al dataset `modelos_con_tenant`; sus Policies recomparan `tenant_id`; un ID ajeno da 404 en panel, descargas y jobs (`ConTenant`). Una prueba de arquitectura nueva exige el trait a todo modelo fuera de una lista cerrada de modelos de plataforma, en la que solo se suman `Departamento` y `Provincia` (R-79). La lectura pública entre municipalidades tiene un solo lugar, `CatalogoDeConvocatorias`, que entra a la lista cerrada de `sinAislamiento()` y proyecta solo campos públicos (R-70). |
| II. Fuente única de tiempo        | ✅     | Esta feature no decide plazos de postulación (eso es la 005), pero toda decisión de estado y de edición usa la hora de la BD dentro de la sentencia (`expresionAhora()` en el `WHERE`, R-65, R-66), y lo mostrado usa `RelojDeBaseDeDatos::ahora()` (R-64, R-71). Intervalos [inicio, cierre). Ningún `lockForUpdate()` sobre convocatorias: el límite del plan bloquea la fila de `municipalidades`, como en la 001. Las pruebas fijan fechas relativas a la BD.                                                                                                                                                                                                                                     |
| III. Archivos fuera del servidor  | ✅     | Bases, formatos y sustentos (≤ 10 MB) se suben con URL prefirmada directo a R2 y se verifican en un job (tamaño, `%PDF-`, SHA-256); MySQL guarda solo clave, tamaño y huella. La descarga pública es una redirección a una URL temporal: el archivo no pasa por PHP (R-67, R-68).                                                                                                                                                                                                                                                                                                                                                                                                                     |
| IV. Integridad en BD              | ✅     | `UNIQUE` del código por municipalidad; `CHECK` del orden del cronograma, plazas, remuneración, pesos, puntajes, prórroga posterior y documento verificado con huella; columnas generadas `UNIQUE` para un miembro vigente por cargo, un cargo por usuario y unas bases vigentes; FK `restrictOnDelete` con borrado explícito del borrador. Cada acción es una transacción; `VerificarDocumento` se despacha después del commit.                                                                                                                                                                                                                                                                       |
| V. Monolito y simplicidad         | ✅     | Una dependencia nueva, aprobada y justificada (Complexity Tracking). El almacenamiento queda detrás de `AlmacenDeDocumentos` (puerto) con adaptadores `s3` y `local` por configuración. Sin paquetes de máquinas de estado ni de ubigeo: el enum y un servicio puro bastan.                                                                                                                                                                                                                                                                                                                                                                                                                           |
| VI. Pruebas primero               | ✅     | Matriz requisito → prueba en [quickstart.md](./quickstart.md), Pest sobre MySQL y Vitest para la cuenta regresiva. Lo visual y la accesibilidad se revisan a mano, como en la 001 y la 002 (Complexity Tracking).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| VII. Seguridad y datos personales | ✅     | No hay datos de postulantes. El portal no muestra el comité (FR-014) ni datos internos. Bucket privado, URL de 5 minutos, `no-store`; token de R2 limitado a un bucket. Los textos libres se muestran como texto plano. La auditoría no guarda textos libres. El doble factor del personal no cambia.                                                                                                                                                                                                                                                                                                                                                                                                 |
| VIII. Accesibilidad y uso real    | ✅     | Portal mobile-first con SSR, tuteo, 44 px, sin imágenes salvo el logo; cuenta regresiva con hora del servidor y anuncios moderados (R-71); panel con los componentes existentes; todo según `docs/design.md` (R-80).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| IX. Trazabilidad SDD              | ✅     | `tasks.md` (siguiente paso) referenciará FR o R por tarea, con un commit por tarea.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |

**Re-evaluación post-diseño**: sin violaciones. Puntos revisados con cuidado:

1. La lectura pública entre municipalidades es una excepción explícita al aislamiento, aprobada y registrada como ADR-09 en research.md, limitada a un servicio de solo lectura y a campos públicos, con prueba de arquitectura.
2. El estado efectivo calculado en PHP solo sirve para mostrar; ninguna decisión lo usa (R-64).
3. La marca `afectada_por_suspension` la escribe una acción de la 001 (`SuspenderMunicipalidad`) dentro de su transacción, con la hora de la BD.

## Pendientes para otras features

- **Respaldo del bucket `municas-archivos`**: se decide en la 005, junto con los expedientes. Los respaldos de la 003 cubren MySQL y `storage/app` del servidor, no R2. Mientras tanto, ningún documento verificado de una convocatoria que salió de borrador se borra (R-67).

## Project Structure

### Documentation (this feature)

```text
specs/004-convocatorias-portal/
├── plan.md
├── research.md            # R-62 a R-81 y ADR-09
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
├── Actions/
│   ├── Convocatorias/                 # CrearConvocatoria, EditarConvocatoria, EliminarBorrador,
│   │                                  # CopiarConvocatoria, GuardarPuesto, QuitarPuesto, OrdenarPuestos,
│   │                                  # GuardarCronograma, CambiarEtapasPosteriores, GuardarEvaluacion,
│   │                                  # GuardarComite, ReemplazarMiembroComite, IniciarSubidaDeDocumento,
│   │                                  # ConfirmarSubidaDeDocumento, PublicarConvocatoria,
│   │                                  # RegistrarProrroga, CancelarConvocatoria, PublicarComunicado
│   └── Municipalidades/               # SuspenderMunicipalidad marca afectada_por_suspension;
│                                      # las que cambian datos públicos invalidan el portal
├── Console/Commands/                  # AvanzarConvocatorias, LimpiarDocumentosPendientes
├── Enums/                             # EstadoConvocatoria, GrupoRequisito, TipoEtapaEvaluacion,
│                                      # CargoComite, TipoDocumento, EstadoDocumento, TipoComunicado
├── Http/
│   ├── Controllers/
│   │   ├── PortalController.php       # /convocatorias, /{slug}, detalle
│   │   ├── DocumentoPublicoController.php
│   │   └── Rrhh/                      # ConvocatoriaController, PuestoController, CronogramaController,
│   │                                  # EvaluacionController, ComiteController, DocumentoController,
│   │                                  # ComunicadoController, ProrrogaController
│   └── Requests/Rrhh/                 # un FormRequest por acción (fechas de Lima → UTC)
├── Jobs/VerificarDocumento.php
├── Models/                            # Convocatoria, Puesto, Requisito, EtapaEvaluacion, ComiteMiembro,
│                                      # DocumentoConvocatoria, Comunicado, Prorroga, Departamento, Provincia;
│                                      # Municipalidad + provincia()
├── Policies/                          # ConvocatoriaPolicy (y de los modelos hijos), ComunicadoPolicy
├── Rules/Ubigeo.php                   # exige provincia del catálogo
└── Services/                          # AlmacenDeDocumentos, CatalogoDeConvocatorias, EstadoEfectivo,
                                       # DiasHabiles; LimitesDelPlan y MetricasDeUso ampliados

bootstrap/app.php                      # carga routes/portal.php al final de `then`
config/filesystems.php                 # disco `archivos` (local | s3 contra R2)
config/municas.php                     # cache_convocatorias(_segundos), difusion_minima_dias_habiles,
                                       # documento_max_bytes
database/
├── data/ubigeo-provincias.csv         # INEI: 25 departamentos, 196 provincias (R-62; carpeta aprobada)
├── migrations/                        # 10 tablas nuevas, municipalidades.provincia_codigo y
│                                      # …_cargar_catalogo_ubigeo.php (migración de datos: upsert desde el CSV)
└── factories/                         # una por modelo nuevo, con estados (publicada, en_postulacion, …)
routes/{portal.php,rrhh.php,console.php}
resources/css/app.css                  # tokens de insignias de estado si hacen falta (R-80)
resources/js/
├── lib/cuenta-regresiva.ts (+ .test.ts)
├── components/portal/                 # tarjeta de convocatoria, filtros, insignia de estado,
│                                      # cronograma, lista de requisitos, comunicados, cuenta regresiva
├── components/convocatorias/          # formularios del panel: puesto con requisitos, cronograma,
│                                      # evaluación, comité, subida de documento con progreso
└── pages/
    ├── portal/{index,municipalidad,convocatoria}.tsx
    └── rrhh/convocatorias/{index,create,show}.tsx
tests/
├── Feature/{Convocatorias,Portal}/
├── Feature/{Municipalidades,Landing,Aislamiento}/   # se amplían
├── Migraciones/{ProvinciaDeMunicipalidadTest,CatalogoUbigeoTest}.php
├── Unit/{EstadoEfectivoTest,DiasHabilesTest}.php
├── carga/portal.js                   # k6: SC-003 (1 000 visitantes, p95 < 1 s)
└── Arch/AislamientoTest.php           # modelos sin tenant en lista cerrada; sinAislamiento + catálogo
```

**Structure Decision**: el monolito Laravel existente, con la estructura de las features anteriores: carpetas por tipo dentro de `app/` (subcarpeta nueva solo bajo `Actions/Convocatorias`), rutas por área en sus archivos (`routes/portal.php` es nuevo, como `routes/rrhh.php`) y componentes agrupados por área en `resources/js/components/`. La única carpeta nueva fuera de `app/` es `database/data/`, que guarda el CSV del INEI; el usuario la aprobó el 2026-11-25.

## Complexity Tracking

| Decisión                                                                                                                            | Por qué es necesaria                                                                                                                                                                                                                                                      | Alternativa más simple rechazada porque                                                                                                                     |
| ----------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Dependencia nueva `league/flysystem-aws-s3-v3` (Principio V)                                                                        | El disco `archivos` necesita el driver `s3` de Laravel para hablar con R2 (URL prefirmadas de subida y descarga). Aprobada por el usuario                                                                                                                                 | Usar `rclone` como en los respaldos: no genera URL prefirmadas desde la aplicación; llamar a la API de R2 a mano: reimplementa la firma de AWS              |
| `CatalogoDeConvocatorias` lee varias municipalidades con `sinAislamiento()` (Principio I)                                           | El portal muestra convocatorias de todas las municipalidades a visitantes sin sesión, que no tienen tenant                                                                                                                                                                | Fijar `MunicipalidadActual` por petición: no sirve para el catálogo general; quitar el Global Scope de `Convocatoria`: abre el aislamiento a todo el código |
| Una lectura de `CURRENT_TIMESTAMP(6)` del Primary por cada petición pública                                                         | El estado mostrado y la cuenta regresiva deben salir de la hora de la BD (FR-018a, FR-032, Principio VIII)                                                                                                                                                                | La hora de PHP: prohibida por la prueba de arquitectura y contra el Principio II; usar solo el estado guardado: depende del cron                            |
| Índice público completo en caché y filtrado en PHP                                                                                  | Permite calcular el estado efectivo, que cambia con el tiempo, fuera de la caché, con una sola clave que invalidar                                                                                                                                                        | Caché por combinación de filtros: muchas claves y estado congelado dentro de la caché; sin caché: no cumple SC-003 en el pico                               |
| Vencimiento de las URL temporales con `REQUEST_TIME` de PHP (R-67, R-68)                                                            | `temporaryUploadUrl()` y `temporaryUrl()` necesitan una fecha de vencimiento y la prueba de arquitectura prohíbe `now(`. No es hora de negocio: solo acota la validez de una firma que el SDK calcula con la hora de PHP. Mismo criterio que la marca anti-spam de la 002 | `RelojDeBaseDeDatos::ahora()`: una consulta extra a la BD por cada descarga en el pico, sin beneficio                                                       |
| Subida con URL prefirmada y job de verificación para PDF de solo 10 MB                                                              | La Regla 4 de `AGENTS.md` y el Principio III prohíben que un PDF pase por PHP, sin excepción por tamaño                                                                                                                                                                   | `UploadedFile` en el controlador: más simple, pero viola la regla y ocupa PHP-FPM                                                                           |
| Accesibilidad, diseño, SSR y peso del portal verificados por revisión manual (desviación del Principio VI, como en la 001 y la 002) | Son propiedades del DOM en el navegador; Pest ve la respuesta de Inertia, no el contraste ni los anuncios                                                                                                                                                                 | Pest Browser con Playwright o axe-core: dependencias no aprobadas                                                                                           |
