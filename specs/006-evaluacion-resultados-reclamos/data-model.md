# Data Model: Evaluación, resultados y reclamos

Tablas nuevas de la feature 006. Todas las fechas son `DATETIME(6)` en UTC y se muestran en `America/Lima`. Cada modelo declara su tabla con `#[Table('...')]` (Regla 10) y usa `#[Fillable]`, `@property` y `casts()`. Todo modelo nuevo lleva `tenant_id` y `BelongsToTenant`, y entra al dataset `modelos_con_tenant` (R-115). Las claves foráneas usan `restrictOnDelete`. Las migraciones solo crean tablas y agregan índices o claves foráneas, así que son compatibles con la versión anterior (R-78 de la 004, R-117). Los puntajes se guardan en **centésimas enteras** (`INT UNSIGNED`): 12,50 se guarda como 1250 (R-102).

Prefijo de las migraciones: `2026_12_07_0000NN_`.

## Enums nuevos — `app/Enums`

| Enum                 | Casos (valor)                                                                                             | Uso                                     |
| -------------------- | --------------------------------------------------------------------------------------------------------- | --------------------------------------- |
| `EtapaDeResultados`  | `Curricular` (`curricular`), `Entrevista` (`entrevista`), `Finales` (`finales`)                           | Etapa de un acta, publicación y reclamo |
| `EstadoCurricular`   | `SinEvaluar`, `EnCurso`, `Apta`, `NoApta`                                                                 | FR-008                                  |
| `EstadoEntrevista`   | `Pendiente`, `Aprobada`, `Desaprobada`, `NoSePresento`                                                    | FR-012, FR-013                          |
| `CriterioEntrevista` | `Experiencia`, `ConocimientoDelPuesto`, `CulturaGeneral`, `Razonamiento` (con `columna()` y `etiqueta()`) | FR-011                                  |
| `CondicionFinal`     | `Ganador`, `Accesitario`, `AprobadoNoSeleccionado`, `Desaprobado`, `NoSePresento`, `NoApto`               | FR-018                                  |
| `EstadoReclamo`      | `Presentado`, `Fundado`, `Infundado`                                                                      | FR-031                                  |

Enums que se amplían:

- **`TipoDocumento`**: suma `ActaFirmada` (`acta_firmada`), que no está en `DOCUMENTOS_DEL_DETALLE` (R-105).
- **`TipoComunicado`**: suma `Desierta` (`desierta`), un tipo de sistema (R-110).

## Proceso

### `procesos_seleccion` — `App\Models\ProcesoSeleccion`

Fila de exclusión mutua por convocatoria (R-100). Se crea con `createOrFirst` y se bloquea con `lockForUpdate()` en toda escritura de la feature.

| Columna                    | Tipo              | Reglas                           |
| -------------------------- | ----------------- | -------------------------------- |
| `id`                       | `BIGINT UNSIGNED` | PK                               |
| `tenant_id`                | `BIGINT UNSIGNED` | FK → `municipalidades`           |
| `convocatoria_id`          | `BIGINT UNSIGNED` | FK → `convocatorias`, **UNIQUE** |
| `created_at`, `updated_at` | `TIMESTAMP` nulo  |                                  |

## Evaluación

### `evaluaciones` — `App\Models\Evaluacion`

Una por postulación enviada y no retirada al cierre (R-99). Nada es asignable en masa: las acciones la escriben con un `UPDATE` condicional sobre `version` (FR-039).

