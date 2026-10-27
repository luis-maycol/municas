# Modelo de datos: Core multitenant y acceso

Convenciones: nombres en español sin tildes; cada modelo declara `#[Table('...')]` y su migración usa el mismo nombre (Regla 10); fechas en UTC; claves foráneas con `restrictOnDelete`; `BelongsToTenant` donde se indica (su Global Scope **falla cerrado**: sin municipalidad actual ni `sinAislamiento()` declarado lanza `ContextoDeTenantNoDefinidoException`; ver research R-03).

## Diagrama de relaciones

```text
planes 1───N municipalidades 1───N users (personal, tenant_id)
                    │ 1───N invitaciones
                    │ 1───N auditorias (tenant_id nullable)
users 1───0..1 postulantes 1───N formaciones_academicas
                           1───N experiencias_laborales
                           1───N solicitudes_correccion_identidad
users 1───N cambios_correo
postulantes 1───N solicitudes_eliminacion_cuenta
```

## Enums (PHP, `app/Enums`)

| Enum                  | Valores                                                                           |
| --------------------- | --------------------------------------------------------------------------------- |
| `Rol`                 | `super_admin`, `rrhh`, `evaluador`, `postulante`                                  |
| `EstadoMunicipalidad` | `activa`, `suspendida`, `de_baja`                                                 |
| `TipoMunicipalidad`   | `provincial`, `distrital`                                                         |
| `EstadoInvitacion`    | `pendiente`, `usada`, `reemplazada` (el estado _vencida_ se deriva de `vence_en`) |
| `EstadoSolicitud`     | `pendiente`, `aprobada`, `rechazada` (también para solicitudes de eliminación)    |
| `NivelFormacion`      | `secundaria`, `tecnico`, `universitario`, `maestria`, `doctorado`, `otro`         |

## `planes` — modelo `Plan` (global, sin tenant)

| Columna                   | Tipo         | Reglas |
| ------------------------- | ------------ | ------ |
| id                        | bigint PK    |        |
| nombre                    | varchar(60)  | único  |
| max_convocatorias_activas | unsigned int | ≥ 1    |
| max_usuarios              | unsigned int | ≥ 1    |
| max_almacenamiento_mb     | unsigned int | ≥ 1    |
| timestamps                |              |        |

Solo el Súper Admin crea/edita planes (FR-005, Assumptions).

## `municipalidades` — modelo `Municipalidad` (el tenant; sin `BelongsToTenant`)

| Columna                         | Tipo                                  | Reglas                                                                                                                                                                   |
| ------------------------------- | ------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| id                              | bigint PK                             |                                                                                                                                                                          |
| razon_social                    | varchar(200)                          | requerido                                                                                                                                                                |
| ruc                             | char(11)                              | **UNIQUE**; 11 dígitos, empieza con `20`, dígito verificador módulo 11 (regla `Ruc`)                                                                                     |
| ubigeo                          | char(6)                               | 6 dígitos (regla `Ubigeo`)                                                                                                                                               |
| tipo                            | enum(`provincial`,`distrital`)        |                                                                                                                                                                          |
| slug                            | varchar(40)                           | **UNIQUE**; `[a-z0-9-]{3,40}`, minúsculas, no reservado (FR-002a); inmutable: solo `CorregirIdentificadorCorto` del Súper Admin y sin convocatorias publicadas (FR-002c) |
| logo_ruta                       | varchar(255) null                     | PNG/JPG/WebP ≤ 1 MB, sin SVG (FR-001a); ver research R-07                                                                                                                |
| estado                          | enum(`activa`,`suspendida`,`de_baja`) | default `activa`                                                                                                                                                         |
| plan_id                         | FK planes                             | restrictOnDelete                                                                                                                                                         |
| almacenamiento_usado_bytes      | unsigned bigint                       | default 0 (lo actualizará la feature de expedientes)                                                                                                                     |
| suspendida_en / dada_de_baja_en | timestamp null                        | UTC                                                                                                                                                                      |
| timestamps                      |                                       |                                                                                                                                                                          |

