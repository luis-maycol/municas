# Research: Core multitenant y acceso

No quedaron marcas `NEEDS CLARIFICATION`; este documento fija las decisiones técnicas que la spec dejó abiertas.

## R-01 Modelo de cuentas: una tabla `users` + perfil `postulantes`

- **Decisión**: `users` es el único modelo autenticable (guard `web`). Columnas nuevas: `rol` (enum PHP `Rol`: `super_admin`, `rrhh`, `evaluador`, `postulante`), `tenant_id` nullable, `desactivado_en` nullable. El ciudadano tiene además una fila en `postulantes` (`user_id` único) con DNI, nombres, fecha de nacimiento y celular.
- **Razón**: Fortify (login, 2FA, verificación, reset) trabaja con un guard; el `UNIQUE(email)` ya existente impide que personal y postulante compartan correo (FR-011a) sin código adicional.
- **Alternativas**: tabla `postulantes` autenticable con segundo guard (duplica Fortify; rechazada); `rol` con paquete de permisos (dependencia nueva, prohibida por Principio V).
- **Restricción en BD**: `CHECK` que obliga `tenant_id IS NULL` para `super_admin`/`postulante` y `NOT NULL` para `rrhh`/`evaluador` (Principio IV). Un `User` de personal pertenece a una sola municipalidad (FR-011a).

## R-02 Resolución de la municipalidad en un único punto (FR-002, FR-002b)

- **Decisión**: ruta `/{municipalidad:slug}/...` para pantallas del tenant; middleware `ResolverMunicipalidad` carga la municipalidad y la registra en el singleton `MunicipalidadActual` (único lugar que sabe _cómo_ se obtiene el tenant). Añadir subdominios más adelante solo cambia ese middleware.
- **Slug**: `[a-z0-9-]{3,40}`, único, validado con la regla `SlugMunicipalidad` contra `config('municas.slugs_reservados')`. La lista incluye `admin`, `api`, `login`, `convocatorias` y, para evitar colisión con rutas de primer nivel existentes, `register`, `logout`, `dashboard`, `settings`, `forgot-password`, `reset-password`, `email`, `two-factor-challenge`, `user`, `invitaciones`, `postulante`, `rrhh`, `up`, `storage`, `build`, `politica-privacidad` (página pública de la política de privacidad, FR-010f). La lista no es fija: crece con cada ruta de primer nivel, y una prueba arquitectónica la compara con las rutas registradas (`Route::getRoutes()`) para que no se desfase, considerando solo los segmentos que cumplen el formato de slug (segmentos como `_boost` no pueden ser slug y se ignoran).
- **Identificador inmutable (FR-002c)**: el slug no se acepta en el `PATCH` de edición salvo por la acción `CorregirIdentificadorCorto` del Súper Admin, que consulta el puerto `ConvocatoriasPublicadasDeLaMunicipalidad` (adaptador por defecto `SinConvocatoriasPublicadas`, devuelve `false`; lo reemplaza la feature de convocatorias) y rechaza si hay publicadas. La corrección se audita (`municipalidad.slug_corregido`). Al no haber convocatorias publicadas, no hay direcciones públicas que se rompan.
- **Aislamiento**: si el usuario autenticado es de personal y su `tenant_id` ≠ municipalidad de la ruta ⇒ `abort(404)`. El _route model binding_ de recursos hijos se acota al tenant (el Global Scope hace que lo ajeno “no exista”), de modo que ID ajeno y ID inexistente devuelven la misma respuesta (SC-002). Como `SubstituteBindings` está en el grupo `web`, la prioridad de middleware coloca `ResolverMunicipalidad` (y los middlewares de contexto global) antes de `SubstituteBindings`; `ResolverMunicipalidad` resuelve el slug crudo y fija el parámetro.
- **Alternativas**: subdominio desde ya (requiere DNS comodín; la spec pide ruta); tenant tomado de la sesión (el usuario podría manipularlo; rechazada, FR edge case “cambiar identificador en una petición”: el `tenant_id` nunca se acepta del request, `#[Fillable]` no lo incluye).