| Columna                                                                                              | Tipo                     | Reglas                                                                                                     |
| ---------------------------------------------------------------------------------------------------- | ------------------------ | ---------------------------------------------------------------------------------------------------------- |
| `id`                                                                                                 | `BIGINT UNSIGNED`        | PK                                                                                                         |
| `tenant_id`                                                                                          | `BIGINT UNSIGNED`        | FK → `municipalidades`                                                                                     |
| `convocatoria_id`                                                                                    | `BIGINT UNSIGNED`        | FK → `convocatorias`                                                                                       |
| `postulacion_id`                                                                                     | `BIGINT UNSIGNED`        | FK → `postulaciones`, **UNIQUE**                                                                           |
| `version_postulacion_id`                                                                             | `BIGINT UNSIGNED`        | FK → `versiones_postulacion`: la vigente al cierre (FR-004)                                                |
| `puesto_id`                                                                                          | `BIGINT UNSIGNED`        | FK → `puestos`: el de esa versión                                                                          |
| `estado_curricular`                                                                                  | `VARCHAR(12)`            | `EstadoCurricular`; por defecto `sin_evaluar`; lo recalcula la acción (FR-008)                             |
| `discapacidad_aceptada`, `ffaa_aceptada`                                                             | `BOOLEAN` nulo           | Nulo: sin decidir o no declarada; solo si la versión la declaró y la convocatoria la tiene activa (FR-007) |
| `discapacidad_observacion`, `ffaa_observacion`                                                       | `VARCHAR(1000)` nulo     | Obligatoria si la bonificación correspondiente es `false`                                                  |
| `entrevista_experiencia`, `entrevista_conocimiento`, `entrevista_cultura`, `entrevista_razonamiento` | `INT UNSIGNED` nulo      | Centésimas; 0 ≤ valor ≤ máximo del criterio (FR-011, FR-012)                                               |
| `estado_entrevista`                                                                                  | `VARCHAR(14)`            | `EstadoEntrevista`; por defecto `pendiente`                                                                |
| `prioridad_desempate`                                                                                | `SMALLINT UNSIGNED` nulo | La fija el comité ante un empate persistente (FR-017); menor = primero                                     |
| `justificacion_desempate`                                                                            | `VARCHAR(1000)` nulo     | Obligatoria si hay prioridad                                                                               |
| `version`                                                                                            | `INT UNSIGNED`           | Por defecto 1; bloqueo optimista (FR-039)                                                                  |
| `created_at`, `updated_at`                                                                           | `TIMESTAMP` nulo         |                                                                                                            |

- Índice: (`convocatoria_id`, `puesto_id`, `estado_curricular`) para la lista y el avance.
- `CHECK`:
    - `discapacidad_aceptada IS NULL OR discapacidad_aceptada = 1 OR discapacidad_observacion IS NOT NULL`, y lo mismo con `ffaa`.
    - `estado_entrevista <> 'no_se_presento' OR (los cuatro puntajes IS NULL)`.
    - `estado_entrevista NOT IN ('aprobada','desaprobada') OR (los cuatro puntajes IS NOT NULL)`.
    - `prioridad_desempate IS NULL OR justificacion_desempate IS NOT NULL`.
- Relaciones: `belongsTo` `Postulacion`, `VersionPostulacion`, `Puesto` y `Convocatoria`; `hasMany` `MarcaRequisito`.
- **Reglas que aplica la acción** (no la BD):
    - La entrevista solo se registra con `estado_curricular = apta`.
    - `estado_entrevista` es `aprobada` si la suma ≥ mínimo de la convocatoria (FR-012).
    - El máximo de cada criterio sale de `CalculadoraDeResultados::maximosDeCriterio()` (R-102).

### `marcas_requisito` — `App\Models\MarcaRequisito`

| Columna                    | Tipo                 | Reglas                                                                           |
| -------------------------- | -------------------- | -------------------------------------------------------------------------------- |
| `id`                       | `BIGINT UNSIGNED`    | PK                                                                               |
| `tenant_id`                | `BIGINT UNSIGNED`    | FK → `municipalidades`                                                           |
| `evaluacion_id`            | `BIGINT UNSIGNED`    | FK → `evaluaciones`                                                              |
| `requisito_id`             | `BIGINT UNSIGNED`    | FK → `requisitos`; debe ser del puesto de la evaluación (lo comprueba la acción) |
| `cumple`                   | `BOOLEAN`            |                                                                                  |
| `observacion`              | `VARCHAR(1000)` nulo | Obligatoria si `cumple = 0` (FR-005)                                             |
| `marcado_por`              | `BIGINT UNSIGNED`    | FK → `users`                                                                     |
| `created_at`, `updated_at` | `TIMESTAMP` nulo     |                                                                                  |

