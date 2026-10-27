# Implementation Plan: Core multitenant y acceso

**Branch**: `001-core-multitenant-acceso` | **Date**: 2026-10-18 | **Spec**: [spec.md](./spec.md)

**Input**: Feature specification from `/specs/001-core-multitenant-acceso/spec.md`

## Summary

Base de identidad y tenancy de MuniCAS: alta de municipalidades por el Súper Admin (con plan e invitación de un solo uso al primer RRHH), ciclo de vida activa/suspendida/de baja, aislamiento total entre municipalidades (404 en acceso cruzado), gestión de personal por RRHH, cuenta global del postulante con correo verificado y perfil reutilizable, doble factor obligatorio para personal y Súper Admin, y métricas de uso sin acceso a expedientes.

Enfoque técnico: una sola tabla `users` autenticable (Fortify, un solo guard) con `rol` y `tenant_id` nullable; el perfil ciudadano vive en `postulantes` (1:1 con `users`). La municipalidad se resuelve en un único punto (`ResolverMunicipalidad` + `MunicipalidadActual`) desde la ruta `/{municipalidad:slug}`. El aislamiento se garantiza con el trait `BelongsToTenant` (Global Scope que **falla cerrado** + `tenant_id` automático), Policies que recomparan `tenant_id` y `CHECK` en MySQL. El modo solo lectura, el bloqueo de usuarios desactivados y la exigencia de 2FA se aplican por middleware en cada petición (sin caché), lo que cumple SC-007. Sin dependencias nuevas.

## Technical Context

**Language/Version**: PHP 8.3+, TypeScript (React 19)

**Primary Dependencies**: Laravel 13, Laravel Fortify (auth, 2FA, verificación de correo), Inertia v3 + React 19, Wayfinder, Tailwind v4 + shadcn/ui, Pest v4, Larastan nivel 7, Pint. **Sin dependencias nuevas** (roles por columna `rol` con enum; auditoría propia; sin paquetes de permisos ni de tenancy).

**Storage**: MySQL 8 (esquema compartido, `tenant_id` por fila; pruebas sobre `municas_test`), driver `database` para sesión, caché y colas hasta el Sprint 3 y Redis desde entonces, cambiando solo `.env` (ver Complexity Tracking), disco de archivos configurable solo para el logo (imagen ≤ 1 MB; los PDF de expedientes no intervienen en esta feature).

**Testing**: Pest v4 sobre MySQL. Pruebas de aislamiento entre tenants por cada modelo con `tenant_id`; pruebas de invitación de un solo uso, 2FA, solo lectura, último administrador y límites de plan. En el frontend, la prueba del helper `fecha.ts` se ejecuta con `vp test` (Vitest incluido en Vite+, sin dependencias nuevas) mediante el script `test:js`, que forma parte de `npm run check`; si `vp test` no existe en la versión instalada, se sustituye por una prueba Pest del formato de hora de Lima del lado del servidor. Ver [quickstart.md](./quickstart.md).

**Target Platform**: Servidor Linux con PHP-FPM; navegador móvil primero (conexiones lentas).

**Project Type**: Aplicación web monolítica (Laravel + Inertia/React).

**Performance Goals**: Alta de municipalidad + invitación en < 3 min de operador (SC-001); desactivación/suspensión efectiva desde la siguiente petición del afectado (SC-007) — se logra comprobando estado en cada petición, sin caché. Esta feature no está en la ruta crítica del pico de cierre.

**Constraints**: Acceso cruzado ⇒ 404 idéntico al recurso inexistente (mismo código y mismo contenido; sin exigir igualdad de tiempos); contraseña mínima de 12 caracteres y sesión que expira a los 60 min de inactividad (personal) o 120 (postulante) (R-19); intentos de login y 2FA limitados a 5/min por correo e IP, con bloqueo de 15 min tras 10 fallos consecutivos (FR-014c); fechas UTC en BD y `America/Lima` en pantalla; WCAG 2.1 AA; textos en español; sin `DB::table()` ni SQL crudo en el dominio, con dos excepciones cerradas y vigiladas por la prueba de arquitectura: (1) `App\Services\RelojDeBaseDeDatos`, único lugar con SQL de hora (`SELECT CURRENT_TIMESTAMP(6)` y la expresión `CURRENT_TIMESTAMP(6)` para comparar columnas), que usan la emisión y el conteo de invitaciones, el cambio de correo y los plazos de solicitudes; (2) el consumo atómico de la invitación en `AceptarInvitacion` (ver research R-04, sentencia con `tenant_id` explícito).