## R-03 `BelongsToTenant` que falla cerrado (Principio I)

- **Decisión**: trait con `TenantScope` y _creating hook_. El scope se resuelve en este orden:
    1. Hay municipalidad actual en `MunicipalidadActual` ⇒ añade `WHERE tenant_id = :id`.
    2. No hay, pero el código declaró un contexto global con `MunicipalidadActual::sinAislamiento(Closure $callback)` ⇒ no filtra, solo dentro del _closure_ (el contexto se restaura en `finally`, también ante excepciones).
    3. Ninguna de las dos ⇒ lanza `ContextoDeTenantNoDefinidoException` y la consulta no se ejecuta. **Nunca** devuelve filas de todas las municipalidades por omisión.
- **Creación**: el _creating hook_ asigna `tenant_id` desde la municipalidad actual. Con contexto global exige `tenant_id` explícito en la acción (p. ej. `RegistrarMunicipalidad` al crear la invitación del primer RRHH), salvo en `Auditoria`, donde `null` es válido para acciones de plataforma. Sin contexto y sin declaración ⇒ la misma excepción (evita filas huérfanas). Un `User` con rol `postulante` o `super_admin` se crea con `tenant_id` nulo (lo exige el `CHECK`) y el hook lo permite solo para esos roles, siempre dentro de un contexto global declarado (`ContextoGlobal` en el registro, el comando `municas:crear-super-admin`). Aplica a `User`, `Invitacion` y `Auditoria`.
- **Quién puede llamar `sinAislamiento()`** (lista cerrada):
    - `Auth\ProveedorDeUsuarios`: recupera al usuario por credenciales, por id de sesión, por _remember token_ y para restablecer contraseña; sin esto el login lanzaría la excepción antes de conocer al tenant.
    - `Http\Middleware\ContextoGlobalDeSuperAdmin`: envuelve el grupo `/admin` tras comprobar `rol:super_admin`.
    - `Console\Commands\*`: p. ej. `municas:crear-super-admin`.
    - `Actions\Invitaciones\AceptarInvitacion` y el controlador que muestra la invitación: la buscan por `token_hash` antes de conocer la municipalidad; al encontrarla fijan el tenant y salen del contexto global.
    - `Http\Middleware\ContextoGlobal` (alias `contexto.acotado`): contexto global **acotado** a una lista cerrada de rutas que no tienen municipalidad: el registro público (`register.store`, que crea `User{rol: postulante, tenant_id: null}` y su auditoría), el desafío de doble factor (`two-factor.login` y `two-factor.login.store`, donde Fortify recupera al usuario con `$model::find()` sin pasar por el proveedor) y el grupo `/postulante/*` (tras `rol:postulante`; el postulante es una cuenta global y sus auditorías llevan `tenant_id` nulo). En cualquier otra ruta no hace nada.
    - `Jobs\Concerns\ConTenant`: solo para notificaciones y jobs que declaran un contexto global explícito (`tenantId` nulo y propiedad `contextoGlobal = true`), como las del postulante o `DobleFactorRestablecido` dirigida a un Súper Admin.
    - `Services\MunicipalidadActual`: solo la definición del método.

    Cualquier otra clase que lo necesite exige actualizar la lista en la prueba de arquitectura y justificarlo en `plan.md`.

