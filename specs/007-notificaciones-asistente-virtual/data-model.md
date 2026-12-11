# Data Model: Notificaciones por correo y asistente virtual público

Una sola tabla nueva, aditiva, y un enum. El asistente no guarda nada: su contexto es una vista derivada y en caché del catálogo de la 004 (R-122), y la conversación vive solo en la página del visitante (FR-024).

Convenciones de siempre: `#[Table('…')]` explícito (pluralizador en español, Regla 10), fechas en UTC con microsegundos y mostradas en `America/Lima`, FK con `restrictOnDelete` (las postulaciones nunca se borran: la retención las anonimiza, R-114).

## Enum nuevo — `app/Enums/TipoAviso.php`

| Caso                    | Valor                    | Etiqueta (asunto)      | Referencia del hecho |
| ----------------------- | ------------------------ | ---------------------- | -------------------- |
| `PostulacionRecibida`   | `postulacion_recibida`   | Postulación recibida   | `postulaciones.id`   |
| `ResultadosPublicados`  | `resultados_publicados`  | Resultados publicados  | `publicaciones.id`   |
| `ReclamoResuelto`       | `reclamo_resuelto`       | Reclamo resuelto       | `reclamos.id`        |
| `ConvocatoriaConcluida` | `convocatoria_concluida` | Convocatoria concluida | `convocatorias.id`   |

## `avisos_enviados` — `App\Models\AvisoEnviado`

Registro de que un aviso se reclamó y, luego, se envió (R-119). Sin contenido del correo ni dirección (FR-011).

| Columna           | Tipo                                       | Reglas                                                                                      |
| ----------------- | ------------------------------------------ | ------------------------------------------------------------------------------------------- |
| `id`              | bigint unsigned PK                         |                                                                                             |
| `tenant_id`       | FK → `municipalidades`, `restrictOnDelete` | `BelongsToTenant`; se fija explícito en el `insertOrIgnore` (no pasa por eventos de modelo) |
| `postulacion_id`  | FK → `postulaciones`, `restrictOnDelete`   |                                                                                             |
| `tipo`            | varchar(40)                                | cast a `TipoAviso`                                                                          |
| `referencia`      | bigint unsigned                            | ID del hecho según el tipo (sin FK: apunta a tablas distintas según el tipo)                |
| `notificacion_id` | char(36)                                   | UUID de la notificación que reclamó el envío; los reintentos del mismo job lo comparten     |
| `enviado_en`      | datetime(6) nullable                       | hora de la BD al recibir `NotificationSent`; nulo = reclamado y aún sin confirmar           |
| `created_at`      | datetime(6)                                | hora de la BD                                                                               |

Índices:

- `UNIQUE (postulacion_id, tipo, referencia)` — la garantía de FR-010 (Principio IV).
- `INDEX (tenant_id, tipo, referencia)` — consultas de pruebas y de soporte («¿a quiénes les llegó el aviso de esta publicación?»).
- `INDEX (notificacion_id)` — el `UPDATE` de `RegistroDeAvisos::marcarEnviado()` (listener de `NotificationSent`) busca la fila por el UUID de la notificación; sin el índice recorrería la tabla en cada correo enviado.

Sin `updated_at`: la única actualización es `enviado_en`. Sin Policy ni controlador: no se expone por HTTP. Entra al dataset `modelos_con_tenant` (aislamiento) y tiene fábrica con los estados `reclamado()` y `enviado()`.

### Ciclo de vida de una fila

```text
(no existe) --shouldSend: insertOrIgnore con mi UUID--> reclamado (enviado_en = NULL)
reclamado --NotificationSent--> enviado (enviado_en = hora de la BD)
reclamado --falla del envío--> reclamado (el reintento del mismo job, con el mismo UUID, vuelve a intentar)
cualquier estado --otra notificación del mismo hecho (otro UUID)--> sin cambios; shouldSend = false
```

## Tablas existentes que se leen sin cambiar columnas

| Tabla                   | Uso en la 007                                                                                                            |
| ----------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| `postulaciones`         | destinatario (`postulante_id` → `postulantes.user_id` → `users.email`), código visible, puesto vigente                   |
| `publicaciones`         | etapa, `numero` (1 = primera publicación), plazo de reclamos                                                             |
| `resultados_publicados` | postulaciones incluidas; `puede_reclamar` = cambió respecto de la publicación anterior (republicación, FR-032 de la 006) |
| `reclamos`              | `numeroVisible()`, estado (fundado o infundado), etapa de su publicación                                                 |
| `convocatorias`         | código, objeto, estado final; nombre de la municipalidad por `tenant_id`                                                 |

## Configuración — `config/municas.php`

| Clave                         | Valor por defecto                     | Uso                                                                         |
| ----------------------------- | ------------------------------------- | --------------------------------------------------------------------------- |
| `asistente_url`               | `env('MUNICAS_ASISTENTE_URL')` (nulo) | URL del Worker para el widget; nula o vacía ⇒ sin botón (R-128)             |
| `asistente_cache_segundos`    | `300`                                 | vigencia del contexto en caché (FR-021)                                     |
| `asistente_max_convocatorias` | `50`                                  | tope del índice compacto del contexto (R-122)                               |
| `slugs_reservados`            | + `asistente`                         | la ruta del borde `<DOMINIO>/asistente/*` taparía esa municipalidad (R-123) |

No hay variables nuevas de correo (FR-014).

## Worker — `workers/asistente/wrangler.jsonc` (sin almacenamiento)

| Clave           | Valor                                                                                                                                                                                                                 |
| --------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `ai`            | binding `AI`                                                                                                                                                                                                          |
| `ratelimits`    | `LIMITE_MINUTO` (`namespace_id` `"7001"`, 10 por 60 s) y `LIMITE_RAFAGA` (`"7002"`, 4 por 10 s)                                                                                                                       |
| `vars`          | `MODELO` = `@cf/google/gemma-4-26b-a4b-it`, `RUTA_CONTEXTO` = `/convocatorias/contexto-asistente`; `URL_CONTEXTO` opcional (solo en desarrollo, con `--var`; por defecto, el origen de la petición + `RUTA_CONTEXTO`) |
| `routes`        | `<DOMINIO>/asistente/*` con `zone_name` `<DOMINIO>`                                                                                                                                                                   |
| `workers_dev`   | `false`                                                                                                                                                                                                               |
| `observability` | `enabled: false` (sin registro de conversaciones, FR-024)                                                                                                                                                             |

Sin D1, KV, R2 ni Durable Objects.
