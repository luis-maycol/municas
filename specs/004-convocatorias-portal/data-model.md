# Data Model: Convocatorias CAS y portal público

Tablas nuevas de la feature 004 y el único cambio a una tabla existente. Todas las fechas son `DATETIME(6)` en UTC (se muestran en `America/Lima`). Cada modelo declara su tabla con `#[Table('...')]` (Regla 10) y usa `#[Fillable]`, `@property` y `casts()`. Salvo `Departamento` y `Provincia`, todo modelo nuevo lleva `tenant_id` y `BelongsToTenant` (R-79). Las claves foráneas usan `restrictOnDelete` salvo donde se indica.

Las migraciones solo crean tablas y agregan una columna generada (R-78), compatibles con la versión anterior.

## Catálogo geográfico (plataforma, sin tenant)

### `departamentos` — `App\Models\Departamento`

| Columna  | Tipo          | Reglas                          |
| -------- | ------------- | ------------------------------- |
| `codigo` | `CHAR(2)`     | **PK**; código INEI (`01`…`25`) |
| `nombre` | `VARCHAR(60)` | Obligatorio, único              |

25 filas (24 departamentos + Callao), cargadas por la migración de datos que lee `database/data/ubigeo-provincias.csv` con `upsert` por código (R-62).

### `provincias` — `App\Models\Provincia`

| Columna               | Tipo          | Reglas                                                 |
| --------------------- | ------------- | ------------------------------------------------------ |
| `codigo`              | `CHAR(4)`     | **PK**; código INEI; empieza con `departamento_codigo` |
| `departamento_codigo` | `CHAR(2)`     | FK → `departamentos.codigo`                            |
| `nombre`              | `VARCHAR(80)` | Obligatorio; único junto con `departamento_codigo`     |

196 filas. Relación: `Provincia belongsTo Departamento`; `Municipalidad belongsTo Provincia` por `provincia_codigo` (sin FK, R-62).

## Cambio en una tabla existente

### `municipalidades` (de la 001)

| Columna nueva      | Tipo                                             | Reglas                                                                                   |
| ------------------ | ------------------------------------------------ | ---------------------------------------------------------------------------------------- |
| `provincia_codigo` | `CHAR(4)` generada `AS (LEFT(ubigeo, 4)) STORED` | Índice; sin FK. La regla `Ubigeo` exige que exista en `provincias` al registrar o editar |

## Convocatoria y puestos

### `convocatorias` — `App\Models\Convocatoria`

| Columna                                          | Tipo                   | Reglas                                                                                                                                   |
| ------------------------------------------------ | ---------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- |
| `id`                                             | `BIGINT UNSIGNED`      | PK                                                                                                                                       |
| `tenant_id`                                      | `BIGINT UNSIGNED`      | FK → `municipalidades`; `BelongsToTenant`                                                                                                |
| `codigo`                                         | `VARCHAR(60)`          | Obligatorio; **UNIQUE** (`tenant_id`, `codigo`) (FR-001)                                                                                 |
| `objeto`                                         | `TEXT`                 | Obligatorio; máximo 1 000 caracteres (validación)                                                                                        |
| `estado`                                         | `VARCHAR(20)`          | Enum `EstadoConvocatoria`; por defecto `borrador`; índice (`estado`, `postulacion_inicio_en`) y (`estado`, `postulacion_cierre_en`)      |
| `version`                                        | `INT UNSIGNED`         | Por defecto 1; sube en cada cambio (bloqueo optimista, R-66)                                                                             |
| `origen_id`                                      | `BIGINT UNSIGNED` nulo | FK → `convocatorias.id`, `restrictOnDelete`; `EliminarBorrador` pone `origen_id = NULL` en las copias antes de borrar el origen (FR-028) |
| `bonificacion_discapacidad`                      | `BOOLEAN`              | Por defecto `true` (FR-012)                                                                                                              |
| `bonificacion_ffaa`                              | `BOOLEAN`              | Por defecto `true` (FR-012)                                                                                                              |
| `afectada_por_suspension`                        | `BOOLEAN`              | Por defecto `false`; la marca `SuspenderMunicipalidad` (R-74, FR-024)                                                                    |
| `publicada_en`                                   | `DATETIME(6)` nulo     | Hora de la BD al publicar; no nulo ⇒ «alguna vez publicada» (FR-004, FR-040)                                                             |
| `cancelada_en`                                   | `DATETIME(6)` nulo     | Hora de la BD al cancelar                                                                                                                |
| `difusion_inicio_en`, `difusion_fin_en`          | `DATETIME(6)` nulo     | Difusión en Talento Perú; ≥ 10 días hábiles (FR-009, R-81)                                                                               |
| `postulacion_inicio_en`, `postulacion_cierre_en` | `DATETIME(6)` nulo     | Intervalo [inicio, cierre) (FR-008); el cierre solo sube por prórroga (FR-022)                                                           |
| `curricular_inicio_en`, `curricular_fin_en`      | `DATETIME(6)` nulo     | Evaluación curricular                                                                                                                    |
| `resultados_curriculares_en`                     | `DATETIME(6)` nulo     | Un instante                                                                                                                              |
| `reclamos_inicio_en`, `reclamos_fin_en`          | `DATETIME(6)` nulo     | Presentación de reclamos                                                                                                                 |
| `absolucion_inicio_en`, `absolucion_fin_en`      | `DATETIME(6)` nulo     | Absolución de reclamos                                                                                                                   |
| `entrevista_inicio_en`, `entrevista_fin_en`      | `DATETIME(6)` nulo     | Entrevista personal                                                                                                                      |
| `resultados_finales_en`                          | `DATETIME(6)` nulo     | Un instante                                                                                                                              |
| `created_at`, `updated_at`                       | `TIMESTAMP`            |                                                                                                                                          |

