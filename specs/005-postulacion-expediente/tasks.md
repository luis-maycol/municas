---
description: 'Lista de tareas de la feature 005: postulación y expediente del postulante'
---

# Tasks: Postulación y expediente del postulante

**Input**: documentos de diseño en `/specs/005-postulacion-expediente/`

**Prerequisites**: [plan.md](./plan.md), [spec.md](./spec.md), [research.md](./research.md), [data-model.md](./data-model.md), [contracts/](./contracts/), [quickstart.md](./quickstart.md)

**Tests**: SÍ se incluyen (Principio VI y la matriz de [quickstart.md](./quickstart.md)). Cada prueba se escribe primero y queda en rojo hasta la tarea indicada. Lo visual, la accesibilidad, la constancia impresa y la infraestructura se verifican a mano en `checklists/verificacion-manual.md` (Complexity Tracking de `plan.md`).

**Organization**: una fase por historia, en el orden de prioridad de la spec (US1 a US3 son P1; US4 a US6, P2; US7, P3). Las tareas manuales llevan la marca 🧑 USUARIO. La numeración sigue a la 004 (que terminó en T370) y empieza en T371.

## Formato: `[ID] [P?] [Story] Descripción`

- **[P]**: puede ejecutarse en paralelo (archivos distintos, sin dependencias pendientes)
- **[Story]**: historia a la que pertenece (US1…US7)
- **🧑 USUARIO**: la ejecuta el usuario, en los paneles o el servidor indicados
- Cada tarea cita su requisito (FR/SC/R) y es un commit propio: `T3NN: descripción` o `T4NN: descripción`, en español (Principio IX)

## Convenciones que aplican a TODAS las tareas

- `tmp-impl-reglas.md`: un commit por tarea, con la casilla marcada en el mismo commit; sin `git push`; pruebas primero; `composer check` y `npm run check` antes de cada commit, salvo el rojo esperado ya declarado.
- **Hora de negocio**: solo de `App\Services\RelojDeBaseDeDatos` (`ahora()` para mostrar o redactar mensajes, `expresionAhora()` dentro del `WHERE` para decidir); nunca `now()` ni `Carbon::now()`. Nunca `lockForUpdate()` sobre `convocatorias` (Principio II, R-84).
- **Pruebas de plazo**: crean las fechas relativas a `SELECT CURRENT_TIMESTAMP(6)` y nunca usan `travelTo()` para fijar el plazo.
- **SQL crudo**: solo en `app/Actions/Postulaciones/ConfirmarPostulacion.php` (R-84, lista cerrada de `tests/Arch/AislamientoTest.php`), con `tenant_id` explícito en el `WHERE`. Los `CHECK` viven en las migraciones.
- **Modelos con tenant**: todo modelo nuevo con tenant usa `BelongsToTenant`, declara `#[Table('...')]` con el nombre de su migración, usa `#[Fillable]`, `@property` y `casts()`, tiene factory y entra al dataset `tests/Datasets/ModelosConTenant.php` en la misma tarea que lo crea (R-96).
- **Acciones**: una transacción por acción; guarda de hora en la propia sentencia (R-84); auditoría con `App\Services\Auditor` que identifica la postulación por su código, nunca con DNI completo, nombres ni contenido (FR-035).
- **Jobs**: `ConTenant`, `ShouldQueue` y `ShouldDispatchAfterCommit`, con solo IDs en la carga (R-93).
- **Datos personales**: nada de la postulación pasa por `Cache::`. Toda respuesta de las rutas nuevas lleva `Cache-Control: no-store, private` (middleware `sin.cache`, T389). Nada se guarda en `localStorage` ni en `sessionStorage` (R-93).
- **Restricciones de la 003 en pruebas**: no requieren Redis, SSR ni R2. Se usan el almacén `array`, la cola `sync`, `INERTIA_SSR_ENABLED=false` y `Storage::fake('archivos')`.
- **Interfaz**: según `docs/design.md` (R-97), con colores solo como tokens de `resources/css/app.css` y rutas solo con Wayfinder (`@/actions/...`, `@/routes/...`). Tuteo con el postulante y trato neutro en selección. Fechas con `resources/js/lib/fecha.ts` y cuenta regresiva con `resources/js/lib/cuenta-regresiva.ts`.
- **Tareas 🧑 USUARIO**: no llevan contraseñas, llaves ni tokens al chat ni a ningún archivo. Su commit solo marca la casilla y registra la evidencia.

---

## Phase 1: Setup (infraestructura compartida)

**Purpose**: dependencia aprobada, configuración y textos legales.

- [x] T371 Instalar `barryvdh/laravel-dompdf` con `composer require barryvdh/laravel-dompdf:^3`. Es la dependencia aprobada por el usuario el 2026-11-30 y justificada en el Complexity Tracking de `plan.md`. Declarar `bacon/bacon-qr-code` con `composer require bacon/bacon-qr-code:^3.1`, que ya está instalada por Fortify y no debe instalar nada nuevo; comprobarlo con `composer show bacon/bacon-qr-code` antes y después (R-88).
- [x] T372 [P] Ampliar `config/municas.php` con un bloque comentado «Postulaciones y expedientes» (FR-005, FR-016, FR-017a, R-87, R-92, R-94):
    - `sustento_max_bytes = 10485760`, `expediente_max_bytes = 52428800` y `expediente_max_archivos = 40`.
    - `sustentos_reemplazados_dias = 7` y `aviso_cierre_minutos = 15`.
    - `aviso_almacenamiento = [80, 100]` y `aviso_almacenamiento_cache_segundos = 600`.
    - `cola_verificacion = 'verificacion'` y `cola_constancias = 'constancias'`.
- [x] T373 [P] Redactar los cinco textos legales en `database/data/textos-legales/`, como archivos `{clave}-2026-12.md` en texto plano con una cabecera `titulo:` (FR-019, FR-020, R-89):
    - `dj_impedimento`: no tener impedimento para contratar con el Estado.
    - `dj_antecedentes`: no tener antecedentes penales ni judiciales que impidan la contratación.
    - `dj_veracidad`: veracidad de la información y de los documentos presentados.
    - `dj_nepotismo`: ausencia de nepotismo (Ley 26771).
    - `consentimiento_datos`: tratamiento de datos personales (Ley 29733). Lleva el marcador `{municipalidad}` como responsable e indica la finalidad (gestión de este concurso CAS), el plazo de conservación (el del proceso y su archivo), el derecho a la transparencia del concurso y cómo ejercer los derechos ARCO (correo de `municas.correo_contacto`).

    Cada texto debe ser claro y en español, sin jerga, y aclarar que la aceptación electrónica tiene valor de declaración jurada.

- [x] T374 🧑 USUARIO Revisar los cinco textos de T373 (con asesoría legal o con el RRHH de la visita) y aprobarlos o pedir cambios antes de fusionar a `main`. Registrar la aprobación en `checklists/verificacion-manual.md` (FR-019, FR-020, Assumptions de la spec).

---

## Phase 2: Foundational (prerrequisitos que bloquean las historias)

**Purpose**: tablas, modelos, huella, inspector de PDF, sello, textos vigentes y grupos de rutas.

**⚠️ CRITICAL**: ninguna historia empieza antes de terminar esta fase.

### Tests (Foundational) ⚠️

- [x] T375 [P] Prueba `tests/Unit/HuellaDeExpedienteTest.php` (rojo hasta T384), según R-86:
    - El mismo contenido con las claves en otro orden da la misma huella.
    - Cambiar una declaración, un SHA-256 de sustento, la identidad o una aceptación cambia la huella.
    - La canónica no escapa Unicode ni barras.
    - Un decimal en el contenido lanza una excepción.
    - Hay un vector conocido: contenido fijo y huella esperada escrita en la prueba.
- [x] T376 [P] Prueba `tests/Unit/InspectorDePdfTest.php` (rojo hasta T385), con `Storage::fake('archivos')` y PDF mínimos armados en la prueba (R-87):
    - Un PDF válido tiene cabecera y fin válidos, el SHA-256 correcto y las páginas contadas con `/Type /Page`.
    - Sin `%%EOF`, `fin_valido` es falso.
    - Con `/Encrypt`, `cifrado` es verdadero.
    - Un JPEG tiene cabecera inválida.
    - Un PDF con object streams devuelve `paginas` nula.
    - Un objeto inexistente devuelve `null`.

    Las pruebas existentes de `VerificarDocumento` siguen en verde.

- [x] T377 [P] Prueba `tests/Unit/SelloIntegridadFirmadorTest.php` (rojo hasta T387): el sello es `hash('sha256', "{codigo}|{numero}|{enviada_en Y-m-d\TH:i:s.u\Z}|{huella}")` y `verificar()` devuelve verdadero o falso según coincida (R-86, R-88).
- [x] T378 [P] Ampliar las listas cerradas de `tests/Arch/AislamientoTest.php` (R-96); debe seguir en verde:
    - SQL crudo y `CURRENT_TIMESTAMP`: suma `app/Actions/Postulaciones/ConfirmarPostulacion.php`.
    - `sinAislamiento()`: suma `app/Services/PostulacionesDelPostulante.php` (ADR-10).
    - Modelos sin tenant: suma `App\Models\TextoLegal`.
