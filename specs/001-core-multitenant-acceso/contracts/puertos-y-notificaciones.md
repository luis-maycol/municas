# Contratos internos: puertos, servicios y notificaciones

## Puertos (Principio V)

```php
// app/Contracts/PostulacionesAbiertasDelPostulante.php
interface PostulacionesAbiertasDelPostulante
{
    /** Indica si el postulante tiene una postulación enviada en una convocatoria aún abierta. */
    public function existe(Postulante $postulante): bool;
}
```

- Adaptador por defecto: `SinPostulaciones` (devuelve `false`). La feature de postulaciones registra el adaptador real en el contenedor.
- Consumidor en esta feature: `ResolverCorreccionIdentidad` (FR-010c).

```php
// app/Contracts/ConvocatoriasPublicadasDeLaMunicipalidad.php
interface ConvocatoriasPublicadasDeLaMunicipalidad
{
    /** Indica si la municipalidad tiene al menos una convocatoria publicada. */
    public function existe(Municipalidad $municipalidad): bool;
}
```

- Adaptador por defecto: `SinConvocatoriasPublicadas` (devuelve `false`); la feature de convocatorias lo reemplaza.
- Consumidor en esta feature: `CorregirIdentificadorCorto` (FR-002c).

## Servicios de dominio

| Servicio              | Contrato                                                                                                                                                                           | Garantía                                                                                                                                                                                                    |
| --------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `MunicipalidadActual` | `establecer(Municipalidad)`, `obtener(): ?Municipalidad`, `id(): ?int`                                                                                                             | Único punto donde se resuelve el tenant (FR-002b). Singleton por petición; se limpia en cada petición/job.                                                                                                  |
| `LimitesDelPlan`      | `puedeCrearUsuario(Municipalidad): bool`, `puedeCrearConvocatoria(Municipalidad): bool`, `motivoDeRechazo(...)`; `puedeUsarAlmacenamiento(...)` lo añade la feature de expedientes | Las altas consultan el Primary dentro de una transacción que bloquea con `lockForUpdate()` la fila de la `Municipalidad` (nunca una convocatoria; Principio II intacto). El logo no consume almacenamiento. |
| `MetricasDeUso`       | `porMunicipalidad(Municipalidad): array{usuarios:int, convocatorias_activas:int, almacenamiento_bytes:int, plan: array}`                                                           | Solo agregados; sin acceso a expedientes. Puede leer de réplica.                                                                                                                                            |
| `RelojDeBaseDeDatos`  | `ahora(): CarbonImmutable`, `expresionAhora(): Expression`                                                                                                                         | Única fuente de SQL de hora (`CURRENT_TIMESTAMP(6)`); lee del Primary. Junto con `AceptarInvitacion`, la única excepción a «sin SQL crudo».                                                                 |
| `Auditor`             | `registrar(string $accion, ?Model $sujeto, array $detalle = [], ?int $tenantId = null): void`                                                                                      | Solo inserción; actor del usuario autenticado; tenant = municipalidad actual o, en contexto global, el `tenantId` explícito o el derivado del sujeto; nulo solo en acciones de plataforma puras.            |

## Notificaciones por correo (todas en español)

| Notificación                                                | Destinatario                | Cola                                                                                   | Contenido                                                                                                                     |
| ----------------------------------------------------------- | --------------------------- | -------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| `InvitacionRecibida`                                        | invitado                    | `ShouldQueue` + `ShouldDispatchAfterCommit`, propiedad `tenantId`                      | enlace `/invitaciones/{token}` válido 7 días; municipalidad y rol                                                             |
| `DobleFactorRestablecido`                                   | usuario afectado            | ídem; si el afectado es un Súper Admin, `tenantId` nulo y `contextoGlobal = true`      | aviso de restablecimiento; deberá configurar nuevo factor                                                                     |
| `VerificarCorreoNuevo`                                      | correo nuevo del postulante | `ShouldQueue` + `ShouldDispatchAfterCommit`, `tenantId` nulo y `contextoGlobal = true` | enlace de confirmación                                                                                                        |
| `CorreoAnteriorCambiado`                                    | correo anterior             | ídem (contexto global declarado)                                                       | aviso de que el correo fue cambiado                                                                                           |
| `ValidacionCorreccionIdentidad`                             | postulante                  | ídem (contexto global declarado)                                                       | validación por correo de la corrección pedida: dato, valor solicitado y consulta del Súper Admin                              |
| `CorreccionIdentidadResuelta` / `EliminacionCuentaResuelta` | postulante                  | ídem (contexto global declarado)                                                       | resultado de la solicitud y observación; `EliminacionCuentaResuelta` aprobada se envía al correo guardado antes de anonimizar |

Todas usan el trait `ConTenant`. Un `tenantId` nulo solo es válido con `contextoGlobal = true` declarado al construir la notificación; entonces se ejecuta dentro de `MunicipalidadActual::sinAislamiento()` (`ConTenant` está en la lista cerrada de la prueba de arquitectura). Un `tenantId` nulo sin esa declaración lanza `ContextoDeTenantNoDefinidoException` (FR-015a).

El enlace de invitación contiene el token en claro una sola vez; en BD solo existe su SHA-256. Los registros de log y de auditoría no incluyen el token.

## Contrato de Policies

| Policy                | Habilidades                                                                 | Regla común                                                                                                                                   |
| --------------------- | --------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------- |
| `MunicipalidadPolicy` | `viewAny/create/update/corregirIdentificador/suspender/reactivar/darDeBaja` | solo `super_admin`; `corregirIdentificador` además exige que no existan convocatorias publicadas                                              |
| `UserPolicy`          | `viewAny/view/create/update/desactivar/reactivar/restablecerDobleFactor`    | actor `rrhh` y `actor.tenant_id === usuario.tenant_id`; no sobre sí mismo para desactivar/restablecer; Súper Admin solo para RRHH/Súper Admin |
| `InvitacionPolicy`    | `create/reemitir`                                                           | actor `rrhh` del mismo `tenant_id` o `super_admin`                                                                                            |
| `PostulantePolicy`    | `view/update/postular`                                                      | dueño; `postular` exige `email_verified_at` (FR-012)                                                                                          |
| `PlanPolicy`          | CRUD                                                                        | solo `super_admin`                                                                                                                            |

Toda Policy de recurso con tenant vuelve a comparar `tenant_id`; si no coincide, el controlador responde 404 (no 403).