**Fines de plazo (R-63)**: `difusion_fin_en`, `postulacion_cierre_en`, `curricular_fin_en`, `reclamos_fin_en`, `absolucion_fin_en` y `entrevista_fin_en` guardan el minuto siguiente al último minuto que ingresa RRHH (23:59 → 00:00:00 del día siguiente) y se muestran como «hasta las HH:MM:59».

**`CHECK` del cronograma (R-63)**, que no se evalúan mientras una de las dos columnas sea nula:

- Dentro de cada etapa: `difusion_inicio_en < difusion_fin_en`, `postulacion_inicio_en < postulacion_cierre_en`, `curricular_inicio_en < curricular_fin_en`, `reclamos_inicio_en < reclamos_fin_en`, `absolucion_inicio_en < absolucion_fin_en`, `entrevista_inicio_en < entrevista_fin_en`.
- Entre etapas: `difusion_fin_en <= postulacion_inicio_en`, `postulacion_cierre_en <= curricular_inicio_en`, `curricular_fin_en <= resultados_curriculares_en`, `resultados_curriculares_en <= reclamos_inicio_en`, `reclamos_fin_en <= absolucion_inicio_en`, `absolucion_fin_en <= entrevista_inicio_en`, `entrevista_fin_en <= resultados_finales_en`.
- Otros: `version >= 1`; `estado = 'borrador' OR publicada_en IS NOT NULL` (todo estado posterior al borrador tiene fecha de publicación; ninguna convocatoria vuelve a borrador); `estado <> 'cancelada' OR cancelada_en IS NOT NULL`.

Relaciones: `hasMany` puestos, etapas de evaluación, miembros del comité, documentos, comunicados y prórrogas; `belongsTo` origen.

#### Estados y transiciones (FR-017)

Enum `App\Enums\EstadoConvocatoria`: `Borrador` (`borrador`), `Publicada` (`publicada`), `EnPostulacion` (`en_postulacion`), `Cerrada` (`cerrada`), `EnEvaluacion` (`en_evaluacion`), `Finalizada` (`finalizada`), `Desierta` (`desierta`), `Cancelada` (`cancelada`), con `etiqueta()`, `esFinal()` y `cuentaParaElLimite()`.

```text
borrador ──publicar (RRHH)──▶ publicada ──inicio (comando)──▶ en_postulacion ──cierre (comando)──▶ cerrada
                                  │                               │   ▲                           │
                                  │                               │   └──reapertura (RRHH, R-74)──┤
                                  │                               │                               ├──inicio curricular (comando)──▶ en_evaluacion ──(006)──▶ finalizada
                                  │                               │                               └──(006)──▶ desierta ◀──(006)── en_evaluacion
                                  └────────── cancelar (RRHH) ────┴──────────── cancelar ─────────┴──── cancelar ──▶ cancelada
```

`EstadoEfectivo::de()` adelanta `publicada`, `en_postulacion` y `cerrada` según las fechas y la hora de la BD, solo para mostrar (R-64). `finalizada`, `desierta` y `cancelada` son finales. Cuentan para el límite del plan: `publicada`, `en_postulacion`, `cerrada`, `en_evaluacion` (R-77).

### `puestos` — `App\Models\Puesto`