- **Colas**: jobs y notificaciones usan el trait `ConTenant`, que tiene dos formas válidas: `tenantId` con valor (se establece al inicio con `MunicipalidadActual::establecer()`), o `tenantId` nulo **con** `contextoGlobal = true` declarado al construirlos (se ejecutan dentro de `sinAislamiento()`; es el caso de las notificaciones del postulante, que es una cuenta global, y del restablecimiento de doble factor de un Súper Admin). Un `tenantId` nulo sin esa declaración falla con `ContextoDeTenantNoDefinidoException` en vez de leer todos los tenants.
- **Escapes nativos de Eloquent**: `withoutGlobalScopes()` y `withoutGlobalScope(TenantScope::class)` quedan prohibidos en `app/` fuera de `Concerns/BelongsToTenant`; el único camino sin filtro es `sinAislamiento()`, que es fácil de buscar y está vigilado.
- **Pruebas**: consulta sin contexto lanza la excepción; `sinAislamiento()` solo vale dentro del _closure_; prueba de arquitectura de llamadores permitidos (detalle en data-model.md §Aislamiento).
- **Súper Admin y expedientes**: aun con contexto global, ningún controlador `Admin\*` consulta expedientes (no existen aún; SC-006 se cumple porque ninguna pantalla los expone).
- **Alternativas rechazadas**: scope que no filtra cuando no hay contexto (versión anterior de este documento: un middleware omitido o un job sin tenant filtraría en silencio datos de todas las municipalidades); filtrar a mano en cada consulta (error humano).

## R-04 Invitación de un solo uso

- **Decisión**: token aleatorio de 64 caracteres enviado por correo; en BD solo `token_hash` (SHA-256, `UNIQUE`). Estados: `pendiente`, `usada`, `vencida` (derivado), `reemplazada`. Vigencia 7 días (`config('municas.invitacion_dias')`).
- **Consumo atómico** (carrera de dos clics): la acción `AceptarInvitacion`, dentro de una transacción, ejecuta un `UPDATE invitaciones SET estado='usada', usada_en=CURRENT_TIMESTAMP(6) WHERE token_hash=? AND estado='pendiente' AND vence_en > CURRENT_TIMESTAMP(6)` y solo si afecta 1 fila crea/activa la cuenta. Junto con `RelojDeBaseDeDatos` (único lugar con SQL de hora: `ahora()` y `expresionAhora()`, usado para fijar `vence_en` y comparar vencimientos), es el único SQL expresado de forma explícita; filtra por `tenant_id` y usa el reloj de la BD, igual que el resto del proyecto. 0 filas ⇒ mensaje “invitación inválida, usada o vencida”, sin distinguir causa a terceros.
- **Correo distinto**: la invitación fija el correo; el formulario de activación no permite cambiarlo (edge case).
- **Correo ya usado**: no se emite una invitación a un correo que ya tenga cuenta o una invitación pendiente vigente en cualquier municipalidad. Si al aceptar el correo ya tiene cuenta (p. ej. se registró como postulante después de la invitación), el choque con `UNIQUE(email)` hace rollback de toda la transacción (la invitación sigue pendiente) y se muestra un mensaje claro; quien tiene el token es el dueño del correo, así que el mensaje no revela nada a terceros.
- **Reemplazo**: emitir una nueva marca la anterior `reemplazada` en la misma transacción.
- **Notificación**: `InvitacionRecibida` implementa `ShouldQueue` + `ShouldDispatchAfterCommit` con propiedad `tenantId` explícita (Regla 5).
- **Limitación de intentos**: `throttle:10,1` en la ruta de aceptación.

## R-05 Doble factor obligatorio y restablecimiento (FR-014, FR-014a/b)