**Transiciones**: `activa → suspendida → activa`; `activa|suspendida → de_baja` (definitiva). `de_baja` no vuelve. Cada transición se audita (FR-018).

## `users` — modelo `User` (existente, se amplía; `BelongsToTenant`, fail-closed)

Columnas nuevas sobre la tabla actual (`name`, `email` único, `password`, columnas de 2FA, `email_verified_at`):

| Columna                 | Tipo                                                | Reglas                                                                                                                                                  |
| ----------------------- | --------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| rol                     | enum(`super_admin`,`rrhh`,`evaluador`,`postulante`) | default `postulante`                                                                                                                                    |
| tenant_id               | FK municipalidades null                             | `restrictOnDelete`; **CHECK**: `(rol IN ('super_admin','postulante') AND tenant_id IS NULL) OR (rol IN ('rrhh','evaluador') AND tenant_id IS NOT NULL)` |
| desactivado_en          | timestamp null                                      | no nulo ⇒ sin acceso desde la siguiente petición (FR-009)                                                                                               |
| sesiones_invalidadas_en | timestamp null                                      | lo fija el restablecimiento del doble factor; toda sesión iniciada antes se cierra en su siguiente petición (FR-014b; research R-05)                    |
| anonimizado_en          | timestamp null                                      | lo fija la aprobación de una eliminación de cuenta (FR-019, research R-18); no nulo ⇒ la cuenta no puede iniciar sesión                                 |

Cambio sobre una columna existente: `email` pasa a ser **nulable** (sigue `UNIQUE`; MySQL admite varios `NULL`) para que la anonimización libere el correo. **CHECK**: `email IS NOT NULL OR anonimizado_en IS NOT NULL` (solo una cuenta anonimizada puede quedar sin correo). Al anonimizar, `name` se reemplaza por el texto fijo «Cuenta anonimizada».

Índices: `(tenant_id, rol)`, `(tenant_id, desactivado_en)`. Las consultas a `users` fuera de una ruta de tenant (login, sesión, desafío de doble factor, registro público, rutas `/postulante/*`, Súper Admin, comandos) ocurren dentro de `sinAislamiento()` desde los llamadores permitidos (research R-03). `tenant_id` y `rol` **no** están en `#[Fillable]`; se asignan solo desde las acciones. El `email` único global implementa FR-011a.

## `invitaciones` — modelo `Invitacion` (`BelongsToTenant`)

| Columna      | Tipo                                    | Reglas                                                                                                             |
| ------------ | --------------------------------------- | ------------------------------------------------------------------------------------------------------------------ |
| id           | bigint PK                               |                                                                                                                    |
| tenant_id    | FK municipalidades                      | requerido                                                                                                          |
| email        | varchar(255)                            | correo invitado, fijo                                                                                              |
| nombre       | varchar(150)                            | nombre del invitado                                                                                                |
| rol          | enum(`rrhh`,`evaluador`)                |                                                                                                                    |
| token_hash   | char(64)                                | **UNIQUE**; SHA-256                                                                                                |
| estado       | enum(`pendiente`,`usada`,`reemplazada`) |                                                                                                                    |
| vence_en     | datetime(6)                             | emisión + 7 días                                                                                                   |
| usada_en     | datetime(6) null                        |                                                                                                                    |
| invitado_por | FK users null                           | `null` solo para la emitida al registrar la municipalidad por Súper Admin (se guarda `invitado_por` = Súper Admin) |
| timestamps   |                                         |                                                                                                                    |

Índice `(tenant_id, email, estado)`. Una sola `pendiente` por `(tenant_id, email)` (se garantiza al reemplazar en transacción) y ningún correo con invitación `pendiente` vigente en dos municipalidades (validación al emitir; research R-04). Transición: `pendiente → usada` (consumo atómico, R-04) o `pendiente → reemplazada`.

## `postulantes` — modelo `Postulante` (global, **sin** `tenant_id`)

