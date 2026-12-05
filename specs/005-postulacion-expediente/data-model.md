# Data Model: Postulación y expediente del postulante

Tablas nuevas de la feature 005. Todas las fechas son `DATETIME(6)` en UTC (se muestran en `America/Lima`). Cada modelo declara su tabla con `#[Table('...')]` (Regla 10) y usa `#[Fillable]`, `@property` y `casts()`. Salvo `TextoLegal`, todo modelo nuevo lleva `tenant_id` y `BelongsToTenant` (R-96). Las claves foráneas usan `restrictOnDelete`. Las migraciones solo crean tablas y agregan índices o claves foráneas (R-78 de la 004): son compatibles con la versión anterior. Ninguna tabla anterior a esta feature cambia de columnas.

## Postulación

### `postulaciones` — `App\Models\Postulacion`

| Columna                    | Tipo                   | Reglas                                                                                                                                      |
| -------------------------- | ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| `id`                       | `BIGINT UNSIGNED`      | PK                                                                                                                                          |
| `tenant_id`                | `BIGINT UNSIGNED`      | FK → `municipalidades`; `BelongsToTenant` (la de la convocatoria, por `ResolverMunicipalidad`, R-82)                                        |
| `convocatoria_id`          | `BIGINT UNSIGNED`      | FK → `convocatorias`                                                                                                                        |
| `postulante_id`            | `BIGINT UNSIGNED`      | FK → `postulantes` (cuenta global de la 001)                                                                                                |
| `codigo`                   | `CHAR(10)`             | **UNIQUE** global; Crockford base32 aleatorio, se muestra como `XXXXX-XXXXX` (R-88); se asigna al crear y se ve desde el primer envío       |
| `puesto_id`                | `BIGINT UNSIGNED`      | FK → `puestos`; puesto del borrador (debe ser de la misma convocatoria: validación y FK compuesta no disponible, se comprueba en la acción) |
| `estado`                   | `VARCHAR(12)`          | Enum `EstadoPostulacion`: `borrador`, `enviada`, `retirada` (R-85)                                                                          |
| `borrador`                 | `JSON`                 | Respuestas por requisito, bonificaciones y declaraciones marcadas (forma abajo)                                                             |
| `revision`                 | `INT UNSIGNED`         | Por defecto 0; sube con cada cambio del borrador o de sus sustentos y al retirar (R-85)                                                     |
| `revision_enviada`         | `INT UNSIGNED` nulo    | Revisión de la versión vigente; `revision > revision_enviada` ⇒ cambios sin enviar                                                          |
| `ultima_version`           | `SMALLINT UNSIGNED`    | Por defecto 0; número de la última versión aceptada                                                                                         |
| `version_vigente_id`       | `BIGINT UNSIGNED` nulo | FK → `versiones_postulacion` (se agrega en una migración posterior a esa tabla)                                                             |
| `puesto_vigente_id`        | `BIGINT UNSIGNED` nulo | FK → `puestos`; puesto de la versión vigente, para los conteos y la lista por puesto                                                        |
| `primer_envio_en`          | `DATETIME(6)` nulo     | Hora de la BD del primer envío aceptado                                                                                                     |
| `ultimo_envio_en`          | `DATETIME(6)` nulo     | Igual a `enviada_en` de la versión vigente                                                                                                  |
| `retirada_en`              | `DATETIME(6)` nulo     | Hora de la BD del retiro; se vacía al reenviar                                                                                              |
| `created_at`, `updated_at` | `TIMESTAMP` nulo       |                                                                                                                                             |