- **UNIQUE** (`evaluacion_id`, `requisito_id`).
- `CHECK (cumple = 1 OR observacion IS NOT NULL)`.
- **Estado curricular** (FR-008): `apta` ⇔ todos los requisitos del puesto tienen una marca `cumple = 1` y toda bonificación declarada y activa está decidida; `no_apta` ⇔ alguna marca `cumple = 0` y todo lo demás está decidido; `en_curso` en cualquier otro caso con al menos una marca.

## Actas

### `actas` — `App\Models\Acta`

Inmutable salvo las columnas del PDF y del escaneo, que pasan una vez de nulo a valor (como `VersionPostulacion`).

| Columna                | Tipo                   | Reglas                                                                                                   |
| ---------------------- | ---------------------- | -------------------------------------------------------------------------------------------------------- |
| `id`                   | `BIGINT UNSIGNED`      | PK                                                                                                       |
| `tenant_id`            | `BIGINT UNSIGNED`      | FK → `municipalidades`                                                                                   |
| `convocatoria_id`      | `BIGINT UNSIGNED`      | FK → `convocatorias`                                                                                     |
| `etapa`                | `VARCHAR(12)`          | `EtapaDeResultados`                                                                                      |
| `numero`               | `SMALLINT UNSIGNED`    | 1, 2, … por etapa; la de mayor número es la última                                                       |
| `resultados`           | `JSON`                 | Instantánea congelada de `ResultadosDeEtapa` (R-103), con el comité vigente (nombre, cargo, resolución)  |
| `huella_resultados`    | `CHAR(64)`             | SHA-256 de la instantánea canónica                                                                       |
| `generada_por`         | `BIGINT UNSIGNED`      | FK → `users`                                                                                             |
| `generada_en`          | `DATETIME(6)`          | Hora de la BD                                                                                            |
| `pdf_clave`            | `VARCHAR(255)` nulo    | `tenants/{tenant_id}/convocatorias/{convocatoria_id}/{uuid}.pdf`; la llena `GenerarActa` con `whereNull` |
| `pdf_bytes`            | `INT UNSIGNED` nulo    |                                                                                                          |
| `pdf_sha256`           | `CHAR(64)` nulo        |                                                                                                          |
| `pdf_generado_en`      | `DATETIME(6)` nulo     |                                                                                                          |
| `escaneo_documento_id` | `BIGINT UNSIGNED` nulo | FK → `documentos_convocatoria` (tipo `acta_firmada`); el escaneo vigente (R-105)                         |
| `created_at`           | `DATETIME(6)`          | Sin `updated_at`                                                                                         |

- **UNIQUE** (`convocatoria_id`, `etapa`, `numero`).
- **Vigente** (FR-022): es la de mayor `numero` de su etapa **y** su `huella_resultados` coincide con la huella actual de `ResultadosDeEtapa`. **Lista para publicar**: es vigente y su escaneo está `verificado`.
- Los escaneos anteriores siguen en `documentos_convocatoria` con `reemplazado_en`.

## Publicación

### `publicaciones` — `App\Models\Publicacion`

| Columna              | Tipo                | Reglas                                                                                 |
| -------------------- | ------------------- | -------------------------------------------------------------------------------------- |
| `id`                 | `BIGINT UNSIGNED`   | PK                                                                                     |
| `tenant_id`          | `BIGINT UNSIGNED`   | FK → `municipalidades`                                                                 |
| `convocatoria_id`    | `BIGINT UNSIGNED`   | FK → `convocatorias`                                                                   |
| `etapa`              | `VARCHAR(12)`       | `EtapaDeResultados`                                                                    |
| `numero`             | `SMALLINT UNSIGNED` | 1 = publicación original; ≥ 2 = nueva publicación tras reclamos fundados (FR-032)      |
| `acta_id`            | `BIGINT UNSIGNED`   | FK → `actas`, **UNIQUE** (un acta se publica una sola vez)                             |
| `publicada_por`      | `BIGINT UNSIGNED`   | FK → `users`                                                                           |
| `publicada_en`       | `DATETIME(6)`       | `CURRENT_TIMESTAMP(6)` en el `INSERT` (R-106)                                          |
| `reclamos_inicio_en` | `DATETIME(6)` nulo  | Nulo solo si es una nueva publicación en la que nadie cambió                           |
| `reclamos_fin_en`    | `DATETIME(6)` nulo  | Fin del intervalo semiabierto (minuto siguiente al último ingresado, FR-008 de la 004) |
| `created_at`         | `DATETIME(6)`       | Sin `updated_at`; la fila es inmutable                                                 |