- [x] T379 [P] Prueba `tests/Migraciones/TextosLegalesTest.php` (rojo hasta T383): hay una fila por cada clave de `ClaveTextoLegal` en la versión `2026-12`, cada `sha256` coincide con su `contenido`, y correr de nuevo la migración de datos no duplica filas (R-89).

### Implementation (Foundational)

- [x] T380 [P] Crear en `app/Enums` los enums nuevos con `label()` en español, como los de la 004 (data-model.md):
    - `EstadoPostulacion`: `borrador`, `enviada` y `retirada`.
    - `EstadoSustento`: `pendiente` («Subiendo»), `subido`, `verificado` y `rechazado`.
    - `TipoBonificacion`: `discapacidad` y `ffaa`.
    - `TipoAceptacion`: `declaracion_ley`, `formato_convocatoria` y `consentimiento_datos`.
    - `ClaveTextoLegal`: `dj_impedimento`, `dj_antecedentes`, `dj_veracidad`, `dj_nepotismo` y `consentimiento_datos`.
- [x] T381 Crear las migraciones según `data-model.md` (R-78 de la 004: solo tablas nuevas, índices y FK), en este orden:
    - **`textos_legales`**: `clave VARCHAR(30)`, `version VARCHAR(20)` con UNIQUE (`clave`, `version`), `titulo VARCHAR(150)`, `contenido TEXT`, `sha256 CHAR(64)` y `vigente_desde DATETIME(6)`.
    - **`postulaciones`**:
        - `tenant_id`, `convocatoria_id`, `postulante_id` y `puesto_id` (FK `restrictOnDelete`).
        - `codigo CHAR(10)` UNIQUE.
        - `estado VARCHAR(12)` y `borrador JSON`.
        - `revision INT UNSIGNED` por defecto 0, `revision_enviada INT UNSIGNED` nulo y `ultima_version SMALLINT UNSIGNED` por defecto 0.
        - `puesto_vigente_id` nulo (FK a `puestos`).
        - `primer_envio_en`, `ultimo_envio_en` y `retirada_en` como `DATETIME(6)` nulos.
        - **UNIQUE (`convocatoria_id`, `postulante_id`)** e índices (`tenant_id`, `convocatoria_id`, `estado`, `puesto_vigente_id`) y (`postulante_id`, `estado`).
        - `CHECK (estado = 'borrador') = (ultima_version = 0)` y `CHECK estado <> 'retirada' OR retirada_en IS NOT NULL`.
    - **`versiones_postulacion`**:
        - `numero SMALLINT UNSIGNED` con UNIQUE (`postulacion_id`, `numero`) y `CHECK numero >= 1`; `revision INT UNSIGNED` con UNIQUE (`postulacion_id`, `revision`).
        - `puesto_id` y `enviada_en DATETIME(6)`.
        - `contenido JSON`, `huella_expediente CHAR(64)`, `sello CHAR(64)` nulo e `ip VARCHAR(45)`.
        - `bonificacion_discapacidad` y `bonificacion_ffaa` como `BOOLEAN`.
        - `constancia_clave VARCHAR(255)` nulo, `constancia_generada_en DATETIME(6)` nulo y `constancia_bytes INT UNSIGNED` nulo.
        - `created_at DATETIME(6)`, sin `updated_at`.
    - **`sustentos`**:
        - `requisito_id` nulo (FK) y `bonificacion VARCHAR(20)` nulo.
        - `nombre VARCHAR(150)` y `clave VARCHAR(255)` UNIQUE.
        - `tamano_declarado_bytes INT UNSIGNED` y `sha256_declarado CHAR(64)`.
        - `estado VARCHAR(12)`, `tamano_bytes` nulo, `sha256 CHAR(64)` nulo, `paginas SMALLINT UNSIGNED` nulo y `motivo_rechazo VARCHAR(255)` nulo.
        - `subido_en`, `verificado_en`, `desvinculado_en` y `borrado_en` como `DATETIME(6)` nulos.
        - `CHECK (requisito_id IS NULL) <> (bonificacion IS NULL)` y `CHECK tamano_declarado_bytes BETWEEN 1 AND 52428800`.
        - `CHECK estado <> 'verificado' OR (sha256 IS NOT NULL AND tamano_bytes IS NOT NULL AND sha256 = sha256_declarado)`.
        - Índices (`postulacion_id`, `desvinculado_en`) y (`tenant_id`, `estado`, `borrado_en`).
    - **`version_sustento`**: PK (`version_postulacion_id`, `sustento_id`) y un índice en `sustento_id`.
    - **`aceptaciones`**:
        - `version_postulacion_id`, `postulante_id`, `tipo VARCHAR(25)`, `texto_legal_id` nulo y `documento_convocatoria_id` nulo.
        - `sha256_contenido CHAR(64)`, `aceptada_en DATETIME(6)` e `ip VARCHAR(45)`.
        - `referencia_id BIGINT UNSIGNED NOT NULL`, generada y guardada (`storedAs`) con `COALESCE(texto_legal_id, documento_convocatoria_id)`.
        - `CHECK (tipo = 'formato_convocatoria') = (documento_convocatoria_id IS NOT NULL)` y `CHECK (tipo = 'formato_convocatoria') = (texto_legal_id IS NULL)`.
        - UNIQUE (`version_postulacion_id`, `tipo`, `referencia_id`).
    - **Migración aparte, al final**: la FK `postulaciones.version_vigente_id` → `versiones_postulacion`.
- [x] T382 Crear los modelos y sus factories, y sumar los modelos con tenant a `tests/Datasets/ModelosConTenant.php` (data-model.md, R-96):
    - **Modelos con tenant**: `app/Models/Postulacion.php`, `VersionPostulacion.php`, `Sustento.php` y `Aceptacion.php`, con `BelongsToTenant`.
    - **Modelo de plataforma**: `TextoLegal.php`, sin tenant.
    - **`Postulacion::codigoNuevo()`**: 10 caracteres del alfabeto Crockford base32 (`0123456789ABCDEFGHJKMNPQRSTVWXYZ`) con `random_int`, y `codigoVisible()` como `XXXXX-XXXXX`.
    - **Inmutables**: `VersionPostulacion` solo admite pasar de nulo a valor en `sello`, `constancia_clave`, `constancia_generada_en` y `constancia_bytes`; `Aceptacion` lanza una excepción en `updating` y `deleting`.
    - **Relaciones**: las de data-model.md, incluida la `belongsToMany` por `version_sustento`; además `Convocatoria::postulaciones()`.
    - **Factories con estados**: `Postulacion` (`borrador`, `enviada`, `retirada` y un borrador completo para un puesto); `VersionPostulacion`; `Sustento` (`pendiente`, `subido`, `verificado` y `rechazado`); `Aceptacion`.
- [x] T383 Crear la migración de datos `database/migrations/…_cargar_textos_legales.php`, posterior a T381. Lee `database/data/textos-legales/*.md`, separa la cabecera `titulo:`, calcula `sha256` del contenido y hace `upsert` por (`clave`, `version`) con `vigente_desde` igual a la hora de la migración. `down()` queda vacío. Deja en verde T379 (R-89).
- [x] T384 [P] Crear `app/Services/HuellaDeExpediente.php` con `canonica(array): string` (claves ordenadas de forma recursiva, `JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES`, excepción ante decimales) y `calcular(array): string` (SHA-256 hex). `contenido(...)` se completa en US1 a US3. Deja en verde T375 (R-86).
- [x] T385 [P] Extraer `app/Services/InspectorDePdf.php` de `app/Jobs/VerificarDocumento.php` (R-87):
    - Expone `inspeccionar(string $clave): ?InspeccionDePdf`, un objeto de valor con `tamano`, `sha256`, `cabecera_valida`, `fin_valido`, `cifrado` y `paginas`.
    - Lee por partes de 1 MB, busca `%%EOF` en el último bloque y `/Encrypt`, y cuenta `/Type\s*/Page\b` (sin `s`).
    - `VerificarDocumento` pasa a usarlo sin cambiar su comportamiento y a la cola `config('municas.cola_verificacion')`.
    - En el mismo commit, `AppServiceProvider` registra `DevCommands::artisan('queue:listen --tries=1 --timeout=0 --queue=verificacion,constancias,default', 'queue')` para que `composer run dev` atienda las colas nuevas, con una prueba en `tests/Feature/Console/ColasDeDesarrolloTest.php` (R-94).

    Deja en verde T376 con las pruebas de la 004 en verde.

- [x] T386 [P] Generalizar `app/Services/AlmacenDeDocumentos.php` (R-88, `contracts/servicios-y-trabajos.md`):
    - `urlDeDescarga(string $clave, string $nombre)` con la misma disposición `inline` de T370. Se adaptan `Rrhh\DocumentoController`, `DocumentoPublicoController` y `tests/Unit/AlmacenDeDocumentosTest.php`.
    - Método nuevo `guardar(string $clave, string $contenido)`, que escribe con `ContentType: application/pdf` y solo lo usa la constancia.
