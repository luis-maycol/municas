# Contrato HTTP (Inertia + Wayfinder)

El frontend solo usa funciones de Wayfinder (`@/actions/...`, `@/routes/...`); no hay URLs escritas a mano. Todas las respuestas de error de autorización cruzada son **404**. Mensajes al usuario en español vía `Inertia::flash('toast')`.

Middleware: `auth`, `verified`, `usuario.activo` (rechaza `desactivado_en`), `doble.factor` (personal y Súper Admin), `rol:{...}`, `municipalidad` (resuelve el tenant y devuelve 404 si el slug no existe o no coincide con el del usuario), `solo.lectura` (suspendida: bloquea métodos no seguros; de baja: bloquea todo al personal).

## Súper Admin — prefijo `/admin` (`rol:super_admin`, `doble.factor`)

| Método         | Ruta                                                              | Acción (controlador)                                                                                                                                                        | FR             |
| -------------- | ----------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------- |
| GET            | `/admin/municipalidades`                                          | listado con estado y plan                                                                                                                                                   | FR-001, 003    |
| GET            | `/admin/municipalidades/create`                                   | formulario de alta                                                                                                                                                          | FR-001         |
| POST           | `/admin/municipalidades`                                          | `RegistrarMunicipalidad` (+ invitación al primer RRHH). Campos: `razon_social`, `ruc`, `ubigeo`, `tipo`, `slug`, `logo` (archivo), `plan_id`, `admin_nombre`, `admin_email` | FR-001/002/006 |
| GET            | `/admin/municipalidades/{municipalidad}`                          | detalle + métricas de uso                                                                                                                                                   | FR-016         |
| PATCH          | `/admin/municipalidades/{municipalidad}`                          | editar datos                                                                                                                                                                | FR-001         |
| POST           | `/admin/municipalidades/{municipalidad}/suspender`                | suspende                                                                                                                                                                    | FR-003         |
| POST           | `/admin/municipalidades/{municipalidad}/reactivar`                | reactiva                                                                                                                                                                    | FR-004b        |
| POST           | `/admin/municipalidades/{municipalidad}/baja`                     | baja lógica                                                                                                                                                                 | FR-003         |
| POST           | `/admin/municipalidades/{municipalidad}/invitaciones`             | reemite invitación al administrador (reemplaza la anterior)                                                                                                                 | edge case      |
| POST           | `/admin/usuarios/{user}/restablecer-doble-factor`                 | solo a RRHH/otros Súper Admin                                                                                                                                               | FR-014a        |
| PATCH          | `/admin/municipalidades/{municipalidad}/identificador`            | `CorregirIdentificadorCorto`; rechaza (422) si hay convocatorias publicadas. El `PATCH` de edición ignora `slug`                                                            | FR-002c        |
| GET/POST/PATCH | `/admin/planes[...]`                                              | CRUD de planes                                                                                                                                                              | FR-005         |
| GET            | `/admin/metricas`                                                 | cifras por municipalidad: datos de la entidad y conteos agregados; sin nombres ni datos de postulantes ni expedientes                                                       | FR-016         |
| GET            | `/admin/auditoria`                                                | auditoría de acciones de plataforma (`tenant_id` nulo)                                                                                                                      | FR-018         |
| GET            | `/admin/correcciones` · PATCH `/admin/correcciones/{solicitud}`   | revisar solicitudes de identidad                                                                                                                                            | FR-010a        |
| GET            | `/admin/eliminaciones` · PATCH `/admin/eliminaciones/{solicitud}` | revisar solicitudes de eliminación de cuenta (ARCO)                                                                                                                         | FR-019         |

No existe ninguna ruta bajo `/admin` que lea expedientes (SC-006).

## Personal — prefijo `/{municipalidad}/rrhh` (`rol:rrhh`, `municipalidad`, `solo.lectura`)