- **UNIQUE** (`convocatoria_id`, `etapa`, `numero`).
- `CHECK (reclamos_inicio_en IS NULL) = (reclamos_fin_en IS NULL)`; `CHECK reclamos_inicio_en < reclamos_fin_en`.
- **Vigente**: la de mayor `numero` de la etapa.
- **Reglas que aplica la acción**: en la curricular, el plazo es la copia del cronograma y la publicación ocurre antes de su inicio; en la entrevista y los finales, `reclamos_inicio_en` es posterior a `publicada_en` (R-101).

### `resultados_publicados` — `App\Models\ResultadoPublicado`

Una fila por postulación evaluada en la etapa y por publicación. Es inmutable.

| Columna          | Tipo                     | Reglas                                                                                                                               |
| ---------------- | ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------ |
| `id`             | `BIGINT UNSIGNED`        | PK                                                                                                                                   |
| `tenant_id`      | `BIGINT UNSIGNED`        | FK → `municipalidades`                                                                                                               |
| `publicacion_id` | `BIGINT UNSIGNED`        | FK → `publicaciones`                                                                                                                 |
| `postulacion_id` | `BIGINT UNSIGNED`        | FK → `postulaciones`                                                                                                                 |
| `puesto_id`      | `BIGINT UNSIGNED`        | FK → `puestos`                                                                                                                       |
| `posicion`       | `SMALLINT UNSIGNED`      | Orden de presentación dentro del puesto (orden de mérito en los finales; por código en las demás)                                    |
| `codigo`         | `CHAR(10)`               | Código de la postulación                                                                                                             |
| `nombres`        | `VARCHAR(200)` nulo      | Apellidos y nombres de la copia de identidad de la versión (FR-026); se vacían por retención (R-114)                                 |
| `dni_parcial`    | `VARCHAR(12)`            | `****1234`                                                                                                                           |
| `resultado`      | `VARCHAR(30)`            | `apta`/`no_apta` · `aprobada`/`desaprobada`/`no_se_presento` · `CondicionFinal`                                                      |
| `orden_merito`   | `SMALLINT UNSIGNED` nulo | Solo en los finales, para los aprobados                                                                                              |
| `publico`        | `JSON`                   | Puntajes visibles: `{curricular, entrevista, total, bonificaciones: {discapacidad?, ffaa?}, final}` según la etapa                   |
| `detalle`        | `JSON` nulo              | Solo para el postulante (FR-027): marcas con observación, decisión de bonificaciones con observación, criterios; nulo tras retención |
| `puede_reclamar` | `BOOLEAN`                | R-106: todos en la primera publicación; en las siguientes, solo aquellos cuyo resultado cambió                                       |

- **UNIQUE** (`publicacion_id`, `postulacion_id`).
- Índice (`publicacion_id`, `puesto_id`, `posicion`) para la página pública paginada.
- Índice (`postulacion_id`, `publicacion_id`) para «Mis postulaciones».

**Forma de `detalle`** (curricular):

```json
{
    "requisitos": [
        {
            "requisito_id": 41,
            "grupo": "formacion",
            "texto": "…",
            "cumple": false,
            "observacion": "…"
        }
    ],
    "bonificaciones": [
        { "tipo": "discapacidad", "aceptada": true, "observacion": null }
    ]
}
```

