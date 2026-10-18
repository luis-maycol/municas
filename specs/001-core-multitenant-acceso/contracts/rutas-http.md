# Contrato HTTP (Inertia + Wayfinder)

El frontend solo usa funciones de Wayfinder (`@/actions/...`, `@/routes/...`); no hay URLs escritas a mano. Todas las respuestas de error de autorización cruzada son **404**. Mensajes al usuario en español vía `Inertia::flash('toast')`.

Middleware: `auth`, `verified`, `usuario.activo` (rechaza `desactivado_en`), `doble.factor` (personal y Súper Admin), `rol:{...}`, `municipalidad` (resuelve el tenant y devuelve 404 si el slug no existe o no coincide con el del usuario), `solo.lectura` (suspendida: bloquea métodos no seguros; de baja: bloquea todo al personal).

## Súper Admin — prefijo `/admin` (`rol:super_admin`, `doble.factor`)

| Método | Ruta | Acción (controlador) | FR |
|--------|------|----------------------|----|
| GET | `/admin/municipalidades` | listado con estado y plan | FR-001, 003 |
| GET | `/admin/municipalidades/create` | formulario de alta | FR-001 |
| POST | `/admin/municipalidades` | `RegistrarMunicipalidad` (+ invitación al primer RRHH). Campos: `razon_social`, `ruc`, `ubigeo`, `tipo`, `slug`, `logo` (archivo), `plan_id`, `admin_nombre`, `admin_email` | FR-001/002/006 |
| GET | `/admin/municipalidades/{municipalidad}` | detalle + métricas de uso | FR-016 |
| PATCH | `/admin/municipalidades/{municipalidad}` | editar datos | FR-001 |
| POST | `/admin/municipalidades/{municipalidad}/suspender` | suspende | FR-003 |
| POST | `/admin/municipalidades/{municipalidad}/reactivar` | reactiva | FR-004b |
| POST | `/admin/municipalidades/{municipalidad}/baja` | baja lógica | FR-003 |
| POST | `/admin/municipalidades/{municipalidad}/invitaciones` | reemite invitación al administrador (reemplaza la anterior) | edge case |
| POST | `/admin/usuarios/{user}/restablecer-doble-factor` | solo a RRHH/otros Súper Admin | FR-014a |
| GET/POST/PATCH | `/admin/planes[...]` | CRUD de planes | FR-005 |
| GET | `/admin/metricas` | cifras por municipalidad (sin expedientes) | FR-016 |
| GET | `/admin/correcciones` · PATCH `/admin/correcciones/{solicitud}` | revisar solicitudes de identidad | FR-010a |

No existe ninguna ruta bajo `/admin` que lea expedientes (SC-006).

## Personal — prefijo `/{municipalidad}/rrhh` (`rol:rrhh`, `municipalidad`, `solo.lectura`)

| Método | Ruta | Acción | FR |
|--------|------|--------|----|
| GET | `/{municipalidad}/rrhh/usuarios` | listado solo de su tenant | FR-008, 015 |
| POST | `/{municipalidad}/rrhh/usuarios` | `CrearUsuarioDeMunicipalidad` (invitación). Campos: `nombre`, `email`, `rol` ∈ {`rrhh`,`evaluador`}. Rechaza si excede `max_usuarios` | FR-005, 008 |
| PATCH | `/{municipalidad}/rrhh/usuarios/{usuario}` | `AsignarRol` (rrhh ⇄ evaluador) | FR-008, 009 |
| POST | `/{municipalidad}/rrhh/usuarios/{usuario}/desactivar` · `/reactivar` | `DesactivarUsuario` / `ReactivarUsuario` | FR-009 |
| POST | `/{municipalidad}/rrhh/usuarios/{usuario}/invitaciones` | reemitir invitación pendiente | FR-007 |
| POST | `/{municipalidad}/rrhh/usuarios/{usuario}/restablecer-doble-factor` | solo personal de su municipalidad, no a sí mismo | FR-014a |

`{usuario}` se resuelve con el Global Scope: un ID de otra municipalidad devuelve 404.

## Invitaciones (públicas, `guest`, `throttle:10,1`)

| Método | Ruta | Acción |
|--------|------|--------|
| GET | `/invitaciones/{token}` | muestra el formulario (nombre y correo fijos) o error “inválida, usada o vencida” |
| POST | `/invitaciones/{token}` | `AceptarInvitacion`: define contraseña, crea/activa la cuenta, inicia sesión y lleva a configurar 2FA |

## Postulante (`rol:postulante`)

| Método | Ruta | Acción | FR |
|--------|------|--------|----|
| POST | `/register` (Fortify) | `CreateNewUser`: `dni`, `nombres`, `fecha_nacimiento`, `email`, `celular`, `password`, `password_confirmation` ⇒ siempre rol `postulante` | FR-010 |
| GET | `/postulante/perfil` | datos + formación + experiencia | FR-013 |
| PATCH | `/postulante/perfil` | solo `celular` | FR-010a |
| POST | `/postulante/perfil/correo` | `SolicitarCambioCorreo` | FR-010b |
| GET | `/postulante/perfil/correo/{token}` | `ConfirmarCambioCorreo` | FR-010b |
| POST | `/postulante/perfil/correcciones` | `SolicitarCorreccionIdentidad` | FR-010a/c |
| Resource | `/postulante/formaciones`, `/postulante/experiencias` | CRUD propio (`index` en perfil) | FR-013 |

Rutas de verificación de correo (Fortify) y 2FA (`/user/two-factor-*`, `/two-factor-challenge`) se mantienen.

## Respuestas de error

| Situación | Código |
|-----------|--------|
| Recurso de otro tenant o inexistente | 404 (misma vista y mismo cuerpo) |
| Rol insuficiente en un recurso propio | 403 |
| Suspendida y método no seguro | 403 con mensaje “La municipalidad está suspendida: solo puede consultar.” |
| Sin 2FA configurado | 302 → pantalla de configuración de 2FA |
| Validación | 422 (errores por campo, anunciados con `aria-live`) |