| Columna                 | Tipo                | Reglas                                                 |
| ----------------------- | ------------------- | ------------------------------------------------------ |
| `id`                    | `BIGINT UNSIGNED`   | PK                                                     |
| `tenant_id`             | `BIGINT UNSIGNED`   | FK; `BelongsToTenant`                                  |
| `convocatoria_id`       | `BIGINT UNSIGNED`   | FK → `convocatorias`                                   |
| `cargo`                 | `VARCHAR(150)`      | Obligatorio; índice (para el filtro por cargo)         |
| `unidad_organica`       | `VARCHAR(150)`      | Obligatorio (órgano o unidad orgánica)                 |
| `plazas`                | `TINYINT UNSIGNED`  | `CHECK plazas BETWEEN 1 AND 99`                        |
| `remuneracion_centimos` | `INT UNSIGNED`      | `CHECK remuneracion_centimos > 0`; se muestra en soles |
| `lugar_prestacion`      | `VARCHAR(200)`      | Obligatorio                                            |
| `duracion_contrato`     | `VARCHAR(150)`      | Obligatorio                                            |
| `orden`                 | `SMALLINT UNSIGNED` | Orden dentro de la convocatoria                        |
| timestamps              |                     |                                                        |

### `requisitos` — `App\Models\Requisito`

| Columna       | Tipo                | Reglas                                                                                                         |
| ------------- | ------------------- | -------------------------------------------------------------------------------------------------------------- |
| `id`          | `BIGINT UNSIGNED`   | PK; identidad estable que la 006 usará para «cumple» o «no cumple» por ítem (FR-003)                           |
| `tenant_id`   | `BIGINT UNSIGNED`   | FK; `BelongsToTenant`                                                                                          |
| `puesto_id`   | `BIGINT UNSIGNED`   | FK → `puestos`                                                                                                 |
| `grupo`       | `VARCHAR(30)`       | Enum `GrupoRequisito`: `formacion`, `experiencia_general`, `experiencia_especifica`, `cursos`, `conocimientos` |
| `descripcion` | `VARCHAR(500)`      | Obligatoria                                                                                                    |
| `orden`       | `SMALLINT UNSIGNED` | Orden dentro del puesto                                                                                        |
| timestamps    |                     |                                                                                                                |

Cada puesto MUST tener al menos un requisito del grupo `formacion` para publicar (validación en la acción).

## Evaluación y comité

### `etapas_evaluacion` — `App\Models\EtapaEvaluacion`

| Columna           | Tipo               | Reglas                                                               |
| ----------------- | ------------------ | -------------------------------------------------------------------- |
| `id`              | `BIGINT UNSIGNED`  | PK                                                                   |
| `tenant_id`       | `BIGINT UNSIGNED`  | FK; `BelongsToTenant`                                                |
| `convocatoria_id` | `BIGINT UNSIGNED`  | FK; **UNIQUE** (`convocatoria_id`, `tipo`)                           |
| `tipo`            | `VARCHAR(20)`      | Enum `TipoEtapaEvaluacion`: `curricular`, `entrevista`               |
| `peso_porcentaje` | `TINYINT UNSIGNED` | `CHECK BETWEEN 0 AND 100`; la suma de las dos = 100 (acción, FR-011) |
| `puntaje_maximo`  | `DECIMAL(5,2)`     | `CHECK > 0`                                                          |
| `puntaje_minimo`  | `DECIMAL(5,2)`     | `CHECK puntaje_minimo >= 0 AND puntaje_minimo <= puntaje_maximo`     |
| timestamps        |                    |                                                                      |

### `comite_miembros` — `App\Models\ComiteMiembro`

| Columna             | Tipo                   | Reglas                                                                                            |
| ------------------- | ---------------------- | ------------------------------------------------------------------------------------------------- |
| `id`                | `BIGINT UNSIGNED`      | PK                                                                                                |
| `tenant_id`         | `BIGINT UNSIGNED`      | FK; `BelongsToTenant`                                                                             |
| `convocatoria_id`   | `BIGINT UNSIGNED`      | FK                                                                                                |
| `user_id`           | `BIGINT UNSIGNED`      | FK → `users`; personal activo de la misma municipalidad (validación)                              |
| `cargo`             | `VARCHAR(30)`          | Enum `CargoComite`: `presidente`, `secretario`, `vocal`, `representante_area_usuaria`             |
| `resolucion_numero` | `VARCHAR(80)`          | Obligatorio (FR-013)                                                                              |
| `resolucion_fecha`  | `DATE`                 | Obligatoria                                                                                       |
| `reemplazado_en`    | `DATETIME(6)` nulo     | Nulo = vigente (FR-014)                                                                           |
| `cargo_vigente`     | generada `VARCHAR(30)` | `IF(reemplazado_en IS NULL, cargo, NULL)`; **UNIQUE** (`convocatoria_id`, `cargo_vigente`) (R-75) |
| `usuario_vigente`   | generada `BIGINT`      | `IF(reemplazado_en IS NULL, user_id, NULL)`; **UNIQUE** (`convocatoria_id`, `usuario_vigente`)    |
| timestamps          |                        |                                                                                                   |