En la entrevista: `{"criterios": [{"criterio": "experiencia", "puntaje": 1000, "maximo": 1250}, …], "suma": 3100, "minimo": 3000}`. En los finales: lo mismo que `publico`, más la justificación del desempate si la hubo.

## Reclamos

### `reclamos` — `App\Models\Reclamo`

Se crea en la base (R-117) aunque su interfaz llegue con la US5. Lo inserta `RegistrarReclamo` con `INSERT ... SELECT` (R-108).

| Columna                    | Tipo                   | Reglas                                                        |
| -------------------------- | ---------------------- | ------------------------------------------------------------- |
| `id`                       | `BIGINT UNSIGNED`      | PK; se muestra como «Reclamo N.° 000123»                      |
| `tenant_id`                | `BIGINT UNSIGNED`      | FK → `municipalidades`                                        |
| `convocatoria_id`          | `BIGINT UNSIGNED`      | FK → `convocatorias`                                          |
| `publicacion_id`           | `BIGINT UNSIGNED`      | FK → `publicaciones`                                          |
| `postulacion_id`           | `BIGINT UNSIGNED`      | FK → `postulaciones`                                          |
| `texto`                    | `VARCHAR(3000)` nulo   | Obligatorio al presentar; nulo solo tras la retención (R-114) |
| `presentado_en`            | `DATETIME(6)`          | `CURRENT_TIMESTAMP(6)` en la misma sentencia                  |
| `estado`                   | `VARCHAR(10)`          | `EstadoReclamo`; por defecto `presentado`                     |
| `respuesta`                | `VARCHAR(3000)` nulo   |                                                               |
| `resuelto_por`             | `BIGINT UNSIGNED` nulo | FK → `users`                                                  |
| `resuelto_en`              | `DATETIME(6)` nulo     | Hora de la BD                                                 |
| `created_at`, `updated_at` | `TIMESTAMP` nulo       |                                                               |

- **UNIQUE** (`publicacion_id`, `postulacion_id`): un reclamo por postulante y publicación (FR-030).
- Índice (`convocatoria_id`, `estado`) para «reclamos pendientes» (FR-033).
- `CHECK (estado = 'presentado') = (resuelto_en IS NULL)`; `CHECK estado = 'presentado' OR respuesta IS NOT NULL`.
- **Transiciones**: `presentado → fundado | infundado`, una sola vez (un `UPDATE` condicional con `estado = 'presentado'`).
- Un reclamo `fundado` habilita la corrección de **su** postulación en **su** etapa (en los finales, también la entrevista y las bonificaciones) hasta la siguiente publicación de esa etapa (R-109).

## Tablas existentes que se reutilizan sin cambiar columnas

| Tabla                                    | Uso en la 006                                                                                                |
| ---------------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| `convocatorias`                          | Cronograma (ventanas de R-101), bonificaciones activas, `estado`/`version` para concluir y declarar desierta |
| `etapas_evaluacion`                      | Pesos, máximos y mínimo de la entrevista (FR-011 de la 004)                                                  |
| `puestos`, `requisitos`                  | Plazas por puesto; identidad de cada requisito                                                               |
| `comite_miembros`                        | Vigencia del comité (`reemplazado_en` nulo) y bloque de firmas del acta                                      |
| `postulaciones`, `versiones_postulacion` | Versión vigente al cierre; `contenido` con la ficha, las bonificaciones y la copia de identidad              |
| `documentos_convocatoria`                | Escaneo del acta (tipo `acta_firmada`)                                                                       |
| `comunicados`                            | Comunicado de sistema `desierta`                                                                             |
| `auditorias`                             | Toda la trazabilidad (R-113)                                                                                 |

## Configuración — `config/municas.php`

| Clave                          | Valor por defecto | Uso                             |
| ------------------------------ | ----------------- | ------------------------------- |
| `acta_max_bytes`               | 20 971 520        | FR-021, R-105                   |
| `reclamos_hora_inicio_defecto` | `08:00`           | FR-029                          |
| `reclamos_hora_fin_defecto`    | `11:59`           | FR-029 (último minuto incluido) |
| `resultados_por_pagina`        | 50                | R-107                           |
