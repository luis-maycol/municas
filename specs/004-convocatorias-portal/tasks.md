---
description: 'Lista de tareas de la feature 004: convocatorias CAS y portal público'
---

# Tasks: Convocatorias CAS y portal público

**Input**: documentos de diseño en `/specs/004-convocatorias-portal/`

**Prerequisites**: [plan.md](./plan.md), [spec.md](./spec.md), [research.md](./research.md), [data-model.md](./data-model.md), [contracts/](./contracts/), [quickstart.md](./quickstart.md)

**Tests**: SÍ se incluyen (Principio VI y la matriz de [quickstart.md](./quickstart.md)). Cada prueba se escribe primero, en rojo hasta la tarea indicada. Lo visual, la accesibilidad y la infraestructura se verifican a mano en `checklists/verificacion-manual.md` (Complexity Tracking de `plan.md`).

**Organization**: una fase por historia, en el orden de prioridad de la spec (US1 a US4 son P1, US5 y US6 son P2, US7 es P3). Las tareas manuales de infraestructura (bucket de R2, CORS, token y variables del `.env`) van en la historia que las necesita (US2) con la marca 🧑 USUARIO. La numeración sigue a la 003 (que terminó en T277) y empieza en T278. T366 y T367 se agregaron después del análisis y se ubican en su fase, como T275 en la 003.

## Formato: `[ID] [P?] [Story] Descripción`

- **[P]**: puede ejecutarse en paralelo (archivos distintos, sin dependencias pendientes)
- **[Story]**: historia a la que pertenece (US1…US7)
- **🧑 USUARIO**: la ejecuta el usuario, en los paneles o el servidor indicados
- Cada tarea cita su requisito (FR/SC/R) y es un commit propio: `T3NN: descripción` en español (Principio IX)

## Convenciones que aplican a TODAS las tareas

- `tmp-impl-reglas.md`: un commit por tarea, marcar la casilla en el mismo commit, sin `git push`, pruebas primero, `composer check` y `npm run check` antes de cada commit (salvo el rojo esperado ya declarado).
- Hora de negocio y de estado solo de `App\Services\RelojDeBaseDeDatos` (`ahora()` o `expresionAhora()` dentro del `WHERE`); nunca `now()` ni `Carbon::now()`. Nunca `lockForUpdate()` sobre `convocatorias` (Principio II, R-66). Las pruebas de plazo crean fechas relativas a `SELECT CURRENT_TIMESTAMP(6)`, nunca con `travelTo()`.
- Sin SQL crudo en `app/`: las columnas generadas y los `CHECK` viven en migraciones. Las listas de SQL crudo y `CURRENT_TIMESTAMP` de `tests/Arch/AislamientoTest.php` no cambian.
- Todo modelo nuevo con tenant usa `BelongsToTenant`, declara `#[Table('...')]` con el nombre de su migración, usa `#[Fillable]`, `@property` y `casts()`, tiene factory y entra al dataset `tests/Datasets/ModelosConTenant.php` en la misma tarea que lo crea (R-79).
- Cada acción: una transacción; primera sentencia, el `UPDATE` condicional de R-66 (versión, estado y hora de la BD); auditoría con `App\Services\Auditor` sin textos libres en el detalle; jobs con `ShouldDispatchAfterCommit` y `tenant_id` explícito. Desde T335, también invalidan el portal con `DB::afterCommit()` si cambian algo visible.
- Las pruebas no requieren Redis, SSR ni R2 (restricción de la 003): almacén `array`, cola `sync`, `INERTIA_SSR_ENABLED=false` y `Storage::fake('archivos')`.
- Interfaz según `docs/design.md` (R-80), colores solo como tokens de `resources/css/app.css`, rutas solo con Wayfinder (`@/actions/...`, `@/routes/...`), tuteo en lo público y trato neutro en el panel, fechas con `resources/js/lib/fecha.ts` y montos con `resources/js/lib/moneda.ts`.
- Las tareas 🧑 USUARIO no llevan contraseñas, llaves ni tokens al chat ni a ningún archivo. Su commit solo marca la casilla y registra la evidencia.

---

## Phase 1: Setup (infraestructura compartida)

**Purpose**: dependencia aprobada, disco de archivos, configuración y datos del INEI.

- [x] T278 Instalar `league/flysystem-aws-s3-v3` con `composer require league/flysystem-aws-s3-v3`. Es la única dependencia nueva, aprobada por el usuario el 2026-11-25 y justificada en el Complexity Tracking de `plan.md` (R-67).
- [x] T279 [P] Agregar el disco `archivos` en `config/filesystems.php` (R-67):
    - `driver` sale de `env('ARCHIVOS_DRIVER', 'local')`.
    - En local: `root` es `storage_path('app/archivos')`, con `serve => true`.
    - En `s3`: `key` de `R2_ARCHIVOS_ACCESS_KEY_ID`, `secret` de `R2_ARCHIVOS_SECRET_ACCESS_KEY`, `region` de `R2_ARCHIVOS_REGION` (por defecto `auto`), `bucket` de `R2_ARCHIVOS_BUCKET`, `endpoint` de `R2_ARCHIVOS_ENDPOINT` y `use_path_style_endpoint => true`.
    - `throw => true` y `report => true`.

    Además: agregar las variables vacías a `.env.example` y `ARCHIVOS_DRIVER=local` a `phpunit.xml`.

- [x] T280 [P] Ampliar `config/municas.php` con:
    - `cache_convocatorias = (bool) env('MUNICAS_CACHE_CONVOCATORIAS', true)` y `cache_convocatorias_segundos = 3600` (R-69).
    - `difusion_minima_dias_habiles = 10` (FR-009, R-81).
    - `documento_max_bytes = 10485760` (FR-015).
    - `subida_minutos = 15` y `descarga_minutos = 5` (R-67, R-68).
    - `documentos_pendientes_horas = 24` (R-67).

    Agregar `MUNICAS_CACHE_CONVOCATORIAS=true` a `.env.example`.

- [x] T281 [P] Crear `database/data/ubigeo-provincias.csv` (carpeta aprobada el 2026-11-25) con la cabecera `codigo_provincia,provincia,codigo_departamento,departamento` y las 196 provincias de los 25 departamentos (24 más el Callao), con codificación del INEI (no de RENIEC) (R-62).
    - **Fuente**: el Sistema de Información Distrital del INEI o la edición más reciente del Directorio Nacional de Municipalidades.
    - **Cotejo**: con una segunda lista de codificación INEI.
    - **Registro**: en el mismo commit, completar en `research.md` (R-62) la fuente usada, su edición, la fecha de consulta, la lista del cotejo y su resultado. Es la única edición de specs permitida en esta tarea.
    - Si no se consigue una fuente oficial descargable, DETENTE y pregunta.

---

## Phase 2: Foundational (prerrequisitos que bloquean las historias)

**Purpose**: catálogo geográfico, modelo base de la convocatoria, estado efectivo y políticas.

**⚠️ CRITICAL**: ninguna historia empieza antes de terminar esta fase.

### Tests (Foundational) ⚠️

- [x] T282 [P] Prueba `tests/Unit/EstadoEfectivoTest.php` (rojo hasta T291), según R-64 y `contracts/servicios-y-trabajos.md`:
    - `publicada` pasa a `en_postulacion` justo en `postulacion_inicio_en`, y a `cerrada` justo en `postulacion_cierre_en` (intervalo semiabierto).
    - `cerrada` pasa a `en_evaluacion` en `curricular_inicio_en`.
    - `borrador`, `en_evaluacion` y los estados finales no se adelantan.
    - Una `publicada` con el cierre vencido devuelve `cerrada`.
    - `edicionPermitida()` devuelve `libre`, `con_fe_de_erratas`, `solo_posteriores` o `ninguna` según estado y hora.
- [x] T283 [P] Pruebas `tests/Migraciones/CatalogoUbigeoTest.php` y `tests/Migraciones/ProvinciaDeMunicipalidadTest.php` (rojo hasta T286 y T287) (R-62, R-78):
    - El catálogo tiene 25 departamentos y 196 provincias, con códigos únicos, y cada provincia empieza con el código de su departamento.
    - Correr de nuevo el `upsert` de la migración de datos no duplica filas.
    - `municipalidades.provincia_codigo` se calcula para filas creadas antes de la migración (con `DatabaseMigrations`, como las demás pruebas de `tests/Migraciones`).