- **UNIQUE** (`convocatoria_id`, `postulante_id`): una postulación por convocatoria y postulante (FR-006, R-83, Regla 3).
- Índices: (`tenant_id`, `convocatoria_id`, `estado`, `puesto_vigente_id`) para el conteo y la lista; (`postulante_id`, `estado`) para «Mis postulaciones» y los puertos (R-91).
- `CHECK (estado = 'borrador') = (ultima_version = 0)`; `CHECK estado <> 'retirada' OR retirada_en IS NOT NULL`.
- Relaciones: `belongsTo` `Convocatoria`, `Postulante`, `Puesto` (borrador y vigente); `hasMany` `VersionPostulacion`, `Sustento`; `belongsTo` `VersionPostulacion` (vigente).

**Forma de `borrador`** (validada por los FormRequest de cada paso; nunca se confía en ella al enviar sin volver a validarla):

```json
{
    "respuestas": {
        "<requisito_id>": {
            "declaracion": "texto ≤ 1000",
            "formaciones": [12, 15],
            "experiencias": [7]
        }
    },
    "bonificaciones": ["discapacidad"],
    "declaraciones": [
        { "tipo": "declaracion_ley", "referencia": 3, "sha256": "…" }
    ]
}
```

**Transiciones** (todas con la guarda de hora de R-84):

| Desde                           | Hacia                       | Acción                                                      | Condición en la BD                                                        |
| ------------------------------- | --------------------------- | ----------------------------------------------------------- | ------------------------------------------------------------------------- |
| —                               | `borrador`                  | `IniciarPostulacion`                                        | Convocatoria en plazo y municipalidad activa; `createOrFirst` (R-83)      |
| `borrador`/`enviada`/`retirada` | (misma, `revision + 1`)     | Guardar paso, cambiar de puesto, vincular o quitar sustento | `postulacion_cierre_en > ahora` y convocatoria no final                   |
| `borrador`/`enviada`/`retirada` | `enviada`                   | `ConfirmarPostulacion` (versión `n + 1`)                    | `INSERT ... SELECT` de R-84 (plazo, municipalidad activa, revisión igual) |
| `enviada`                       | `retirada` (`revision + 1`) | `RetirarPostulacion`                                        | `postulacion_cierre_en > ahora`                                           |

Después del cierre no hay transiciones: la versión vigente queda fija (FR-008).

### `versiones_postulacion` — `App\Models\VersionPostulacion`

| Columna                     | Tipo                | Reglas                                                                                          |
| --------------------------- | ------------------- | ----------------------------------------------------------------------------------------------- |
| `id`                        | `BIGINT UNSIGNED`   | PK                                                                                              |
| `tenant_id`                 | `BIGINT UNSIGNED`   | FK → `municipalidades`; `BelongsToTenant`                                                       |
| `postulacion_id`            | `BIGINT UNSIGNED`   | FK → `postulaciones`                                                                            |
| `numero`                    | `SMALLINT UNSIGNED` | 1, 2, 3…; **UNIQUE** (`postulacion_id`, `numero`)                                               |
| `revision`                  | `INT UNSIGNED`      | Revisión del borrador enviada; **UNIQUE** (`postulacion_id`, `revision`) (idempotencia, R-83)   |
| `puesto_id`                 | `BIGINT UNSIGNED`   | FK → `puestos`                                                                                  |
| `enviada_en`                | `DATETIME(6)`       | `CURRENT_TIMESTAMP(6)` de la sentencia del envío (R-84)                                         |
| `contenido`                 | `JSON`              | Foto del expediente (R-86); inmutable                                                           |
| `huella_expediente`         | `CHAR(64)`          | SHA-256 hex del contenido canónico (R-86)                                                       |
| `sello`                     | `CHAR(64)` nulo     | SHA-256 de código, número, `enviada_en` y huella; se llena en la misma transacción (R-86, R-88) |
| `ip`                        | `VARCHAR(45)`       | IP del envío                                                                                    |
| `bonificacion_discapacidad` | `BOOLEAN`           | Declarada en esta versión (listas y exportación sin abrir el JSON)                              |
| `bonificacion_ffaa`         | `BOOLEAN`           | Ídem                                                                                            |
| `constancia_clave`          | `VARCHAR(255)` nulo | Clave del PDF en `archivos` (R-88)                                                              |
| `constancia_generada_en`    | `DATETIME(6)` nulo  | Hora de la BD en que `GenerarConstancia` guardó el PDF                                          |
| `constancia_bytes`          | `INT UNSIGNED` nulo | Tamaño del PDF, para el uso de almacenamiento (R-92)                                            |
| `created_at`                | `DATETIME(6)`       | Sin `updated_at`                                                                                |

