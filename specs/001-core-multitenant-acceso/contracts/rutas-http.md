# Contrato HTTP (Inertia + Wayfinder)

El frontend solo usa funciones de Wayfinder (`@/actions/...`, `@/routes/...`); no hay URLs escritas a mano. Todas las respuestas de error de autorización cruzada son **404**. Mensajes al usuario en español vía `Inertia::flash('toast')`.

Middleware: `auth`, `verified`, `usuario.activo` (rechaza `desactivado_en`), `doble.factor` (personal y Súper Admin), `rol:{...}`, `municipalidad` (resuelve el tenant y devuelve 404 si el slug no existe o no coincide con el del usuario), `solo.lectura` (suspendida: bloquea métodos no seguros; de baja: bloquea todo al personal).

`usuario.activo`, `doble.factor` y `solo.lectura` están en el grupo `web` y se aplican a **toda** petición autenticada, incluidas `/dashboard` y `routes/settings.php`; sin usuario autenticado no hacen nada. `doble.factor` y `solo.lectura` eximen las mismas rutas, definidas una sola vez en `config('municas.rutas_exentas')`: login, logout, la configuración de 2FA (pantalla de seguridad, confirmación de contraseña, `/user/two-factor-*`), el desafío de 2FA y la verificación de correo. `solo.lectura` usa la municipalidad del usuario de personal (`tenant_id`).

## Súper Admin — prefijo `/admin` (`verified`, `rol:super_admin`, `contexto.global`; `doble.factor` viene del grupo `web`)

| Método         | Ruta                                                                                                                | Acción (controlador)                                                                                                                                                                                                             | FR             |
| -------------- | ------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------- |
| GET            | `/admin/municipalidades`                                                                                            | listado con estado y plan                                                                                                                                                                                                        | FR-001, 003    |
| GET            | `/admin/municipalidades/create`                                                                                     | formulario de alta                                                                                                                                                                                                               | FR-001         |
| POST           | `/admin/municipalidades`                                                                                            | `RegistrarMunicipalidad` (+ invitación al primer RRHH). Campos: `razon_social`, `ruc`, `ubigeo`, `tipo`, `slug`, `logo` (archivo), `plan_id`, `admin_nombre`, `admin_email`                                                      | FR-001/002/006 |
| GET            | `/admin/municipalidades/{municipalidad}`                                                                            | detalle + métricas de uso                                                                                                                                                                                                        | FR-016         |
| PATCH          | `/admin/municipalidades/{municipalidad}`                                                                            | editar datos                                                                                                                                                                                                                     | FR-001         |
| POST           | `/admin/municipalidades/{municipalidad}/suspender`                                                                  | suspende                                                                                                                                                                                                                         | FR-003         |
| POST           | `/admin/municipalidades/{municipalidad}/reactivar`                                                                  | reactiva                                                                                                                                                                                                                         | FR-004b        |
| POST           | `/admin/municipalidades/{municipalidad}/baja`                                                                       | baja lógica                                                                                                                                                                                                                      | FR-003         |
| POST           | `/admin/municipalidades/{municipalidad}/invitaciones`                                                               | reemite invitación al administrador (reemplaza la anterior)                                                                                                                                                                      | edge case      |
| POST           | `/admin/usuarios/{user}/restablecer-doble-factor`                                                                   | solo a RRHH/otros Súper Admin                                                                                                                                                                                                    | FR-014a        |
| PATCH          | `/admin/municipalidades/{municipalidad}/identificador`                                                              | `CorregirIdentificadorCorto`; rechaza (422) si hay convocatorias publicadas. El `PATCH` de edición ignora `slug`                                                                                                                 | FR-002c        |
| GET/POST/PATCH | `/admin/planes[...]`                                                                                                | CRUD de planes                                                                                                                                                                                                                   | FR-005         |
| GET            | `/admin/metricas`                                                                                                   | cifras por municipalidad: datos de la entidad y conteos agregados; sin nombres ni datos de postulantes ni expedientes                                                                                                            | FR-016         |
| GET            | `/admin/auditoria`                                                                                                  | auditoría de acciones de plataforma (`tenant_id` nulo, p. ej. `plan.creado`, `plan.actualizado`) y de las realizadas por un Súper Admin sobre cualquier municipalidad; el DNI de `detalle` va enmascarado (`****5678`)           | FR-016, FR-018 |
| GET            | `/admin/correcciones` · PATCH `/admin/correcciones/{solicitud}` · POST `/admin/correcciones/{solicitud}/validacion` | revisar solicitudes de identidad; pedir validación al postulante por correo (`ValidacionCorreccionIdentidad`)                                                                                                                    | FR-010a        |
| GET            | `/admin/eliminaciones` · PATCH `/admin/eliminaciones/{solicitud}`                                                   | revisar solicitudes de eliminación de cuenta (ARCO); aprobar **anonimiza** la cuenta (`ResolverEliminacionCuenta`, research R-18). Esta pantalla y la de correcciones son las únicas del Súper Admin con DNI y nombres completos | FR-016, FR-019 |