| Columna              | Tipo              | Reglas                                                                                    |
| -------------------- | ----------------- | ----------------------------------------------------------------------------------------- |
| id                   | bigint PK         |                                                                                           |
| user_id              | FK users          | **UNIQUE**, restrictOnDelete                                                              |
| dni                  | char(8) null      | **UNIQUE**; 8 dígitos; inmutable desde el perfil (FR-010a); nulo solo si está anonimizado |
| nombres              | varchar(150) null | inmutable desde el perfil; nulo solo si está anonimizado                                  |
| fecha_nacimiento     | date              | inmutable desde el perfil; edad 18–100                                                    |
| celular              | char(9) null      | modificable; empieza con 9; nulo solo si está anonimizado                                 |
| politica_aceptada_en | datetime(6)       | UTC; requerido: sin aceptación no se crea la cuenta (FR-010f)                             |
| politica_version     | varchar(20)       | versión de la política aceptada (FR-010f)                                                 |
| anonimizado_en       | datetime(6) null  | lo fija la aprobación de la eliminación de cuenta (FR-019)                                |
| timestamps           |                   |                                                                                           |

**CHECK**: `(dni IS NOT NULL AND nombres IS NOT NULL AND celular IS NOT NULL) OR anonimizado_en IS NOT NULL`. La nulabilidad existe solo para la anonimización; el registro y el perfil siguen exigiendo los tres datos. Como `UNIQUE` admite varios `NULL`, el DNI de una cuenta anonimizada queda libre para un registro nuevo.

Normalización antes de validar (FR-010): `email` en minúsculas y sin espacios; `nombres` sin espacios sobrantes.

Relación: `User::postulante()`; `Postulante::user()`. `email` y su verificación viven en `users` (FR-012 usa `email_verified_at`).

## `formaciones_academicas` — `FormacionAcademica` (del postulante)

`id`, `postulante_id` FK, `nivel` (enum: secundaria, tecnico, universitario, maestria, doctorado, otro; requerido), `institucion` varchar(200) requerido, `carrera` varchar(200) requerido (carrera o grado), `fecha_obtencion` date requerido, `timestamps`. Solo el dueño la ve, edita y elimina (FR-013). Tope de 20 por postulante, verificado en la acción dentro de una transacción.

## `experiencias_laborales` — `ExperienciaLaboral` (del postulante)

`id`, `postulante_id` FK, `entidad` varchar(200) requerido, `cargo` varchar(200) requerido, `funciones` text null, `fecha_inicio` date requerido, `fecha_fin` date null, `actual` bool (marca «actual»), `es_sector_publico` bool, `timestamps`. CHECK: `(actual = 1 AND fecha_fin IS NULL) OR (actual = 0 AND fecha_fin IS NOT NULL AND fecha_fin >= fecha_inicio)`. Solo el dueño la ve, edita y elimina. Tope de 30 por postulante, verificado en la acción dentro de una transacción (FR-013).

## `cambios_correo` — modelo `CambioCorreo` (del usuario)

`id`, `user_id` FK, `email_nuevo` varchar(255), `token_hash` char(64) UNIQUE, `vence_en` datetime(6), `confirmado_en` datetime(6) null, `timestamps`. El nuevo correo no puede existir en `users.email` ni en otro cambio vigente. Al confirmar: `users.email = email_nuevo`, `email_verified_at = ahora BD`, aviso al correo anterior (FR-010b).

## `solicitudes_correccion_identidad` — `SolicitudCorreccionIdentidad`

