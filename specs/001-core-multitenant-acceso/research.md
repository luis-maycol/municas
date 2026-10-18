# Research: Core multitenant y acceso

No quedaron marcas `NEEDS CLARIFICATION`; este documento fija las decisiones técnicas que la spec dejó abiertas.

## R-01 Modelo de cuentas: una tabla `users` + perfil `postulantes`

- **Decisión**: `users` es el único modelo autenticable (guard `web`). Columnas nuevas: `rol` (enum PHP `Rol`: `super_admin`, `rrhh`, `evaluador`, `postulante`), `tenant_id` nullable, `desactivado_en` nullable. El ciudadano tiene además una fila en `postulantes` (`user_id` único) con DNI, nombres, fecha de nacimiento y celular.
- **Razón**: Fortify (login, 2FA, verificación, reset) trabaja con un guard; el `UNIQUE(email)` ya existente impide que personal y postulante compartan correo (FR-011a) sin código adicional.
- **Alternativas**: tabla `postulantes` autenticable con segundo guard (duplica Fortify; rechazada); `rol` con paquete de permisos (dependencia nueva, prohibida por Principio V).
- **Restricción en BD**: `CHECK` que obliga `tenant_id IS NULL` para `super_admin`/`postulante` y `NOT NULL` para `rrhh`/`evaluador` (Principio IV). Un `User` de personal pertenece a una sola municipalidad (FR-011a).

## R-02 Resolución de la municipalidad en un único punto (FR-002, FR-002b)

- **Decisión**: ruta `/{municipalidad:slug}/...` para pantallas del tenant; middleware `ResolverMunicipalidad` carga la municipalidad y la registra en el singleton `MunicipalidadActual` (único lugar que sabe *cómo* se obtiene el tenant). Añadir subdominios más adelante solo cambia ese middleware.
- **Slug**: `[a-z0-9-]{3,40}`, único, validado con la regla `SlugMunicipalidad` contra `config('municas.slugs_reservados')`. La lista incluye `admin`, `api`, `login`, `convocatorias` y, para evitar colisión con rutas de primer nivel existentes, `register`, `logout`, `dashboard`, `settings`, `forgot-password`, `reset-password`, `email`, `two-factor-challenge`, `user`, `invitaciones`, `postulante`, `rrhh`, `up`, `storage`, `build`. Una prueba arquitectónica compara la lista con `Route::getRoutes()` para que no se desfase.
- **Aislamiento**: si el usuario autenticado es de personal y su `tenant_id` ≠ municipalidad de la ruta ⇒ `abort(404)`. El *route model binding* de recursos hijos se acota al tenant (el Global Scope hace que lo ajeno “no exista”), de modo que ID ajeno y ID inexistente devuelven la misma respuesta (SC-002).
- **Alternativas**: subdominio desde ya (requiere DNS comodín; la spec pide ruta); tenant tomado de la sesión (el usuario podría manipularlo; rechazada, FR edge case “cambiar identificador en una petición”: el `tenant_id` nunca se acepta del request, `#[Fillable]` no lo incluye).

## R-03 `BelongsToTenant` que falla cerrado (Principio I)

- **Decisión**: trait con `TenantScope` y *creating hook*. El scope se resuelve en este orden:
  1. Hay municipalidad actual en `MunicipalidadActual` ⇒ añade `WHERE tenant_id = :id`.
  2. No hay, pero el código declaró un contexto global con `MunicipalidadActual::sinAislamiento(Closure $callback)` ⇒ no filtra, solo dentro del *closure* (el contexto se restaura en `finally`, también ante excepciones).
  3. Ninguna de las dos ⇒ lanza `ContextoDeTenantNoDefinidoException` y la consulta no se ejecuta. **Nunca** devuelve filas de todas las municipalidades por omisión.
