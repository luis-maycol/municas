# Modelo de datos: Planes con precio, cambio de plan y landing comercial

Se mantienen las convenciones de la 001: nombres en español sin tildes, `#[Table('...')]` en cada modelo y el mismo nombre en su migración (Regla 10), fechas en UTC, FK con `restrictOnDelete` y `BelongsToTenant` (que falla cerrado) donde se indica. Montos en céntimos enteros con IGV incluido (research R-21).

## Diagrama de relaciones

```text
planes 1───N municipalidades (plan_id, periodo, precio_pactado_centimos)
planes 1───N solicitudes_cambio_plan (plan_actual_id, plan_solicitado_id)
municipalidades 1───N solicitudes_cambio_plan (tenant_id)
users 1───N solicitudes_cambio_plan (solicitada_por, resuelta_por, retirada_por)
users 1───N solicitudes_demo (atendida_por)       solicitudes_demo: sin tenant
auditorias (de la 001): planes, municipalidades, cambios de plan y demos
```

## Enums nuevos (`app/Enums`)

| Enum                        | Valores                                          | Métodos                                                                     |
| --------------------------- | ------------------------------------------------ | --------------------------------------------------------------------------- |
| `PeriodoContratado`         | `mensual`, `trimestral`, `anual`                 | `meses()` 1/3/12, `factorAnual()` 12/4/1, `columnaDePrecio()`, `etiqueta()` |
| `EstadoSolicitudCambioPlan` | `pendiente`, `aprobada`, `rechazada`, `retirada` | `etiqueta()`                                                                |
| `EstadoSolicitudDemo`       | `pendiente`, `atendida`, `descartada`            | `etiqueta()`                                                                |

## `planes` — modelo `Plan` (global, se amplía)

Columnas nuevas sobre las de la 001 (`nombre` único, `max_convocatorias_activas`, `max_usuarios`, `max_almacenamiento_mb`):

| Columna                    | Tipo              | Reglas                                                                                     |
| -------------------------- | ----------------- | ------------------------------------------------------------------------------------------ |
| descripcion                | varchar(120)      | obligatoria («para quién es»)                                                              |
| precio_mensual_centimos    | unsigned int      | > 0 (`CHECK`); entrada en soles con a lo sumo 2 decimales (FR-003)                         |
| precio_trimestral_centimos | unsigned int      | > 0 (`CHECK`)                                                                              |
| precio_anual_centimos      | unsigned int      | > 0 (`CHECK`)                                                                              |
| visible                    | boolean           | default `true`; solo los visibles aparecen en la landing y en «Mi plan»                    |
| recomendado                | boolean           | default `false`; **CHECK** `recomendado = 0 OR visible = 1`                                |
| recomendado_unico          | tinyint null      | **generada** `IF(recomendado, 1, NULL)` con **UNIQUE**: a lo sumo un recomendado (FR-001a) |
| orden                      | smallint unsigned | orden de aparición; empate ⇒ `id`                                                          |
| version                    | unsigned int      | default 1; bloqueo optimista (FR-008, R-22)                                                |

`#[Fillable]` incluye los campos editables, no `version` ni `recomendado_unico`. Índice `(visible, orden)`.

**Eliminación**: solo sin municipalidades ni solicitudes que lo refieran (Policy + FK `restrictOnDelete`, FR-004). Ocultar nunca cambia municipalidades.

**Carga inicial** (`PlanSeeder`, FR-006): Básico (29 000 / 83 000 / 290 000; «Distritales con pocas convocatorias al año.»; orden 1), Estándar (59 000 / 168 000 / 590 000; «Distritales con varias áreas que convocan.»; orden 2; recomendado), Provincial (119 000 / 339 000 / 1 190 000; «Provinciales y distritales grandes.»; orden 3). Límites de la 001 sin cambios.

## `municipalidades` — modelo `Municipalidad` (se amplía)

| Columna                 | Tipo                                 | Reglas                                                                                     |
| ----------------------- | ------------------------------------ | ------------------------------------------------------------------------------------------ |
| periodo                 | enum(`mensual`,`trimestral`,`anual`) | obligatorio; existentes ⇒ `anual` (Assumptions)                                            |
| precio_pactado_centimos | unsigned int                         | > 0; copia del precio vigente al asignar o aprobar; no cambia al editar el precio de lista |