- [x] T387 [P] Crear la firma documental (Regla 9, R-88). Deja en verde T377:
    - La interfaz `app/Contracts/FirmadorDocumental.php` con `sellar(DatosDeConstancia): SelloDocumental` y `verificar(DatosDeConstancia, string): bool`.
    - Los objetos de valor `app/Support/DatosDeConstancia.php` y `SelloDocumental.php`, junto a los existentes, o en `app/Services` si `app/Support` no existe.
    - El adaptador `app/Services/SelloIntegridadFirmador.php`, enlazado en `AppServiceProvider`.
- [x] T388 Crear `app/Services/TextosLegalesVigentes.php` con `vigentes(Municipalidad): list<TextoLegalRellenado>` (R-89):
    - Por cada clave toma la versión de mayor `vigente_desde` con `vigente_desde <= expresionAhora()`.
    - Reemplaza `{municipalidad}` con la razón social y calcula el SHA-256 del texto rellenado.

    Prueba en `tests/Feature/Postulaciones/TextosLegalesVigentesTest.php`.

- [x] T389 Registrar los grupos de rutas en `bootstrap/app.php`, antes del grupo del portal (R-82, R-90, R-93, `contracts/rutas-http.md`):
    - **Middleware nuevo** `app/Http/Middleware/LeerDelPrimary.php` (alias `leer.primary`, con `DB::connection()->useWriteConnectionWhenReading()`), en los grupos `postulacion` y `seleccion`; T401 y T427 lo agregan a sus rutas (R-90, R-94).
    - **Middleware nuevo** `app/Http/Middleware/SinCache.php` (alias `sin.cache`), que fija `Cache-Control: no-store, private`.
    - **`routes/postulacion.php`**: prefijo `{municipalidad}/convocatorias/{convocatoria}/postulacion`, nombre `postulacion.`, middleware `web`, `auth`, `verified`, `municipalidad`, `rol:postulante` y `sin.cache`. Restricciones `{municipalidad}` `[a-z0-9-]{3,40}` y `{convocatoria}` `[0-9]+`.
    - **`routes/seleccion.php`**: prefijo `{municipalidad:slug}/seleccion`, nombre `seleccion.`, middleware `web`, `auth`, `municipalidad`, `rol:rrhh,evaluador` y `sin.cache`.
    - Los dos archivos quedan con un comentario de cabecera como los demás y sin rutas todavía.
    - Prueba en `tests/Feature/Postulaciones/SinCacheTest.php`: una ruta de prueba con `sin.cache` devuelve la cabecera. T438 la amplía a todas las rutas.

**Checkpoint**: base lista; las historias pueden empezar.

---

## Phase 3: User Story 1 — El postulante envía su postulación en plazo y recibe su constancia (Priority: P1) 🎯 MVP

**Goal**: iniciar la postulación eligiendo el puesto, enviarla con la decisión de plazo en la BD, sin duplicados, y obtener la constancia en PDF y su verificación pública.

**Independent Test**: escenarios 1, 5, 6 y 9 de `quickstart.md`. Las pruebas arman con factories un borrador completo (respuestas, sustentos verificados y declaraciones marcadas).

### Tests for User Story 1 ⚠️

- [x] T390 [P] [US1] Prueba `tests/Feature/Postulaciones/IniciarPostulacionTest.php` (rojo hasta T397) (FR-001, FR-004, FR-006, R-83):
    - Un postulante verificado elige un puesto de la convocatoria y queda un borrador con código.
    - Una segunda llamada, con otro puesto, devuelve la misma postulación. Si está enviada, redirige a la confirmación.
    - Un `INSERT` directo duplicado lanza `UniqueConstraintViolationException`.
    - Sin verificar el correo, se redirige a la verificación.
    - RRHH, evaluador y Súper Admin reciben 403.
    - Un slug de otra municipalidad para la convocatoria da 404.
    - Una convocatoria publicada antes del inicio, una cerrada o una de municipalidad suspendida no permite iniciar y responde con el mensaje.
    - Un puesto de otra convocatoria da 422.
- [x] T391 [P] [US1] Prueba `tests/Feature/Postulaciones/CierreDelEnvioTest.php` (rojo hasta T398), con la hora relativa a `SELECT CURRENT_TIMESTAMP(6)` (FR-002 a FR-004, SC-002, R-84):
    - Con el cierre en la hora de la BD + 2 s, el envío se acepta y `enviada_en < postulacion_cierre_en`.
    - Con el cierre en la hora de la BD − 1 µs, se rechaza con «La postulación cerró a las HH:MM:59 del DD/MM/AAAA» (hora de Lima del minuto anterior al fin guardado), no se crea ninguna versión y se audita `postulacion.rechazada_por_plazo`.
    - `travelTo()` un día antes o después no cambia ninguno de los dos resultados.
    - Una prórroga aplicada entre la carga del asistente y el envío hace que el envío se acepte.
    - Una municipalidad suspendida o una convocatoria cancelada rechazan el envío.
    - Una `revision` distinta de la guardada da 422 en `revision`.
    - Reintentar, ya pasado el cierre, la revisión de un envío aceptado devuelve su constancia, sin rechazo ni auditoría de rechazo.
- [x] T392 [P] [US1] Prueba `tests/Feature/Postulaciones/EnvioIdempotenteTest.php` (rojo hasta T398) (FR-007, SC-004, R-83):
    - Dos envíos de la misma revisión dejan una sola versión, con el mismo código y el mismo número.
    - Con la versión de esa revisión ya insertada antes de llamar a la acción (simula la carrera), la acción captura el `UNIQUE` y devuelve la existente.
    - Una revisión distinta con el mismo número responde «Se envió otra versión desde otra ventana; revisa tu postulación».
    - El reintento devuelve la existente aunque después haya cambiado un texto legal o se haya rechazado un sustento.
    - En `tests/Migraciones/` (sin la transacción de `RefreshDatabase`): el envío corre en `READ COMMITTED` y su primera sentencia bloquea la fila de la postulación, no la de la convocatoria.
- [x] T393 [P] [US1] Prueba `tests/Feature/Postulaciones/ConstanciaTest.php` (rojo hasta T400), con la cola `sync` y `Storage::fake('archivos')` (FR-024, FR-026, R-88):
    - Después del envío, la versión tiene `constancia_clave` y el objeto empieza con `%PDF-`.
    - `GeneradorDeConstancia` produce exactamente 1 página, sin numeración de páginas.
    - El texto del PDF (o el HTML de la vista) contiene el código, `****5678`, la hora de Lima, la huella y el sello.
    - Correr el job dos veces no cambia la clave; si otro llena la clave mientras genera, borra su PDF y queda un solo objeto; un redespacho con uno en cola no agrega otro.
    - Cambiar después la razón social o el cargo no altera lo que muestra la constancia (sale del `contenido`).
    - `postulacion.constancias.show` responde 302 a una URL temporal `inline` con `no-store`.
    - Sin PDF todavía, redirige a la confirmación con el aviso y vuelve a despachar el job.
    - Otro postulante recibe 404.
    - Al enviar la versión 2, la constancia de la versión 1 conserva su clave y su objeto.
- [x] T394 [P] [US1] Prueba `tests/Feature/Postulaciones/VerificacionPublicaTest.php` (rojo hasta T401) (FR-024, FR-026, SC-008):
    - `/{slug}/constancias/{codigo}` sin sesión lista las versiones con su estado (vigente, reemplazada o retirada) e `integridad` verdadera.
    - Con `contenido` alterado en la BD, `integridad` es falsa.
    - Con el slug de otra municipalidad o un código inexistente, 404.
    - Las props no tienen DNI ni nombres.
    - La ruta tiene el límite `throttle:30,1` y la cabecera `no-store`.
    - Responde 200 sin sesión y con un postulante en sesión (el middleware `municipalidad` fija el tenant); el personal de otra municipalidad recibe 404.
- [x] T395 [P] [US1] Prueba Vitest `resources/js/lib/pasos-del-asistente.test.ts` (rojo hasta T403) (FR-038, R-97):
    - El orden es Puesto → Datos → Declaraciones → Expediente → Revisión → Confirmación.
    - Un paso no se habilita sin el puesto elegido.
    - «Revisión» lista lo incompleto a partir del borrador y los sustentos.

### Implementation for User Story 1

- [x] T396 [US1] Crear `app/Http/Requests/Postulacion/IniciarPostulacionRequest.php` (`puesto_id` existe en los puestos de la convocatoria de la ruta). En `Postulacion`, agregar el scope `delPostulante(Postulante)` y la resolución `delPostulanteEn(Postulante, Convocatoria)`, que el controlador usa en lugar del ID. Todo lo demás se obtiene de las relaciones de esa postulación, sin consultas sueltas ni enlace implícito de modelos (R-82).
- [x] T397 [US1] Crear `app/Actions/Postulaciones/IniciarPostulacion.php` (R-83):
    - Guarda con `Convocatoria::query()->whereKey()->whereIn('estado', ['publicada', 'en_postulacion'])->where('postulacion_inicio_en', '<=', expresionAhora())->where('postulacion_cierre_en', '>', expresionAhora())->whereHas('municipalidad', activa)->exists()`.
    - `createOrFirst` con el código nuevo (si el código choca, que es improbable, reintenta con otro).
    - `AsistenteController@store` con la ruta `POST /` (`postulacion.store`).
    - La ruta `GET /` (`postulacion.show`) con un `show` mínimo, destino de la redirección; T402 lo completa.

    Deja en verde T390.