`id`, `postulante_id` FK, `campo` enum(`dni`,`nombres`,`fecha_nacimiento`), `valor_actual` varchar(150) null, `valor_solicitado` varchar(150) null, `motivo` text null, `estado` (`EstadoSolicitud`), `revisada_por` FK users null, `revisada_en` datetime(6) null, `observacion` text null, `notificada_en` datetime(6) null, `revision_vence_en` datetime(6) (5 días hábiles desde la solicitud: lunes a viernes, sin feriados, por validar con RRHH), `datos_suprimidos_en` datetime(6) null, `timestamps`. **CHECK**: `(valor_actual IS NOT NULL AND valor_solicitado IS NOT NULL AND motivo IS NOT NULL) OR datos_suprimidos_en IS NOT NULL`. Sin adjuntos en esta feature; `motivo` y `valor_solicitado` son obligatorios al crear la solicitud (la nulabilidad existe solo para la anonimización: al aprobarse la eliminación de la cuenta se vacían `valor_actual`, `valor_solicitado` y `motivo` y se fija `datos_suprimidos_en`, research R-18). Se rechaza si el puerto `PostulacionesAbiertasDelPostulante` indica postulación abierta (FR-010c). El Súper Admin valida con el postulante por correo; el resultado se audita y se notifica (`notificada_en`) (FR-010a).

## `solicitudes_eliminacion_cuenta` — `SolicitudEliminacionCuenta` (FR-019)

`id`, `postulante_id` FK, `motivo` text null, `estado` (`EstadoSolicitud`), `revisada_por` FK users null, `revisada_en` datetime(6) null, `observacion` text null, `timestamps`. Una sola `pendiente` por postulante. Al aprobar, la cuenta se **anonimiza** en una transacción (research R-18): se vacían `postulantes.dni`, `nombres` y `celular` y `users.email` (el DNI y el correo quedan libres para un registro futuro), se fija `anonimizado_en` en `users` y `postulantes`, se invalida el acceso (contraseña aleatoria, 2FA limpio, `remember_token` rotado, `sesiones_invalidadas_en`), se borran sus `formaciones_academicas`, `experiencias_laborales` y `cambios_correo`, y en sus `solicitudes_correccion_identidad` se vacían `valor_actual`, `valor_solicitado` y `motivo` (con `datos_suprimidos_en`). Se conservan `auditorias` (su `detalle` nunca tiene el DNI completo), las filas de las solicitudes (`solicitudes_correccion_identidad`, `solicitudes_eliminacion_cuenta`) y el historial de postulaciones enviadas. No se borran filas referenciadas ni se usa `nullOnDelete`. No se fijan plazos: los plazos de retención de lo conservado y el alcance de la supresión se validan con asesoría legal.

## `auditorias` — modelo `Auditoria` (`BelongsToTenant`, solo inserción)

| Columna                 | Tipo                 | Notas                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| ----------------------- | -------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| id                      | bigint PK            |                                                                                                                                                                                                                                                                                                                                                                                                                                             |
| tenant_id               | FK null              | municipalidad afectada, también si actúa el Súper Admin; null solo en acciones de plataforma puras (planes: `plan.creado`, `plan.actualizado`; cuentas de Súper Admin; solicitudes de postulantes)                                                                                                                                                                                                                                          |
| actor_id                | FK users null        | quién (FR-018)                                                                                                                                                                                                                                                                                                                                                                                                                              |
| accion                  | varchar(60)          | p. ej. `municipalidad.registrada`, `municipalidad.suspendida`, `municipalidad.dada_de_baja`, `invitacion.emitida`, `invitacion.usada`, `usuario.desactivado`, `usuario.rol_cambiado`, `doble_factor.restablecido`, `identidad.corregida`, `identidad.validacion_enviada`, `municipalidad.slug_corregido`, `cuenta.eliminacion_solicitada`, `cuenta.eliminacion_aprobada`, `cuenta.eliminacion_rechazada`, `plan.creado`, `plan.actualizado` |
| sujeto_tipo / sujeto_id | varchar(60) / bigint |                                                                                                                                                                                                                                                                                                                                                                                                                                             |
| detalle                 | json null            | antes/después sin secretos; nunca el DNI completo: `Auditor` lo guarda enmascarado (`****5678`). `identidad.corregida` no guarda valores, solo `campo`, `solicitud_id` y `resultado`, para que la anonimización de la cuenta no deje datos del postulante en la auditoría (FR-019)                                                                                                                                                          |
| creado_en               | datetime(6)          | `CURRENT_TIMESTAMP(6)`                                                                                                                                                                                                                                                                                                                                                                                                                      |