- [x] T284 [P] Ampliar `tests/Arch/AislamientoTest.php` con la prueba «todo modelo de app/Models usa BelongsToTenant salvo la lista cerrada de modelos de plataforma» (R-79).
    - La lista se arma leyendo los modelos globales que ya existen en `app/Models` y sumando `App\Models\Departamento` y `App\Models\Provincia`.
    - Debe quedar en verde con los modelos actuales; cualquier modelo nuevo de la 004 fuera de la lista y sin el trait la hace fallar.

### Implementation (Foundational)

- [x] T285 Crear las migraciones de `departamentos` y `provincias`, y los modelos `app/Models/Departamento.php` y `app/Models/Provincia.php`, según `data-model.md` (R-62):
    - `departamentos`: `codigo CHAR(2)` como PK y `nombre VARCHAR(60)` único.
    - `provincias`: `codigo CHAR(4)` como PK, `departamento_codigo CHAR(2)` como FK y `nombre VARCHAR(80)`, único junto con `departamento_codigo`.
    - Los modelos usan `#[Table]`, clave primaria `string` no incremental y relaciones `belongsTo` y `hasMany`, sin `BelongsToTenant`.
- [x] T286 Crear la migración de datos `database/migrations/…_cargar_catalogo_ubigeo.php` (posterior a T285). Lee `database/data/ubigeo-provincias.csv` y hace `DB::table('departamentos')->upsert()` y `DB::table('provincias')->upsert()` por código (R-62, R-78).
    - Un comentario inicial con la fuente y la fecha de consulta registradas en R-62.
    - `down()` vacío: no borra nada.
    - Deja en verde la primera parte de T283.
- [x] T287 Crear la migración que agrega a `municipalidades` la columna `provincia_codigo CHAR(4) AS (LEFT(ubigeo, 4)) STORED`, con índice y sin FK (posterior a T286) (FR-030, R-62; deja en verde T283).
    - `Municipalidad::provincia()` con `belongsTo(Provincia::class, 'provincia_codigo', 'codigo')` y su `@property-read`.
    - Regla nueva `app/Rules/ProvinciaDeUbigeo.php`: «La provincia del ubigeo no está en el catálogo del INEI». Se usa en `RegistrarMunicipalidadRequest` y `ActualizarMunicipalidadRequest` junto a `Ubigeo`.
    - `MunicipalidadFactory` usa ubigeos de provincias existentes.
    - Ampliar `tests/Feature/Municipalidades/RegistroTest.php` con el rechazo.
- [x] T288 [P] Crear `app/Enums/EstadoConvocatoria.php` y `app/Enums/GrupoRequisito.php` (FR-003, FR-017):
    - `EstadoConvocatoria`: `Borrador`, `Publicada`, `EnPostulacion`, `Cerrada`, `EnEvaluacion`, `Finalizada`, `Desierta` y `Cancelada`, con valores en minúsculas y guion bajo. Métodos `etiqueta()` («En postulación», etc.), `esFinal()` y `cuentaParaElLimite()` (verdadero solo para `publicada`, `en_postulacion`, `cerrada` y `en_evaluacion`).
    - `GrupoRequisito`: `Formacion`, `ExperienciaGeneral`, `ExperienciaEspecifica`, `Cursos` y `Conocimientos`, con `etiqueta()` («Formación académica», «Experiencia general», «Experiencia específica», «Cursos o especializaciones», «Conocimientos»).
- [x] T289 Crear las migraciones de `convocatorias`, `puestos` y `requisitos`, columna por columna según `data-model.md` (FR-001 a FR-003, FR-007, FR-008, R-63):
    - **`convocatorias`**:
        - `codigo VARCHAR(60)` con UNIQUE (`tenant_id`, `codigo`); `objeto TEXT`.
        - `estado VARCHAR(20)` por defecto `borrador`, con índices (`estado`, `postulacion_inicio_en`) y (`estado`, `postulacion_cierre_en`).
        - `version INT UNSIGNED` por defecto 1; `origen_id` con `restrictOnDelete` (Principio IV).
        - `bonificacion_discapacidad` y `bonificacion_ffaa` por defecto `true`; `afectada_por_suspension` por defecto `false`.
        - `publicada_en` y `cancelada_en` nulas; las 14 fechas del cronograma en `DATETIME(6)` nulas.
        - Todos los `CHECK` del cronograma (dentro de cada etapa y entre etapas), `version >= 1`, `estado = 'borrador' OR publicada_en IS NOT NULL` y `estado <> 'cancelada' OR cancelada_en IS NOT NULL`.
    - **`puestos`**: `cargo VARCHAR(150)` con índice, `unidad_organica VARCHAR(150)`, `plazas TINYINT UNSIGNED` con `CHECK BETWEEN 1 AND 99`, `remuneracion_centimos INT UNSIGNED` con `CHECK > 0`, `lugar_prestacion VARCHAR(200)`, `duracion_contrato VARCHAR(150)` y `orden SMALLINT UNSIGNED`.
    - **`requisitos`**: `grupo VARCHAR(30)`, `descripcion VARCHAR(500)` y `orden SMALLINT UNSIGNED`.
    - En las tres: FK `restrictOnDelete` y `tenant_id`.
- [x] T290 Crear los modelos `app/Models/Convocatoria.php`, `app/Models/Puesto.php` y `app/Models/Requisito.php` con `BelongsToTenant`, sus relaciones y `casts()` (enums, fechas como `immutable_datetime`, booleanos) (FR-001 a FR-003, R-79).
    - Factories `ConvocatoriaFactory`, `PuestoFactory` y `RequisitoFactory`.
    - `ConvocatoriaFactory` con los estados `completa(CarbonImmutable $ahora)` (cronograma válido desde una hora de la BD que recibe la prueba), `publicada`, `enPostulacion`, `cerrada`, `enEvaluacion` y `cancelada`.
    - Agregar los tres modelos al dataset `modelos_con_tenant`.
- [x] T291 Crear `app/Services/EstadoEfectivo.php`: función pura `de()` y `edicionPermitida()` según R-64 y `contracts/servicios-y-trabajos.md`, sin consultas (FR-018a; deja en verde T282).
- [x] T292 Crear `app/Policies/ConvocatoriaPolicy.php`, que vuelve a comparar `tenant_id` y deja ver y escribir solo a `Rol::Rrhh` de la misma municipalidad, y registrarla. Los puestos, requisitos y demás hijos se autorizan a través de su convocatoria (FR-005, FR-038).

**Checkpoint**: catálogo, convocatoria base y estado efectivo listos; las historias pueden empezar.

---

## Phase 3: User Story 1 — RRHH registra una convocatoria con sus puestos y requisitos (Priority: P1) 🎯 MVP

**Goal**: borrador con código, objeto, puestos y requisitos verificables por ítem, aislado por municipalidad.

**Independent Test**: las pruebas de T293 y T294 en verde. Un RRHH crea un borrador con dos puestos y ocho requisitos; el portal no lo muestra y un RRHH de otra municipalidad recibe 404.

### Tests for User Story 1 ⚠️

- [x] T293 [P] [US1] Prueba `tests/Feature/Convocatorias/BorradorTest.php` (rojo hasta T297) (US1-1 a US1-4 y US1-6; FR-001 a FR-004):
    - Crear un borrador con código y objeto, y la auditoría `convocatoria.creada`.
    - El código es único por municipalidad, y el mismo código se acepta en otra.
    - Agregar, editar, reordenar y quitar puestos y requisitos; los requisitos conservan su `id` al editar.
    - Rechazos: 0 plazas, remuneración `0`, más de 2 decimales y un puesto sin requisito de `formacion`.
    - Eliminar un borrador quita sus hijos; una convocatoria con `publicada_en` no se elimina; eliminar un borrador que es origen de una copia deja la copia con `origen_id` nulo, sin error de FK.
    - Una `version` desfasada da 422.
- [x] T294 [P] [US1] Prueba `tests/Feature/Convocatorias/AccesoTest.php` (rojo hasta T297) con un dataset de rutas `rrhh.convocatorias.*` y `rrhh.puestos.*` (FR-005, FR-038, SC-008):
    - 403 para un evaluador y un postulante.
    - 404 para un RRHH de otra municipalidad, idéntico al de un ID inexistente.
    - Con la municipalidad suspendida, las escrituras se rechazan por `solo.lectura`.

    Las historias siguientes amplían el dataset (T359).

### Implementation for User Story 1