**Scale/Scope**: Cientos de municipalidades, decenas de usuarios de personal por municipalidad, cientos de miles de postulantes globales. ~6 historias, 10 modelos nuevos, ~25 pantallas.

## Constitution Check

_GATE: debe pasar antes de la Fase 0. Se reevaluó tras el diseño de la Fase 1._

| Principio                         | Estado | Evidencia                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             |
| --------------------------------- | ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| I. Aislamiento multitenant        | ✅     | `BelongsToTenant` en `User`, `Invitacion`, `Auditoria`; el scope **falla cerrado** (sin municipalidad actual ni contexto global declarado con `sinAislamiento()` lanza `ContextoDeTenantNoDefinidoException`); `Postulante` y sus datos quedan fuera (cuenta global). Policies recomparan `tenant_id`; 404 por _route model binding_ acotado al tenant. Pruebas de aislamiento por modelo (data-model.md §Aislamiento).                                                                                                                                                               |
| II. Fuente única de tiempo        | ✅ N/A | No decide plazos. Vencimiento de invitaciones se evalúa con `CURRENT_TIMESTAMP(6)` de la BD, no con `now()` de PHP, por coherencia y para tests deterministas (R-04). Los `lockForUpdate()` de esta feature bloquean filas de `municipalidades` (límite de usuarios, R-08), de `users` (último administrador, R-12) y de `postulantes` (topes de formación y experiencia); nunca una convocatoria, que es lo que el principio prohíbe.                                                                                                                                                |
| III. Expedientes fuera de PHP     | ✅ N/A | Sin PDF. El logo (imagen pequeña) es la única subida; se justifica en R-07.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| IV. Integridad en BD              | ✅     | `UNIQUE` en `ruc`, `slug`, `dni`, `email`; `CHECK` rol/tenant; FKs `restrictOnDelete`; jobs/notificaciones con `ShouldDispatchAfterCommit` y `tenant_id` explícito.                                                                                                                                                                                                                                                                                                                                                                                                                   |
| V. Monolito y simplicidad         | ✅     | Sin dependencias nuevas. Puertos para lo externo y lo aún inexistente: `PostulacionesAbiertasDelPostulante` (R-09), `Auditor`. Correo vía Notifications de Laravel.                                                                                                                                                                                                                                                                                                                                                                                                                   |
| VI. Pruebas primero               | ✅     | Matriz FR → prueba en [quickstart.md](./quickstart.md).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| VII. Seguridad y datos personales | ✅     | 2FA obligatorio por middleware; auditoría de altas/bajas/invitaciones/reset 2FA/solicitudes ARCO; tokens de invitación almacenados como SHA-256; limitación de intentos de login y 2FA con los limitadores de Laravel/Fortify (R-15); mensajes neutros que no revelan si un correo existe (R-17); derechos ARCO por solicitud auditada (R-18); aceptación de la política de privacidad con fecha y versión (FR-010f); contraseña de 12 caracteres, sesiones por inactividad y verificación de correo de 60 min (R-19); el Súper Admin solo ve datos de la entidad y agregados (R-20). |
| VIII. Accesibilidad               | ✅     | Pantallas mobile-first, etiquetas y errores anunciados; horas formateadas en Lima.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| IX. Trazabilidad SDD              | ✅     | `tasks.md` (siguiente paso) referenciará FR-xxx por tarea.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |

**Re-evaluación post-diseño**: sin violaciones. El Global Scope de `BelongsToTenant` **falla cerrado**: si no hay municipalidad actual y el código no declaró un contexto global con `MunicipalidadActual::sinAislamiento()`, lanza una excepción en lugar de devolver filas de todas las municipalidades. `sinAislamiento()` solo puede llamarse desde una lista cerrada de clases (proveedor de usuarios del login, middleware del Súper Admin, middleware `ContextoGlobal` acotado al registro, al desafío de doble factor y a `/postulante/*`, comandos de consola, aceptación de invitaciones, y el trait `ConTenant` para las notificaciones que declaran un contexto global explícito porque su `tenantId` es nulo), vigilada por una prueba de arquitectura. Toda ruta de RRHH pasa antes por `ResolverMunicipalidad`, que fija el contexto, y las Policies vuelven a comparar. Ver Complexity Tracking.