- Inmutable salvo `sello`, `constancia_clave`, `constancia_generada_en` y `constancia_bytes`, que pasan de nulo a valor una sola vez (el modelo lo exige en `updating`; los `UPDATE` llevan `whereNull`).
- `CHECK numero >= 1`.

### `sustentos` — `App\Models\Sustento`

| Columna                                                       | Tipo                     | Reglas                                                                                                                                          |
| ------------------------------------------------------------- | ------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| `id`                                                          | `BIGINT UNSIGNED`        | PK                                                                                                                                              |
| `tenant_id`                                                   | `BIGINT UNSIGNED`        | FK → `municipalidades`; `BelongsToTenant`                                                                                                       |
| `postulacion_id`                                              | `BIGINT UNSIGNED`        | FK → `postulaciones`                                                                                                                            |
| `requisito_id`                                                | `BIGINT UNSIGNED` nulo   | FK → `requisitos`; destino cuando sustenta un requisito                                                                                         |
| `bonificacion`                                                | `VARCHAR(20)` nulo       | Enum `TipoBonificacion` (`discapacidad`, `ffaa`); destino cuando sustenta una bonificación                                                      |
| `nombre`                                                      | `VARCHAR(150)`           | Nombre visible (el del archivo, saneado)                                                                                                        |
| `clave`                                                       | `VARCHAR(255)`           | **UNIQUE**; `tenants/{tenant_id}/convocatorias/{convocatoria_id}/{uuid}.pdf` (Regla 4); `VerificarSustento` la cambia por la de la copia (R-87) |
| `tamano_declarado_bytes`                                      | `INT UNSIGNED`           | Firmado en la URL de subida                                                                                                                     |
| `sha256_declarado`                                            | `CHAR(64)`               | Calculado por el navegador (R-86)                                                                                                               |
| `estado`                                                      | `VARCHAR(12)`            | Enum `EstadoSustento`: `pendiente`, `subido`, `verificado`, `rechazado`                                                                         |
| `tamano_bytes`                                                | `INT UNSIGNED` nulo      | Real, del job                                                                                                                                   |
| `sha256`                                                      | `CHAR(64)` nulo          | Real, del job; igual al declarado si `verificado`                                                                                               |
| `paginas`                                                     | `SMALLINT UNSIGNED` nulo | Mejor esfuerzo (R-87)                                                                                                                           |
| `motivo_rechazo`                                              | `VARCHAR(255)` nulo      | En español claro                                                                                                                                |
| `subido_en`, `verificado_en`, `desvinculado_en`, `borrado_en` | `DATETIME(6)` nulo       | Hora de la BD de cada paso (R-87)                                                                                                               |
| `created_at`, `updated_at`                                    | `TIMESTAMP` nulo         |                                                                                                                                                 |

- `CHECK (requisito_id IS NULL) <> (bonificacion IS NULL)`: exactamente un destino.
- `CHECK tamano_declarado_bytes BETWEEN 1 AND 52428800` (tope de plataforma de 50 MB; el límite configurable de 10 MB se valida en la acción).
- `CHECK estado <> 'verificado' OR (sha256 IS NOT NULL AND tamano_bytes IS NOT NULL AND sha256 = sha256_declarado)`.
- Índices: (`postulacion_id`, `desvinculado_en`); (`tenant_id`, `estado`, `borrado_en`) para el uso de almacenamiento (R-92) y la limpieza (R-87).