- [x] T295 [US1] Crear los FormRequest en `app/Http/Requests/Rrhh/` (FR-001 a FR-003):
    - `GuardarConvocatoriaRequest`: `codigo` obligatorio, máximo 60, único en la municipalidad con el Global Scope; `objeto` obligatorio, máximo 1 000; `version` entero.
    - `GuardarPuestoRequest`:
        - `cargo` y `unidad_organica` obligatorios, máximo 150.
        - `plazas` entero de 1 a 99.
        - `remuneracion` en soles mayor que 0 con a lo sumo 2 decimales, convertida a céntimos.
        - `lugar_prestacion` máximo 200; `duracion_contrato` máximo 150.
        - `requisitos[]` con `id?`, `grupo` de `GrupoRequisito` y `descripcion` obligatoria de máximo 500, al menos uno de `formacion`.
        - `version`.

    Mensajes en español que dicen qué hacer.

- [x] T296 [US1] Crear en `app/Actions/Convocatorias/` las acciones `CrearConvocatoria`, `EditarConvocatoria`, `EliminarBorrador`, `GuardarPuesto`, `QuitarPuesto` y `OrdenarPuestos`, para el camino del borrador (R-66; `data-model.md`, «Eliminación de un borrador»; FR-001 a FR-004):
    - **Guarda**: `UPDATE` condicional con `version` y `estado = 'borrador'`.
    - **`GuardarPuesto`**: conserva los requisitos con `id`, crea los nuevos y borra los ausentes.
    - **`EliminarBorrador`**: en la misma transacción, primero `origen_id = NULL` en las convocatorias copiadas de este borrador, y luego el borrado explícito en orden con `publicada_en IS NULL`; los objetos del almacenamiento se borran después del commit.
    - **Auditoría**: `convocatoria.creada`, `.editada` (antes y después) y `.eliminada`.
- [x] T297 [US1] Crear `app/Http/Controllers/Rrhh/ConvocatoriaController.php` (`index`, `create`, `store`, `show`, `update`, `destroy`) y `app/Http/Controllers/Rrhh/PuestoController.php` (`store`, `update`, `destroy`, `ordenar`), según `contracts/rutas-http.md`, con `Inertia::render` y `Inertia::flash('toast')` (deja en verde T293 y T294).
    - Registrar las rutas en `routes/rrhh.php`.
    - La lista pagina de 20 en 20 y muestra el estado efectivo con `RelojDeBaseDeDatos::ahora()`.
- [x] T298 [US1] Crear las pantallas del panel según `docs/design.md` (densidad de panel, componentes shadcn/ui existentes; FR-001 a FR-003):
    - `resources/js/pages/rrhh/convocatorias/index.tsx`: tabla con código, estado como insignia y cierre en hora de Lima, y estado vacío con «Crear convocatoria».
    - `resources/js/pages/rrhh/convocatorias/create.tsx`.
    - `resources/js/pages/rrhh/convocatorias/show.tsx`, con las pestañas «Datos» y «Puestos» por ahora.
    - `resources/js/components/convocatorias/formulario-puesto.tsx`: requisitos agrupados por `GrupoRequisito`, con agregar, subir, bajar y quitar mediante botones con `aria-label`, y errores anunciados.
    - Ítem «Convocatorias» en `resources/js/lib/menu-lateral.ts` para RRHH.

**Checkpoint**: US1 funciona sola: borradores completos de puestos y requisitos.

---

## Phase 4: User Story 2 — RRHH configura el cronograma, la evaluación, el comité y los documentos, y publica (Priority: P1)

**Goal**: el borrador se completa y se publica respetando el orden, la difusión, el límite del plan y el estado de la municipalidad; después de publicar, los cambios van con fe de erratas.

**Independent Test**: las pruebas de T299 a T306 en verde. Con un borrador completo, «Publicar» lo deja en `publicada`; con una fecha fuera de orden, sin bases o con 7 días hábiles de difusión, se rechaza con la lista de faltantes.

### Tests for User Story 2 ⚠️

- [x] T299 [P] [US2] Prueba `tests/Feature/Convocatorias/CronogramaTest.php` (rojo hasta T311) (US2-2 y US2-3; FR-007, FR-008, FR-010):
    - Error por etapa cuando se pisan o se invierten fechas.
    - El `CHECK` de MySQL rechaza un cronograma fuera de orden insertado directo con el modelo.
    - `2026-12-10T08:00` de Lima se guarda como `13:00:00` UTC y vuelve igual.
    - Fin de plazo: un cierre ingresado `2026-12-10T23:59` de Lima se guarda como `2026-12-11 05:00:00` UTC (00:00:00 del día siguiente en Lima), las props de edición lo devuelven como `2026-12-10T23:59`, y lo mismo para las otras cinco columnas de fin; los inicios y las publicaciones de resultados no cambian (R-63).
    - Un inicio igual al fin guardado de la etapa anterior (fin ingresado 23:59, inicio siguiente 00:00) cumple el orden.
    - El borrador acepta un cronograma incompleto.
- [x] T300 [P] [US2] Prueba `tests/Unit/DiasHabilesTest.php` (rojo hasta T310) (FR-009, R-81): el último día cuenta desde `difusion_fin_en` menos un segundo (fin 23:59 ingresado = ese mismo día), semana completa, extremos en sábado o domingo, cambio de mes, mismo día y cuántos días faltan para 10.
- [x] T301 [P] [US2] Prueba `tests/Feature/Convocatorias/EvaluacionTest.php` (rojo hasta T312) (US2-4; FR-011, FR-012):
    - Los pesos deben sumar 100.
    - `puntaje_minimo` no puede pasar de `puntaje_maximo`, y el máximo debe ser mayor que 0.
    - Las bonificaciones vienen activas por defecto y se pueden apagar.
- [x] T302 [P] [US2] Prueba `tests/Feature/Convocatorias/ComiteTest.php` (rojo hasta T313 y T366) (US2-6; FR-013, FR-014, R-75):
    - Exige los tres cargos y usuarios distintos.
    - Rechaza un usuario desactivado y uno de otra municipalidad (que no existe con el Global Scope).
    - Exige número (máximo 80) y fecha de resolución; el representante es opcional.
    - Los `UNIQUE` de vigentes impiden dos presidentes y un usuario en dos cargos.
    - Reemplazo después de publicar (FR-014, rojo hasta T366): cierra la fila anterior con `reemplazado_en` (hora de la BD) y crea la nueva con su resolución en la misma transacción; los `UNIQUE` de vigentes siguen valiendo; se audita `comite.miembro_reemplazado` con el miembro anterior y el nuevo; en borrador se rechaza (se usa `GuardarComite`); un usuario de otra municipalidad o desactivado se rechaza.
- [x] T303 [P] [US2] Prueba `tests/Feature/Convocatorias/DocumentosTest.php` (rojo hasta T316), con `Storage::fake('archivos')` (US2-7; FR-015, R-67):
    - La URL prefirmada sale para una clave `tenants/{tenant_id}/convocatorias/{id}/{uuid}.pdf`; se rechaza un `tamano_bytes` de más de 10 MB.
    - `VerificarDocumento` acepta un PDF real (tamaño y SHA-256) y rechaza y borra un archivo sin `%PDF-` o de más de 10 MB.
    - Repetir el job no cambia nada.
    - `municas:limpiar-documentos-pendientes` borra los pendientes de más de 24 h de la BD y es repetible.
    - El documento de otra municipalidad da 404.
- [x] T304 [P] [US2] Prueba `tests/Feature/Convocatorias/PublicarTest.php` (rojo hasta T318) (US2-1, US2-5, US2-8, US2-9; FR-009, FR-019 a FR-021, SC-001):
    - Publicar un borrador completo deja `publicada_en` con la hora de la BD y la auditoría `convocatoria.publicada`.
    - Lista de faltantes completa (puestos, cronograma, evaluación, comité, bases verificadas) y 7 días hábiles de difusión rechazados con «faltan 3».
    - Se rechaza un inicio de postulación ya pasado y una municipalidad suspendida o de baja.
    - Con límite 1 y una activa, el rechazo da el límite sin nombrar el plan.
    - Publicaciones simultáneas: con el registro de consultas (`DB::listen` o `DB::enableQueryLog()`), la prueba verifica que `PublicarConvocatoria` ejecuta el `SELECT … FOR UPDATE` sobre la fila de `municipalidades` antes de la consulta que cuenta las convocatorias activas; y, con límite 1, la segunda publicación en secuencia ve el conteo nuevo y se rechaza.
    - `MetricasDeUso` y «Mi plan» muestran la misma cifra.