No existe ninguna ruta bajo `/admin` que lea expedientes (SC-006).

## Personal — prefijo `/{municipalidad}/rrhh` (`municipalidad`, `rol:rrhh`; `solo.lectura` viene del grupo `web`)

| Método | Ruta                                                                 | Acción                                                                                                                                | FR          |
| ------ | -------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- | ----------- |
| GET    | `/{municipalidad}/rrhh/usuarios`                                     | listado solo de su tenant                                                                                                             | FR-008, 015 |
| POST   | `/{municipalidad}/rrhh/usuarios`                                     | `CrearUsuarioDeMunicipalidad` (invitación). Campos: `nombre`, `email`, `rol` ∈ {`rrhh`,`evaluador`}. Rechaza si excede `max_usuarios` | FR-005, 008 |
| PATCH  | `/{municipalidad}/rrhh/usuarios/{usuario}`                           | `AsignarRol` (rrhh ⇄ evaluador)                                                                                                       | FR-008, 009 |
| POST   | `/{municipalidad}/rrhh/usuarios/{usuario}/desactivar` · `/reactivar` | `DesactivarUsuario` / `ReactivarUsuario`                                                                                              | FR-009      |
| POST   | `/{municipalidad}/rrhh/usuarios/{usuario}/invitaciones`              | reemitir invitación pendiente                                                                                                         | FR-007      |
| POST   | `/{municipalidad}/rrhh/usuarios/{usuario}/restablecer-doble-factor`  | solo personal de su municipalidad, no a sí mismo                                                                                      | FR-014a     |
| GET    | `/{municipalidad}/rrhh/auditoria`                                    | auditoría de su municipalidad (solo lectura)                                                                                          | FR-018      |

**Excepciones de `solo.lectura` con la municipalidad suspendida (FR-004)**: las rutas de `config('municas.rutas_exentas')` (la misma lista de `doble.factor`): `/login`, `/logout`, las rutas de configuración y desafío de doble factor (pantalla de seguridad, confirmación de contraseña, `/user/two-factor-*`, `/two-factor-challenge`) y la verificación de correo; la lectura/descarga de documentos propios se añadirá a esa lista cuando exista su ruta (extensión futura); el resto de métodos no seguros devuelve 403. Con la municipalidad de baja el personal no entra; las convocatorias y resultados ya publicados siguen visibles en las rutas públicas con un aviso (FR-004c), rutas que crea la feature 002.

`{usuario}` se resuelve con el Global Scope: un ID de otra municipalidad devuelve 404. Para que el scope tenga contexto, `ResolverMunicipalidad`, `ContextoGlobalDeSuperAdmin` y `ContextoGlobal` tienen prioridad sobre `SubstituteBindings` (orden: `auth` → `rol` → contexto → bindings).

## Política de privacidad (pública)

| Método | Ruta                   | Acción                                                                                          | FR      |
| ------ | ---------------------- | ----------------------------------------------------------------------------------------------- | ------- |
| GET    | `/politica-privacidad` | texto provisional de la política y su versión (`config('municas.politica_privacidad_version')`) | FR-010f |

## Invitaciones (públicas, `guest`, `throttle:10,1`)