- **Creación**: el *creating hook* asigna `tenant_id` desde la municipalidad actual. Con contexto global exige `tenant_id` explícito en la acción (p. ej. `RegistrarMunicipalidad` al crear la invitación del primer RRHH), salvo en `Auditoria`, donde `null` es válido para acciones de plataforma. Sin contexto y sin declaración ⇒ la misma excepción (evita filas huérfanas). Un `User` con rol `postulante` o `super_admin` se crea con `tenant_id` nulo (lo exige el `CHECK`) y el hook lo permite solo para esos roles. Aplica a `User`, `Invitacion` y `Auditoria`.
- **Quién puede llamar `sinAislamiento()`** (lista cerrada): 
  - `Auth\ProveedorDeUsuarios`: recupera al usuario por credenciales, por id de sesión, por *remember token* y para restablecer contraseña; sin esto el login lanzaría la excepción antes de conocer al tenant.
  - `Http\Middleware\ContextoGlobalDeSuperAdmin`: envuelve el grupo `/admin` tras comprobar `rol:super_admin`.
  - `Console\Commands\*`: p. ej. `municas:crear-super-admin`.
  - `Actions\Invitaciones\AceptarInvitacion` y el controlador que muestra la invitación: la buscan por `token_hash` antes de conocer la municipalidad; al encontrarla fijan el tenant y salen del contexto global.
  - `Services\MunicipalidadActual`: solo la definición del método.
  
  Cualquier otra clase que lo necesite exige actualizar la lista en la prueba de arquitectura y justificarlo en `plan.md`.
- **Colas**: jobs y notificaciones llevan `tenantId` explícito y lo establecen al inicio con `MunicipalidadActual::establecer()`; un job sin él falla en vez de leer todos los tenants.
- **Escapes nativos de Eloquent**: `withoutGlobalScopes()` y `withoutGlobalScope(TenantScope::class)` quedan prohibidos en `app/` fuera de `Concerns/BelongsToTenant`; el único camino sin filtro es `sinAislamiento()`, que es fácil de buscar y está vigilado.
- **Pruebas**: consulta sin contexto lanza la excepción; `sinAislamiento()` solo vale dentro del *closure*; prueba de arquitectura de llamadores permitidos (detalle en data-model.md §Aislamiento).
- **Súper Admin y expedientes**: aun con contexto global, ningún controlador `Admin\*` consulta expedientes (no existen aún; SC-006 se cumple porque ninguna pantalla los expone).
- **Alternativas rechazadas**: scope que no filtra cuando no hay contexto (versión anterior de este documento: un middleware omitido o un job sin tenant filtraría en silencio datos de todas las municipalidades); filtrar a mano en cada consulta (error humano).

## R-04 Invitación de un solo uso

- **Decisión**: token aleatorio de 64 caracteres enviado por correo; en BD solo `token_hash` (SHA-256, `UNIQUE`). Estados: `pendiente`, `usada`, `vencida` (derivado), `reemplazada`. Vigencia 7 días (`config('municas.invitacion_dias')`).
- **Consumo atómico** (carrera de dos clics): la acción `AceptarInvitacion`, dentro de una transacción, ejecuta un `UPDATE invitaciones SET estado='usada', usada_en=CURRENT_TIMESTAMP(6) WHERE token_hash=? AND estado='pendiente' AND vence_en > CURRENT_TIMESTAMP(6)` y solo si afecta 1 fila crea/activa la cuenta. Es el único SQL expresado de forma explícita; filtra por `tenant_id` y usa el reloj de la BD, igual que el resto del proyecto. 0 filas ⇒ mensaje “invitación inválida, usada o vencida”, sin distinguir causa a terceros.
- **Correo distinto**: la invitación fija el correo; el formulario de activación no permite cambiarlo (edge case).
- **Reemplazo**: emitir una nueva marca la anterior `reemplazada` en la misma transacción.
- **Notificación**: `InvitacionRecibida` implementa `ShouldQueue` + `ShouldDispatchAfterCommit` con propiedad `tenantId` explícita (Regla 5).
- **Limitación de intentos**: `throttle:10,1` en la ruta de aceptación.