Solo `AsignarPlan` escribe `plan_id`, `periodo` y `precio_pactado_centimos` (salen de `#[Fillable]` del formulario de edición; research R-23). La aprobación de un cambio usa una sentencia condicional `WHERE estado = 'activa'` (R-25).

## `solicitudes_cambio_plan` — modelo `SolicitudCambioPlan` (`BelongsToTenant`)

| Columna                  | Tipo                                                | Reglas                                                                           |
| ------------------------ | --------------------------------------------------- | -------------------------------------------------------------------------------- |
| id                       | bigint PK                                           |                                                                                  |
| tenant_id                | FK municipalidades                                  | requerido; lo asigna el trait                                                    |
| solicitada_por           | FK users                                            | RRHH que envía                                                                   |
| plan_actual_id           | FK planes                                           | copia al enviar                                                                  |
| periodo_actual           | enum periodo                                        | copia al enviar                                                                  |
| precio_actual_centimos   | unsigned int                                        | copia del precio pactado al enviar                                               |
| plan_solicitado_id       | FK planes                                           | visible al enviar                                                                |
| periodo_solicitado       | enum periodo                                        | (plan, periodo) solicitados ≠ actuales                                           |
| comentario               | varchar(1000)                                       | obligatorio, texto plano                                                         |
| estado                   | enum(`pendiente`,`aprobada`,`rechazada`,`retirada`) | default `pendiente`                                                              |
| pendiente_por_tenant     | bigint null                                         | **generada** `IF(estado = 'pendiente', tenant_id, NULL)` con **UNIQUE** (FR-025) |
| enviada_en               | datetime(6)                                         | hora de la BD                                                                    |
| resuelta_por             | FK users null                                       | Súper Admin                                                                      |
| resuelta_en              | datetime(6) null                                    | hora de la BD                                                                    |
| observacion              | varchar(1000) null                                  | obligatoria al rechazar; nula al aprobar                                         |
| precio_aplicado_centimos | unsigned int null                                   | precio vigente aplicado al aprobar                                               |
| retirada_por             | FK users null                                       | RRHH que la retira                                                               |
| retirada_en              | datetime(6) null                                    |                                                                                  |
| timestamps               |                                                     |                                                                                  |

**CHECK**: `(estado = 'rechazada' AND observacion IS NOT NULL) OR estado <> 'rechazada'`; `(estado = 'aprobada') = (precio_aplicado_centimos IS NOT NULL)`. Índice `(estado, enviada_en)` para la lista del Súper Admin.

**Transiciones** (todas con sentencia condicional `WHERE estado = 'pendiente'`, R-25):

```text
pendiente ──retirar (RRHH de la misma municipalidad)──▶ retirada
pendiente ──aprobar (Súper Admin; municipalidad activa)──▶ aprobada  ⇒ AsignarPlan + correo
pendiente ──rechazar (Súper Admin; con observación)──▶ rechazada     ⇒ correo
```

Las resueltas y retiradas no cambian más. Una municipalidad suspendida o de baja conserva la pendiente, que solo puede rechazarse.

## `solicitudes_demo` — modelo `SolicitudDemo` (plataforma, **sin** `tenant_id`)

| Columna                 | Tipo                                      | Reglas                                                         |
| ----------------------- | ----------------------------------------- | -------------------------------------------------------------- |
| id                      | bigint PK                                 |                                                                |
| nombre                  | varchar(150) null                         | obligatorio al crear; nulo solo anonimizada                    |
| cargo                   | varchar(100) null                         | ídem                                                           |
| municipalidad_declarada | varchar(200)                              | texto libre; se conserva al anonimizar                         |
| correo                  | varchar(255) null                         | minúsculas; puede repetirse (edge case); nulo solo anonimizada |
| celular                 | char(9) null                              | opcional; `^9\d{8}$`                                           |
| mensaje                 | varchar(2000) null                        | obligatorio al crear; texto plano                              |
| politica_aceptada_en    | datetime(6)                               | UTC                                                            |
| politica_version        | varchar(20)                               | `config('municas.politica_privacidad_version')`                |
| recibida_en             | datetime(6)                               | hora de la BD; base del plazo de conservación                  |
| estado                  | enum(`pendiente`,`atendida`,`descartada`) | default `pendiente`                                            |
| atendida_por            | FK users null                             | Súper Admin que atiende o descarta                             |
| atendida_en             | datetime(6) null                          |                                                                |
| nota                    | varchar(1000) null                        | nota de atención; se conserva al anonimizar                    |
| anonimizada_en          | datetime(6) null                          | vacía mientras conserva los datos de contacto                  |
| timestamps              |                                           |                                                                |