Publicar exige presidente, secretario y vocal vigentes. El portal no expone esta tabla (FR-014).

## Documentos, comunicados y prórrogas

### `documentos_convocatoria` — `App\Models\DocumentoConvocatoria`

| Columna           | Tipo                | Reglas                                                                                                                                              |
| ----------------- | ------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| `id`              | `BIGINT UNSIGNED`   | PK                                                                                                                                                  |
| `tenant_id`       | `BIGINT UNSIGNED`   | FK; `BelongsToTenant`                                                                                                                               |
| `convocatoria_id` | `BIGINT UNSIGNED`   | FK                                                                                                                                                  |
| `tipo`            | `VARCHAR(30)`       | Enum `TipoDocumento`: `bases`, `formato_declaracion`, `sustento_prorroga`, `sustento_cancelacion`, `adjunto_comunicado`                             |
| `nombre`          | `VARCHAR(150)`      | Nombre visible y de descarga                                                                                                                        |
| `clave`           | `VARCHAR(255)`      | **UNIQUE**; `tenants/{tenant_id}/convocatorias/{convocatoria_id}/{uuid}.pdf` (Regla 4)                                                              |
| `tamano_bytes`    | `INT UNSIGNED` nulo | Tamaño real tras verificar; `CHECK <= 52428800` (tope de plataforma de 50 MB); el límite efectivo es `documento_max_bytes` (10 MB) en la validación |
| `sha256`          | `CHAR(64)` nulo     | Huella tras verificar                                                                                                                               |
| `estado`          | `VARCHAR(20)`       | Enum `EstadoDocumento`: `pendiente`, `verificado`, `rechazado`                                                                                      |
| `motivo_rechazo`  | `VARCHAR(255)` nulo | Si `rechazado`                                                                                                                                      |
| `subido_por`      | `BIGINT UNSIGNED`   | FK → `users`                                                                                                                                        |
| `verificado_en`   | `DATETIME(6)` nulo  |                                                                                                                                                     |
| `reemplazado_en`  | `DATETIME(6)` nulo  | Las bases o formatos reemplazados bajo fe de erratas se conservan (R-67)                                                                            |
| timestamps        |                     |                                                                                                                                                     |

`CHECK estado <> 'verificado' OR (sha256 IS NOT NULL AND tamano_bytes IS NOT NULL)`. Unas bases vigentes por convocatoria: columna generada `bases_vigentes = IF(tipo = 'bases' AND estado = 'verificado' AND reemplazado_en IS NULL, 1, NULL)` con **UNIQUE** (`convocatoria_id`, `bases_vigentes`).

### `comunicados` — `App\Models\Comunicado`

| Columna           | Tipo                   | Reglas                                                                                                                                                                   |
| ----------------- | ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `id`              | `BIGINT UNSIGNED`      | PK                                                                                                                                                                       |
| `tenant_id`       | `BIGINT UNSIGNED`      | FK; `BelongsToTenant`                                                                                                                                                    |
| `convocatoria_id` | `BIGINT UNSIGNED`      | FK; índice (`convocatoria_id`, `publicado_en`)                                                                                                                           |
| `tipo`            | `VARCHAR(30)`          | Enum `TipoComunicado`: `comunicado`, `fe_de_erratas` (a mano o por edición, R-73), `cambio_cronograma`, `prorroga`, `cancelacion` (estos tres, solo del sistema, FR-026) |
| `titulo`          | `VARCHAR(150)`         | Obligatorio                                                                                                                                                              |
| `texto`           | `TEXT`                 | Obligatorio; máximo 5 000 caracteres (validación); se muestra como texto plano                                                                                           |
| `documento_id`    | `BIGINT UNSIGNED` nulo | FK → `documentos_convocatoria` (verificado)                                                                                                                              |
| `publicado_por`   | `BIGINT UNSIGNED`      | FK → `users`                                                                                                                                                             |
| `publicado_en`    | `DATETIME(6)`          | Hora de la BD                                                                                                                                                            |
| timestamps        |                        |                                                                                                                                                                          |