## R-05 Doble factor obligatorio y restablecimiento (FR-014, FR-014a/b)

- **Decisión**: se mantiene `Features::twoFactorAuthentication` de Fortify. Middleware `ExigirDobleFactor` (roles ≠ postulante): si `two_factor_confirmed_at` es nulo, toda ruta salvo la de configuración de 2FA, logout y verificación redirige a configurar el segundo factor. Cubre también el acceso con passkey y el caso posterior al restablecimiento.
- **Restablecimiento** (`RestablecerDobleFactor`): en una transacción, quien actúa debe tener rango superior (RRHH → evaluador/RRHH de su tenant; Súper Admin → RRHH y otros Súper Admin; nadie a sí mismo — validado en la Policy `restablecerDobleFactor`); se limpian `two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at`; se borran las filas de `sessions` del usuario y se rota `remember_token`; se notifica por correo y se registra en `auditorias`.
- **Sesiones**: `SESSION_DRIVER=database` permite borrar sesiones por `user_id`; si el entorno usa Redis, el borrado va por el manejador de sesión (comprobación en quickstart).

## R-06 Estados de la municipalidad y solo lectura (FR-003, FR-004, FR-004a/b)

- **Decisión**: enum `EstadoMunicipalidad` (`activa`, `suspendida`, `de_baja`). Middleware `ModoSoloLectura` (después de `ResolverMunicipalidad`) rechaza con 403 + mensaje en español los métodos no seguros del personal cuando está suspendida, y todo acceso de personal cuando está de baja (solo consulta del Súper Admin). Se evalúa en cada petición ⇒ la sesión abierta pasa a solo lectura de inmediato (edge case).
- **Convocatorias públicas/postulaciones**: las reglas FR-004a/b dependen de tablas que crearán otras features. Esta feature expone `Municipalidad::aceptaPostulaciones(): bool` y `EstadoMunicipalidad` como contrato que esas features consumirán; el cronograma nunca se toca al suspender. La prórroga obligatoria al reactivar se especifica en la feature de convocatorias (se deja constancia en `tasks.md` como dependencia, no como tarea de código aquí).
- **Baja lógica**: `dada_de_baja_en` + estado; sin `SoftDeletes` ni borrado; FKs `restrictOnDelete`.

## R-07 Logo de la municipalidad

- **Decisión**: imagen JPG/PNG/WebP ≤ 1 MB subida en el formulario y guardada en el disco configurado (`filesystems.default`) bajo `logos/{municipalidad_id}/{uuid}.{ext}`; en BD solo la ruta. La Regla 4 protege los PDF de expediente; un logo pequeño no justifica URL prefirmada. Se valida MIME real y dimensiones máximas; se sirve con tamaño ya reducido (“sin imágenes pesadas”).
- **Alternativa**: subida prefirmada también para el logo (complejidad desproporcionada para ≤ 1 MB).

## R-08 Planes y límites (FR-005)

- **Decisión**: tabla `planes` (`nombre`, `max_convocatorias_activas`, `max_usuarios`, `max_almacenamiento_mb`). `LimitesDelPlan` expone `puedeCrearUsuario()`, `puedeCrearConvocatoria()` (para la feature de convocatorias) y `puedeUsarAlmacenamiento()`. Si el plan baja por debajo del uso, lo existente se conserva y solo se bloquean altas (edge case). Cuenta de usuarios: personal activo + invitaciones pendientes, para no exceder el límite por invitaciones simultáneas.
- **Métricas** (FR-016): `MetricasDeUso` calcula usuarios reales; convocatorias activas y almacenamiento leen de contadores que hoy valen 0 (columna `almacenamiento_usado_bytes` en `municipalidades`; convocatorias se contarán cuando exista su tabla, vía el mismo servicio). Las consultas de métricas son de lectura y pueden ir a la réplica (Regla 6); las altas validan límites contra el Primary.

