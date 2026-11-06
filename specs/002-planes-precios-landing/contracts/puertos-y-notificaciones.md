# Contratos internos: puertos, servicios, acciones y notificaciones

Se mantienen los de la 001 ([contrato de la 001](../../001-core-multitenant-acceso/contracts/puertos-y-notificaciones.md)). Aquí solo lo nuevo o ampliado.

## Puerto nuevo (Principio V)

```php
// app/Contracts/PostulacionesDelPeriodo.php
interface PostulacionesDelPeriodo
{
    /** Cantidad de postulaciones enviadas en [desde, hasta), en todas las municipalidades. */
    public function contar(CarbonImmutable $desde, CarbonImmutable $hasta): int;
}
```

- Adaptador por defecto: `SinPostulaciones` (ya existe) también implementa este puerto y devuelve `0`. La feature de postulaciones registra el adaptador real.
- Consumidor: `ResumenDePlataforma` (FR-033, FR-036).

## Servicios

| Servicio              | Contrato                                                                                                                                                                                                                                          | Garantía                                                                                                                                                                    |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `CatalogoDePlanes`    | `visibles(): list<PlanPublico>`; `ahorro(Plan, PeriodoContratado): ?int`                                                                                                                                                                          | Solo planes visibles por `orden`; ahorro con enteros (R-24); lectura que puede ir a la réplica                                                                              |
| `FormatoDeSoles`      | `formatear(int $centimos): string`; `formatearCorto(int $centimos): string`; `aCentimos(string $soles): int`                                                                                                                                      | «S/ 2,900.00» (coma para miles, punto decimal, como el SIAF); corto «S/ 2,900» si los céntimos son 0; conversión sin `float` (R-21). Espejo en `resources/js/lib/moneda.ts` |
| `ResumenDePlataforma` | `indicadores(): array{activas:int, postulaciones_mes:int, pendientes: array{correcciones:int, eliminaciones:int, cambios_plan:int, demos:int}, ingreso_anual_estimado_centimos:int, distribucion: list<array{plan:string, municipalidades:int}>}` | Solo agregados y datos de entidades (FR-035); límites del mes con `RelojDeBaseDeDatos` en hora de Lima (FR-036); lecturas a la réplica                                      |
| `MetricasDeUso` (001) | se amplía con `limitesSuperados(Municipalidad, Plan): list<string>`                                                                                                                                                                               | Compara el uso actual con los límites del plan destino (FR-028); reutiliza los criterios de `LimitesDelPlan`                                                                |
| `Auditor` (001)       | sin cambios                                                                                                                                                                                                                                       | Las acciones nuevas pasan `detalle` sin datos personales ni texto libre                                                                                                     |

## Acciones (`app/Actions`)