Inmutable: no hay rutas de edición ni borrado, la Policy niega `update` y `delete`, y el modelo lanza una excepción en `updating` y `deleting` (FR-025).

### `prorrogas` — `App\Models\Prorroga`

| Columna           | Tipo              | Reglas                                                    |
| ----------------- | ----------------- | --------------------------------------------------------- |
| `id`              | `BIGINT UNSIGNED` | PK                                                        |
| `tenant_id`       | `BIGINT UNSIGNED` | FK; `BelongsToTenant`                                     |
| `convocatoria_id` | `BIGINT UNSIGNED` | FK                                                        |
| `cierre_anterior` | `DATETIME(6)`     |                                                           |
| `cierre_nuevo`    | `DATETIME(6)`     | `CHECK cierre_nuevo > cierre_anterior` (FR-022)           |
| `reapertura`      | `BOOLEAN`         | `true` si devolvió la convocatoria a postulación (FR-024) |
| `motivo`          | `TEXT`            | Obligatorio; máximo 1 000 caracteres                      |
| `documento_id`    | `BIGINT UNSIGNED` | FK → `documentos_convocatoria` (`sustento_prorroga`)      |
| `comunicado_id`   | `BIGINT UNSIGNED` | FK → `comunicados` (tipo `prorroga`)                      |
| `registrada_por`  | `BIGINT UNSIGNED` | FK → `users`                                              |
| `registrada_en`   | `DATETIME(6)`     | Hora de la BD                                             |
| timestamps        |                   |                                                           |

## Eliminación de un borrador (FR-004)

`EliminarBorrador`, en una transacción, primero pone `origen_id = NULL` en las convocatorias copiadas de este borrador y luego borra, en este orden, requisitos, puestos, etapas de evaluación, miembros del comité, documentos y la convocatoria, con una condición `estado = 'borrador' AND publicada_en IS NULL` sobre la convocatoria; los objetos del almacenamiento se borran después del commit. Todas las FK, incluida `origen_id`, siguen en `restrictOnDelete` (Principio IV): el borrado es explícito, nunca en cascada.

## Auditoría (tabla `auditorias` de la 001)

Acciones nuevas, todas con `tenant_id` de la convocatoria y sin datos personales de postulantes en el detalle: `convocatoria.creada`, `.editada` (antes y después por campo; con el id de la fe de erratas si la hubo), `.eliminada`, `.publicada`, `.transicion_automatica`, `.prorrogada`, `.reabierta`, `.cancelada`, `.copiada` (con `origen_id`), `.etapas_posteriores_cambiadas`, `comite.miembro_asignado`, `comite.miembro_reemplazado`, `documento.subido`, `documento.verificado`, `documento.rechazado`, `comunicado.publicado`. Los textos de motivo y de comunicados no van en el detalle (se guardan en sus tablas).

## Validaciones (resumen por requisito)

| Regla                                                          | Dónde se valida                                  | Requisito        |
| -------------------------------------------------------------- | ------------------------------------------------ | ---------------- |
| Código único por municipalidad                                 | `UNIQUE` + `FormRequest`                         | FR-001           |
| Plazas 1–99, remuneración > 0, un requisito de formación       | `CHECK` + `FormRequest` + acción de publicar     | FR-002, 003      |
| Cronograma completo, ordenado, inicio futuro                   | `CHECK` + `FormRequest` + `PublicarConvocatoria` | FR-007, 008, 010 |
| Difusión ≥ 10 días hábiles                                     | `DiasHabiles` en `PublicarConvocatoria`          | FR-009           |
| Pesos suman 100, mínimo ≤ máximo                               | `CHECK` + acción                                 | FR-011           |
| Comité completo, distinto y activo                             | columnas generadas `UNIQUE` + `FormRequest`      | FR-013           |
| Bases verificadas, PDF ≤ 10 MB con huella                      | `VerificarDocumento` + `CHECK`                   | FR-015           |
| Límite de convocatorias activas                                | `LimitesDelPlan` con bloqueo de la municipalidad | FR-020           |
| Edición tras publicar con fe de erratas; fijos desde el inicio | guarda de R-66 + R-73                            | FR-006, 006a     |
| Cierre nunca se adelanta                                       | guarda de R-66 + `CHECK` en `prorrogas`          | FR-022           |
| Comunicados inmutables                                         | Policy + eventos del modelo                      | FR-025           |