- [x] T305 [P] [US2] Prueba `tests/Feature/Convocatorias/EdicionTrasPublicarTest.php` (rojo hasta T319) (US2-10; FR-006, FR-006a, R-73):
    - Publicada, antes del inicio: editar sin fe de erratas da 422; con fe de erratas guarda, crea el `Comunicado` de tipo `fe_de_erratas` y audita el antes y el después.
    - Un cambio que deja la convocatoria incompleta se revierte entero.
    - Con el inicio ya pasado según la BD (aunque `estado` siga en `publicada`), puestos, requisitos, evaluación y documentos se rechazan.
- [x] T306 [P] [US2] Prueba Vitest `resources/js/lib/subida-directa.test.ts` (rojo hasta T321): `PUT` con las cabeceras recibidas, avance en porcentaje, error de red con reintento manual y cancelación.

### Implementation for User Story 2

- [x] T307 [P] [US2] Crear los enums `TipoEtapaEvaluacion` (`curricular`, `entrevista`), `CargoComite` (`presidente`, `secretario`, `vocal`, `representante_area_usuaria`), `TipoDocumento` (`bases`, `formato_declaracion`, `sustento_prorroga`, `sustento_cancelacion`, `adjunto_comunicado`), `EstadoDocumento` (`pendiente`, `verificado`, `rechazado`) y `TipoComunicado` (`comunicado`, `fe_de_erratas`, `cambio_cronograma`, `prorroga`, `cancelacion`, con `esDelSistema()` verdadero en los tres últimos) en `app/Enums/`, con `etiqueta()` (FR-011, FR-013, FR-015, FR-026).
- [x] T308 [US2] Crear las migraciones de `etapas_evaluacion`, `comite_miembros`, `documentos_convocatoria` y `comunicados`, columna por columna según `data-model.md`:
    - **`etapas_evaluacion`**: UNIQUE (`convocatoria_id`, `tipo`); `peso_porcentaje TINYINT UNSIGNED` con `CHECK BETWEEN 0 AND 100`; `puntaje_maximo DECIMAL(5,2)` con `CHECK > 0`; `puntaje_minimo DECIMAL(5,2)` con `CHECK puntaje_minimo >= 0 AND puntaje_minimo <= puntaje_maximo`.
    - **`comite_miembros`**: columnas generadas `cargo_vigente` y `usuario_vigente`, cada una con UNIQUE junto a `convocatoria_id`; `resolucion_numero VARCHAR(80)`; `resolucion_fecha DATE`.
    - **`documentos_convocatoria`**: `clave VARCHAR(255)` única; `tamano_bytes` con `CHECK <= 52428800` (tope de plataforma de 50 MB; el límite efectivo de 10 MB es `documento_max_bytes`); `CHECK estado <> 'verificado' OR (sha256 IS NOT NULL AND tamano_bytes IS NOT NULL)`; columna generada `bases_vigentes` con UNIQUE (`convocatoria_id`, `bases_vigentes`).
    - **`comunicados`**: `titulo VARCHAR(150)`, `texto TEXT` e índice (`convocatoria_id`, `publicado_en`).

    (FR-011 a FR-015, FR-025, R-75.)

- [x] T309 [US2] Crear los modelos `EtapaEvaluacion`, `ComiteMiembro`, `DocumentoConvocatoria` y `Comunicado` con `BelongsToTenant`, sus factories y su entrada en el dataset `modelos_con_tenant` (FR-025).
    - `Comunicado` lanza una excepción en `updating` y `deleting`.
    - `app/Policies/ComunicadoPolicy.php` niega `update` y `delete`.
- [x] T310 [P] [US2] Crear `app/Services/DiasHabiles.php`: el método `entre()` cuenta en hora de Lima, con ambos días incluidos (el último es el de `difusion_fin_en` menos un segundo) y sin feriados (FR-009, R-81; deja en verde T300).
- [x] T311 [US2] Crear el cronograma (deja en verde T299):
    - `app/Http/Requests/Rrhh/GuardarCronogramaRequest.php`: las 14 fechas `AAAA-MM-DDTHH:MM` de Lima pasadas a UTC, con un error por etapa; en las seis de fin suma un minuto (último minuto incluido, R-63), y las props de edición lo restan.
    - La acción `GuardarCronograma` con la guarda de R-66.
    - `app/Http/Controllers/Rrhh/CronogramaController.php` (`update`) y la ruta `rrhh.cronograma.update`.

    (FR-007, FR-008, FR-010, R-63.)

- [x] T312 [US2] Crear la evaluación: `GuardarEvaluacionRequest`, la acción `GuardarEvaluacion` (suma de pesos 100, bonificaciones), `EvaluacionController` y la ruta `rrhh.evaluacion.update` (FR-011, FR-012; deja en verde T301).
- [x] T313 [US2] Crear el comité: `GuardarComiteRequest` (personal activo de la municipalidad, distinto; `resolucion_numero` máximo 80; `resolucion_fecha`), la acción `GuardarComite` (solo en borrador), `ComiteController` (`update`) y la ruta `rrhh.comite.update`. La prop `show` marca a los miembros desactivados (FR-013, R-75; deja en verde T302 salvo el reemplazo).
- [x] T366 [US2] Crear el reemplazo de miembros del comité: `ReemplazarMiembroComiteRequest` (`cargo` de `CargoComite`, `user_id` de personal activo de la municipalidad con el Global Scope, `resolucion_numero` máximo 80, `resolucion_fecha`, `version`), la acción `ReemplazarMiembroComite` (convocatoria que no es borrador; guarda de R-66; cierra la fila vigente con `reemplazado_en` de la hora de la BD y crea la nueva en la misma transacción; auditoría `comite.miembro_reemplazado` con el anterior y el nuevo), `ComiteController@reemplazar` y la ruta `rrhh.comite.reemplazar` (`POST convocatorias/{convocatoria}/comite/reemplazos`) (FR-014, R-75; deja en verde el reemplazo de T302).
- [x] T314 [US2] Crear `app/Services/AlmacenDeDocumentos.php`, el puerto del disco `archivos`, con `claveNueva`, `urlDeSubida`, `urlDeDescarga`, `tamano`, `abrir` y `borrar`. Las URL vencen en `subida_minutos` y `descarga_minutos` contados desde `REQUEST_TIME` de PHP (`$_SERVER['REQUEST_TIME']`), nunca con `now(` ni con la BD (R-67, R-68, Complexity Tracking de `plan.md`); la descarga lleva `ResponseContentDisposition` y `ResponseContentType: application/pdf` (Principio V, R-67, R-68; `contracts/servicios-y-trabajos.md`).
- [x] T315 [US2] Crear el flujo de subida (FR-015, Regla 4, R-67):
    - La acción `IniciarSubidaDeDocumento`: fila `pendiente` y URL prefirmada.
    - La acción `ConfirmarSubidaDeDocumento`, que despacha el job.
    - `app/Jobs/VerificarDocumento.php`:
        - `ShouldQueue`, `ShouldDispatchAfterCommit` y `ConTenant` con `tenantId` explícito; `tries = 3`.
        - Comprueba el tamaño real ≤ 10 MB y la cabecera `%PDF-`, y calcula el SHA-256 por partes.
        - Marca `verificado` o `rechazado` con motivo y borra el objeto rechazado; en un reemplazo, marca el anterior `reemplazado_en`.
        - Auditoría.
    - `app/Http/Controllers/Rrhh/DocumentoController.php` (`store` en JSON, `confirmar`, `destroy` y `show` con 302).
    - Las rutas `rrhh.documentos.*`.
- [x] T316 [US2] Crear el comando `app/Console/Commands/LimpiarDocumentosPendientes.php` (`municas:limpiar-documentos-pendientes`): borra los `pendiente` de más de `documentos_pendientes_horas`, comparando con `expresionAhora()`, y sus objetos. Programarlo en `routes/console.php` con `dailyAt('03:30')->timezone('America/Lima')->withoutOverlapping()` (R-67; deja en verde T303).
- [x] T317 [US2] Ampliar `app/Services/LimitesDelPlan.php` según R-77 y `contracts/servicios-y-trabajos.md`:
    - `puedePublicarConvocatoria()` reemplaza a `puedeCrearConvocatoria()`, y se actualizan sus usos.
    - `soloConvocatoriasActivas()`, `motivoDeRechazoConvocatorias()` («Se alcanzó el límite de N convocatorias activas del plan…», sin el nombre del plan) y `resumenDeConvocatorias()`.
    - `app/Services/MetricasDeUso.php` usa el mismo criterio en lugar de `0`.
    - `Rrhh/MiPlanController` muestra el uso.

    Actualizar las pruebas existentes de métricas (FR-020).