| Método | Ruta                                                                 | Acción                                                                                                                                | FR          |
| ------ | -------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- | ----------- |
| GET    | `/{municipalidad}/rrhh/usuarios`                                     | listado solo de su tenant                                                                                                             | FR-008, 015 |
| POST   | `/{municipalidad}/rrhh/usuarios`                                     | `CrearUsuarioDeMunicipalidad` (invitación). Campos: `nombre`, `email`, `rol` ∈ {`rrhh`,`evaluador`}. Rechaza si excede `max_usuarios` | FR-005, 008 |
| PATCH  | `/{municipalidad}/rrhh/usuarios/{usuario}`                           | `AsignarRol` (rrhh ⇄ evaluador)                                                                                                       | FR-008, 009 |
| POST   | `/{municipalidad}/rrhh/usuarios/{usuario}/desactivar` · `/reactivar` | `DesactivarUsuario` / `ReactivarUsuario`                                                                                              | FR-009      |
| POST   | `/{municipalidad}/rrhh/usuarios/{usuario}/invitaciones`              | reemitir invitación pendiente                                                                                                         | FR-007      |
| POST   | `/{municipalidad}/rrhh/usuarios/{usuario}/restablecer-doble-factor`  | solo personal de su municipalidad, no a sí mismo                                                                                      | FR-014a     |
| GET    | `/{municipalidad}/rrhh/auditoria`                                    | auditoría de su municipalidad (solo lectura)                                                                                          | FR-018      |

**Excepciones de `solo.lectura` con la municipalidad suspendida (FR-004)**: `/login`, `/logout`, las rutas de configuración y desafío de doble factor (`/user/two-factor-*`, `/two-factor-challenge`) y la lectura/descarga de documentos propios; el resto de métodos no seguros devuelve 403. Con la municipalidad de baja el personal no entra, pero las convocatorias y resultados ya publicados siguen visibles en las rutas públicas con un aviso (FR-004c).

`{usuario}` se resuelve con el Global Scope: un ID de otra municipalidad devuelve 404.

## Invitaciones (públicas, `guest`, `throttle:10,1`)

| Método | Ruta                    | Acción                                                                                                |
| ------ | ----------------------- | ----------------------------------------------------------------------------------------------------- |
| GET    | `/invitaciones/{token}` | muestra el formulario (nombre y correo fijos) o error “inválida, usada o vencida”                     |
| POST   | `/invitaciones/{token}` | `AceptarInvitacion`: define contraseña, crea/activa la cuenta, inicia sesión y lleva a configurar 2FA |

## Postulante (`rol:postulante`)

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

| Ruta                                              | Límite                                                             | Respuesta                                              |
| ------------------------------------------------- | ------------------------------------------------------------------ | ------------------------------------------------------ |
| `POST /login` y `POST /two-factor-challenge`      | 5/min por `correo\|IP`; 10 fallos consecutivos ⇒ bloqueo 15 min    | 429 con tiempo restante en español                     |
| `POST /email/verification-notification` (reenvío) | `throttle:6,60` (6 por hora); el enlace vale 60 min                | 429 con tiempo de espera (FR-012a)                     |
| `POST /register`                                  | mismo limitador (`correo\|IP`) antes de informar DNI/correo en uso | 429 sin información de duplicados si excede el límite  |
| `POST /forgot-password` y recuperación de cuenta  | —                                                                  | siempre el mismo mensaje neutro, exista o no el correo |

## Respuestas de error

| Situación                             | Código                                                                    |
| ------------------------------------- | ------------------------------------------------------------------------- |
| Recurso de otro tenant o inexistente  | 404 (misma vista y mismo cuerpo)                                          |
| Rol insuficiente en un recurso propio | 403                                                                       |
| Suspendida y método no seguro         | 403 con mensaje “La municipalidad está suspendida: solo puede consultar.” |
| Sin 2FA configurado                   | 302 → pantalla de configuración de 2FA                                    |
| Validación                            | 422 (errores por campo, anunciados con `aria-live`)                       |
