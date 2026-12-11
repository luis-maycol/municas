# Contrato de avisos por correo (US1)

## Notificaciones — `app/Notifications`

Todas heredan de `AvisoAlPostulante` (abstracta): `extends Notification implements ShouldDispatchAfterCommit, ShouldQueueAfterCommit`, `use ConTenant, Queueable`, `via()` = `['mail']`, cola por defecto, `backoff()` = `[60, 300]` (R-118).

| Clase                   | Constructor (solo IDs)                                   | `tipo()`                | `referencia()`   |
| ----------------------- | -------------------------------------------------------- | ----------------------- | ---------------- |
| `PostulacionRecibida`   | `int $tenantId, int $postulacionId`                      | `PostulacionRecibida`   | `postulacionId`  |
| `ResultadosPublicados`  | `int $tenantId, int $postulacionId, int $publicacionId`  | `ResultadosPublicados`  | `publicacionId`  |
| `ReclamoResuelto`       | `int $tenantId, int $postulacionId, int $reclamoId`      | `ReclamoResuelto`       | `reclamoId`      |
| `ConvocatoriaConcluida` | `int $tenantId, int $postulacionId, int $convocatoriaId` | `ConvocatoriaConcluida` | `convocatoriaId` |

`AvisoAlPostulante::shouldSend(object $notifiable, string $channel): bool` → `RegistroDeAvisos::reclamar($this->tenantId, $this->postulacionId, $this->tipo(), $this->referencia(), (string) $this->id)` (R-119).

Contenido y enlaces: tabla de R-121. Asunto `«<etiqueta de TipoAviso> · <código>»`. Trato neutro. Prohibido en el cuerpo: puntajes, orden de mérito, condición, DNI, nombres del postulante, observaciones, textos de reclamo o respuesta, archivos.

## Servicio — `app/Services/RegistroDeAvisos.php`

| Método                                                                                                        | Contrato                                                                                                                                                              |
| ------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `reclamar(int $tenantId, int $postulacionId, TipoAviso $tipo, int $referencia, string $notificacionId): bool` | `insertOrIgnore` en `avisos_enviados` (con `tenant_id` explícito y `created_at` de la BD); relee del Primary; `true` si la fila es de ese UUID y `enviado_en` es nulo |
| `marcarEnviado(string $notificacionId): void`                                                                 | `UPDATE … SET enviado_en = <hora de la BD> WHERE notificacion_id = ? AND enviado_en IS NULL`                                                                          |

## Listener — `app/Listeners/MarcarAvisoEnviado.php`

Escucha `Illuminate\Notifications\Events\NotificationSent`; si `$event->notification instanceof AvisoAlPostulante`, llama `RegistroDeAvisos::marcarEnviado($event->notification->id)`. Descubierto automáticamente (como los listeners existentes de `app/Listeners`).

## Trabajos en cola — `app/Jobs`

Ambos: `ShouldQueue`, `ShouldDispatchAfterCommit`, `ConTenant`, solo IDs, cola por defecto (Regla 5).

| Job                           | Constructor                          | Hace                                                                                                                                                                                                                                           |
| ----------------------------- | ------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `AvisarResultadosPublicados`  | `int $tenantId, int $publicacionId`  | Lee la publicación del Primary. Si `numero = 1`, todas sus filas de `resultados_publicados`; si no, solo `puede_reclamar = true`. En lotes de 200 (`chunkById`), `notify(new ResultadosPublicados(...))` al `User` del postulante de cada fila |
| `AvisarConvocatoriaConcluida` | `int $tenantId, int $convocatoriaId` | Postulaciones de la convocatoria con estado `enviada`, en lotes de 200, `notify(new ConvocatoriaConcluida(...))`                                                                                                                               |

Un reintento del job vuelve a encolar notificaciones con UUID nuevos: `shouldSend` las descarta (R-119).

## Cambios en acciones existentes (sin cambiar reglas, retornos ni firma pública)

| Acción                               | Línea agregada (dentro de la transacción)                                                                                                     |
| ------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------- |
| `Postulaciones\ConfirmarPostulacion` | en `registrarVersion()`, si `$anterior === 0`: `$postulacion->postulante->user->notify(new PostulacionRecibida($tenantId, $postulacion->id))` |
| `Evaluacion\PublicarEtapa`           | tras insertar los resultados: `AvisarResultadosPublicados::dispatch($convocatoria->tenant_id, $id)`                                           |
| `Reclamos\ResolverReclamo`           | tras auditar: `notify(new ReclamoResuelto(...))` al `User` del postulante de `$resuelto->postulacion`                                         |
| `Evaluacion\ConcluirConvocatoria`    | tras auditar: `AvisarConvocatoriaConcluida::dispatch($convocatoria->tenant_id, $convocatoria->id)`                                            |
| `Evaluacion\DeclararDesierta`        | igual que `ConcluirConvocatoria`                                                                                                              |

## Pruebas (Pest sobre MySQL, `Notification::fake()`)

| Archivo                                              | Cubre                                                                                                                                                                                                                                                           |
| ---------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `tests/Feature/Avisos/PostulacionRecibidaTest.php`   | primer envío ⇒ 1 aviso; envío repetido, corrección y reenvío ⇒ 0 nuevos; envío rechazado por plazo ⇒ 0 (FR-001, FR-008)                                                                                                                                         |
| `tests/Feature/Avisos/ResultadosPublicadosTest.php`  | primera publicación ⇒ todas las filas (incluidos los «No apto» de finales); republicación ⇒ solo `puede_reclamar`; republicación sin cambios ⇒ 0; publicación repetida ⇒ 0; otra convocatoria ⇒ 0; plazo en hora de Lima en el texto (FR-002, FR-003)           |
| `tests/Feature/Avisos/ReclamoResueltoTest.php`       | fundado e infundado ⇒ 1 aviso con número y sentido, sin la respuesta; resolución rechazada ⇒ 0 (FR-004)                                                                                                                                                         |
| `tests/Feature/Avisos/ConvocatoriaConcluidaTest.php` | concluir y declarar desierta ⇒ 1 por postulación enviada; retiradas ⇒ 0; sin postulaciones ⇒ 0 (FR-005)                                                                                                                                                         |
| `tests/Feature/Avisos/IdempotenciaTest.php`          | correr dos veces cada job de reparto ⇒ un solo aviso por postulación; `shouldSend` con el mismo UUID tras una falla ⇒ `true`; con otro UUID ⇒ `false`; `NotificationSent` marca `enviado_en` (FR-010, SC-001)                                                   |
| `tests/Feature/Avisos/ContenidoTest.php`             | cada `toMail()->render()` sin DNI, puntajes, observaciones, textos de reclamo ni otra municipalidad; asunto con el código; enlaces a rutas con sesión y sin tokens (FR-006, FR-007, FR-013, SC-002)                                                             |
| `tests/Feature/Avisos/FallaDeEnvioTest.php`          | con la acción en una transacción que se revierte ⇒ 0 avisos; con `Queue::fake()` la acción responde igual y solo encola; el job del aviso con un transporte que falla lanza la excepción y deja la acción y `enviado_en` nulo intactos (FR-008, FR-009, SC-003) |
| `tests/Datasets/ModelosConTenant.php`                | `AvisoEnviado` agregado (aislamiento, Principio I)                                                                                                                                                                                                              |
| `tests/Feature/Auth/TextosEnEspanolTest.php`         | sin cambios: ya vigila el trato neutro de `app/Notifications`                                                                                                                                                                                                   |