- [x] T318 [US2] Crear la acción `PublicarConvocatoria` y la ruta `rrhh.convocatorias.publicar` (FR-009, FR-010, FR-019 a FR-021; deja en verde T304):
    - En una transacción: bloquea la fila de `municipalidades`, comprueba que esté activa y calcula los faltantes.
    - Comprueba la difusión con `DiasHabiles`, el inicio futuro con `expresionAhora()` y el límite.
    - `UPDATE` condicional `estado = 'borrador'` que fija `publicada_en` con la hora de la BD.
    - Auditoría.

    `show` expone `faltantes_para_publicar[]` y `edicion`.

- [x] T319 [US2] Agregar la edición con fe de erratas a `EditarConvocatoria`, `GuardarPuesto`, `QuitarPuesto`, `OrdenarPuestos`, `GuardarCronograma`, `GuardarEvaluacion` y al reemplazo de documentos (FR-006, FR-006a, R-73; deja en verde T305):
    - La guarda permite `publicada` con `postulacion_inicio_en > expresionAhora()`.
    - `fe_de_erratas` obligatoria (máximo 5 000) cuando no es borrador.
    - `Comunicado` de tipo `fe_de_erratas` en la misma transacción, con el título «Fe de erratas: <sección>».
    - Se vuelve a comprobar FR-019 y, si no se cumple, se revierte.
    - Auditoría con el id del comunicado.
- [x] T320 [US2] Hacer que `app/Actions/Municipalidades/CorregirIdentificadorCorto.php` rechace la corrección si existe alguna convocatoria de la municipalidad con `publicada_en` no nula. Ampliar su prueba existente (FR-040; FR-002c de la 001).
- [x] T321 [P] [US2] Crear `resources/js/lib/subida-directa.ts`: `PUT` con `XMLHttpRequest` hacia la URL y las cabeceras que devuelve el servidor (no se escribe ninguna URL a mano), con avance, cancelación y error reintentable (R-67; deja en verde T306).
- [x] T322 [US2] Agregar a `resources/js/pages/rrhh/convocatorias/show.tsx` las pestañas «Cronograma», «Evaluación» y «Comité» con sus componentes en `resources/js/components/convocatorias/` (FR-007 a FR-013):
    - Cronograma: campos `datetime-local` con etiqueta visible, hora de Lima indicada y error por etapa; en cada fin de plazo, la ayuda «23:59 acepta postulaciones hasta las 23:59:59» y la lectura «hasta las HH:MM:59» con `finDePlazo()` (R-63).
    - Evaluación: pesos y puntajes, y la suma visible.
    - Comité: selectores de personal activo, resolución y aviso de miembro desactivado; en una convocatoria que no es borrador, la opción «Reemplazar» por miembro, con un diálogo que pide el nuevo usuario y la resolución (T366).
- [x] T323 [US2] Agregar la pestaña «Documentos» y la publicación (FR-006, FR-015, FR-019):
    - Pestaña «Documentos»: subida con barra de progreso accesible (`progress` con etiqueta), estado `pendiente`, `verificado` o `rechazado` mediante recarga parcial `only: ['documentos']`, y vista previa.
    - Botón «Publicar» con diálogo de confirmación y lista de faltantes.
    - Campo «Fe de erratas» obligatorio cuando `edicion = con_fe_de_erratas`, y avisos de solo lectura cuando no se puede editar.
- [x] T324 🧑 USUARIO [US2] **Panel de Cloudflare, R2**: crear el bucket privado `municas-archivos`, separado de `municas-respaldos`, sin acceso público ni dominio público (`r2.dev` ni propio) (quickstart, «Tareas manuales de infraestructura», paso 1; R-67).
- [x] T325 🧑 USUARIO [US2] **Panel de Cloudflare, R2**: en `municas-archivos`, Settings → CORS Policy, la regla del quickstart: `AllowedOrigins` `https://<DOMINIO>`, `AllowedMethods` `PUT`, `AllowedHeaders` `content-type`, `MaxAgeSeconds` 3600 (paso 2; R-67).
- [x] T326 🧑 USUARIO [US2] **Panel de Cloudflare, R2**: crear un token «Object Read & Write» limitado al bucket `municas-archivos` y guardar el Access Key ID, el Secret y el endpoint S3 de la cuenta en el gestor de contraseñas (paso 3; R-67).
- [x] T327 🧑 USUARIO [US2] **Servidor**: agregar a `/var/www/municas/shared/.env`, con el bloque del quickstart y `read -rs` para las claves, `ARCHIVOS_DRIVER=s3`, `R2_ARCHIVOS_BUCKET`, `R2_ARCHIVOS_ENDPOINT`, `R2_ARCHIVOS_REGION=auto`, `R2_ARCHIVOS_ACCESS_KEY_ID`, `R2_ARCHIVOS_SECRET_ACCESS_KEY` y `MUNICAS_CACHE_CONVOCATORIAS=true`. Comprobar que no haya nombres repetidos con `cut -d= -f1 | sort | uniq -d`. Debe estar hecho antes de fusionar la 004 a `main` (R-67, R-69).

**Checkpoint**: US1 y US2 permiten crear y publicar convocatorias completas.

---

## Phase 5: User Story 3 — El ciudadano encuentra y consulta convocatorias en el portal público (Priority: P1)

**Goal**: catálogo y detalle públicos con filtros, descargas, estado efectivo, cuenta regresiva y caché.

**Independent Test**: las pruebas de T328 a T333 en verde. Sin sesión, a 390 px, filtrar por provincia y estado, abrir el detalle, descargar las bases y ver que la cuenta regresiva no cambia al mover el reloj del dispositivo.

### Tests for User Story 3 ⚠️

- [x] T328 [P] [US3] Prueba `tests/Feature/Portal/CatalogoTest.php` (rojo hasta T336) (US3-1, US3-2, US3-5, US3-6; FR-029, FR-030, FR-037):
    - Solo aparecen las convocatorias que no son borrador, de varias municipalidades.
    - Orden de FR-029; filtros de municipalidad, provincia, estado y texto de cargo combinados; paginación de 20; los filtros en la consulta.
    - Estado efectivo `cerrada` con el estado guardado `en_postulacion` y el cierre ya pasado según la BD.
    - Aviso de municipalidad suspendida o de baja.
    - HTML de los textos libres escapado.
    - El RRHH de otra municipalidad la ve.
- [x] T329 [P] [US3] Prueba `tests/Feature/Portal/DetalleTest.php` (rojo hasta T336) (US3-3, US3-7; FR-031):
    - Las props de `contracts/rutas-http.md`: puestos con requisitos agrupados, cronograma, comunicados en orden, documentos verificados y vigentes, y `hora_servidor`.
    - Ningún dato del comité, versión, clave ni documento pendiente.
    - 404 para un borrador, una convocatoria de otro slug y un ID inexistente.
- [x] T330 [P] [US3] Prueba `tests/Feature/Portal/DescargaTest.php` (rojo hasta T336) (FR-016, R-68):
    - 302 a la URL temporal con `Cache-Control: no-store`.
    - 404 para un borrador, un documento ajeno, uno no verificado y uno reemplazado.
- [x] T331 [P] [US3] Prueba `tests/Feature/Portal/CacheTest.php` (rojo hasta T335), con el almacén `array` (FR-034, SC-004, R-69):
    - Acierto sin consultas.
    - Falla de lectura y de escritura de la caché, reportadas, con datos de MySQL.
    - Interruptor apagado.
    - La invalidación después del commit por cada acción existente de la lista de `contracts/servicios-y-trabajos.md` (US4 a US6 suman las suyas) y por las acciones de la 001 sobre la municipalidad.
    - Clave por versión desplegada.
- [x] T332 [P] [US3] Pruebas Vitest `resources/js/lib/cuenta-regresiva.test.ts` y `resources/js/components/portal/cuenta-regresiva.test.tsx` (rojo hasta T337) (FR-010, FR-032, SC-006, R-63, R-71):
    - Cálculo con `hora_servidor` y `performance.now()` simulado, con el reloj del dispositivo 24 h adelantado.
    - Cero muestra «Postulación cerrada» o «Postulación abierta» sin recargar.
    - Hitos de anuncio en `aria-live` (carga, cada minuto en la última hora, 10 min, 1 min, cero); los dígitos van con `aria-hidden`.
    - `resources/js/lib/fecha.test.ts` amplía la prueba existente con `finDePlazo()`: `2026-12-11T05:00:00Z` da «hasta las 23:59:59» del 10 de diciembre en hora de Lima; un fin a las 12:00 de Lima da «hasta las 11:59:59» (FR-010, R-63).