- [x] T398 [US1] Crear `app/Actions/Postulaciones/ConfirmarPostulacion.php` según R-84 y `contracts/servicios-y-trabajos.md`:
    - **Reintento**: antes de validar, si ya existe una versión de esa `revision`, devolver `repetido` con su constancia (diciendo si está retirada).
    - **Transacción**: método público estático `enLecturaConfirmada(Closure)`, que ejecuta `SET TRANSACTION ISOLATION LEVEL READ COMMITTED` en la conexión de escritura solo si `DB::transactionLevel() === 0` y abre la transacción; lo usan también T409, T411, T421 y T422.
    - **Primera sentencia de la transacción**: `lockForUpdate()` sobre la fila de la postulación (nunca la convocatoria) y repetir la búsqueda de la versión de esa `revision` (R-84).
    - **Completitud**: la valida un servicio `app/Services/CompletitudDelEnvio.php`; en esta tarea, puesto e identidad (el contenido incluye la razón social de la municipalidad), y US2, US3 y US7 lo amplían.
    - **Contenido**: lo arma `HuellaDeExpediente::contenido()` (puesto e identidad), con huella calculada en PHP.
    - **Registro**: el `INSERT ... SELECT ... WHERE` de R-84 con `tenant_id` explícito.
    - **Duplicados**: captura `UniqueConstraintViolationException` y devuelve la versión de esa revisión o el mensaje de otra versión.
    - **Con 1 fila insertada**:
        - Lee la versión del Primary y calcula el sello con `FirmadorDocumental` (`UPDATE ... whereNull('sello')`).
        - Hace `attach` de los sustentos vinculados en `version_sustento`.
        - Actualiza `postulaciones` (`estado`, `ultima_version`, `version_vigente_id`, `puesto_vigente_id`, `revision_enviada`, `primer_envio_en`, `ultimo_envio_en`, `retirada_en = null`) con `where('ultima_version', $anterior)`.
        - Audita `postulacion.enviada` y despacha `GenerarConstancia` (aquí se crea el job con `handle()` vacío; T400 lo completa).
    - **Con 0 filas**: relee el motivo con `RelojDeBaseDeDatos::ahora()` y audita el rechazo por plazo después del `ROLLBACK`.
    - **Respuesta**: devuelve `ResultadoDelEnvio`.

    Además, `EnvioController@store`, `EnviarPostulacionRequest` y la ruta `POST /envios`. Deja en verde T391 y T392.

- [x] T399 [US1] Crear `app/Services/GeneradorDeConstancia.php` y `resources/views/pdf/constancia.blade.php` (carpeta aprobada el 2026-11-30) (FR-024, FR-026, R-88):
    - Una sola página A4, sin numeración de páginas.
    - DejaVu Sans y los colores de `docs/design.md` en un único bloque `<style>`.
    - Todo sale de la fila de la versión y de su `contenido` (R-88). Muestra municipalidad, convocatoria, puesto, código visible, número de versión, nombres, DNI `****` con los últimos 4 dígitos, fecha y hora del envío en hora de Lima, huella y sello.
    - El QR (SVG de `bacon/bacon-qr-code` con `SvgImageBackEnd`, incrustado como `data:` URI) apunta a la URL absoluta de `portal.constancias.show`.
    - Si el contenido no cabe en una página, se acorta el texto variable (nunca se agrega otra página).
- [x] T400 [US1] Completar `app/Jobs/GenerarConstancia.php`, que llena también `constancia_bytes` (cola `constancias`, 3 intentos, `backoff` `[30, 120]`, idempotente con `whereNull('constancia_clave')`, `ShouldBeUnique` con `uniqueId` de la versión y `uniqueFor` 600; si el `UPDATE` afecta 0 filas, borra su PDF), que guarda con `AlmacenDeDocumentos::guardar()` y una clave de `claveNueva()`. Crear `ConstanciaController@show` (ruta `GET /constancias/{numero}`): redirección `inline` con el nombre `constancia-<código>-v<n>.pdf` o, si aún no existe el PDF, aviso en la confirmación y nuevo despacho. Deja en verde T393.
- [x] T401 [US1] Crear la verificación pública: deja en verde T394 (FR-024, FR-026).
    - `app/Http/Controllers/ConstanciaPublicaController.php`, que recalcula la huella con `HuellaDeExpediente::canonica()` y el sello con `FirmadorDocumental::verificar()`.
    - La ruta `GET {municipalidad}/constancias/{codigo}` en `routes/portal.php`, antes de `/{municipalidad}`, con los middleware `municipalidad` y `leer.primary` (R-88), `where('codigo', '[0-9A-HJKMNP-TV-Z]{10}')`, `throttle:30,1` y `sin.cache`.
    - La página `resources/js/pages/portal/constancia.tsx` con SSR y tuteo, que muestra el estado de cada versión.
- [x] T402 [US1] Completar `app/Http/Controllers/Postulacion/AsistenteController@show` (ruta `GET /`) con las props de `contracts/rutas-http.md` que necesita US1: `convocatoria`, `puestos` con requisitos, `postulacion`, `perfil` (identidad de solo lectura), `paso` y `hora_servidor`. El estado efectivo se usa solo para mostrar (R-64). Explica por qué no se puede postular (antes del inicio, cerrada, municipalidad suspendida o de baja) (FR-001, FR-004).
- [x] T403 [US1] Crear el asistente. Deja en verde T395 (FR-005, FR-038, R-97):
    - **Página y lógica**: `resources/js/pages/postulacion/asistente.tsx` y `resources/js/lib/pasos-del-asistente.ts`.
    - **Componentes** en `resources/js/components/postulacion/`: `indicador-de-pasos.tsx` (`aria-current="step"`), `paso-puesto.tsx`, `paso-datos.tsx` (identidad de solo lectura y enlace al perfil), `paso-revision.tsx` (resumen y lista de faltantes con enlaces) y `paso-confirmacion.tsx` (código, número, hora de Lima, huella, sello y botón de constancia con sondeo de Inertia cada 3 s mientras no esté lista).
    - **Cuenta regresiva**: la de la 004, con el aviso de los últimos `aviso_cierre_minutos` en `aria-live="polite"`.
    - **Accesibilidad**: foco en el encabezado de cada paso y errores en un resumen `role="alert"`.
- [x] T404 [US1] En el detalle del portal (`resources/js/pages/portal/convocatoria.tsx`), botón «Postular» (Wayfinder `postulacion.show`), solo con estado efectivo «En postulación» y municipalidad activa (FR-001). `PortalController@show` agrega la prop `mi_postulacion` (`null` o `{estado}`) fuera de la caché del catálogo, solo con un postulante en sesión, leída con `PostulacionesDelPostulante::estadoEn()` (se crea aquí con ese método; el portal no fija la municipalidad y una consulta directa fallaría cerrada, R-91), para mostrar «Ver mi postulación» (R-93). La prueba se agrega en `tests/Feature/Portal/DetalleTest.php`: la caché del catálogo no contiene datos del postulante.

**Checkpoint**: se puede postular con un borrador armado por factories, con constancia y verificación.

---

## Phase 4: User Story 2 — El postulante arma su ficha de hoja de vida y sube sus sustentos (Priority: P1)

**Goal**: ficha por requisito con entradas del perfil, sustentos PDF directo a R2 con huella del navegador y verificación en cola, límites y uso de almacenamiento.

**Independent Test**: escenarios 2, 3, 4 y 16 de `quickstart.md`.

### Tests for User Story 2 ⚠️

- [x] T405 [P] [US2] Prueba `tests/Feature/Postulaciones/FichaTest.php` (rojo hasta T410) (FR-011 a FR-013):
    - Guardar la respuesta acepta una declaración de 1 000 caracteres y rechaza una de 1 001.
    - Las formaciones y experiencias deben ser del postulante (ajenas ⇒ 422).
    - Un requisito de otro puesto da 404, y el guardado sube `revision`.
    - Después del cierre responde 422 en `plazo`.
    - En `tests/Migraciones/`: con otra conexión reteniendo un candado exclusivo sobre la convocatoria, guardar y retirar terminan sin esperarlo.
    - La completitud exige declaración en todos los requisitos y al menos un sustento no rechazado ni pendiente en formación, experiencia general, experiencia específica y cursos; en conocimientos, el sustento es opcional.
    - El `contenido` enviado copia las entradas del perfil, y editarlas o borrarlas después no cambia la versión.