- **Decisión**: se mantiene `Features::twoFactorAuthentication` de Fortify. Middleware `ExigirDobleFactor` (roles ≠ postulante; en el grupo `web`, junto con `UsuarioActivo`, para que cubra también `/dashboard` y `routes/settings.php`): si `two_factor_confirmed_at` es nulo, toda ruta salvo las de `config('municas.rutas_exentas')` (configuración de 2FA con su confirmación de contraseña, logout y verificación de correo; la misma lista que usa `ModoSoloLectura`, R-06) redirige a configurar el segundo factor. Cubre también el acceso con passkey y el caso posterior al restablecimiento.
- **Restablecimiento** (`RestablecerDobleFactor`): en una transacción, quien actúa debe tener rango superior (RRHH → evaluador/RRHH de su tenant; Súper Admin → RRHH y otros Súper Admin; nadie a sí mismo — validado en la Policy `restablecerDobleFactor`); se limpian `two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at`; se fija `users.sesiones_invalidadas_en` y se rota `remember_token`; se notifica por correo y se registra en `auditorias`.
- **Sesiones (independiente del driver)**: no se leen ni se borran filas de la tabla `sessions` ni se usa `DB::table()`. Al iniciar sesión, un listener del evento `Login` (`RegistrarAutenticacionEnSesion`, creado en la fase fundacional junto con `UsuarioActivo`) guarda `municas.autenticado_en` en la sesión; `UsuarioActivo` cierra en la siguiente petición toda sesión cuyo `municas.autenticado_en` sea anterior a `users.sesiones_invalidadas_en`. Si la sesión no tiene `municas.autenticado_en` (p. ej. abierta antes del despliegue), se trata como anterior a cualquier fecha: si `sesiones_invalidadas_en` no es nulo, la sesión se invalida. Funciona igual con los drivers `database`, `file` o `redis`.

## R-06 Estados de la municipalidad y solo lectura (FR-003, FR-004, FR-004a/b)

- **Decisión**: enum `EstadoMunicipalidad` (`activa`, `suspendida`, `de_baja`). Middleware `ModoSoloLectura` (en el grupo `web`, para toda petición autenticada del personal, incluidos `/dashboard` y `routes/settings.php`; usa la municipalidad del usuario por su `tenant_id`) rechaza con 403 + mensaje en español los métodos no seguros del personal cuando está suspendida, y todo acceso de personal cuando está de baja (solo consulta del Súper Admin). **Excepciones permitidas en suspensión (FR-004)**: iniciar y cerrar sesión (`/login`, `/logout`), configurar el doble factor (la pantalla de seguridad, la confirmación de contraseña que exige, `/user/two-factor-*` y `/two-factor-challenge`), la verificación de correo y la lectura/descarga de documentos propios (extensión futura: esta feature aún no tiene rutas de descarga). La lista cerrada de nombres de ruta se define **una sola vez** en `config('municas.rutas_exentas')` y la usan tanto `ModoSoloLectura` como `ExigirDobleFactor` (R-05), para que no se desfasen; toda otra escritura sigue bloqueada. En baja, las convocatorias y resultados ya publicados siguen visibles en el portal público con un aviso (FR-004c) porque esas rutas públicas no pasan por `solo.lectura` del personal; los postulantes conservan su historial. Esa parte pública de FR-004a y FR-004c se implementa en la feature 002. Se evalúa en cada petición, sin caché ⇒ la sesión abierta pasa a solo lectura desde su siguiente petición (edge case, SC-007).
- **Convocatorias públicas/postulaciones**: las reglas FR-004a/b dependen de tablas que crearán otras features. Esta feature expone `Municipalidad::aceptaPostulaciones(): bool` y `EstadoMunicipalidad` como contrato que esas features consumirán; el cronograma nunca se toca al suspender. La prórroga obligatoria al reactivar se especifica en la feature de convocatorias (se deja constancia en `tasks.md` como dependencia, no como tarea de código aquí).
- **Baja lógica**: `dada_de_baja_en` + estado; sin `SoftDeletes` ni borrado; FKs `restrictOnDelete`.

## R-07 Logo de la municipalidad

- **Decisión**: imagen PNG/JPG/WebP (SVG no se admite, por el riesgo de scripts incrustados) ≤ 1 MB subida en el formulario y guardada en el disco configurado (`filesystems.default`) bajo `logos/{municipalidad_id}/{uuid}.{ext}`; en BD solo la ruta. La Regla 4 protege los PDF de expediente; un logo pequeño no justifica URL prefirmada. Se valida MIME real y dimensiones máximas; se sirve con tamaño ya reducido (“sin imágenes pesadas”).
- **Respaldo (FR-001a)**: el componente del logo lleva `alt` con la razón social y, ante error de carga (`onError`), muestra un mensaje claro y las iniciales de la municipalidad (primeras letras de las palabras significativas de la razón social).
- **Alternativa**: subida prefirmada también para el logo (complejidad desproporcionada para ≤ 1 MB).