| Acción                              | Entrada                                                                                | Garantía                                                                                                                                                                       |
| ----------------------------------- | -------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `Planes\GuardarPlan`                | `?Plan`, datos validados, `?int $version`                                              | Transacción; bloqueo optimista por `version`; recomendado único (quita la marca al anterior y la quita al ocultar); auditoría con antes/después solo de lo modificado (FR-005) |
| `Planes\EliminarPlan`               | `Plan`                                                                                 | Solo si no está referido; auditoría `plan.eliminado`                                                                                                                           |
| `Municipalidades\AsignarPlan`       | `Municipalidad`, `Plan`, `PeriodoContratado`, `string $origen`                         | Copia el precio vigente; audita `municipalidad.plan_cambiado`; único escritor de plan/periodo/precio pactado                                                                   |
| `CambiosDePlan\SolicitarCambioPlan` | `User $rrhh`, `Plan`, `PeriodoContratado`, `string $comentario`                        | Municipalidad activa; plan visible; combinación distinta; `UNIQUE` de pendiente ⇒ mensaje claro; hora de la BD; auditoría                                                      |
| `CambiosDePlan\RetirarCambioPlan`   | `SolicitudCambioPlan`, `User`                                                          | Sentencia condicional `estado = pendiente`; auditoría                                                                                                                          |
| `CambiosDePlan\ResolverCambioPlan`  | `SolicitudCambioPlan`, decisión, `?observacion`, `?precioEsperado`, `User $superAdmin` | Una sola resolución; al aprobar, `UPDATE municipalidades ... WHERE estado = 'activa'` en la misma transacción; despacha `CambioPlanResuelto` después del commit                |
| `Demos\RegistrarSolicitudDemo`      | datos validados                                                                        | Guarda con `recibida_en` de la BD y la versión de la política; audita `demo.recibida`; **no** envía correos (FR-017a)                                                          |
| `Demos\AtenderSolicitudDemo`        | `SolicitudDemo`, `?nota`, `User`                                                       | Solo pendiente; auditoría                                                                                                                                                      |
| `Demos\DescartarSolicitudDemo`      | `SolicitudDemo`, `User`                                                                | Solo pendiente; cambia a `descartada` y anonimiza en la misma transacción; auditoría `demo.descartada`                                                                         |
| `Demos\AnonimizarSolicitudDemo`     | `SolicitudDemo`, `?User`                                                               | Idempotente; vacía los datos de contacto; auditoría solo si hubo cambio                                                                                                        |

El filtro anti-spam vive en `Http\Requests\SolicitarDemoRequest` (método `esAutomatizada(): bool`), que el controlador consulta antes de llamar a la acción; un envío automatizado no llega a la acción.

## Comando programado

| Comando                    | Programación                                                            | Garantía                                                                                                                                                                |
| -------------------------- | ----------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `municas:anonimizar-demos` | `routes/console.php`: diario 03:00 hora de Lima, `withoutOverlapping()` | Límite = hora de la BD − `config('municas.demo_conservacion_meses')`; idempotente; recupera días no ejecutados; audita cada ejecución con la cantidad (FR-022, FR-022b) |

## Notificación nueva

| Notificación         | Destinatario                         | Cola                                                                              | Contenido                                                                                                             |
| -------------------- | ------------------------------------ | --------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| `CambioPlanResuelto` | cada RRHH activo de la municipalidad | `ShouldQueue` + `ShouldDispatchAfterCommit`, `ConTenant` con `tenantId` explícito | resultado (aprobada o rechazada); si aprobada: plan, periodo y precio con «incluye IGV»; si rechazada: la observación |

Una falla de envío se reintenta en la cola y no revierte la resolución (FR-030).

## Configuración (`config/municas.php`)

| Clave                         | Valor por defecto                                | Uso                                          |
| ----------------------------- | ------------------------------------------------ | -------------------------------------------- |
| `precios_referenciales`       | `env('MUNICAS_PRECIOS_REFERENCIALES', true)`     | marca «referenciales» en la landing (FR-007) |
| `demo_segundos_minimos`       | `3`                                              | anti-spam (FR-019)                           |
| `demo_conservacion_meses`     | `12`                                             | conservación (FR-022)                        |
| `correo_contacto`             | `env('MUNICAS_CORREO_CONTACTO')`                 | landing y política (FR-022b)                 |
| `politica_privacidad_version` | `'2026-11'` (se amplía la política, Assumptions) | aceptación en demo y registro                |
| `slugs_reservados`            | se añade `demo`                                  | paridad con rutas (001)                      |

## Policies

| Policy                      | Habilidades                            | Regla                                                                                                             |
| --------------------------- | -------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| `PlanPolicy` (001)          | `viewAny/create/update/delete`         | solo `super_admin`; `delete` además exige que no esté referido                                                    |
| `SolicitudCambioPlanPolicy` | `viewAny/create/retirar/resolver`      | `create`/`retirar`: `rrhh` con `tenant_id` igual al de la solicitud; `resolver`: `super_admin`; otro tenant ⇒ 404 |
| `SolicitudDemoPolicy`       | `viewAny/atender/descartar/anonimizar` | solo `super_admin`                                                                                                |