### `version_sustento` (tabla pivote, sin modelo)

| Columna                  | Tipo              | Reglas                           |
| ------------------------ | ----------------- | -------------------------------- |
| `version_postulacion_id` | `BIGINT UNSIGNED` | FK → `versiones_postulacion`; PK |
| `sustento_id`            | `BIGINT UNSIGNED` | FK → `sustentos`; PK; índice     |

Relación `belongsToMany` entre `VersionPostulacion` y `Sustento`. Se escribe solo en la transacción del envío. No lleva `tenant_id` porque no es un modelo: se llega a ella siempre desde una versión o un sustento ya filtrados por el Global Scope.

### Supresión por plazo (R-98)

`postulaciones.datos_suprimidos_en` (`DATETIME(6)` nulo, migración aparte): hora de la BD en que `municas:suprimir-postulaciones` eliminó el contenido personal. No nulo ⇒ la verificación pública comprueba solo el sello.

## Declaraciones y consentimiento

### `textos_legales` — `App\Models\TextoLegal` (plataforma, sin tenant)

| Columna         | Tipo              | Reglas                                                                                                              |
| --------------- | ----------------- | ------------------------------------------------------------------------------------------------------------------- |
| `id`            | `BIGINT UNSIGNED` | PK                                                                                                                  |
| `clave`         | `VARCHAR(30)`     | Enum `ClaveTextoLegal`: `dj_impedimento`, `dj_antecedentes`, `dj_veracidad`, `dj_nepotismo`, `consentimiento_datos` |
| `version`       | `VARCHAR(20)`     | **UNIQUE** (`clave`, `version`)                                                                                     |
| `titulo`        | `VARCHAR(150)`    |                                                                                                                     |
| `contenido`     | `TEXT`            | Texto plano; el consentimiento lleva el marcador `{municipalidad}`                                                  |
| `sha256`        | `CHAR(64)`        | Del contenido tal como está guardado                                                                                |
| `vigente_desde` | `DATETIME(6)`     | La versión vigente de cada clave es la de mayor `vigente_desde` ≤ hora de la BD                                     |

Se carga con una migración de datos desde `database/data/textos-legales/{clave}-{version}.md` con `upsert` por (`clave`, `version`) (R-89). Sin pantallas de edición.

### `aceptaciones` — `App\Models\Aceptacion`

| Columna                     | Tipo                   | Reglas                                                                                         |
| --------------------------- | ---------------------- | ---------------------------------------------------------------------------------------------- |
| `id`                        | `BIGINT UNSIGNED`      | PK                                                                                             |
| `tenant_id`                 | `BIGINT UNSIGNED`      | FK → `municipalidades`; `BelongsToTenant`                                                      |
| `version_postulacion_id`    | `BIGINT UNSIGNED`      | FK → `versiones_postulacion`                                                                   |
| `postulante_id`             | `BIGINT UNSIGNED`      | FK → `postulantes` (el «usuario» del registro)                                                 |
| `tipo`                      | `VARCHAR(25)`          | Enum `TipoAceptacion`: `declaracion_ley`, `formato_convocatoria`, `consentimiento_datos`       |
| `texto_legal_id`            | `BIGINT UNSIGNED` nulo | FK → `textos_legales`                                                                          |
| `documento_convocatoria_id` | `BIGINT UNSIGNED` nulo | FK → `documentos_convocatoria` (formato verificado de la 004)                                  |
| `sha256_contenido`          | `CHAR(64)`             | Huella de lo aceptado (texto rellenado o PDF del formato)                                      |
| `referencia_id`             | `BIGINT UNSIGNED`      | Columna generada y guardada, `COALESCE(texto_legal_id, documento_convocatoria_id)`, `NOT NULL` |
| `aceptada_en`               | `DATETIME(6)`          | Igual a `enviada_en` de la versión (R-89)                                                      |
| `ip`                        | `VARCHAR(45)`          |                                                                                                |