## R-08 Planes y límites (FR-005)

- **Decisión**: tabla `planes` (`nombre`, `max_convocatorias_activas`, `max_usuarios`, `max_almacenamiento_mb`). `LimitesDelPlan` expone `puedeCrearUsuario()` y `puedeCrearConvocatoria()` (para la feature de convocatorias); `puedeUsarAlmacenamiento()` se difiere a la feature de expedientes, porque el logo no consume almacenamiento del plan. Si el plan baja por debajo del uso, lo existente se conserva y solo se bloquean altas (edge case). Cuenta de usuarios (FR-005): personal activo + invitaciones `pendiente` cuyo `vence_en` aún no pasó; los desactivados y las invitaciones usadas, reemplazadas o vencidas no cuentan. `ReactivarUsuario` se trata como alta y consulta el mismo límite. Para que dos altas simultáneas no superen `max_usuarios`, el conteo y la creación de la invitación (o la reactivación) ocurren en una transacción que primero bloquea con `lockForUpdate()` la fila de la `Municipalidad` en el Primary; las altas de una misma municipalidad se serializan y las de otras no se afectan. Esto no contradice el Principio II, que solo prohíbe bloquear la fila de la **convocatoria** en el pico de cierre. La unidad de almacenamiento es MB (`max_almacenamiento_mb`). «Convocatoria activa» (FR-005) es la que está en estado publicada, en postulación, cerrada o en evaluación; la feature de convocatorias implementa los estados y `puedeCrearConvocatoria()` cuenta esos cuatro. Si el plan baja sus límites por debajo del uso, no se cierra ni se elimina nada: solo se bloquean las altas hasta quedar bajo el límite.
- **Métricas** (FR-016): `MetricasDeUso` calcula usuarios reales; convocatorias activas y almacenamiento leen de contadores que hoy valen 0 (columna `almacenamiento_usado_bytes` en `municipalidades`; convocatorias se contarán cuando exista su tabla, vía el mismo servicio). Las consultas de métricas son de lectura y pueden ir a la réplica (Regla 6); las altas validan límites contra el Primary.

## R-09 Reglas que dependen de postulaciones aún inexistentes

- **FR-002c / FR-010c / FR-010d / FR-012**: se definen puertos para no bloquear esta feature (Principio V):
    - `PostulacionesAbiertasDelPostulante::existe(Postulante): bool`; la implementación por defecto (`SinPostulaciones`) devuelve `false`, y la feature de postulaciones la reemplaza. `ResolverCorreccionIdentidad` la consulta.
    - `ConvocatoriasPublicadasDeLaMunicipalidad::existe(Municipalidad): bool`, con adaptador por defecto `SinConvocatoriasPublicadas` (`false`) hasta que exista la feature de convocatorias (FR-002c).
    - La gate `postular` (en `PostulantePolicy`) devuelve falso con motivo si `email_verified_at` es nulo (FR-012); la feature de postulaciones la usará. FR-010d (copia de identidad al enviar) queda explícitamente fuera de las tareas de esta feature.

## R-10 Registro ciudadano y datos de identidad (FR-010, FR-010a-c)