| Método | Ruta                    | Acción                                                                                                |
| ------ | ----------------------- | ----------------------------------------------------------------------------------------------------- |
| GET    | `/invitaciones/{token}` | muestra el formulario (nombre y correo fijos) o error “inválida, usada o vencida”                     |
| POST   | `/invitaciones/{token}` | `AceptarInvitacion`: define contraseña, crea/activa la cuenta, inicia sesión y lleva a configurar 2FA |

## Postulante (`rol:postulante`, `contexto.acotado`)

`contexto.acotado` (`ContextoGlobal`) ejecuta el grupo `/postulante/*` en un contexto global acotado (el postulante es una cuenta global; sus auditorías llevan `tenant_id` nulo). El mismo middleware cubre `POST /register` y el desafío de doble factor (`GET|POST /two-factor-challenge`), que no tienen municipalidad.

| Método   | Ruta                                                  | Acción                                                                                                                                                                                                                                                                   | FR                       |
| -------- | ----------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------ |
| POST     | `/register` (Fortify)                                 | `CreateNewUser`: `dni`, `nombres`, `fecha_nacimiento`, `email`, `celular`, `password` (mín. 12), `password_confirmation`, `acepta_politica` (obligatorio; se guardan fecha y versión) ⇒ siempre rol `postulante`; el correo y los nombres se normalizan antes de validar | FR-010, FR-010f, FR-014d |
| GET      | `/postulante/perfil`                                  | datos + formación + experiencia                                                                                                                                                                                                                                          | FR-013                   |
| PATCH    | `/postulante/perfil`                                  | solo `celular`                                                                                                                                                                                                                                                           | FR-010a                  |
| POST     | `/postulante/perfil/correo`                           | `SolicitarCambioCorreo`                                                                                                                                                                                                                                                  | FR-010b                  |
| GET      | `/postulante/perfil/correo/{token}`                   | `ConfirmarCambioCorreo`                                                                                                                                                                                                                                                  | FR-010b                  |
| POST     | `/postulante/perfil/correcciones`                     | `SolicitarCorreccionIdentidad`                                                                                                                                                                                                                                           | FR-010a/c                |
| POST     | `/postulante/perfil/eliminacion`                      | `SolicitarEliminacionCuenta`                                                                                                                                                                                                                                             | FR-019                   |
| Resource | `/postulante/formaciones`, `/postulante/experiencias` | CRUD propio (`index` en perfil)                                                                                                                                                                                                                                          | FR-013                   |

Rutas de verificación de correo (Fortify) y 2FA (`/user/two-factor-*`, `/two-factor-challenge`) se mantienen.

## Limitación de intentos y mensajes neutros (FR-014c, FR-010e)

| Ruta                                              | Límite                                                                                                              | Respuesta                                              |
| ------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------ |
| `POST /login` y `POST /two-factor-challenge`      | 5/min por `correo\|IP` (login) o `login.id\|IP` de la sesión (desafío 2FA); 10 fallos consecutivos ⇒ bloqueo 15 min | 429 con tiempo restante en español                     |
| `POST /email/verification-notification` (reenvío) | `throttle:6,60` (6 por hora); el enlace vale 60 min                                                                 | 429 con tiempo de espera (FR-012a)                     |
| `POST /register`                                  | mismo limitador (`correo\|IP`) antes de informar DNI/correo en uso                                                  | 429 sin información de duplicados si excede el límite  |
| `POST /forgot-password`                           | —                                                                                                                   | siempre el mismo mensaje neutro, exista o no el correo |

## Respuestas de error

| Situación                             | Código                                                                    |
| ------------------------------------- | ------------------------------------------------------------------------- |
| Recurso de otro tenant o inexistente  | 404 (misma vista y mismo cuerpo)                                          |
| Rol insuficiente en un recurso propio | 403                                                                       |
| Suspendida y método no seguro         | 403 con mensaje “La municipalidad está suspendida: solo puede consultar.” |
| Sin 2FA configurado                   | 302 → pantalla de configuración de 2FA                                    |
| Validación                            | 422 (errores por campo, anunciados con `aria-live`)                       |