Sin `updated_at`, sin rutas de edición o borrado. Cada registro responde quién (`actor_id`), qué (`accion`), sobre qué (`sujeto_*`), cuándo (`creado_en`, UTC) y municipalidad (`tenant_id`) (FR-018). Asignación de `tenant_id` en `Auditor`: con municipalidad actual, la suya; en contexto global, el `tenantId` explícito de la acción o el que se deriva del sujeto (`Municipalidad` ⇒ su `id`; modelo con `tenant_id` ⇒ ese valor); `null` solo en acciones de plataforma puras. Consulta: RRHH ve las filas de su `tenant_id` (incluidas las acciones del Súper Admin sobre su municipalidad); el Súper Admin ve las de `tenant_id IS NULL` y las que realizó un Súper Admin sobre cualquier municipalidad; el DNI de `detalle` ya se guarda enmascarado (`****5678`), así que ninguna consulta lo muestra completo (FR-016). Plazo de conservación: por validar con asesoría legal.

## Aislamiento (Principio I) — pruebas obligatorias

Modelos con `BelongsToTenant`: `User` (personal), `Invitacion`, `Auditoria`. Para cada uno, el dataset de aislamiento (`dataset('modelos_con_tenant')`, que debe listar todo modelo que use el trait) comprueba:

1. El listado de A no contiene filas de B.
2. `show/update/delete` de un ID de B desde A responde 404 idéntico al de un ID inexistente.
3. **Una consulta sin contexto falla cerrado**: con `MunicipalidadActual` vacía y sin `sinAislamiento()`, `Modelo::query()->get()` (y `count()`, `find()`, `exists()`) lanza `ContextoDeTenantNoDefinidoException` aunque existan filas de varias municipalidades; no devuelve ninguna.
4. **Crear sin contexto falla**: `Modelo::create([...])` sin municipalidad actual ni contexto global lanza la misma excepción y no inserta nada.
5. **`sinAislamiento()` está acotado**: dentro del _closure_ la consulta ve todas las municipalidades; al terminar (o al lanzar una excepción dentro) el contexto se restaura y la siguiente consulta vuelve a fallar.
6. El `tenant_id` enviado en el request se ignora.

Prueba de arquitectura (`tests/Arch/AislamientoTest.php`):

- Todo modelo con columna `tenant_id` usa `BelongsToTenant` y viceversa (`Municipalidad` es la excepción: es el tenant).
- `sinAislamiento(` solo aparece en `app/` dentro de la lista cerrada: `Auth/ProveedorDeUsuarios`, `Http/Middleware/ContextoGlobalDeSuperAdmin`, `Http/Middleware/ContextoGlobal` (registro, desafío 2FA y `/postulante/*`), `Console/Commands/*`, `Actions/Invitaciones/AceptarInvitacion`, el controlador de la pantalla de invitación, `Jobs/Concerns/ConTenant` (notificaciones y jobs con `tenantId` nulo y contexto global declarado) y la definición en `Services/MunicipalidadActual`. El test escanea los archivos de `app/` y falla indicando la ruta del infractor.
- `DB::table(`, `DB::select`, `DB::statement(`, `DB::raw(`, `whereRaw(` y `CURRENT_TIMESTAMP` solo aparecen en `app/` dentro de `Services/RelojDeBaseDeDatos` y `Actions/Invitaciones/AceptarInvitacion` (la regla se limita a `app/`: las migraciones y las pruebas pueden usar `CURRENT_TIMESTAMP`).
- `withoutGlobalScope(` y `withoutGlobalScopes(` no aparecen en `app/` fuera de `Concerns/BelongsToTenant`.

`Municipalidad`, `Plan`, `Postulante` y sus hijos están fuera del trait por diseño (tenant, catálogo global, cuenta global) y tienen prueba de que RRHH no puede listarlos ni leer datos del postulante.