**CHECK**: `(nombre IS NOT NULL AND cargo IS NOT NULL AND correo IS NOT NULL AND mensaje IS NOT NULL) OR anonimizada_en IS NOT NULL`. Índices `(estado, recibida_en)` y `(anonimizada_en, recibida_en)` para la tarea diaria.

**Transiciones**:

```text
pendiente ──atender (nota opcional)──▶ atendida
pendiente ──descartar (spam; confirma)──▶ descartada  + anonimiza en la misma transacción
cualquiera ──anonimizar (manual o tarea a los 12 meses)──▶ mismo estado con anonimizada_en
```

Anonimizar vacía `nombre`, `cargo`, `correo`, `celular` y `mensaje`; conserva `municipalidad_declarada`, fechas, estado y `nota`. Es irreversible e idempotente.

## `auditorias` (de la 001) — acciones nuevas

| Acción                                                                     | `tenant_id`            | `detalle` (sin datos personales ni texto libre)                           |
| -------------------------------------------------------------------------- | ---------------------- | ------------------------------------------------------------------------- |
| `plan.creado` / `plan.actualizado`                                         | nulo                   | campos nuevos incluidos; `antes`/`despues` solo de los campos modificados |
| `plan.eliminado`                                                           | nulo                   | `nombre`                                                                  |
| `municipalidad.plan_cambiado`                                              | el de la municipalidad | `origen` (alta, edicion, solicitud), plan, periodo y precio antes/después |
| `cambio_plan.solicitado`                                                   | el de la municipalidad | `solicitud_id`, plan y periodo actuales y solicitados                     |
| `cambio_plan.retirado`                                                     | el de la municipalidad | `solicitud_id`                                                            |
| `cambio_plan.aprobado`                                                     | el de la municipalidad | `solicitud_id`, plan y periodo antes/después, `precio_aplicado_centimos`  |
| `cambio_plan.rechazado`                                                    | el de la municipalidad | `solicitud_id`                                                            |
| `demo.recibida` / `demo.atendida` / `demo.descartada` / `demo.anonimizada` | nulo                   | `solicitud_id`                                                            |
| `demo.anonimizacion_programada`                                            | nulo                   | `cantidad`, `ids`                                                         |

Una prueba recorre las auditorías generadas en los escenarios de la feature y comprueba que ninguna contiene nombre, correo, celular, comentario, observación, nota ni mensaje (SC-008).

## Aislamiento (Principio I) — pruebas obligatorias

- `SolicitudCambioPlan` se añade al dataset `modelos_con_tenant`: hereda las seis comprobaciones de la 001 (listado, `show/update/delete` cruzados ⇒ 404 idéntico, consulta y creación sin contexto fallan cerrado, `sinAislamiento()` acotado, `tenant_id` del request ignorado).
- La notificación `CambioPlanResuelto` lleva `tenantId` explícito y pasa la prueba de arquitectura de colas (`ShouldQueue`, `ShouldDispatchAfterCommit`, `ConTenant`).
- `Plan` y `SolicitudDemo` son globales: RRHH, evaluadores y postulantes reciben 403 (rol insuficiente, `rol:super_admin`, como en la 001) en `/admin/planes` y `/admin/demos`; el 404 queda para el acceso cruzado entre municipalidades y los recursos ajenos; RRHH solo ve planes visibles y el de su municipalidad en «Mi plan» (R-25).
- La lista cerrada de `sinAislamiento()` **solo suma** `App\Actions\Demos\RegistrarSolicitudDemo`, que envuelve únicamente la auditoría de `demo.recibida` (R-32); el comando de anonimización ya está cubierto por `Console/Commands/*` y `SolicitudDemo` no tiene tenant.
- La lista de SQL crudo **no cambia**: las columnas generadas y los `CHECK` viven en migraciones; las sentencias condicionales usan el constructor de Eloquent.