- [x] T406 [P] [US2] Prueba `tests/Feature/Postulaciones/SustentosTest.php` (rojo hasta T412), con `Storage::fake('archivos')` (FR-014 a FR-016, R-87):
    - **Inicio de la subida**: devuelve la URL y la clave `tenants/{t}/convocatorias/{c}/{uuid}.pdf`.
    - **Revisión**: iniciar una subida sube `revision`; tras un envío, añadir solo un archivo y reenviar crea una versión nueva.
    - **Inmutabilidad**: el job deja el sustento en una clave nueva y borra la original; escribir después en la original no cambia el objeto del expediente.
    - **Límites**: un tamaño mayor que 10 MB, más de 50 MB en el expediente o el archivo 41 responden 422 con el espacio restante; un `sha256` que no es hex de 64 caracteres, 422.
    - **Confirmación**: deja el sustento `subido` y despacha `VerificarSustento` en la cola `verificacion`.
    - **Job**: queda `verificado` con páginas; con un SHA-256 distinto, un JPEG o un PDF cifrado, `rechazado` con motivo y el objeto borrado; un sustento que ya no está `subido` no se toca.
    - **Quitar**: marca `desvinculado_en`.
    - **Envío**: se bloquea con un sustento `pendiente` o `rechazado`; un rechazo posterior al envío se ve en la versión sin anularla.
    - **Ver**: `postulacion.sustentos.show` redirige `inline` solo con un sustento propio; de otro postulante, 404.
- [x] T407 [P] [US2] Prueba Vitest `resources/js/lib/huella-de-archivo.test.ts` (rojo hasta T413): el SHA-256 hex de un contenido conocido con `crypto.subtle`, y el mensaje claro cuando `crypto.subtle` no existe (R-86).
- [x] T408 [P] [US2] Prueba `tests/Feature/Postulaciones/AlmacenamientoTest.php` (rojo hasta T415) (FR-017, FR-017a, R-92):
    - `UsoDeAlmacenamiento` suma por municipalidad los sustentos verificados no borrados, los documentos verificados y las constancias.
    - Con un plan de 1 MB, la subida y el envío funcionan igual.
    - `aviso()` devuelve 80 o 100; dos llamadas seguidas suman una sola vez y un cambio de plan se refleja al instante.
    - `MetricasDeUso` y «Mi plan» muestran esa misma cifra.

### Implementation for User Story 2

- [x] T409 [US2] Crear `app/Actions/Postulaciones/GuardarBorrador.php` con el método `respuesta(...)`: dentro de `ConfirmarPostulacion::enLecturaConfirmada()`, `UPDATE` condicional con la `revision` esperada y `whereHas('convocatoria', …)` de plazo, que sube `revision` (R-84, R-85). Crear `GuardarRespuestaRequest` y la ruta `PATCH /requisitos/{requisito}`.
- [x] T410 [US2] Ampliar `CompletitudDelEnvio` (requisitos y sustentos por grupo) y `HuellaDeExpediente::contenido()` con los requisitos: texto, grupo, declaración, copia de las entradas del perfil y sustentos ordenados por ID. Deja en verde T405 (FR-011 a FR-013, R-86).
- [x] T411 [US2] Crear las acciones `IniciarSubidaDeSustento`, `ConfirmarSubidaDeSustento` y `QuitarSustento` en `app/Actions/Postulaciones/`, con `SustentoController` (`store`, `confirmar`, `show` y `destroy`) y sus requests (R-87):
    - Límites desde `config('municas.*')`.
    - Destino: un requisito del puesto del borrador.
    - `IniciarSubidaDeSustento` y `QuitarSustento` usan `enLecturaConfirmada()`; `IniciarSubidaDeSustento` empieza subiendo `revision` con la guarda de plazo, calcula los límites después, en la misma transacción, y devuelve la `revision` nueva (R-85).
    - `nombre` saneado con un máximo de 150 caracteres.
- [x] T412 [US2] Crear `app/Jobs/VerificarSustento.php` (cola `verificacion`, 3 intentos, `backoff` `[10, 60]`) que copia el objeto a una clave nueva (`retain_visibility = false`), la inspecciona con `InspectorDePdf`, la compara con `sha256_declarado`, la guarda en `clave` y borra la original (R-87). Audita `sustento.verificado` o `sustento.rechazado` sin datos personales. Deja en verde T406.
- [x] T413 [P] [US2] Crear `resources/js/lib/huella-de-archivo.ts` (`crypto.subtle.digest('SHA-256')` → hex). Deja en verde T407.
- [x] T414 [US2] Crear el paso «Expediente» (FR-011, FR-012, FR-038, R-97):
    - **Componentes** en `resources/js/components/postulacion/`: `paso-expediente.tsx`, `ficha-de-requisito.tsx`, `selector-de-perfil.tsx` (permite agregar una formación o experiencia con las rutas existentes `postulante.formaciones.store` y `postulante.experiencias.store`) y `lista-de-sustentos.tsx`.
    - **Subida**: `resources/js/components/archivos/subida-con-progreso.tsx`, que usa `resources/js/lib/subida-directa.ts` de la 004 y calcula la huella antes de subir. Si el control de subida de `components/convocatorias/documentos-convocatoria.tsx` se puede extraer sin cambiar su comportamiento, la 004 pasa a usarlo.
    - **Pantalla**: límites y espacio restante visibles; progreso anunciado (`aria-valuenow` y anuncio al terminar); estados de cada sustento con su motivo.
- [x] T415 [US2] Crear `app/Services/UsoDeAlmacenamiento.php` (constancias por `constancia_bytes`) y conectarlo (FR-017, FR-017a, R-92). Deja en verde T408:
    - `MetricasDeUso` y `Rrhh\MiPlanController` pasan a usarlo en lugar de `almacenamiento_usado_bytes`.
    - Aviso al 80 % y al 100 % en el panel de RRHH, como prop compartida en `HandleInertiaRequests` solo para RRHH y evaluada de forma perezosa, con un banner en el diseño del panel; `aviso()` guarda en caché los bytes por municipalidad (`aviso_almacenamiento_cache_segundos`) y los compara con el plan actual.
    - Texto en «Mi plan» que explica qué cuenta.

**Checkpoint**: la ficha y los sustentos funcionan; el envío exige el expediente completo.

---

## Phase 5: User Story 3 — El postulante acepta las declaraciones juradas y el tratamiento de sus datos (Priority: P1)

**Goal**: declaraciones de ley y formatos de la convocatoria, consentimiento, y aceptaciones auditables registradas en el envío.

**Independent Test**: escenario 5 de `quickstart.md` y SC-007.

### Tests for User Story 3 ⚠️

- [x] T416 [P] [US3] Prueba `tests/Feature/Postulaciones/DeclaracionesTest.php` (rojo hasta T418) (FR-019 a FR-022, SC-007, R-89):
    - Los textos vigentes salen rellenados con la municipalidad.
    - Marcar declaraciones guarda el borrador.
    - Enviar sin una declaración da 422 en `aceptaciones` con la lista de lo que falta, y lo mismo sin el consentimiento.
    - Con todo, se crean 4 + N formatos + 1 filas en `aceptaciones`, con `aceptada_en = enviada_en`, la IP y el `sha256_contenido` igual al del texto rellenado o al del PDF.
    - Un texto que cambia de versión entre que se marca y se envía da 422 («Una declaración cambió; vuelve a leerla»).
    - Un formato de otra convocatoria da 422.
    - `update` y `delete` de una aceptación lanzan una excepción.
    - El `contenido` incluye las aceptaciones.

### Implementation for User Story 3

- [x] T417 [US3] Agregar el método `declaraciones(...)` a `GuardarBorrador`, con su request y la ruta `PATCH /declaraciones`. La prop `textos_legales` del asistente sale de `TextosLegalesVigentes`, y los formatos verificados de la convocatoria salen con su `sha256` (FR-019).
- [x] T418 [US3] En `ConfirmarPostulacion` (FR-019 a FR-021, R-89):
    - Validar que lo aceptado esté completo y que cada huella sea la vigente.
    - Insertar las `aceptaciones` en la transacción del envío.
    - Incluirlas en el `contenido` y en `CompletitudDelEnvio`.

    Deja en verde T416.

- [x] T419 [US3] Crear `resources/js/components/postulacion/paso-declaraciones.tsx` (FR-019, FR-020, FR-023):
    - Cada declaración muestra su texto completo y una casilla sin marcar.
    - Los formatos tienen enlace «Ver» (`portal.documentos.show`) y su casilla.
    - El consentimiento va al final.
    - Una nota explica que la aceptación electrónica es una declaración jurada y que esta versión no usa firma digital oficial.
    - Etiquetas asociadas a cada casilla y errores anunciados.

**Checkpoint**: MVP completo (US1 + US2 + US3). Se puede postular de verdad.

---

## Phase 6: User Story 4 — El postulante corrige o retira su postulación antes del cierre (Priority: P2)

**Goal**: corregir y reenviar, cambiar de puesto, retirar y volver a enviar, todo hasta el cierre.

**Independent Test**: escenarios 7, 8 y 15 de `quickstart.md`.

### Tests for User Story 4 ⚠️