## Project Structure

### Documentation (this feature)

```text
specs/001-core-multitenant-acceso/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
│   ├── rutas-http.md
│   └── puertos-y-notificaciones.md
└── tasks.md             # lo genera /speckit-tasks
```

### Source Code (repository root)

```text
app/
├── Actions/
│   ├── Fortify/                       # CreateNewUser (ahora crea User + Postulante)
│   ├── Municipalidades/               # RegistrarMunicipalidad, CorregirIdentificadorCorto,
│   │                                  # SuspenderMunicipalidad, ReactivarMunicipalidad,
│   │                                  # DarDeBajaMunicipalidad
│   ├── Invitaciones/                  # EmitirInvitacion, ReemplazarInvitacion, AceptarInvitacion
│   ├── Usuarios/                      # CrearUsuarioDeMunicipalidad, DesactivarUsuario,
│   │                                  # ReactivarUsuario, AsignarRol, RestablecerDobleFactor
│   └── Postulantes/                   # SolicitarCambioCorreo, ConfirmarCambioCorreo,
│                                      # SolicitarCorreccionIdentidad, PedirValidacionCorreccion,
│                                      # ResolverCorreccionIdentidad,
│                                      # SolicitarEliminacionCuenta, ResolverEliminacionCuenta
├── Auth/ProveedorDeUsuarios.php       # UserProvider: recupera usuarios en contexto global (login, sesión)
├── Concerns/BelongsToTenant.php       # trait: Global Scope que falla cerrado + tenant_id automático
├── Concerns/TenantScope.php           # el Global Scope del trait
├── Jobs/Concerns/ConTenant.php        # trait de jobs y notificaciones con tenantId explícito
├── Exceptions/ContextoDeTenantNoDefinidoException.php
├── Contracts/                         # PostulacionesAbiertasDelPostulante,
│                                      # ConvocatoriasPublicadasDeLaMunicipalidad
├── Enums/                             # Rol, EstadoMunicipalidad, TipoMunicipalidad,
│                                      # EstadoInvitacion, EstadoSolicitud, NivelFormacion
├── Listeners/RegistrarAutenticacionEnSesion.php  # evento Login: guarda municas.autenticado_en
├── Http/
│   ├── Controllers/
│   │   ├── Admin/                     # EliminacionCuentaController, AuditoriaController,
│   │   │                              # MunicipalidadController, IdentificadorController,
│   │   │                              # EstadoMunicipalidadController, PlanController, MetricasController,
│   │   │                              # InvitacionController, CorreccionIdentidadController,
│   │   │                              # DobleFactorController
│   │   ├── Rrhh/                      # UsuarioController, InvitacionController, AuditoriaController,
│   │   │                              # DobleFactorController
│   │   ├── Postulante/                # PerfilController, FormacionController, ExperienciaController
│   │   └── InvitacionAceptacionController.php
│   ├── Middleware/                    # ResolverMunicipalidad, ExigirDobleFactor, ModoSoloLectura,
│   │                                  # UsuarioActivo, EsRol, ExpirarSesionPorInactividad,
│   │                                  # ContextoGlobalDeSuperAdmin, ContextoGlobal
│   └── Requests/                      # un FormRequest por acción de escritura
│       ├── Admin/                     # RegistrarMunicipalidadRequest, ActualizarMunicipalidadRequest,
│       │                              # CorregirIdentificadorRequest, GuardarPlanRequest,
│       │                              # ResolverSolicitudRequest
│       ├── Rrhh/                      # CrearUsuarioRequest, AsignarRolRequest
│       ├── Postulante/                # ActualizarPerfilRequest, SolicitarCambioCorreoRequest,
│       │                              # SolicitarCorreccionRequest, GuardarFormacionRequest,
│       │                              # GuardarExperienciaRequest
│       └── AceptarInvitacionRequest.php
├── Models/                            # Municipalidad, Plan, User, Invitacion, Postulante,
│                                      # FormacionAcademica, ExperienciaLaboral, CambioCorreo,
│                                      # SolicitudCorreccionIdentidad, SolicitudEliminacionCuenta, Auditoria
├── Notifications/                     # InvitacionRecibida, DobleFactorRestablecido,
│                                      # CorreoAnteriorCambiado, VerificarCorreoNuevo,
│                                      # ValidacionCorreccionIdentidad, CorreccionIdentidadResuelta,
│                                      # EliminacionCuentaResuelta
├── Policies/                          # Municipalidad, User, Invitacion, Postulante, Plan
├── Rules/                             # Ruc, Ubigeo, Dni, SlugMunicipalidad
├── Services/
│   ├── MunicipalidadActual.php        # único punto de resolución del tenant
│   ├── SinConvocatoriasPublicadas.php # adaptador por defecto del puerto (false)
│   ├── SinPostulaciones.php           # adaptador por defecto del puerto (false)
│   ├── LimitesDelPlan.php             # valida altas contra el plan
│   ├── MetricasDeUso.php
│   ├── RelojDeBaseDeDatos.php         # único lugar con SQL de hora (CURRENT_TIMESTAMP(6))
│   └── Auditor.php
└── Console/Commands/CrearSuperAdmin.php   # municas:crear-super-admin

config/municas.php                     # slugs reservados, vigencia de invitación (7 días),
                                       # rutas exentas de solo lectura y doble factor
database/{migrations,factories,seeders}/
routes/{web.php,admin.php,rrhh.php,postulante.php}   # web.php: invitaciones y /politica-privacidad
resources/js/
├── components/logo-municipalidad.tsx  # alt + iniciales de respaldo
├── lib/fecha.ts                       # único helper de fechas en America/Lima
└── pages/
    ├── admin/{municipalidades,planes,metricas,correcciones,eliminaciones,auditoria}/
    ├── rrhh/{usuarios,auditoria}/
    ├── postulante/{perfil,formacion,experiencia}/
    ├── invitaciones/aceptar.tsx
    ├── legal/politica-privacidad.tsx  # texto provisional
    └── errors/no-encontrado.tsx       # 404 idéntico para inexistente y ajeno
tests/
├── Datasets/ModelosConTenant.php
├── Feature/{Municipalidades,Invitaciones,Aislamiento,Usuarios,Postulantes,DobleFactor,SoloLectura,
│            Acceso,Auditoria}/
├── Feature/Settings/                  # existente: ProfileUpdateTest se ajusta para postulantes (T102)
├── Arch/                              # modelos con tenant usan BelongsToTenant; sinAislamiento(),
│                                      # withoutGlobalScope(s) y SQL crudo solo en la lista cerrada;
│                                      # slugs reservados frente a las rutas registradas
└── Unit/Rules/
```