- **Decisión**: `CreateNewUser` (Fortify) crea `User{rol: postulante}` + `Postulante` en una transacción. Normalización previa a la validación (`prepareForValidation`): correo en minúsculas y sin espacios; nombres sin espacios sobrantes. Validación: `Dni` (8 dígitos, único), fecha de nacimiento ≥ 18 años y ≤ 100, celular peruano de 9 dígitos que empieza con 9, contraseña de al menos 12 caracteres (R-19), aceptación obligatoria de la política de privacidad con guardado de `politica_aceptada_en` y `politica_version` (FR-010f). Mensajes de error en español claro con campo y motivo. El perfil bloquea DNI, nombres y fecha de nacimiento (no están en el `#[Fillable]` del formulario de perfil).
- **Cambio de correo**: `cambios_correo` guarda el correo nuevo y un token hasheado; `users.email` no cambia hasta confirmar; al confirmar se actualiza y se notifica al anterior (FR-010b). Se sustituye el comportamiento de `UpdateUserProfileInformation` del starter kit para postulantes.
- **Corrección de identidad**: `solicitudes_correccion_identidad` (estado `pendiente/aprobada/rechazada`) revisada por Súper Admin; aprobar aplica los valores y audita antes/después; se rechaza automáticamente si el puerto indica postulación abierta. La solicitud lleva motivo y dato correcto, sin adjuntos; calcula `revision_vence_en` a 5 días hábiles (lunes a viernes, sin descontar feriados; por validar con RRHH); el Súper Admin valida con el postulante por correo (acción `PedirValidacionCorreccion`, notificación `ValidacionCorreccionIdentidad`) y el resultado se audita y se notifica (`notificada_en`).
- **Formación/experiencia**: `formaciones_academicas` y `experiencias_laborales` pertenecen al postulante (sin `tenant_id`; consultables, editables y eliminables solo por su dueño y, más adelante, copiadas a la postulación). Tope de 20 formaciones y 30 experiencias, comprobado en la acción dentro de una transacción (bloqueando la fila del postulante). Campos obligatorios: formación (nivel, institución, carrera o grado, fecha de obtención); experiencia (entidad, cargo, fecha de inicio, y fecha de fin o marca «actual»).

## R-11 Auditoría (FR-018)

- **Decisión**: tabla `auditorias` (`tenant_id` nullable, `actor_id`, `accion`, `sujeto_tipo`, `sujeto_id`, `detalle` JSON, `creado_en` con `CURRENT_TIMESTAMP(6)`), servicio `Auditor::registrar(...)` y sin edición ni borrado (modelo sin `updated_at`; sin rutas de escritura). El `detalle` nunca guarda tokens ni contraseñas, ni un DNI completo: `Auditor` enmascara todo DNI antes de insertar, dejando solo los 4 últimos dígitos (`****5678`), también en el antes/después de `identidad.corregida` cuando el campo corregido es el DNI. Así la auditoría, que no se edita ni se borra, no queda con datos que una anonimización posterior tendría que suprimir. Cada fila responde quién, qué, sobre qué, cuándo (UTC) y municipalidad. `tenant_id`: el de la municipalidad afectada, también cuando actúa el Súper Admin en contexto global (`Auditor` lo recibe explícito o lo deriva del sujeto); nulo solo en acciones de plataforma puras (planes: `plan.creado` y `plan.actualizado`; cuentas de Súper Admin; solicitudes de postulantes). Consulta: RRHH lee las de su `tenant_id` (`AuditoriaController` bajo `/{municipalidad}/rrhh`, acotado por el scope), incluidas las del Súper Admin sobre su municipalidad, y el Súper Admin las de `tenant_id` nulo y las realizadas por un Súper Admin sobre cualquier municipalidad. Plazo de conservación: por validar con asesoría legal.
- **Alternativa**: paquete `owen-it/laravel-auditing` (dependencia nueva; rechazada).

## R-12 Último administrador (FR-009)

- **Decisión**: `DesactivarUsuario` y `AsignarRol` abren transacción, bloquean con `lockForUpdate()` las filas de RRHH activos _del tenant_ (no la convocatoria; Regla 2 no aplica) y rechazan si el resultado dejaría 0 administradores.

## R-13 Súper Admin inicial

- **Decisión**: comando Artisan `municas:crear-super-admin {email}` (la cuenta se crea por consola con `email_verified_at` fijado, porque `/admin` exige `verified`, con invitación a definir contraseña y forzando 2FA en el primer ingreso). Cumple “nunca se registran solos”. Las altas posteriores de Súper Admin están fuera de alcance (Assumptions).

## R-14 Fechas y zona horaria