- [x] T420 [P] [US4] Prueba `tests/Feature/Postulaciones/VersionesTest.php` (rojo hasta T422) (FR-008, FR-008a, FR-010, FR-010a, R-85):
    - **Corrección**: editar después del envío mantiene vigente la versión 1 y marca `cambios_sin_enviar`; reenviar crea la versión 2 con el mismo código; la constancia de la versión 1 no cambia; un reenvío después del cierre se rechaza y la versión 2 sigue vigente.
    - **Cambio de puesto**: descarta las respuestas, desvincula los sustentos de requisitos, la versión nueva lleva el puesto nuevo y la auditoría registra `postulacion.corregida` con el puesto anterior y el nuevo.
    - **Retiro**: queda `retirada`, se audita y deja de contar.
    - **Reenvío tras el retiro**: sin editar nada, queda `enviada` en la versión 3 y se audita `postulacion.reenviada`; si además cambió de puesto, el detalle lleva el anterior y el nuevo.
    - **Después del cierre**: el retiro y la edición del borrador se rechazan.
    - **Municipalidad suspendida**: el retiro se permite y el envío se rechaza.

### Implementation for User Story 4

- [x] T421 [US4] Agregar el método `puesto(...)` a `GuardarBorrador` (cambio de puesto) con la ruta `PATCH /puesto` (FR-008a). Quita del `borrador` las respuestas del puesto anterior y marca `desvinculado_en` en sus sustentos de requisito, en la misma transacción.
- [x] T422 [US4] Crear `app/Actions/Postulaciones/RetirarPostulacion.php`, dentro de `enLecturaConfirmada()`, con `UPDATE` condicional por plazo, que sube `revision`, y sin exigir municipalidad activa, junto con su controlador y la ruta `POST /retiro`. En `ConfirmarPostulacion`, auditar `postulacion.corregida` (número anterior y nuevo; puesto anterior y nuevo si cambió) y `postulacion.reenviada` cuando venía de `retirada` (también con el puesto anterior y el nuevo si cambió, FR-008a). Deja en verde T420 (FR-010, FR-010a, FR-035).
- [x] T423 [US4] En la interfaz del asistente (FR-008, FR-010):
    - Banner «Tienes cambios sin enviar» con el botón «Enviar corrección».
    - Diálogo de confirmación del retiro, que explica que puede volver a enviar hasta el cierre.
    - Cambio de puesto con un aviso de que la ficha se rehace.
    - Después del cierre, el texto «Tus cambios no enviados no se tomaron en cuenta».

**Checkpoint**: el expediente se puede corregir con trazabilidad.

---

## Phase 7: User Story 5 — El postulante consulta «Mis postulaciones» (Priority: P2)

**Goal**: lista de las postulaciones del ciudadano en todas las municipalidades y puertos reales de la 001 y la 002.

**Independent Test**: escenario 14 de `quickstart.md`.

### Tests for User Story 5 ⚠️

- [x] T424 [P] [US5] Prueba `tests/Feature/Postulaciones/MisPostulacionesTest.php` (rojo hasta T427) (FR-027, FR-028, R-91):
    - Lista postulaciones de dos municipalidades, ordenadas por cierre más próximo.
    - Muestra los estados de la postulación y el estado efectivo de la convocatoria, `cambios_sin_enviar` y `sustentos_rechazados`.
    - Otro postulante no las ve.
    - Una municipalidad suspendida o de baja sigue listada.
    - Los enlaces son a `postulacion.show` con el slug.
    - La respuesta lleva `no-store`.
    - Después del cierre, `postulacion.show` entrega `expediente` con la versión vigente (no el borrador) y el estado de sus sustentos.
- [x] T425 [P] [US5] Adaptar `tests/Feature/Postulantes/PuertoPostulacionesAbiertasTest.php` al adaptador real (rojo hasta T426), sin borrar la prueba:
    - Con una postulación enviada en una convocatoria con el cierre en el futuro (hora de la BD), `existe()` da verdadero; con el cierre pasado, una retirada o un borrador, falso.
    - El conteo del periodo para el resumen del Súper Admin cuenta los envíos del mes en hora de Lima.

### Implementation for User Story 5

- [x] T426 [US5] Completar `app/Services/PostulacionesDelPostulante.php` (creado en T404, ADR-10). Es el único llamador nuevo de `sinAislamiento()`: `listar`, `estadoEn` y `existe` filtran por `postulante_id` y leen del Primary; `contar()` es el único agregado global (un `COUNT`, sin filas ni datos personales). Proyecta solo los campos de la lista. Implementa `PostulacionesAbiertasDelPostulante` y `PostulacionesDelPeriodo`, con la condición de hora en el `WHERE`. Enlazarlo en `AppServiceProvider` en lugar de `SinPostulaciones` y eliminar `app/Services/SinPostulaciones.php`. Deja en verde T425 (R-91).
- [x] T427 [US5] Crear `app/Http/Controllers/Postulante/PostulacionController@index`, la ruta `GET postulaciones` en `routes/postulante.php` con `sin.cache` y `leer.primary`, la página `resources/js/pages/postulante/postulaciones/index.tsx` y la entrada «Mis postulaciones» en el menú del postulante (`resources/js/lib/menu-lateral.ts`). Agregar la prop `expediente` a `AsistenteController@show` y su vista de solo lectura `resources/js/components/postulacion/expediente-enviado.tsx`, que reemplaza al asistente después del cierre. Deja en verde T424 (FR-027).

**Checkpoint**: el ciudadano ve todas sus postulaciones; la corrección de identidad respeta las postulaciones abiertas.

---

## Phase 8: User Story 6 — RRHH y el comité consultan los postulantes y sus expedientes (Priority: P2)

**Goal**: conteo antes del cierre; después, lista, expediente en solo lectura, sustentos con URL temporal y exportación CSV.

**Independent Test**: escenarios 10 a 13 de `quickstart.md`.

### Tests for User Story 6 ⚠️

- [x] T428 [P] [US6] Prueba `tests/Feature/Seleccion/PostulacionesTest.php` (rojo hasta T431) (FR-029 a FR-031, FR-033, FR-035, SC-006, R-90):
    - **Antes del cierre**: RRHH ve solo el `conteo` por puesto, el total y las retiradas, sin nombres; la lista y el expediente dan 403; el evaluador del comité recibe 403.
    - **Después del cierre**, por la hora de la BD aunque el estado guardado siga en `en_postulacion`:
        - La lista por puesto muestra código, DNI, nombres, envío en hora de Lima, número, bonificaciones y estado de los sustentos.
        - La búsqueda por DNI o nombre funciona y las retiradas no aparecen.
    - **Comité**: un miembro vigente entra; uno reemplazado y un evaluador ajeno reciben 403; RRHH de otra municipalidad, 404; el Súper Admin, 403 por rol.
    - **Expediente**: muestra la versión vigente; una postulación retirada da 404.
    - **Rutas cruzadas**: una postulación de otra convocatoria de la misma municipalidad (también una aún abierta) o un sustento de otra postulación dan 404.
    - **Sustentos**: solo los de la versión vigente redirigen `inline`.
    - **Auditoría y cabeceras**: se audita `expediente.abierto` y `sustento.abierto`, y todo lleva `no-store`.
- [x] T429 [P] [US6] Prueba `tests/Feature/Seleccion/ExportacionTest.php` (rojo hasta T432) (FR-032, FR-035, R-90):
    - El archivo empieza con el BOM UTF-8 y tiene la cabecera esperada.
    - Hay una fila por postulación enviada, con fechas en hora de Lima, y se puede filtrar por puesto.
    - Una celda que empieza con `=`, `+`, `-`, `@`, tabulador o retorno de carro va precedida de `'`.
    - Antes del cierre, 403.
    - Se audita `postulaciones.exportadas` sin datos personales.

### Implementation for User Story 6

- [x] T430 [US6] Crear `app/Policies/PostulacionPolicy.php` y registrarla (R-90):
    - Métodos `verConteo`, `verLista`, `verExpediente` y `exportar`.
    - Vuelve a comparar `tenant_id`.
    - «Ya cerró» se decide con `Convocatoria::whereKey()->where('postulacion_cierre_en', '<=', expresionAhora())->exists()` en el Primary.
    - Un evaluador entra solo si es `ComiteMiembro` vigente (`reemplazado_en IS NULL`) de esa convocatoria.
- [x] T431 [US6] Crear las rutas de `routes/seleccion.php` y los controladores `app/Http/Controllers/Seleccion/{ConvocatoriaController, PostulacionController, SustentoController}.php`, según `contracts/rutas-http.md`. Las rutas con `{postulacion}` y `{sustento}` usan `scopeBindings`. Todo lee del Primary (`leer.primary`) y la lista pagina de 25 en 25; la auditoría registra las aperturas. Deja en verde T428 (FR-029 a FR-031).
- [x] T432 [US6] Crear `app/Services/ExportadorDePostulaciones.php` (`StreamedResponse`, `lazyById()`, BOM, coma como separador y celdas con fórmula neutralizadas) y `Seleccion\ExportacionController`. Deja en verde T429 (FR-032).
- [x] T433 [US6] Crear las pantallas de selección (FR-029 a FR-032, R-97):
    - `resources/js/pages/seleccion/index.tsx`.
    - `resources/js/pages/seleccion/postulaciones/index.tsx`: antes del cierre, solo el conteo con la explicación «Los expedientes se muestran desde el cierre»; después, la tabla con filtros y el botón «Exportar».
    - `resources/js/pages/seleccion/postulaciones/show.tsx`: expediente de solo lectura, sustentos con «Ver» en otra pestaña, aceptaciones con versión y huella.
    - Pestaña «Postulaciones» en `resources/js/pages/rrhh/convocatorias/show.tsx`.
    - Enlace a selección para evaluadores en `resources/js/pages/dashboard.tsx`.