**Structure Decision**: Monolito Laravel existente; se respeta la estructura actual de `app/` y se añaden carpetas por tipo (Actions, Enums, Services, Policies) sin crear carpetas base nuevas fuera de `app/`. Las rutas se separan por rol en archivos propios incluidos desde `bootstrap/app.php`.

## Complexity Tracking

| Decisión                                                                                                                                                                                                                                                                                                                                                                      | Por qué es necesaria                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          | Alternativa más simple rechazada porque                                                                                                                                                                                                                                                                                                          |
| ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `users` única con `rol` y `tenant_id` nullable + `postulantes` 1:1 (en vez de dos tablas/guards)                                                                                                                                                                                                                                                                              | Fortify admite un solo guard; el correo único global implementa FR-011a sin código extra                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      | Dos tablas y dos guards obligan a duplicar Fortify (2FA, verificación, reset) y a validar a mano la exclusión de correos                                                                                                                                                                                                                         |
| Scope de `BelongsToTenant` que **falla cerrado** + escape explícito `MunicipalidadActual::sinAislamiento()` con lista cerrada de llamadores                                                                                                                                                                                                                                   | El login, la recuperación de la sesión, el desafío de doble factor, el registro público, las rutas del postulante (cuenta global), el Súper Admin, los comandos de consola y la aceptación de invitaciones consultan sin municipalidad actual; el escape debe existir pero no puede ser silencioso                                                                                                                                                                                                                                                                                                                                                                                                            | El scope que devuelve todas las filas sin contexto (versión anterior de este plan): un middleware omitido o un job sin tenant filtraría datos entre municipalidades. Ahora el olvido produce una excepción, y una prueba de arquitectura impide usar el escape fuera de la lista                                                                 |
| Cobertura de FR-017 (accesibilidad WCAG 2.1 AA: contraste, foco visible, etiquetas, errores anunciados con `aria-live`) y de FR-001a (texto alternativo del logo e iniciales de respaldo ante `onError`) por **revisión manual** (T123 y T126, con lector de pantalla y teclado), no por pruebas Pest. Desviación del Principio VI ("cada requisito MUST tener pruebas Pest") | Son comportamientos que ocurren en el navegador: Pest sobre MySQL ve la respuesta de Inertia, pero no el DOM renderizado por React, ni el contraste, ni el foco, ni el anuncio a lectores de pantalla, ni el evento `onError` de una imagen. Automatizarlos exige un navegador real y una herramienta de auditoría (p. ej. Pest Browser con Playwright, o axe-core), es decir, dependencias nuevas que el Principio V pide evitar en esta feature. Lo que sí es verificable en el servidor tiene Pest: formatos y tamaño del logo (T033), textos en español (T124); la hora de Lima tiene `vp test` o, en su defecto, Pest (T122, T129). El resultado de la revisión manual se anota en la descripción del PR | Pest Browser o axe-core desde el Sprint 1: añaden dependencias e infraestructura de navegador en CI para una feature cuya lógica crítica (aislamiento, invitaciones, 2FA) ya está cubierta por Pest; se reevaluará cuando la feature de postulaciones (asistente de pasos, la pantalla más usada por ciudadanos) justifique pruebas de navegador |
| SQL explícito fuera de `ConfirmarPostulacion` / `RegistrarReclamo` (la Regla 1 de las guías del proyecto prohíbe `DB::table()` y SQL crudo en el dominio): `App\Services\RelojDeBaseDeDatos` y `App\Actions\Invitaciones\AceptarInvitacion`                                                                                                                                   | `RelojDeBaseDeDatos` es el único lugar que lee `CURRENT_TIMESTAMP(6)` del Primary (`ahora()`) y entrega la expresión para comparar columnas (`expresionAhora()`), de modo que ningún vencimiento depende del reloj de PHP. `AceptarInvitacion` necesita un `UPDATE ... WHERE estado = 'pendiente' AND vence_en > CURRENT_TIMESTAMP(6)` condicional para que la invitación se consuma una sola vez sin bloquear filas (R-04); filtra `tenant_id` explícitamente, igual que las dos acciones ya permitidas. La prueba de arquitectura T058 limita el SQL crudo a estas dos clases dentro de `app/`                                                                                                              | Usar `now()` de PHP para los vencimientos (desfase entre servidores y pruebas no deterministas); consumir la invitación con `lockForUpdate()` + `save()` (más bloqueos y más código para el mismo resultado); permitir SQL crudo sin lista cerrada (el aislamiento dejaría de estar vigilado)                                                    |
| Driver `database` para sesión, caché y colas hasta el Sprint 3 (la constitución fija Redis)                                                                                                                                                                                                                                                                                   | Los entornos de desarrollo (Laragon) y de pruebas de los Sprints 1–2 no tienen Redis; el código no depende del driver: la expiración por inactividad guarda la última actividad en la propia sesión y el restablecimiento de 2FA invalida sesiones con `users.sesiones_invalidadas_en`, sin leer la tabla `sessions` ni usar `DB::table()`. En el Sprint 3 se incorpora Redis y migrar es solo cambiar `SESSION_DRIVER`, `CACHE_STORE` y `QUEUE_CONNECTION` en `.env`                                                                                                                                                                                                                                         | Instalar y operar Redis desde el Sprint 1 añade infraestructura que esta feature no necesita aún; atar el código a `sessions.last_activity` o borrar filas de `sessions` impediría migrar a Redis sin cambiar código                                                                                                                             |