- [x] T333 [P] [US3] Prueba `tests/Feature/Landing/EnlaceConvocatoriasTest.php` (rojo hasta T339): la landing muestra «Ver convocatorias abiertas» hacia `portal.index` (FR-036).

### Implementation for User Story 3

- [x] T334 [US3] Crear `app/Services/CatalogoDeConvocatorias.php` según `contracts/servicios-y-trabajos.md` y R-69 (FR-029 a FR-031, ADR-09, R-70):
    - `indice()`, `listar()`, `detalle()`, `documento()`, `olvidarIndice()` y `olvidarDetalle()`.
    - Patrón de `CatalogoDePlanes`: `try` de la caché, `report()` y Primary.
    - Claves `portal-convocatorias:{basename(base_path())}:…` y lectura dentro de `sinAislamiento()`.
    - Proyección tipada con `@phpstan-type` solo de campos públicos.
    - Agregar el archivo a la lista cerrada de `sinAislamiento()` en `tests/Arch/AislamientoTest.php`, con el comentario «ADR-09: lectura pública de convocatorias».
- [x] T335 [US3] Invalidar el portal con `DB::afterCommit()` desde las acciones de US1 y US2 que cambian algo visible fuera de borrador (`PublicarConvocatoria`, `EditarConvocatoria`, `GuardarPuesto`, `QuitarPuesto`, `OrdenarPuestos`, `GuardarCronograma`, `GuardarEvaluacion`, `VerificarDocumento`) y desde las de la 001 (`SuspenderMunicipalidad`, `ReactivarMunicipalidad`, `DarDeBajaMunicipalidad`, la edición de la municipalidad y `CorregirIdentificadorCorto`) (FR-034; deja en verde T331).
- [x] T336 [US3] Crear las rutas públicas y sus controladores (FR-016, FR-029 a FR-031, R-72; deja en verde T328 a T330):
    - `routes/portal.php` con `portal.index`, `portal.convocatorias.show` y `portal.documentos.show`; `{municipalidad}` con `[a-z0-9-]{3,40}` y los IDs con `[0-9]+`, sin el middleware `municipalidad`.
    - Cargarlo en `bootstrap/app.php` al final de `then`, después del grupo de RRHH, con middleware `web`.
    - `app/Http/Controllers/PortalController.php` (`index`, `show`) con la prop `hora_servidor` de `RelojDeBaseDeDatos::ahora()`.
    - `app/Http/Controllers/DocumentoPublicoController.php`: 302 y `no-store`.
    - Confirmar que `tests/Arch/SlugsReservadosTest.php` sigue en verde.
- [x] T337 [US3] Crear `resources/js/lib/cuenta-regresiva.ts`, `resources/js/components/portal/cuenta-regresiva.tsx` y `finDePlazo()` en `resources/js/lib/fecha.ts` (FR-010, FR-032, R-63, R-71; deja en verde T332):
    - La base es `hora_servidor`, que avanza con `performance.now()`, y se recalcula en `visibilitychange`.
    - En el SSR se pinta el tiempo calculado en el servidor.
    - Dígitos con `aria-hidden` y una región `aria-live="polite"` con los hitos.
- [x] T338 [US3] Crear los componentes del portal en `resources/js/components/portal/`: `tarjeta-convocatoria`, `filtros` (formulario `GET` con Wayfinder y etiquetas visibles), `insignia-estado` (los 8 estados, con tokens nuevos en `resources/css/app.css` solo si hacen falta, contraste ≥ 4,5:1), `cronograma`, `lista-requisitos` y `comunicados`. Crear las páginas `resources/js/pages/portal/index.tsx` y `resources/js/pages/portal/convocatoria.tsx` (FR-029 a FR-031, FR-035, R-80):
    - Layout `publico-layout.tsx`, con `barra-landing` y `pie-landing`.
    - Tarjetas apiladas a 390 px y tabla desde 1024 px.
    - Logo con tamaño fijo y `loading="lazy"`.
    - Aviso de municipalidad suspendida o de baja, un solo `h1` y tuteo.
- [x] T339 [US3] Mostrar en la landing «Ver convocatorias abiertas» con `portal.index()` en el componente que corresponda de `resources/js/components/landing/`, según el supuesto de la 002 (FR-036; deja en verde T333).

**Checkpoint**: lo publicado ya se ve en el portal; con US1 a US3 hay un producto público mínimo.

---

## Phase 6: User Story 4 — El cronograma mueve los estados y protege el cierre (Priority: P1)

**Goal**: transiciones automáticas cada minuto con la hora de la BD, cierre que nunca se adelanta, prórroga con sustento y reapertura tras una suspensión.

**Independent Test**: las pruebas de T340 y T341 en verde. Una convocatoria con inicio a un minuto pasa sola a «En postulación» y a «Cerrada»; adelantar el cierre se rechaza; la prórroga crea un comunicado y un registro de auditoría.

### Tests for User Story 4 ⚠️

- [x] T340 [P] [US4] Prueba `tests/Feature/Convocatorias/TransicionesTest.php` (rojo hasta T343) (US4-1, US4-2, US4-6, US4-7; FR-017, FR-018, FR-021, SC-005):
    - Las tres transiciones con fechas relativas a la BD.
    - Puesta al día: una `publicada` con el cierre vencido termina en `cerrada` en una corrida.
    - La segunda corrida no cambia nada.
    - Auditoría `convocatoria.transicion_automatica` con `tenant_id` explícito.
    - Las transiciones no definidas se rechazan.
    - Se invalida la caché si cambió algo.
    - `schedule:list` incluye el comando cada minuto.
- [x] T341 [P] [US4] Prueba `tests/Feature/Convocatorias/ProrrogaTest.php` (rojo hasta T345) (US4-3 a US4-5; FR-022 a FR-024, SC-007):
    - Se rechaza un cierre anterior, igual o ya pasado, y una prórroga sin motivo o sin documento verificado.
    - Una prórroga válida ajusta las etapas posteriores, crea el `Comunicado` de tipo `prorroga` con ambos cierres en hora de Lima en el formato «hasta las HH:MM:59» (R-63), guarda la fila en `prorrogas` y audita.
    - Reapertura solo con `afectada_por_suspension` y la evaluación curricular sin empezar.
    - Una prueba recorre todas las clases de `app/Actions/Convocatorias` y verifica que ninguna adelanta `postulacion_cierre_en` de una convocatoria en postulación.

### Implementation for User Story 4

- [x] T342 [US4] Crear la migración de `prorrogas` según `data-model.md` (`cierre_nuevo` con `CHECK cierre_nuevo > cierre_anterior`, `reapertura BOOLEAN`, `motivo TEXT` de máximo 1 000 caracteres validado en la petición, FK a documento y comunicado), el modelo `app/Models/Prorroga.php` con `BelongsToTenant`, su factory y su entrada en el dataset (FR-023).
- [x] T343 [US4] Crear `app/Console/Commands/AvanzarConvocatorias.php` (`municas:avanzar-convocatorias`) según R-65 (FR-018, FR-021; deja en verde T340):
    - Por cada transición, en orden: lee los `id` y hace el `UPDATE` con `whereKey`, el estado de origen y `<= expresionAhora()`.
    - Auditoría por fila.
    - `olvidarIndice()` y `olvidarDetalle()` después del commit.
    - Programarlo en `routes/console.php` con `everyMinute()->withoutOverlapping()`.
- [x] T344 [US4] Crear la acción `RegistrarProrroga` según R-66 y R-74, con su `RegistrarProrrogaRequest` (`cierre_nuevo` en hora de Lima como último minuto incluido, guardado como el minuto siguiente igual que en `GuardarCronogramaRequest` (R-63), `motivo` máximo 1 000, `documento_id` verificado de tipo `sustento_prorroga`, etapas posteriores), `app/Http/Controllers/Rrhh/ProrrogaController.php` y la ruta `rrhh.prorrogas.store` (FR-022 a FR-024; deja en verde T341, salvo la parte de suspensión):
    - `UPDATE` condicional `postulacion_cierre_en < :nuevo AND :nuevo > CURRENT_TIMESTAMP(6)`, mediante `expresionAhora()`.
    - Fila en `prorrogas` y `Comunicado` de tipo `prorroga`.
    - Auditoría `convocatoria.prorrogada` o `.reabierta`.
    - Invalidación del portal.