**Checkpoint**: la municipalidad recibe los expedientes al cierre.

---

## Phase 9: User Story 7 — El postulante declara bonificaciones de ley (Priority: P3)

**Goal**: bonificaciones opcionales, solo las activas en la convocatoria, con sustento PDF.

**Independent Test**: escenario de la historia 7 de la spec, con una convocatoria que solo tiene activa la bonificación de FF. AA.

### Tests for User Story 7 ⚠️

- [x] T434 [P] [US7] Prueba `tests/Feature/Postulaciones/BonificacionesTest.php` (rojo hasta T435) (FR-018):
    - Solo se ofrecen las bonificaciones activas en la convocatoria.
    - Una bonificación marcada sin sustento bloquea el envío.
    - Una bonificación inactiva enviada por manipulación da 422.
    - La versión guarda `bonificacion_discapacidad` y `bonificacion_ffaa`, y el `contenido` incluye las bonificaciones con sus sustentos.
    - La exportación muestra las columnas de bonificación.
    - Desmarcar una bonificación desvincula sus sustentos.

### Implementation for User Story 7

- [x] T435 [US7] Agregar el método `bonificaciones(...)` a `GuardarBorrador` con la ruta `PATCH /bonificaciones`. Además (FR-018, R-87):
    - `IniciarSubidaDeSustento` admite el destino `bonificacion`, solo si está activa y marcada.
    - `CompletitudDelEnvio` y `HuellaDeExpediente::contenido()` incluyen las bonificaciones.
    - `ConfirmarPostulacion` pasa sus banderas al `INSERT`.

    Deja en verde T434.

- [x] T436 [US7] En el paso «Expediente», crear la sección `resources/js/components/postulacion/bonificaciones.tsx`: casillas opcionales con una explicación breve y el porcentaje de ley (15 % por la Ley 29973 y 10 % por la Ley 29248), cada una con su subida de sustento. Si la convocatoria no tiene bonificaciones activas, la sección no aparece (FR-018).

**Checkpoint**: todas las historias funcionan por separado.

---

## Phase 10: Polish & Cross-Cutting Concerns

**Purpose**: limpieza de archivos, cabeceras, aislamiento, infraestructura, carga y verificación manual.

- [x] T437 [P] Crear `app/Console/Commands/LimpiarSustentos.php` (`municas:limpiar-sustentos`) con las cuatro reglas de R-87, la hora de la BD, `tenant_id` explícito por fila y comportamiento idempotente. Programarlo en `routes/console.php` a diario a las 03:45 de Lima con `withoutOverlapping`. Prueba en `tests/Feature/Console/LimpiarSustentosTest.php`: cada regla, que no borra sustentos de versiones vigentes y que una segunda corrida no cambia nada (FR-017).
- [x] T438 [P] Ampliar `tests/Feature/Postulaciones/SinCacheTest.php` para recorrer todas las rutas con nombre `postulacion.*`, `seleccion.*`, `postulante.postulaciones.*` y `portal.constancias.*` y exigir los middleware `sin.cache` y `leer.primary`. Agregar a `tests/Arch/AislamientoTest.php` que `app/Http/Controllers/Postulacion`, `Postulante/PostulacionController.php` y `app/Http/Requests/Postulacion` no usan `query`, `find` ni `where` estáticos de `Postulacion`, `VersionPostulacion`, `Sustento` ni `Aceptacion` (R-82). Agregar a `tests/Arch/AislamientoTest.php` una prueba de que ningún archivo de `app/Http/Controllers/{Postulacion,Seleccion}`, `ConstanciaPublicaController.php` ni `app/Services/PostulacionesDelPostulante.php` usa `Cache::` (R-93).
- [x] T439 [P] Ampliar `tests/Feature/Aislamiento/AccesoCruzadoTest.php` y `ColasYConsolaTest.php` (FR-034, SC-005):
    - Cada ruta nueva responde 404 desde otra municipalidad y con la postulación de otro postulante.
    - `VerificarSustento` y `GenerarConstancia` fallan cerrados sin `tenantId`.
- [x] T440 [P] Agregar en `deploy/servidor/supervisor-municas.conf` los programas de las colas `verificacion` (2 procesos) y `constancias` (2 procesos), con los mismos usuario, registros y reinicio que el actual, y dejar el actual en `default` (R-94).
- [x] T441 [P] Agregar a `deploy/servidor/respaldar.sh` el paso «archivos del bucket» (R-95):
    - Ejecuta `rclone copy --immutable r2-archivos:municas-archivos archivos-cifrados:` (remoto de solo lectura desde la decisión del usuario del 2026-12-04), con el remoto en una variable `MUNICAS_RESPALDO_ARCHIVOS_REMOTO` y el aviso por correo si falla, como los demás pasos.
    - En la cabecera documenta que `archivos-cifrados` es un remoto `crypt` (contenido y nombres cifrados) sobre `r2:municas-respaldos/archivos` y que sus contraseñas viven solo en `~respaldos/.config/rclone/rclone.conf` (600), fuera del repositorio, con una copia fuera del servidor junto a la llave privada de `age`.
    - Agrega a `docs/operacion.md` la restauración (`rclone copy archivos-cifrados: r2:municas-archivos`) y la creación del remoto.
- [ ] T442 [P] Crear `tests/carga/postulacion.js` (k6, R-94, SC-003):
    - En `setup`, inicia sesión por el formulario normal con postulantes de prueba (Regla 11).
    - Hay un escenario de 500 usuarios virtuales que envían en el último minuto un borrador ya completo.
    - Umbrales: `http_req_duration{nombre:envio}: p(95)<2000` y 0 % de errores.
    - Instrucciones en la cabecera para preparar los datos en el entorno de carga.

    Se ejecuta en la sesión de carga con la 006.

- [x] T450 [P] Mejora del selector del perfil (T414, decisión del usuario del 2026-12-01): hoy «Agregar una formación» y «Agregar una experiencia» abren los formularios del perfil en otra pestaña, porque `postulante.formaciones.store` y `postulante.experiencias.store` redirigen al perfil. Permitir volver al asistente tras guardar (p. ej. un destino de regreso validado contra las rutas `postulacion.show`), sin URL escritas a mano y con su prueba.
- [x] T451 [P] Cambiar el separador del CSV de postulaciones de coma a punto y coma (decisión del usuario del 2026-12-04: Excel en español abre el CSV con comas en una sola columna):
    - Prueba primero en `tests/Feature/Seleccion/ExportacionTest.php`: la línea de cabecera separa con `;` y `filasDelCsv` lee con `;`.
    - `app/Services/ExportadorDePostulaciones.php`: `fputcsv` con `separator: ';'`, conservando BOM, comillas y la neutralización de fórmulas.
    - Actualizar el texto que dice «coma» en FR-032 de `spec.md` y en R-90 de `research.md`.
- [x] T443 Crear `specs/005-postulacion-expediente/checklists/verificacion-manual.md` con los escenarios 1 a 19 y los pasos 1 a 5 de «Infraestructura manual» de `quickstart.md`, más la aprobación de T374, con columnas Resultado, Evidencia y Fecha.
- [ ] T444 🧑 USUARIO Recorrer en local los escenarios 1 a 18 de `quickstart.md` con las cuentas de prueba (las pantallas con sesión las revisa el usuario, Regla 11), con teclado, NVDA o Narrador y Lighthouse a 390, 768 y 1024 px. Revisar la constancia impresa (una página, legible, QR que abre la verificación) y registrar todo en `checklists/verificacion-manual.md` (SC-001, SC-010).
- [ ] T445 🧑 USUARIO **Servidor**, antes de fusionar la 005 a `main`: instalar el `supervisor-municas.conf` nuevo, ejecutar `supervisorctl reread && supervisorctl update` y comprobar que las colas `verificacion` y `constancias` tienen procesos (paso 2 de «Infraestructura manual», R-94).
- [ ] T446 🧑 USUARIO **Cloudflare y servidor**, respaldo de `municas-archivos` (paso 3 de «Infraestructura manual», R-95):
    - En el panel de R2, comprobar que el token de `r2` solo escribe en `municas-respaldos` y crear otro de **solo lectura** limitado a `municas-archivos`, en un remoto nuevo `r2-archivos` (pasos en `docs/operacion.md`).
    - Como `respaldos`, crear con `rclone config` el remoto `crypt` `archivos-cifrados` sobre `r2:municas-respaldos/archivos`, con contraseñas generadas y cifrado de nombres `standard`.
    - Guardar una copia de las contraseñas fuera del servidor, junto a la llave privada de `age`.
    - Al día siguiente, comprobar que `rclone ls archivos-cifrados:` lista los objetos y que en R2 los nombres aparecen cifrados.
    - En `municas-respaldos`, crear la regla de ciclo de vida del prefijo `archivos/` a 29 días y comprobar que `diario/`, `semanal/` y el bucket `municas-archivos` no cambian (pasos en `docs/operacion.md`; R-95). Va **antes** de publicar los textos que prometen el máximo de 30 días.
