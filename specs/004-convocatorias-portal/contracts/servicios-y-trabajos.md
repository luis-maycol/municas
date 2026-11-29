# Contrato de servicios, comandos y trabajos

Puertos internos y procesos en segundo plano de la feature 004. Las integraciones externas (almacenamiento) quedan detrás de una interfaz (Principio V).

## `App\Services\AlmacenDeDocumentos` (puerto del almacenamiento)

Único lugar que conoce el disco `archivos`, las claves y las URL temporales. Las acciones, el job y los controladores no llaman a `Storage` directamente.

| Método                                                                                                                        | Devuelve                                            | Notas                                                                                        |
| ----------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------- | -------------------------------------------------------------------------------------------- |
| `claveNueva(Convocatoria $convocatoria): string`                                                                              | `tenants/{tenant_id}/convocatorias/{id}/{uuid}.pdf` | Regla 4                                                                                      |
| `urlDeSubida(string $clave, int $tamanoBytes): array{url: string, headers: array<string, string>, vence_en: CarbonImmutable}` | URL prefirmada `PUT` de 15 min desde `REQUEST_TIME` | `temporaryUploadUrl` con `ContentType: application/pdf`                                      |
| `urlDeDescarga(DocumentoConvocatoria $documento): string`                                                                     | URL temporal `GET` de 5 min desde `REQUEST_TIME`    | `ResponseContentDisposition: attachment; filename=…`, `ResponseContentType: application/pdf` |
| `tamano(string $clave): ?int`                                                                                                 | bytes o `null` si no existe                         |                                                                                              |
| `abrir(string $clave)`                                                                                                        | recurso de lectura por partes                       | Para la huella sin cargar el archivo en memoria                                              |
| `borrar(string $clave): void`                                                                                                 |                                                     | Solo pendientes, rechazados o de borradores eliminados (R-67)                                |

Adaptadores por configuración: `s3` contra R2 en producción, `local` en desarrollo, `Storage::fake('archivos')` en pruebas.

## `App\Services\CatalogoDeConvocatorias` (lectura pública, R-69 y R-70)

| Método                                                                                         | Notas                                                                                                              |
| ---------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------ |
| `indice(): list<ResumenPublico>`                                                               | Desde la caché; si falla o falta, del Primary. Todas las convocatorias que no son borrador                         |
| `listar(FiltrosDelPortal $filtros, CarbonImmutable $ahora, int $pagina): LengthAwarePaginator` | Filtra, calcula el estado efectivo, ordena según FR-029 y pagina (20) sobre `indice()`                             |
| `detalle(string $slug, int $id): ?DetallePublico`                                              | Desde la caché por id; `null` ⇒ 404 si no existe, es borrador o no es de ese slug                                  |
| `documento(string $slug, int $convocatoriaId, int $documentoId): ?DocumentoConvocatoria`       | Sin caché: verificado, vigente y de una convocatoria no borrador                                                   |
| `olvidarIndice(): void` · `olvidarDetalle(int $id): void`                                      | Se llaman con `DB::afterCommit()`; una falla de la caché se reporta y el vencimiento (3 600 s) acota el dato viejo |

Lee dentro de `MunicipalidadActual::sinAislamiento()` y está en la lista cerrada de la prueba de arquitectura. Interruptor `config('municas.cache_convocatorias')`.

**Quién invalida**: `PublicarConvocatoria`, `EditarConvocatoria`, `GuardarPuesto`, `QuitarPuesto`, `GuardarCronograma`, `CambiarEtapasPosteriores`, `GuardarEvaluacion`, `RegistrarProrroga`, `CancelarConvocatoria`, `PublicarComunicado`, `VerificarDocumento` (si la convocatoria no es borrador), el comando de transiciones, y de la 001: `SuspenderMunicipalidad`, `ReactivarMunicipalidad`, `DarDeBajaMunicipalidad`, la edición de la municipalidad (razón social, logo) y `CorregirIdentificadorCorto`. Una prueba recorre esta lista.

## `App\Services\EstadoEfectivo` (R-64)

`de(array{estado: EstadoConvocatoria, postulacion_inicio_en: ?CarbonImmutable, postulacion_cierre_en: ?CarbonImmutable, curricular_inicio_en: ?CarbonImmutable} $datos, CarbonImmutable $ahora): EstadoConvocatoria`. Pura y sin consultas; también devuelve `edicionPermitida()` (`libre`, `con_fe_de_erratas`, `solo_posteriores`, `ninguna`) para la interfaz, que nunca reemplaza la guarda en la BD.

## `App\Services\DiasHabiles` (R-81)

`entre(CarbonImmutable $inicio, CarbonImmutable $fin): int`, en hora de Lima, ambos días incluidos, lunes a viernes, sin feriados. Mínimo en `config('municas.difusion_minima_dias_habiles')`.

## `App\Services\LimitesDelPlan` (de la 001, ampliado, R-77)

- `puedePublicarConvocatoria(Municipalidad $municipalidad): bool` reemplaza a `puedeCrearConvocatoria()`; se llama dentro de la transacción que bloqueó la fila de la municipalidad.
- `soloConvocatoriasActivas(Builder $consulta): Builder`, criterio único que también usa `MetricasDeUso`.
- `motivoDeRechazoConvocatorias(Municipalidad $municipalidad): string` y `resumenDeConvocatorias(): array{maximo: int, en_uso: int, puede_publicar: bool}`.

## Comandos programados (`routes/console.php`)

| Comando                                 | Frecuencia                                              | Qué hace                                                                                                                      |
| --------------------------------------- | ------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| `municas:avanzar-convocatorias`         | `everyMinute()->withoutOverlapping()`                   | Las tres transiciones de R-65 en orden, con la hora de la BD; auditoría por fila; invalida la caché si cambió algo. Repetible |
| `municas:limpiar-documentos-pendientes` | `dailyAt('03:30')` hora de Lima, `withoutOverlapping()` | Borra filas `pendiente` de más de 24 h (hora de la BD) y sus objetos (R-67). Repetible                                        |

## Trabajo en cola: `App\Jobs\VerificarDocumento`

- `ShouldQueue` y `ShouldDispatchAfterCommit`; usa `ConTenant` con `tenantId` explícito (Regla 5); `tries = 3` con espera creciente.
- Pasos: tamaño real ≤ 10 MB; primeros bytes `%PDF-`; SHA-256 leyendo por partes; `verificado` con `tamano_bytes`, `sha256` y `verificado_en` (hora de la BD), o `rechazado` con motivo y borrado del objeto. Si reemplaza a otro documento, marca el anterior `reemplazado_en` en la misma transacción.
- Un documento que ya no está `pendiente` (job repetido) no se toca.
- Auditoría `documento.verificado` o `documento.rechazado`. Invalida la caché del portal si la convocatoria no es borrador.

## Acciones (`app/Actions/Convocatorias/`)

`CrearConvocatoria`, `EditarConvocatoria`, `EliminarBorrador`, `CopiarConvocatoria`, `GuardarPuesto`, `QuitarPuesto`, `OrdenarPuestos`, `GuardarCronograma`, `CambiarEtapasPosteriores`, `GuardarEvaluacion`, `GuardarComite`, `ReemplazarMiembroComite`, `IniciarSubidaDeDocumento`, `ConfirmarSubidaDeDocumento`, `PublicarConvocatoria`, `RegistrarProrroga`, `CancelarConvocatoria`, `PublicarComunicado`. Cada una: una transacción, la guarda condicional de R-66 como primera sentencia, auditoría y, si corresponde, invalidación de la caché después del commit.