- **Decisión**: `config('app.timezone')` queda en UTC; las columnas son `timestamp`/`datetime(6)` en UTC. El frontend formatea con `Intl.DateTimeFormat('es-PE', { timeZone: 'America/Lima' })` en un único helper (`resources/js/lib/fecha.ts`), probado con `vp test` (script `test:js`, incluido en `npm run check`); si `vp test` no existe en la versión de Vite+ instalada, la prueba pasa a Pest, formateando en el servidor una fecha UTC en hora de Lima. Los tests de vencimiento de invitaciones fijan la hora con la BD (`UPDATE ... vence_en = CURRENT_TIMESTAMP(6) - INTERVAL 1 SECOND`), no con `travelTo()`.

## R-15 Limitación de intentos de acceso (FR-014c)

- **Decisión**: dos limitadores con `RateLimiter::for` (Laravel/Fortify, almacén de caché; sin dependencias nuevas), registrados en `FortifyServiceProvider` y asignados en `config/fortify.php` (`limiters.login` y `limiters.two-factor`):
    1. **Tasa**: 5 intentos por minuto con clave `correo|IP` en el login. En el desafío de 2FA la petición no trae correo: la clave es `login.id|IP`, con el `login.id` que Fortify guarda en la sesión al validar la contraseña.
    2. **Bloqueo**: un contador de fallos consecutivos con la misma clave; al llegar a 10 fallos se bloquea esa clave 15 minutos. Un acceso exitoso reinicia el contador. El mensaje informa el tiempo restante.
- **Pruebas**: el intento 6 del minuto devuelve 429; 10 fallos consecutivos bloquean 15 minutos aunque pase el minuto; un éxito reinicia el contador; otra IP u otro correo no se ve afectado.
- **Alternativa rechazada**: paquete de bloqueo de cuentas (dependencia nueva).

## R-17 Mensajes que no revelan si un correo existe (FR-010e)

- **Decisión**: el restablecimiento de contraseña responde siempre con el mismo mensaje neutro («Si el correo está registrado, recibirá instrucciones»), con igual código de estado y vista, exista o no el correo; el login fallido usa el mensaje genérico de Fortify. El registro pasa primero por el limitador de R-15 (clave `correo|IP`) y solo después informa que el DNI o el correo ya están en uso.
- **Pruebas**: respuesta idéntica para correo existente e inexistente; el registro duplicado dentro del límite informa el campo repetido, y el que excede el límite recibe 429 sin esa información.

## R-18 Derechos ARCO y eliminación de cuenta (FR-019)

- **Decisión**: la rectificación de identidad usa `solicitudes_correccion_identidad` (R-10); el resto de datos (correo, celular, formación, experiencia) los rectifica el propio ciudadano. La eliminación se pide con `solicitudes_eliminacion_cuenta` (`pendiente/aprobada/rechazada`), la revisa el Súper Admin y queda en `auditorias` (`cuenta.eliminacion_solicitada/aprobada/rechazada`). - **Aprobación = anonimización, no borrado de la cuenta**: las claves foráneas `restrictOnDelete` (`auditorias.actor_id`, `solicitudes_*.postulante_id`, `cambios_correo.user_id`) impiden borrar `users` y `postulantes`, y esas filas deben conservarse. Por eso `ResolverEliminacionCuenta`, al aprobar y en una sola transacción:
    1. Guarda el correo actual en memoria para avisar del resultado (`EliminacionCuentaResuelta` se envía después del commit a esa dirección como destinatario anónimo, porque la cuenta ya no tendrá correo).
    2. Vacía `postulantes.dni`, `postulantes.nombres` y `postulantes.celular`, y `users.email` (columnas nulables; `UNIQUE` admite varios `NULL` en MySQL, así que el DNI y el correo quedan libres para un registro futuro); reemplaza `users.name` por el texto fijo «Cuenta anonimizada».
    3. Fija `anonimizado_en` en `users` y en `postulantes`, reemplaza la contraseña por un hash aleatorio, limpia las columnas de doble factor, rota `remember_token` y fija `sesiones_invalidadas_en`: la cuenta no puede iniciar sesión (sin correo no hay credenciales, y `UsuarioActivo` rechaza `anonimizado_en`).
    4. Borra sus filas de `formaciones_academicas`, `experiencias_laborales` y `cambios_correo`.
    5. Vacía `valor_actual`, `valor_solicitado` y `motivo` de todas sus `solicitudes_correccion_identidad` (columnas nulables) y fija en ellas `datos_suprimidos_en`; la fila se conserva con su campo, estado, revisor y fechas, como constancia de que hubo una solicitud y cómo se resolvió.
    6. Conserva `auditorias`, las filas de `solicitudes_correccion_identidad`, `solicitudes_eliminacion_cuenta` y el historial de postulaciones enviadas (feature de postulaciones), que guardan su propia copia de la identidad (FR-010d). Las auditorías no necesitan limpieza: su `detalle` nunca guarda el DNI completo (R-11).
    7. Audita `cuenta.eliminacion_aprobada` sin datos personales en `detalle`.

    No se usa `nullOnDelete` ni se borra ninguna fila referenciada.