- [ ] T447 🧑 USUARIO **Producción**, tras fusionar la 005 a `main` (requiere T374, T445 y T446):
    - Comprobar `SELECT @@binlog_format` = `ROW`.
    - Con una postulación de prueba, comprobar `cf-cache-status: DYNAMIC` o `BYPASS` en el asistente, la lista y las redirecciones (pasos 4 y 5).
    - Comprobar que una subida real a R2 y la constancia funcionan.
    - Registrarlo en `checklists/verificacion-manual.md`.
- [ ] T449 🧑 USUARIO Medir SC-009 (escenario 19 de `quickstart.md`), fuera de pico y con 2 procesos en la cola `verificacion`: subir al menos 20 sustentos válidos de hasta 10 MB y comprobar que el 95 % tiene `verificado_en - subido_en` menor de 2 minutos. Registrar la cifra en `checklists/verificacion-manual.md` (SC-009). Va antes de T448.
- [ ] T448 Cerrar la feature (SC-001 a SC-011):
    - Revisar que `checklists/verificacion-manual.md` esté completa.
    - Correr `composer check` y `npm run check`, con la salida de la suite en un archivo.
    - Resumir resultados y pendientes. Pendiente conocido: la ejecución de `tests/carga/postulacion.js` en la sesión de carga con la 006.

---

## Phase 11: Eliminación de la cuenta, retención y respaldo (FR-039, FR-040; decisiones del 2026-12-04)

- [x] T452 Registrar las decisiones: FR-039 y FR-040 en `spec.md`, R-98 en `research.md`, la columna en `data-model.md`, esta fase y la remisión en FR-019 y R-18 de la 001.
- [x] T453 Prueba en `tests/Feature/Postulantes/EliminacionConPostulacionesTest.php`: al aprobar se borran los borradores y los cambios sin enviar con sus objetos, las enviadas quedan intactas y RRHH las ve, y la verificación pública sigue respondiendo (FR-039).
- [x] T454 `ResolverEliminacionCuenta` y el trabajo `BorrarArchivos` (deja T453 en verde, R-98).
- [x] T455 Prueba en `tests/Feature/Console/SuprimirPostulacionesTest.php`: el plazo con la hora de la BD, lo que se suprime, lo que no se toca, la repetición y la verificación pública (FR-040).
- [x] T456 `municas:suprimir-postulaciones`, la clave `postulaciones_retencion_anios`, la migración de `datos_suprimidos_en`, la verificación pública y el aviso en selección (deja T455 en verde).
- [x] T457 Textos: diálogo de eliminación del perfil, correo del resultado, política de privacidad (versión `2026-12`) y `consentimiento_datos-2026-12`.
- [x] T458 Respaldo: regla de ciclo de vida de R2 sobre `archivos/` en `docs/operacion.md`, R-95 y T446 (decisión A).
- [x] T459 Pruebas del bloqueo de la eliminación con postulaciones enviadas en convocatorias abiertas (R-98, decisión del 2026-12-04): `EliminacionConPostulacionesTest.php` y Vitest del perfil y de la revisión del Súper Admin.
- [x] T460 Bloquear la solicitud y la aprobación, y mostrar el motivo al postulante y al Súper Admin; actualizar FR-039, R-98 y la checklist (deja T459 en verde).
- [x] T461 Quitar «Eliminar cuenta» del personal municipal (decisión del usuario del 2026-12-04). **Corrige un error 500 que ya existía**: `$user->delete()` chocaba con las claves foráneas del historial (`auditorias.actor_id` y otras), cerraba la sesión y la cuenta seguía existiendo.
    - Prueba primero en `tests/Feature/Settings/ProfileUpdateTest.php` y `resources/js/pages/settings/profile.test.tsx`: la ruta responde 405, la sección no se muestra y la desactivación desde el panel sigue funcionando.
    - Se quitan la ruta `profile.destroy`, `ProfileController::destroy`, `ProfileDeleteRequest` y `components/delete-user.tsx`; en `/settings/profile` queda «Para dar de baja la cuenta, es necesario pedir a un administrador su desactivación.».

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: sin dependencias. T373 bloquea T383. T374 (🧑) se puede hacer en cualquier momento antes de fusionar a `main`.
- **Foundational (Phase 2)**: depende de Setup; bloquea todas las historias. T381 va antes de T382 y T383, y T386 antes de T400.
- **Orden dentro de US1**: T401 va antes de T399, porque el QR usa la ruta `portal.constancias.show`.
- **US1 (Phase 3)**: tras Foundational. Sus pruebas arman borradores completos con factories, así que no esperan a US2 ni a US3.
- **US2 (Phase 4)** y **US3 (Phase 5)**: tras US1, porque amplían `ConfirmarPostulacion`, `CompletitudDelEnvio` y el asistente. Son independientes entre sí, salvo que tocan los mismos archivos (ver abajo).
- **US4 (Phase 6)**: tras US2 (desvincula sustentos al cambiar de puesto).
- **US5 (Phase 7)**: tras US1. Es independiente de US2 a US4.
- **US6 (Phase 8)**: tras US1; el expediente se ve completo con US2, US3 y US7.
- **US7 (Phase 9)**: tras US2 (sustentos).
- **Polish (Phase 10)**: tras todas las historias. T449 va antes de T448. T447 va después de fusionar, con T374, T445 y T446 hechas.

### Within Each User Story

- Pruebas primero, en rojo hasta la tarea indicada; luego acciones, servicios, controladores y pantallas.
- Archivos compartidos, que no se tocan en paralelo:
    - `app/Actions/Postulaciones/ConfirmarPostulacion.php`: T398, T410, T418, T422 y T435.
    - `app/Services/CompletitudDelEnvio.php`: T398, T410, T418 y T435.
    - `app/Services/HuellaDeExpediente.php`: T384, T398, T410, T418 y T435.
    - `app/Actions/Postulaciones/GuardarBorrador.php`: T409, T417, T421 y T435.
    - `routes/postulacion.php`: T389, T397, T398, T400, T402, T409, T411, T417, T421, T422 y T435.
    - `resources/js/pages/postulacion/asistente.tsx`: T403, T414, T419, T423, T427 y T436.
    - `app/Services/PostulacionesDelPostulante.php`: T404 y T426.
    - `tests/Arch/AislamientoTest.php`: T378 y T438.
    - `tests/Datasets/ModelosConTenant.php`: T382.

### Parallel Opportunities

- Setup: T372 y T373 (tras T371).
- Foundational: las pruebas T375 a T379; luego T380, y T384 a T387 entre sí.
- US1: las pruebas T390 a T395. US2: las pruebas T405 a T408 y T413.
- US5 y US6 pueden avanzar en paralelo después de US1 (archivos distintos).
- Polish: T437 a T442.

---

## Parallel Example: Foundational

```bash
# Pruebas de la base juntas (en rojo):
Task: "T375 HuellaDeExpedienteTest en tests/Unit/"
Task: "T376 InspectorDePdfTest en tests/Unit/"
Task: "T377 SelloIntegridadFirmadorTest en tests/Unit/"
Task: "T379 TextosLegalesTest en tests/Migraciones/"

# Servicios sin dependencias entre sí (tras T381 y T382):
Task: "T384 HuellaDeExpediente en app/Services/"
Task: "T385 InspectorDePdf en app/Services/"
Task: "T386 AlmacenDeDocumentos en app/Services/"
Task: "T387 FirmadorDocumental y SelloIntegridadFirmador"
```

## Parallel Example: User Story 1

```bash
Task: "T390 IniciarPostulacionTest en tests/Feature/Postulaciones/"
Task: "T391 CierreDelEnvioTest en tests/Feature/Postulaciones/"
Task: "T392 EnvioIdempotenteTest en tests/Feature/Postulaciones/"
Task: "T393 ConstanciaTest en tests/Feature/Postulaciones/"
Task: "T394 VerificacionPublicaTest en tests/Feature/Postulaciones/"
Task: "T395 pasos-del-asistente.test.ts en resources/js/lib/"
```

---

## Implementation Strategy

### MVP First (US1 + US2 + US3)

1. Fases 1 y 2.
2. US1: envío en plazo, unicidad, constancia y verificación.
3. US2: ficha y sustentos.
4. US3: declaraciones y consentimiento.
5. **Validar**: escenarios 1 a 6 y 9 de `quickstart.md`. No se fusiona a `main` sin US2 y US3, porque sin ellos el envío no tendría expediente ni declaraciones válidas.

### Incremental Delivery

1. MVP → US4 (corregir y retirar) y US5 («Mis postulaciones»).
2. US6 (selección), necesaria antes del primer cierre real.
3. US7 (bonificaciones).
4. Polish y validación manual (T443 a T448).

---

## Notes

- [P] = archivos distintos y sin dependencias pendientes.
- La etiqueta [USn] traza cada tarea a su historia; cada historia se prueba sola con sus pruebas.
- Las pruebas fallan antes de implementar y el commit de la prueba lo declara («rojo esperado hasta Txxx»).
- Detente en cada checkpoint para validar la historia.
- Si una tarea exige una decisión que los documentos no cubren o contradice la constitución, DETENTE y pregunta (`tmp-impl-reglas.md`, regla 4).