- [x] T345 [US4] Hacer que `app/Actions/Municipalidades/SuspenderMunicipalidad.php` marque `afectada_por_suspension = true`, en su misma transacción, en las convocatorias de esa municipalidad con `postulacion_inicio_en <= expresionAhora() < postulacion_cierre_en` y estado `publicada` o `en_postulacion`. Ampliar su prueba existente (FR-024, R-74; deja en verde la reapertura de T341).
- [x] T346 [US4] Crear la acción `CambiarEtapasPosteriores` (en postulación o después; solo fechas desde `curricular_inicio_en`, con los fines como último minuto incluido (R-63); `texto_comunicado` obligatorio de máximo 5 000; `Comunicado` de tipo `cambio_cronograma`; invalidación), con la ruta `rrhh.cronograma.posteriores`. Ampliar `EdicionTrasPublicarTest` (FR-006a, R-73).
- [x] T347 [US4] Agregar a `resources/js/pages/rrhh/convocatorias/show.tsx` (FR-018a, FR-023, FR-024):
    - El formulario «Registrar prórroga»: cierre nuevo, motivo, subida del sustento con `subida-directa` y etapas posteriores.
    - «Cambiar etapas posteriores».
    - Estado efectivo y cierre vigente en la cabecera.
    - Aviso cuando la reapertura está disponible.

**Checkpoint**: el ciclo publicado → en postulación → cerrada → en evaluación funciona solo y el cierre está protegido.

---

## Phase 7: User Story 5 — RRHH publica comunicados y fe de erratas, y puede cancelar (Priority: P2)

**Goal**: comunicados inmutables visibles en el detalle y cancelación con sustento.

**Independent Test**: las pruebas de T348 y T349 en verde. Una fe de erratas con PDF aparece en el detalle y no se puede borrar; la cancelación deja «Cancelada» con su comunicado.

### Tests for User Story 5 ⚠️

- [x] T348 [P] [US5] Prueba `tests/Feature/Convocatorias/ComunicadosTest.php` (rojo hasta T350) (US5-1, US5-2, US5-4; FR-025, FR-026):
    - Publicar un `comunicado` o una `fe_de_erratas` con `titulo` de máximo 150, `texto` de máximo 5 000 y PDF opcional verificado.
    - Rechazo en borrador y con tipos del sistema enviados a mano.
    - Ni `update` ni `delete` (Policy y eventos del modelo).
    - Aparece en el detalle público e invalida la caché.
- [x] T349 [P] [US5] Prueba `tests/Feature/Convocatorias/CancelarTest.php` (rojo hasta T351) (US5-3; FR-027):
    - Desde `publicada`, `en_postulacion`, `cerrada` y `en_evaluacion`, con `motivo` (máximo 1 000) y documento `sustento_cancelacion` verificado: queda `cancelada` con `cancelada_en`, comunicado de tipo `cancelacion` y auditoría.
    - Rechazo en borrador y en estados finales.
    - Deja de contar para el límite del plan.

### Implementation for User Story 5

- [x] T350 [US5] Crear la acción `PublicarComunicado`, su `PublicarComunicadoRequest`, `app/Http/Controllers/Rrhh/ComunicadoController.php` (`store`) y la ruta `rrhh.comunicados.store`, sin rutas de edición ni borrado, e invalidar el portal (FR-025, FR-026; deja en verde T348).
- [x] T351 [US5] Crear la acción `CancelarConvocatoria`: guarda de R-66 con el estado en (`publicada`, `en_postulacion`, `cerrada`, `en_evaluacion`), `cancelada_en` con la hora de la BD, comunicado del sistema, auditoría e invalidación. Agregar la ruta `rrhh.convocatorias.cancelar` (FR-027; deja en verde T349).
- [x] T352 [US5] Agregar a `show.tsx` (FR-025, FR-027):
    - La pestaña «Comunicados»: lista por fecha con tipo y el formulario de comunicado o fe de erratas con PDF opcional.
    - La acción «Cancelar convocatoria»: botón de peligro con diálogo que pide motivo y sustento.

**Checkpoint**: la convocatoria publicada comunica sus cambios y puede anularse.

---

## Phase 8: User Story 6 — RRHH crea una convocatoria a partir de una anterior (Priority: P2)

**Goal**: volver a convocar una plaza sin reescribir puestos ni requisitos.

**Independent Test**: la prueba de T353 en verde. Desde una convocatoria con dos puestos se obtiene un borrador con los mismos puestos y requisitos, sin fechas, comité ni documentos.

### Tests for User Story 6 ⚠️

- [x] T353 [P] [US6] Prueba `tests/Feature/Convocatorias/CopiarTest.php` (rojo hasta T354) (US6-1 a US6-4; FR-028):
    - Copia objeto, bonificaciones, puestos, requisitos (con `id` nuevos) y etapas de evaluación.
    - No copia fechas, comité, documentos, comunicados, prórrogas ni `afectada_por_suspension`.
    - `origen_id` y la auditoría `convocatoria.copiada`.
    - Editar la copia no cambia la original.
    - El origen de otra municipalidad da 404.
    - El código nuevo debe ser único.

### Implementation for User Story 6

- [x] T354 [US6] Crear la acción `CopiarConvocatoria` (R-76) y la ruta `rrhh.convocatorias.copiar`, con `codigo` nuevo validado como en `GuardarConvocatoriaRequest` y redirección al borrador (FR-028; deja en verde T353).
- [x] T355 [US6] Agregar en `show.tsx` la acción «Nueva convocatoria a partir de esta», con un diálogo que pide el código nuevo y explica qué se copia y qué no (FR-028).

**Checkpoint**: volver a convocar toma minutos (SC-002).

---

## Phase 9: User Story 7 — Página pública de cada municipalidad (Priority: P3)

**Goal**: `/{identificador}` con el nombre, el logo y las convocatorias de esa municipalidad.

**Independent Test**: la prueba de T356 en verde. `/{slug}` sin sesión muestra solo las convocatorias de esa municipalidad; un slug inexistente da 404.

### Tests for User Story 7 ⚠️

- [x] T356 [P] [US7] Prueba `tests/Feature/Portal/MunicipalidadTest.php` (rojo hasta T357) (US7-1 a US7-3; FR-033):
    - Razón social, logo, provincia y solo sus convocatorias que no son borrador.
    - Los filtros sin el de municipalidad.
    - Aviso de suspendida o de baja.
    - 404 para un slug inexistente.
    - `/dashboard`, `/convocatorias` y demás rutas de primer nivel no las captura `/{municipalidad}`.

### Implementation for User Story 7

- [x] T357 [US7] Agregar `PortalController@municipalidad` y la ruta `portal.municipalidad` en `routes/portal.php`, con datos de `CatalogoDeConvocatorias` (FR-033, R-72; deja en verde T356).
- [x] T358 [US7] Crear `resources/js/pages/portal/municipalidad.tsx`, que reutiliza los componentes de T338 y muestra la cabecera con el logo y la razón social (FR-033, FR-035).

**Checkpoint**: las siete historias están completas.

---

## Phase 10: Polish & Cross-Cutting Concerns

- [x] T359 Completar `tests/Feature/Convocatorias/AccesoTest.php` con un dataset generado desde `Route::getRoutes()` para todas las rutas `rrhh.convocatorias.*`, `rrhh.puestos.*`, `rrhh.cronograma.*`, `rrhh.evaluacion.*`, `rrhh.comite.*`, `rrhh.documentos.*`, `rrhh.comunicados.*` y `rrhh.prorrogas.*`: 403 por rol y 404 cruzado en cada una (FR-005, FR-038, SC-008).
- [x] T360 [P] Completar `docs/operacion.md` con (R-65, R-67, R-69, R-62):
    - El bucket `municas-archivos`: CORS, rotación del token y qué no se borra.
    - Las tareas `municas:avanzar-convocatorias` y `municas:limpiar-documentos-pendientes`.
    - El interruptor `MUNICAS_CACHE_CONVOCATORIAS` y cómo medir con la caché apagada.
    - Cómo actualizar el catálogo del INEI con una migración nueva, sin editar la que ya corrió.