- `CHECK (tipo = 'formato_convocatoria') = (documento_convocatoria_id IS NOT NULL)` y `CHECK (tipo = 'formato_convocatoria') = (texto_legal_id IS NULL)`.
- **UNIQUE** (`version_postulacion_id`, `tipo`, `referencia_id`): sin columnas nulas, porque MySQL no considera duplicadas las filas con `NULL`.
- Sin `created_at` ni `updated_at`; inmutable (el modelo lanza una excepción en `updating` y `deleting`).

## Enums nuevos

`EstadoPostulacion`, `EstadoSustento`, `TipoBonificacion`, `TipoAceptacion`, `ClaveTextoLegal` (en `app/Enums`, con `label()` en español como los de la 004).

## Contenido de una versión (`versiones_postulacion.contenido`, R-86)

```json
{
  "esquema": 1,
  "postulacion": { "codigo": "7K3PQ9XD2M" },
  "municipalidad": { "razon_social": "…" },
  "convocatoria": { "id": 41, "codigo": "CAS N.° 004-2026-MDS/CS" },
  "puesto": { "id": 88, "cargo": "Asistente administrativo" },
  "identidad": { "dni": "45678912", "nombres": "…", "fecha_nacimiento": "1994-03-02" },
  "requisitos": [
    { "id": 301, "grupo": "formacion", "texto": "…", "declaracion": "…",
      "formaciones": [ { "nivel": "…", "institucion": "…", "carrera": "…", "obtenida_en": "2018-12-20" } ],
      "experiencias": [],
      "sustentos": [ { "id": 9001, "nombre": "titulo.pdf", "tamano": 734003, "sha256": "…" } ] }
  ],
  "bonificaciones": [ { "tipo": "ffaa", "sustentos": [ … ] } ],
  "aceptaciones": [ { "tipo": "declaracion_ley", "clave": "dj_nepotismo", "version": "2026-12", "sha256": "…" } ]
}
```

Solo enteros y cadenas. `HuellaDeExpediente` serializa con claves ordenadas y listas en orden fijo (requisitos por `orden`, sustentos por `id`, aceptaciones por tipo y referencia).

## Relación con lo existente

- **Convocatoria** (004): `hasMany` `Postulacion`. La decisión de plazo lee `estado`, `postulacion_inicio_en` y `postulacion_cierre_en` en la sentencia de R-84; las bonificaciones ofrecidas salen de `bonificacion_discapacidad` y `bonificacion_ffaa`.
- **Puesto** y **Requisito** (004): la ficha se arma con los requisitos del puesto por `orden`; la 006 evaluará por (`version_postulacion_id`, `requisito_id`).
- **DocumentoConvocatoria** (004): los formatos `formato_declaracion` verificados y no reemplazados son los que se aceptan. El job `VerificarDocumento` pasa a usar `InspectorDePdf` sin cambiar su comportamiento.
- **ComiteMiembro** (004): da acceso a la selección a sus miembros vigentes (`reemplazado_en IS NULL`).
- **Postulante**, **FormacionAcademica**, **ExperienciaLaboral** (001): se leen al armar la ficha y se copian en `contenido` al enviar; la postulación nunca las modifica.
- **Municipalidad** (001): `estado = 'activa'` en la sentencia del envío; `almacenamiento_usado_bytes` deja de leerse (R-92).
- **Auditoria** (001): nuevas acciones `postulacion.enviada`, `postulacion.corregida` (con número anterior y nuevo y, si cambió, puesto anterior y nuevo), `postulacion.retirada`, `postulacion.reenviada`, `postulacion.rechazada_por_plazo`, `expediente.abierto`, `sustento.abierto`, `postulaciones.exportadas`, `sustento.verificado`, `sustento.rechazado`. El sujeto es la postulación y el detalle lleva su código, nunca DNI, nombres ni contenido (FR-035).