- **Por validar con asesoría legal**: el alcance de la supresión (qué datos se vacían, cuáles se conservan y si lo conservado basta para la transparencia del concurso) y los plazos de retención de lo conservado. Lo descrito arriba es la propuesta técnica de esta feature, no una interpretación legal cerrada de la Ley N.° 29733.
- **Plazos**: no se fijan. Los plazos de atención, de conservación y de retención, y el alcance de la supresión, quedan **por validar con RRHH y asesoría legal** (Assumptions de la spec).

## R-19 Contraseña, sesión y verificación de correo (FR-014d, FR-014e, FR-012a)

- **Contraseña**: `Password::min(12)` como regla por defecto (`Password::defaults()` en `AppServiceProvider`), usada por registro, activación de invitación y restablecimiento; sin dependencias nuevas.
- **Sesión**: `SESSION_LIFETIME=120` (máximo, el del postulante) y el middleware `ExpirarSesionPorInactividad` guarda en la propia sesión la marca `municas.ultima_actividad` en cada petición y la compara con el límite del rol (no lee `sessions.last_activity`, por lo que vale para cualquier driver de sesión): 60 minutos para personal y Súper Admin, 120 para postulante; al vencer cierra la sesión y redirige al login. El reloj de esta comprobación es de PHP porque no decide plazos de negocio (Regla 2 no aplica).
- **Verificación de correo**: `auth.verification.expire` = 60 minutos para el enlace firmado; el reenvío usa `throttle:6,60` (6 por hora) en la ruta de reenvío de Fortify.
- **Pruebas**: 11 caracteres rechazados y 12 aceptados; personal inactivo 61 minutos expulsado y postulante a los 119 minutos no; enlace de 61 minutos rechazado; el 7.º reenvío en una hora devuelve 429.

## R-20 Visibilidad del Súper Admin y respuesta del acceso cruzado (FR-016, FR-015)

- **Súper Admin**: `MetricasDeUso` y las pantallas `Admin\*` solo seleccionan columnas de `municipalidades` (razón social, RUC, ubigeo, tipo, plan, estado) y agregados (`COUNT`, suma de bytes). Ninguna consulta de `Admin\*` lee nombres ni datos de `postulantes`, salvo `Admin\CorreccionIdentidadController` y `Admin\EliminacionCuentaController`, que revisan solicitudes de un postulante concreto (FR-010a, FR-019). Una prueba comprueba que el JSON de las páginas de métricas no contiene datos de postulantes. En `/admin/auditoria` el DNI de `detalle` aparece enmascarado (solo los 4 últimos dígitos, p. ej. `****5678`) porque ya se guarda así (R-11); el valor completo solo aparece en las pantallas de revisión de correcciones y eliminaciones.
- **Acceso cruzado**: se exige igualdad de código (404) y de contenido; la igualdad de tiempos de respuesta no es un requisito y no se prueba.