- [x] T361 [P] Si T338 agregó tokens de insignias de estado, documentarlos en `docs/design.md` con la versión 1.5.0 (componentes: insignias de los 8 estados de la convocatoria; portal público) (R-80).
- [x] T362 [P] Crear `specs/004-convocatorias-portal/checklists/verificacion-manual.md` con los escenarios 1 a 17 y las comprobaciones P1 a P5 de `quickstart.md`, con columnas Resultado, Evidencia y Fecha. Las capturas se citan por nombre y no van al repositorio.
- [x] T363 🧑 USUARIO Recorrer en local los escenarios 1 a 17 de `quickstart.md` y registrarlos en `checklists/verificacion-manual.md`. Incluye las pantallas del panel, que requieren sesión: las revisa el usuario (Regla 11), con teclado, NVDA o Narrador, y Lighthouse a 390, 768 y 1024 px (SC-001, SC-009, SC-010, SC-011).
- [x] T364 🧑 USUARIO **Producción**, tras fusionar la 004 a `main` (requiere T324 a T327): comprobar P1 a P4 de `quickstart.md` (P5 se ejecuta en la sesión de pruebas de carga) y que `Provincia::count()` sea 196, y registrarlo en `checklists/verificacion-manual.md` (FR-016, FR-034, SC-003, R-67, R-68).
- [x] T367 [P] Crear el script k6 `tests/carga/portal.js` (k6 aprobado el 2026-11-14) para SC-003: 1 000 visitantes virtuales durante el último minuto antes de un cierre, repartidos entre `/convocatorias` con filtros y el detalle de una convocatoria en postulación; la URL base y los identificadores salen de variables de entorno (`__ENV.BASE_URL`, sin dominio escrito); umbrales `http_req_duration: ['p(95)<1000']` y `http_req_failed: ['rate==0']`; un comentario inicial con cómo ejecutarlo. Se comprueba con `k6 inspect tests/carga/portal.js`; la ejecución contra producción queda para la sesión de pruebas de carga (quickstart, P5) (SC-003, R-79).
- [x] T368 Hacer que `tests/Arch/AislamientoTest.php` pase también cuando se corre solo (`php artisan test tests/Arch/AislamientoTest.php`). Hoy falla «todo modelo con columna tenant_id usa BelongsToTenant» porque `municas_test` queda a medio revertir tras las pruebas de `tests/Migraciones` (`DatabaseMigrations`) y ese archivo no vuelve a migrar. Detectado al implementar la Phase 2 (2026-11-26); anotado a pedido del usuario para corregirlo en el cierre.
- [x] T369 En `/convocatorias` (y en la página de cada municipalidad), sin filtros aplicados y sin resultados, mostrar «Todavía no hay convocatorias publicadas.» sin el botón «Ver todas las convocatorias»; el mensaje «No encontramos convocatorias con esos filtros.» queda solo cuando hay filtros. Prueba Vitest en `resources/js/components/portal/resultados.test.tsx`. Detectado en la prueba manual (2026-11-29); anotado a pedido del usuario.
- [x] T370 En producción (R2), «Ver» del panel RRHH y el enlace del portal descargan el PDF en vez de abrirlo. `AlmacenDeDocumentos::urlDeDescarga()` firma `ResponseContentType=application/pdf` y `ResponseContentDisposition=inline; filename="<nombre visible>.pdf"`, con el nombre saneado y codificado según RFC 6266 (`filename*` en UTF-8 si no es ASCII). Prueba en `tests/Unit/AlmacenDeDocumentosTest.php` que verifica esos parámetros en la URL firmada. Detectado en la prueba manual (2026-11-29); anotado a pedido del usuario.
- [x] T365 Cerrar la feature: revisar que `checklists/verificacion-manual.md` esté completa, correr `composer check` y `npm run check`, y resumir resultados y pendientes (SC-001 a SC-011). Pendientes conocidos: el respaldo de `municas-archivos`, que se decide en la 005, y la ejecución de `tests/carga/portal.js` contra producción en la sesión de pruebas de carga.

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: sin dependencias. T281 bloquea T286.
- **Foundational (Phase 2)**: depende de Setup; bloquea todas las historias.
- **US1 (Phase 3)**: tras Foundational.
- **US2 (Phase 4)**: tras US1 (usa sus acciones y la pantalla `show`). Las tareas 🧑 T324 a T327 se pueden hacer en cualquier momento antes de fusionar a `main`.
- **US3 (Phase 5)**: tras Foundational para el catálogo (las pruebas crean convocatorias con factories); T330 y T335 necesitan los documentos y las acciones de US2.
- **US4 (Phase 6)**: tras US2 (la prórroga usa la subida de documentos y los comunicados). El comando (T343) solo depende de Foundational.
- **US5 (Phase 7)** y **US6 (Phase 8)**: tras US2; independientes entre sí.
- **US7 (Phase 9)**: tras US3.
- **Polish (Phase 10)**: tras todas las historias; T364 tras fusionar y con T324 a T327 hechas.

### Within Each User Story

- Pruebas primero, en rojo hasta la tarea indicada; luego migraciones, modelos, servicios, acciones, controladores y pantallas.
- `resources/js/lib/fecha.ts` lo toca T337; `resources/js/pages/rrhh/convocatorias/show.tsx` lo tocan T298, T322, T323, T347, T352 y T355; `routes/rrhh.php`, T297, T311 a T313, T366, T315, T318, T344, T346, T350, T351 y T354; `routes/console.php`, T316 y T343; `tests/Arch/AislamientoTest.php`, T284 y T334; `tests/Datasets/ModelosConTenant.php`, T290, T309 y T342. Esas tareas no se hacen en paralelo entre sí.

### Parallel Opportunities

- Setup: T279, T280 y T281 (tras T278 para el disco `s3`).
- Foundational: T282, T283 y T284; T288 junto con T285.
- US2: las pruebas T299 a T306; T307, T310 y T321.
- US3: las pruebas T328 a T333.
- US4: T340 y T341. US5: T348 y T349. US5 y US6 en paralelo entre sí.
- Polish: T360, T361, T362 y T367.

---

## Parallel Example: User Story 2

```bash
# Pruebas de US2 juntas (en rojo):
Task: "T299 CronogramaTest en tests/Feature/Convocatorias/"
Task: "T300 DiasHabilesTest en tests/Unit/"
Task: "T301 EvaluacionTest en tests/Feature/Convocatorias/"
Task: "T302 ComiteTest en tests/Feature/Convocatorias/"
Task: "T303 DocumentosTest en tests/Feature/Convocatorias/"
Task: "T306 subida-directa.test.ts en resources/js/lib/"

# Piezas sin dependencias entre sí:
Task: "T307 enums de evaluación, comité, documentos y comunicados en app/Enums/"
Task: "T310 DiasHabiles en app/Services/"
Task: "T321 subida-directa.ts en resources/js/lib/"
```

## Parallel Example: User Story 3

```bash
Task: "T328 CatalogoTest en tests/Feature/Portal/"
Task: "T329 DetalleTest en tests/Feature/Portal/"
Task: "T330 DescargaTest en tests/Feature/Portal/"
Task: "T331 CacheTest en tests/Feature/Portal/"
Task: "T332 cuenta-regresiva.test.ts y .test.tsx"
Task: "T333 EnlaceConvocatoriasTest en tests/Feature/Landing/"
```

---

## Implementation Strategy

### MVP First (US1 + US2 + US3)

1. Fases 1 y 2.
2. US1: borradores con puestos y requisitos.
3. US2: configurar y publicar (y en paralelo, T324 a T327 del usuario).
4. US3: portal y detalle.
5. **Validar**: escenarios 1 a 6 de `quickstart.md`. Con el inicio de postulación lejano en el futuro, el MVP se puede desplegar aunque US4 no esté: el estado efectivo (R-64) ya muestra bien la convocatoria, pero el estado guardado no avanza hasta T343. Por eso no conviene fusionar a `main` sin US4 si hay convocatorias reales.

### Incremental Delivery

1. MVP → US4 (cierre protegido y transiciones): con esto la convocatoria puede vivir en producción.
2. US5 (comunicados y cancelación) y US6 (copiar), en paralelo.
3. US7 (página de la municipalidad).
4. Polish y validación manual (T362 a T365, con T367 antes de T365).

---

## Notes

- [P] = archivos distintos y sin dependencias pendientes.
- La etiqueta [USn] traza cada tarea a su historia; cada historia se prueba sola con sus pruebas.
- Las pruebas fallan antes de implementar y el commit de la prueba lo declara («rojo esperado hasta Txxx»).
- Detente en cada checkpoint para validar la historia.
- Si una tarea exige una decisión que los documentos no cubren o contradice la constitución, DETENTE y pregunta (`tmp-impl-reglas.md`, regla 4).