## R-09 Reglas que dependen de postulaciones aún inexistentes

- **FR-010c / FR-010d / FR-012**: se definen puertos para no bloquear esta feature (Principio V):
  - `PostulacionesAbiertasDelPostulante::existe(Postulante): bool`; la implementación por defecto (`SinPostulaciones`) devuelve `false`, y la feature de postulaciones la reemplaza. `ResolverCorreccionIdentidad` la consulta.
  - La gate `postular` (en `PostulantePolicy`) devuelve falso con motivo si `email_verified_at` es nulo (FR-012); la feature de postulaciones la usará. FR-010d (copia de identidad al enviar) queda explícitamente fuera de las tareas de esta feature.

## R-10 Registro ciudadano y datos de identidad (FR-010, FR-010a-c)

- **Decisión**: `CreateNewUser` (Fortify) crea `User{rol: postulante}` + `Postulante` en una transacción. Validación: `Dni` (8 dígitos, único), fecha de nacimiento ≥ 18 años y ≤ 100, celular peruano de 9 dígitos que empieza con 9. El perfil bloquea DNI, nombres y fecha de nacimiento (no están en el `#[Fillable]` del formulario de perfil).
- **Cambio de correo**: `cambios_correo` guarda el correo nuevo y un token hasheado; `users.email` no cambia hasta confirmar; al confirmar se actualiza y se notifica al anterior (FR-010b). Se sustituye el comportamiento de `UpdateUserProfileInformation` del starter kit para postulantes.
- **Corrección de identidad**: `solicitudes_correccion_identidad` (estado `pendiente/aprobada/rechazada`) revisada por Súper Admin; aprobar aplica los valores y audita antes/después; se rechaza automáticamente si el puerto indica postulación abierta.
- **Formación/experiencia**: `formaciones_academicas` y `experiencias_laborales` pertenecen al postulante (sin `tenant_id`; consultables solo por su dueño y, más adelante, copiadas a la postulación).

## R-11 Auditoría (FR-018)

- **Decisión**: tabla `auditorias` (`tenant_id` nullable, `actor_id`, `accion`, `sujeto_tipo`, `sujeto_id`, `detalle` JSON, `creado_en` con `CURRENT_TIMESTAMP(6)`), servicio `Auditor::registrar(...)` y sin edición ni borrado (modelo sin `updated_at`; sin rutas de escritura). El `detalle` nunca guarda tokens ni contraseñas.
- **Alternativa**: paquete `owen-it/laravel-auditing` (dependencia nueva; rechazada).

## R-12 Último administrador (FR-009)

- **Decisión**: `DesactivarUsuario` y `AsignarRol` abren transacción, bloquean con `lockForUpdate()` las filas de RRHH activos *del tenant* (no la convocatoria; Regla 2 no aplica) y rechazan si el resultado dejaría 0 administradores.

## R-13 Súper Admin inicial

- **Decisión**: comando Artisan `municas:crear-super-admin {email}` (la cuenta se crea por consola, con invitación a definir contraseña y forzando 2FA en el primer ingreso). Cumple “nunca se registran solos”. Las altas posteriores de Súper Admin están fuera de alcance (Assumptions).

## R-14 Fechas y zona horaria

- **Decisión**: `config('app.timezone')` queda en UTC; las columnas son `timestamp`/`datetime(6)` en UTC. El frontend formatea con `Intl.DateTimeFormat('es-PE', { timeZone: 'America/Lima' })` en un único helper (`resources/js/lib/fecha.ts`). Los tests de vencimiento de invitaciones fijan la hora con la BD (`UPDATE ... vence_en = CURRENT_TIMESTAMP(6) - INTERVAL 1 SECOND`), no con `travelTo()`.
