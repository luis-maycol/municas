# Research: Convocatorias CAS y portal público

Decisiones técnicas de la feature 004. La numeración sigue la de las features anteriores (la 003 terminó en R-61). Cada decisión cita los requisitos de [spec.md](./spec.md) que resuelve.

## R-62 Catálogo geográfico: departamentos y provincias del INEI (FR-030)

- **Decisión**: dos tablas de plataforma, `departamentos` (25: los 24 departamentos y la Provincia Constitucional del Callao, con su código de 2 dígitos) y `provincias` (196, con su código de 4 dígitos y su departamento). Sin distritos. Se cargan con una **migración de datos** que lee un archivo versionado en el repositorio, `database/data/ubigeo-provincias.csv` (`codigo_provincia,provincia,codigo_departamento,departamento`; carpeta aprobada por el usuario el 2026-11-25), y hace `upsert` por código. Es idempotente y no duplica filas. Como `deploy/desplegar.sh` ya corre `migrate`, la carga llega a producción sola, y las pruebas (`RefreshDatabase`) tienen el catálogo sin pasos extra (R-78). Si el INEI crea una provincia, se actualiza el CSV y se agrega otra migración que vuelve a hacer el mismo `upsert`; nunca se edita una migración que ya corrió.
- **Fuente**: la codificación de ubigeo del Instituto Nacional de Estadística e Informática (INEI), no la de RENIEC, que usa otros códigos. Registro de la fuente (lo completa la tarea que crea el CSV; hoy el archivo no existe y nada se ha descargado):

    | Campo             | Valor                                                                                                                                                                                                                                                                                                        |
    | ----------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
    | Fuente principal  | INEI: Sistema de Información Distrital (consulta en gob.pe) o el Directorio Nacional de Municipalidades Provinciales, Distritales y de Centros Poblados, en su edición más reciente; se anota cuál se usó                                                                                                    |
    | Edición o versión | _pendiente: se anota al generar el CSV_                                                                                                                                                                                                                                                                      |
    | Fecha de consulta | _pendiente: se anota al generar el CSV_                                                                                                                                                                                                                                                                      |
    | Cotejo            | _pendiente_: otra lista con codificación INEI (por ejemplo, el listado de población por departamento, provincia y distrito con ubigeo del INEI, o el paquete `ubigeo` de jmcastagnetto, que declara usar la codificación INEI); se anota cuál y el resultado (diferencias encontradas y cómo se resolvieron) |

    La misma información va en un comentario al inicio de la migración de datos. Los listados de terceros solo sirven para cotejar, nunca como fuente. Una prueba comprueba 25 departamentos y 196 provincias, códigos únicos y que cada provincia empieza con el código de su departamento.

- **Relación con la municipalidad**: `municipalidades` gana una columna generada `provincia_codigo CHAR(4) AS (LEFT(ubigeo, 4)) STORED` con índice. No lleva clave foránea, porque una municipalidad ya registrada con un ubigeo fuera del catálogo haría fallar la migración; la regla `Ubigeo` de la 001 se amplía para exigir, al registrar o editar, que la provincia del ubigeo exista en el catálogo. Si falta (solo datos anteriores), el portal muestra «Provincia no registrada» y el filtro no la ofrece.
- **Por qué solo provincias**: el filtro del portal es por provincia (FR-030) y el nombre del distrito ya está en la razón social. Los 1 890 distritos agregarían datos que nadie usa.
- **Modelos**: `Departamento` y `Provincia` son datos de plataforma sin `tenant_id`; son los únicos modelos nuevos sin `BelongsToTenant` (R-79).
- **Alternativas rechazadas**: un paquete de ubigeos (dependencia nueva no aprobada); una API del INEI en tiempo de ejecución (un tercero en la ruta del portal); el JSON de un repositorio de terceros como fuente (sin garantía de que coincida con el INEI).

## R-63 Cronograma como columnas de `convocatorias` (FR-007, FR-008, FR-010)

- **Decisión**: las ocho etapas de FR-007 son fijas, así que se guardan como 14 columnas `DATETIME(6)` en UTC en la propia tabla `convocatorias` (`difusion_inicio_en`, `difusion_fin_en`, `postulacion_inicio_en`, `postulacion_cierre_en`, `curricular_inicio_en`, `curricular_fin_en`, `resultados_curriculares_en`, `reclamos_inicio_en`, `reclamos_fin_en`, `absolucion_inicio_en`, `absolucion_fin_en`, `entrevista_inicio_en`, `entrevista_fin_en`, `resultados_finales_en`). Pueden ser nulas en borrador; para publicar todas son obligatorias.
- **Orden en MySQL (Principio IV)**: un `CHECK` por par consecutivo (`inicio < fin` dentro de la etapa e `inicio ≥ fin anterior` entre etapas). Con columnas nulas el `CHECK` no se evalúa, así que un borrador incompleto se guarda; un cronograma completo fuera de orden nunca entra. La validación en PHP (`CronogramaRequest` y la acción) da el mensaje por etapa; el `CHECK` es la red de seguridad.
- **Por qué no una tabla de etapas**: el comando de transiciones (R-65), los filtros y el estado efectivo (R-64) leen tres o cuatro fechas por convocatoria; como columnas son un `WHERE` simple y un índice, sin `JOIN`. Una tabla `etapas_cronograma` solo tendría sentido con etapas configurables, que la spec deja fuera (Assumptions).
- **Hora de Lima**: el formulario envía fecha y hora locales (`2026-12-10T08:00`); el `FormRequest` las interpreta en `America/Lima` y las convierte a UTC. Perú no tiene horario de verano. La respuesta al cliente lleva UTC ISO 8601 y la interfaz formatea con `resources/js/lib/fecha.ts`.

## R-64 Estado guardado y estado efectivo (FR-017, FR-018a)

- **Decisión**: `convocatorias.estado` guarda el estado que dejaron las acciones y el comando (enum `EstadoConvocatoria` de 8 casos). Lo que ve cualquier persona sale de `EstadoEfectivo::de(Convocatoria|array $datos, CarbonImmutable $ahora)`, una función pura que adelanta el estado guardado según las fechas: `publicada` → `en_postulacion` si `ahora ≥ postulacion_inicio_en`; → `cerrada` si `ahora ≥ postulacion_cierre_en`; `cerrada` → `en_evaluacion` si `ahora ≥ curricular_inicio_en`. Los estados finales, `borrador` y `en_evaluacion` no se adelantan. Así el portal nunca muestra abierta una convocatoria cerrada aunque el comando vaya atrasado.
- **Hora**: `$ahora` es `RelojDeBaseDeDatos::ahora()`, una lectura por petición (un `SELECT CURRENT_TIMESTAMP(6)` sin tablas, del Primary). Es la misma hora que viaja a la cuenta regresiva (R-71). Esa consulta cuesta microsegundos y no compite con las escrituras; se mide en la prueba de carga (SC-003, quickstart).
- **Filtro por estado**: el portal filtra por estado efectivo, calculado sobre el índice en memoria (R-69), no por la columna guardada.
- **Regla de uso**: toda decisión que dependa del estado (editar, prorrogar, cancelar, publicar comunicados) MUST tomarse con una sentencia condicional sobre las fechas y `expresionAhora()` (R-66), no con el estado efectivo calculado en PHP, que solo sirve para mostrar.
- **Alternativas rechazadas**: un `CASE` en SQL para el estado efectivo (SQL crudo fuera de la lista cerrada de la prueba de arquitectura); confiar solo en el comando (depende del cron, contra FR-018a); la hora de PHP (prohibida por la prueba `now(`).

## R-65 Transiciones automáticas: comando cada minuto (FR-018)

- **Decisión**: comando `municas:avanzar-convocatorias`, programado en `routes/console.php` con `->everyMinute()->withoutOverlapping()`. Corre en contexto global (`Console/Commands/*` ya está en la lista cerrada de `sinAislamiento()`). Por cada transición, en este orden: (1) `publicada → en_postulacion` con `postulacion_inicio_en <= ahora`; (2) `en_postulacion → cerrada` con `postulacion_cierre_en <= ahora`; (3) `cerrada → en_evaluacion` con `curricular_inicio_en <= ahora`. Cada paso lee los `id` candidatos y luego actualiza con `whereKey($ids)->where('estado', $desde)->where($columna, '<=', $reloj->expresionAhora())`, de modo que una prórroga simultánea gana: si el cierre ya cambió, la fila no cumple el `WHERE` y no se toca.
- **Puesta al día e idempotencia**: el orden de los pasos deja una convocatoria publicada con el cierre vencido en `cerrada` en la misma corrida; una segunda corrida no encuentra filas. Por cada fila cambiada se audita `convocatoria.transicion_automatica` con `tenant_id` explícito, estado anterior y nuevo, y la hora del cronograma que la provocó.
- **Después del commit**: si cambió alguna fila, se borra la caché del portal (R-69).
- **Plazo**: con el cron cada minuto, la transición ocurre a lo sumo unos 60 s después de la hora del cronograma (FR-018, SC-005); el estado efectivo (R-64) cubre ese minuto.
- **Pruebas**: se crean convocatorias con fechas relativas a `SELECT CURRENT_TIMESTAMP(6)` (no `travelTo()`), se ejecuta el comando dos veces y se compara.
- **Alternativas rechazadas**: un job programado por convocatoria a la hora exacta (se pierde con una prórroga o si la cola cae); eventos de MySQL (`CREATE EVENT`: lógica fuera de la aplicación, sin auditoría ni pruebas Pest).

## R-66 Guardas de tiempo y de concurrencia sin bloquear la convocatoria (FR-006, FR-006a, FR-020, FR-022 a FR-024)

- **Decisión**: cada acción que cambia una convocatoria (editar, publicar, prorrogar, cancelar, comunicado, comité, documentos) abre una transacción y su primera sentencia es un `UPDATE` condicional que sube `version` solo si se cumplen, en la base de datos, todas sus condiciones: `version` igual a la que leyó el formulario (bloqueo optimista, como en planes de la 002), el estado permitido y la condición de hora con `expresionAhora()`. Por ejemplo, editar puestos: `estado IN ('borrador','publicada') AND (estado = 'borrador' OR postulacion_inicio_en > CURRENT_TIMESTAMP(6))`. Si actualiza 0 filas, la acción relee y responde con el motivo (cambió en otra pestaña, o la postulación ya empezó). Nunca `lockForUpdate()` sobre `convocatorias` (Principio II).
- **Cierre inmutable (FR-022)**: la prórroga actualiza con `WHERE postulacion_cierre_en < :nuevo AND :nuevo > CURRENT_TIMESTAMP(6)`; ninguna otra acción escribe `postulacion_inicio_en` ni `postulacion_cierre_en` fuera de borrador o de `publicada` antes del inicio (bajo fe de erratas, FR-006). Una prueba recorre todas las acciones de `App\Actions\Convocatorias` y verifica que ninguna adelanta el cierre de una convocatoria en postulación.
- **Límite del plan (FR-020)**: publicar bloquea la fila de `municipalidades` (`lockForUpdate()` sobre la municipalidad, el patrón que ya usa `LimitesDelPlan` para usuarios, permitido porque no es la convocatoria), cuenta las convocatorias en `publicada`, `en_postulacion`, `cerrada` y `en_evaluacion` del Primary y luego hace el `UPDATE` condicional `estado = 'borrador'`. Dos publicaciones simultáneas se ordenan en ese bloqueo y la segunda ve el conteo nuevo.
- **Alternativas rechazadas**: un trigger de MySQL que impida bajar el cierre (con el binlog activo exige `SUPER` o `log_bin_trust_function_creators`, y deja una regla de negocio fuera de las pruebas de la aplicación); `lockForUpdate()` sobre la convocatoria (prohibido).

## R-67 Archivos: bucket privado `municas-archivos` en R2 con URL prefirmadas (FR-015, FR-016, Regla 4)

- **Decisión**: disco `archivos` en `config/filesystems.php`. En producción usa el driver `s3` (`league/flysystem-aws-s3-v3`, la dependencia aprobada) contra el bucket privado nuevo `municas-archivos` de Cloudflare R2, separado de `municas-respaldos`, con región `auto`, `endpoint` de la cuenta de R2 y `use_path_style_endpoint`. En local usa el driver `local` (`storage/app/archivos`, `serve => true`), que también admite `temporaryUrl` y `temporaryUploadUrl` en Laravel 13. En las pruebas, `Storage::fake('archivos')`. Las credenciales van en variables propias (`R2_ARCHIVOS_*`, quickstart), no en las `AWS_*` genéricas.
- **Subida (Regla 4: los PDF nunca pasan por PHP)**:
    1. RRHH pide subir un documento (nombre, tipo, tamaño declarado ≤ 10 MB). La acción crea la fila `documentos_convocatoria` en estado `pendiente` con su clave `tenants/{tenant_id}/convocatorias/{convocatoria_id}/{uuid}.pdf` y responde con `Storage::disk('archivos')->temporaryUploadUrl()` (15 min) y sus cabeceras.
    2. El navegador hace `PUT` directo al bucket con `Content-Type: application/pdf` y muestra el progreso.
    3. RRHH confirma la subida; la acción despacha `VerificarDocumento` (`ShouldDispatchAfterCommit`, `tenant_id` explícito con `ConTenant`).
    4. El job consulta el tamaño real (≤ 10 MB), lee los primeros bytes (`%PDF-`), calcula SHA-256 leyendo el objeto por partes y marca el documento `verificado`, o `rechazado` con motivo y borra el objeto.
       Publicar exige las bases `verificado`.
- **CORS**: el bucket necesita una regla que permita `PUT` desde `https://<DOMINIO>` con la cabecera `content-type` (tarea manual en quickstart). Sin CORS, el navegador bloquea la subida.
- **Huérfanos**: un comando diario, `municas:limpiar-documentos-pendientes`, borra las filas `pendiente` de más de 24 h (hora de la BD) y sus objetos.
- **Respaldo**: los respaldos de la 003 cubren MySQL y `storage/app` del servidor, no R2. Las bases son documentos públicos que la municipalidad conserva en su expediente físico; la durabilidad de R2 basta para esta feature. Para no perder nada por error de la aplicación, ningún documento `verificado` de una convocatoria que salió de borrador se borra (los reemplazos dejan el anterior marcado `reemplazado_en`). El respaldo del bucket se decide en la 005, con los expedientes. Ojo: el nombre del bucket coincide con el prefijo de los archivos de respaldo `municas-archivos-<fecha>.tar.gz.age` del bucket `municas-respaldos`; son cosas distintas.
- **Alternativas rechazadas**: subir por PHP con `UploadedFile` (contra la Regla 4 y el Principio III, aunque sean 10 MB); un bucket público o un dominio público de R2 (expone borradores y documentos rechazados).

## R-68 Descarga pública: redirección a una URL temporal (FR-016)

- **Decisión**: `GET /{municipalidad}/convocatorias/{convocatoria}/documentos/{documento}` comprueba que la convocatoria no sea borrador, que el documento sea suyo, esté `verificado` y no reemplazado, y responde `302` a `temporaryUrl()` de 5 minutos con `ResponseContentDisposition: attachment; filename="<nombre>.pdf"` y `ResponseContentType: application/pdf`. La respuesta lleva `Cache-Control: no-store` para que ni el navegador ni Cloudflare guarden la redirección. Cualquier otro caso responde 404.
- **Por qué redirección y no streaming**: con streaming, cada descarga de 10 MB ocupa un proceso de PHP-FPM (20 como máximo, R-41 de la 003) durante toda la transferencia, justo en el pico antes del cierre. La redirección cuesta una consulta y una firma local, y el archivo viaja de R2 al visitante. El bucket sigue privado: la URL vence a los 5 minutos y solo nombra un objeto.
- **Si el objeto falta** (caso límite de la spec): la redirección no puede saberlo sin una consulta extra a R2. Se acepta: R2 responde su propio error. En el detalle, el enlace solo aparece para documentos `verificado`, y el job ya comprobó que el objeto existe.
- **Alternativa rechazada**: `Storage::download()` en streaming (descrito arriba).

## R-69 Caché del portal con el patrón de `CatalogoDePlanes` (FR-034, SC-003, SC-004)

- **Decisión**: servicio `CatalogoDeConvocatorias` con dos lecturas en caché, igual que `CatalogoDePlanes::visiblesParaLanding()`: `try Cache::get` → si falla, `report()` y lectura del Primary; si falta, lectura del Primary, `Cache::put` con vencimiento de seguridad y `report()` si falla al guardar; sin `Cache::remember`.
    - **Índice público**: una lista compacta de todas las convocatorias que no son borrador (id, código, municipalidad con nombre, slug, logo y estado, provincia, cargos, fechas clave y estado guardado). El portal y la página de cada municipalidad filtran, calculan el estado efectivo (R-64), ordenan (FR-029) y paginan (20) en PHP sobre esa lista.
    - **Detalle**: una entrada por convocatoria con puestos, requisitos, cronograma, comunicados y documentos verificados.
- **Claves**: `portal-convocatorias:{versión desplegada}:indice` y `…:detalle:{id}`, con el nombre de la carpeta de la versión como en R-53 de la 003, para que una versión nueva no lea una estructura vieja.
- **Invalidación después del commit**: `olvidarIndice()` y `olvidarDetalle($id)` se llaman con `DB::afterCommit()` desde cada acción que cambia algo visible (publicar, editar con fe de erratas, prórroga, comunicado, cancelación, documentos, comité no, porque el portal no lo muestra) y desde el comando de transiciones. También desde las acciones de la 001 que cambian lo que el índice muestra de una municipalidad: suspender, reactivar, dar de baja, cambiar logo o razón social y corregir el identificador corto.
- **Interruptor**: `config('municas.cache_convocatorias')` (`MUNICAS_CACHE_CONVOCATORIAS`, por defecto `true`) y `cache_convocatorias_segundos` = 3600 en `config/municas.php`. Las pruebas usan el almacén `array` y el interruptor para probar acierto, fallo de la caché e invalidación sin Redis (restricción de la 003).
- **Tamaño**: con cientos de municipalidades y unas 10 convocatorias al año cada una, el índice crece unas mil entradas por año (menos de 1 MB serializado). Filtrar y ordenar mil o dos mil filas en PHP toma milisegundos. Si el índice pasa de 5 000 entradas, se reevalúa (por ejemplo, un índice solo de convocatorias no finalizadas y el resto por consulta paginada); queda anotado en quickstart.
- **Alternativa rechazada**: caché por combinación de filtros y página (muchas claves, invalidación por versión y el estado efectivo dentro de la caché, que vence con el tiempo).

## R-70 Lectura pública entre municipalidades (FR-029 a FR-033, FR-038)

- **Decisión**: el portal es la única lectura de datos de varios tenants para visitantes. `CatalogoDeConvocatorias` y `PortalController` leen dentro de `MunicipalidadActual::sinAislamiento()`, y `app/Services/CatalogoDeConvocatorias.php` entra a la lista cerrada de la prueba de arquitectura, con un comentario como el de R-32 de la 002. El servicio proyecta solo campos públicos con arreglos tipados (`@phpstan-type`), nunca modelos completos: ni el comité, ni la versión, ni las claves de almacenamiento, ni los documentos pendientes o rechazados.
- **Rutas públicas sin el middleware `municipalidad`**: ese middleware responde 404 al personal de otra municipalidad; un RRHH de A que abre el portal de B debe verlo como cualquier ciudadano. Las rutas públicas resuelven `{municipalidad:slug}` con un binding propio dentro del servicio y no fijan `MunicipalidadActual`.
- **Borrador = inexistente**: el servicio filtra `estado <> 'borrador'` en la consulta; un borrador, una convocatoria de otra municipalidad bajo este slug o un documento ajeno responden 404 (FR-016, US3-7).

### ADR-02 Lectura pública de convocatorias entre municipalidades

> Número tentativo: si el informe ya usa ADR-02, se renumera al siguiente libre.

- **Estado**: aceptada por el usuario el 2026-11-25.
- **Contexto**: el Principio I exige que toda entidad de negocio se filtre por municipalidad con un Global Scope que falla cerrado. El portal (FR-029 a FR-033) muestra a visitantes sin sesión, y por tanto sin tenant, las convocatorias de todas las municipalidades, y la página `/{slug}` debe verse igual para cualquiera, incluido el personal de otra municipalidad (ADR-01).
- **Decisión**: existe un único punto de lectura pública entre municipalidades, `App\Services\CatalogoDeConvocatorias`. Lee dentro de `MunicipalidadActual::sinAislamiento()`, solo convocatorias que no son borrador, y devuelve arreglos tipados con campos públicos. Nunca devuelve modelos, ni el comité, ni la versión, ni las claves de almacenamiento, ni documentos no verificados. Es de solo lectura: no expone métodos que escriban. Las rutas públicas no usan el middleware `municipalidad` ni fijan `MunicipalidadActual`.
- **Consecuencias**: la prueba de arquitectura de `sinAislamiento()` suma ese archivo a su lista cerrada, con un comentario que cita este ADR. Cualquier otra lectura pública entre municipalidades (por ejemplo, los resultados de la 006) MUST pasar por un servicio con las mismas reglas y un ADR propio. El aislamiento del panel, de los jobs y de las descargas del personal no cambia.
- **Alternativas rechazadas**: quitar el Global Scope de los modelos de convocatoria (abre el aislamiento a todo el código); una réplica pública o una tabla desnormalizada sin tenant (duplica datos y su sincronización); fijar `MunicipalidadActual` por petición (no sirve para el catálogo general).

## R-71 Cuenta regresiva con la hora del servidor (FR-032, SC-006)

- **Decisión**: cada página pública con convocatorias recibe la prop `hora_servidor` (UTC ISO 8601 con milisegundos) de `RelojDeBaseDeDatos::ahora()`, la misma lectura de R-64. En el cliente, `resources/js/lib/cuenta-regresiva.ts` fija al hidratar una base `horaServidor` y `t0 = performance.now()`, y calcula la hora actual como `horaServidor + (performance.now() − t0)`. Así no usa el reloj del dispositivo: `performance.now()` es monótono y no cambia aunque la persona adelante o atrase la hora del celular. El SSR pinta el tiempo restante calculado en el servidor, sin esperar a JavaScript.
- **Desfase de red**: la base llega con el retraso de la respuesta (decenas o cientos de milisegundos), siempre a favor de mostrar un poco más de tiempo del real. Es menor que el margen de SC-006 (2 s). No decide nada: el plazo lo decide la BD en la 005.
- **Al llegar a cero**: el componente cambia a «Postulación cerrada» (o a «Postulación abierta» si contaba hasta el inicio) sin recargar, y deja de contar.
- **Accesibilidad**: los dígitos que cambian cada segundo van con `aria-hidden`; una región `aria-live="polite"` aparte anuncia el tiempo restante en texto solo al cargar, cada minuto en la última hora y en los hitos 10 min, 1 min y cero.
- **Pestaña en segundo plano**: al volver (`visibilitychange`) se recalcula con `performance.now()`, que siguió avanzando.
- **Pruebas**: Vitest para `cuenta-regresiva.ts` (cálculo con desfase de 24 h, cero, hitos de anuncio) y para el componente con temporizadores falsos.

## R-72 Rutas públicas y del panel (FR-033, FR-035, ADR-01)

- **Decisión**: archivo nuevo `routes/portal.php`, cargado en `bootstrap/app.php` dentro de `then`, después del grupo de RRHH y con middleware `web`, para que `/{municipalidad}` no capture rutas de primer nivel:
    - `GET /convocatorias` → `portal.index` (catálogo general).
    - `GET /{municipalidad:slug}` → `portal.municipalidad` (página de la municipalidad, ADR-01).
    - `GET /{municipalidad:slug}/convocatorias/{convocatoria}` → `portal.convocatorias.show`.
    - `GET /{municipalidad:slug}/convocatorias/{convocatoria}/documentos/{documento}` → `portal.documentos.show`.
      El parámetro `municipalidad` lleva la restricción `[a-z0-9-]{3,40}` y `convocatoria`, `[0-9]+`. `convocatorias` ya es palabra reservada del identificador corto desde la 001; no hay otra ruta nueva de primer nivel, y la prueba `SlugsReservados` lo confirma.
- **Panel**: en `routes/rrhh.php` (prefijo `/{municipalidad:slug}/rrhh`), recurso `convocatorias` con sus subrecursos (contrato en [contracts/rutas-http.md](./contracts/rutas-http.md)).
- **Front**: Wayfinder (`@/actions/...` y `@/routes/...`) en todas las páginas; cero URLs a mano. SSR ya activo (003) para las páginas públicas.

## R-73 Edición después de publicar con fe de erratas (FR-006, FR-006a)

- **Decisión**: las acciones de edición reciben un `DatosDeFeDeErratas` opcional. Si la convocatoria está en borrador, no se pide; si está `publicada` y la guarda de R-66 confirma que la postulación no empezó, es obligatorio (máximo 5 000 caracteres) y la acción crea en la misma transacción un `Comunicado` de tipo `fe_de_erratas` con un título automático («Fe de erratas: <sección cambiada>») y el texto escrito, y audita los valores antes y después. Después de la edición se vuelve a comprobar FR-019 (completa para publicar); si no se cumple, se revierte todo.
- **Desde el inicio de la postulación**: puestos, requisitos, evaluación, bases y formatos rechazan cualquier cambio (la guarda de hora da 0 filas). Solo `CambiarEtapasPosteriores` acepta las fechas desde `curricular_inicio_en` en adelante, y publica un comunicado de tipo `cambio_cronograma` con el texto que escribe RRHH; nunca toca inicio ni cierre de postulación.

## R-74 Prórroga y reapertura (FR-023, FR-024)

- **Decisión**: `RegistrarProrroga` exige un documento de sustento ya `verificado` (subido con el flujo de R-67), motivo y el cierre nuevo, más las etapas posteriores ajustadas si hace falta. En una transacción: `UPDATE` condicional (R-66), fila `prorrogas` con cierre anterior y nuevo, `Comunicado` de tipo `prorroga` generado por el sistema con ambos cierres en hora de Lima, auditoría `convocatoria.prorrogada`, invalidación de la caché después del commit.
- **Reapertura**: `convocatorias.afectada_por_suspension` (booleano, por defecto `false`) lo marca `SuspenderMunicipalidad` de la 001, en la misma transacción, para las convocatorias de esa municipalidad cuya postulación está en curso según la hora de la BD (`postulacion_inicio_en <= ahora < postulacion_cierre_en`). `RegistrarProrroga` sobre una convocatoria efectivamente cerrada solo procede si la marca está activa y `curricular_inicio_en > ahora`; entonces el `UPDATE` también devuelve el estado a `en_postulacion`.
- **Alternativa rechazada**: deducir la suspensión de la auditoría (consulta frágil sobre texto de detalle).

## R-75 Comité con vigencia (FR-013, FR-014)

- **Decisión**: tabla `comite_miembros` con una fila por miembro y cargo (`presidente`, `secretario`, `vocal`, `representante_area_usuaria`), número y fecha de resolución, y `reemplazado_en` nulo mientras está vigente. Dos columnas generadas con `UNIQUE` garantizan en MySQL un solo vigente por cargo y un usuario en un solo cargo vigente por convocatoria (`cargo_vigente = IF(reemplazado_en IS NULL, cargo, NULL)` y `usuario_vigente = IF(reemplazado_en IS NULL, user_id, NULL)`, con `convocatoria_id`), como las columnas generadas de la 002. Reemplazar cierra la fila anterior y crea otra en la misma transacción, con auditoría.
- **Validación**: el usuario MUST ser personal activo (RRHH o evaluador) de la misma municipalidad; el `FormRequest` consulta con el Global Scope, así que un usuario de otra municipalidad simplemente no existe. Un miembro desactivado después de publicar se marca en el panel (FR-014) sin cambiar el registro.

## R-76 Nueva convocatoria a partir de otra (FR-028)

- **Decisión**: `CopiarConvocatoria` crea, en una transacción, una convocatoria en borrador con el código nuevo, el objeto, las bonificaciones y `origen_id`, y copia puestos, requisitos (cada uno con identidad nueva) y etapas de evaluación. No copia fechas, comité, documentos, comunicados, prórrogas ni la marca de suspensión. Auditoría `convocatoria.copiada` con el origen. El origen se busca con el Global Scope: de otra municipalidad, 404.

## R-77 Límite de convocatorias activas (FR-020)

- **Decisión**: `LimitesDelPlan::puedeCrearConvocatoria()` (hoy devuelve `true`) se reemplaza por `puedePublicarConvocatoria()`, que cuenta en el Primary las convocatorias en `publicada`, `en_postulacion`, `cerrada` y `en_evaluacion` frente a `max_convocatorias_activas`, con un método de criterio único `soloConvocatoriasActivas()`, como `soloPersonalActivo()`. `MetricasDeUso` deja de devolver `0` y usa ese criterio, para que el panel del Súper Admin y «Mi plan» muestren la misma cifra que limita. Se suma `motivoDeRechazoConvocatorias()`: «Se alcanzó el límite de N convocatorias activas…», sin el nombre del plan.
- **Estado guardado, no efectivo**: los cuatro estados que cuentan son los mismos en ambos casos, y los finales solo se alcanzan por acciones, así que el conteo con la columna guardada es exacto.

## R-78 Migraciones compatibles con la versión anterior (regla de `docs/operacion.md`)

- **Decisión**: esta feature solo crea tablas (`departamentos`, `provincias`, `convocatorias`, `puestos`, `requisitos`, `etapas_evaluacion`, `comite_miembros`, `documentos_convocatoria`, `comunicados`, `prorrogas`) y agrega a `municipalidades` una columna generada con índice (`provincia_codigo`). La versión anterior no lee ni escribe nada de esto, así que funciona con el esquema nuevo durante el cambio y después de una vuelta atrás. No se renombra, borra ni vuelve obligatoria ninguna columna existente.
- **Datos del catálogo**: van en una migración de datos (R-62), no en un seeder, porque `deploy/desplegar.sh` corre `migrate` pero no seeders. La migración crea `departamentos` y `provincias` en migraciones anteriores a la suya y a la que agrega `provincia_codigo`, así que el catálogo existe antes de que la regla `Ubigeo` ampliada lo exija. Insertar filas en tablas nuevas es compatible con la versión anterior, que no las lee. La migración de datos usa el constructor de consultas (`DB::table()->upsert()`), permitido en `database/` y fuera de la prueba de arquitectura, que solo revisa `app/`. Su `down()` no borra nada.
- **Prueba**: las migraciones nuevas se prueban en `tests/Migraciones` (carpeta aprobada en la 002) contra un esquema con municipalidades ya registradas, para comprobar que la columna generada se calcula sobre filas existentes.

## R-79 Pruebas y reglas de arquitectura (FR-038, Principio VI)

- **Pest sobre MySQL** (`municas_test`), con la matriz de [quickstart.md](./quickstart.md): aislamiento (los modelos nuevos con tenant entran al dataset `modelos_con_tenant`, con 404 cruzado en panel, documentos y jobs), transiciones y estado efectivo, inmutabilidad del cierre, prórroga y reapertura, límite del plan con publicaciones simultáneas, fe de erratas, caché (acierto, falla e invalidación con el almacén `array`), filtros y orden del portal, días hábiles de Talento Perú y descargas. Las pruebas de plazo fijan las fechas respecto de la hora de la BD.
- **Vitest**: `cuenta-regresiva.ts` y su componente; formato de estados y fechas del portal.
- **Arquitectura**:
    - Prueba nueva en `tests/Arch/AislamientoTest.php`: todo modelo de `app/Models` usa `BelongsToTenant` salvo una lista cerrada de modelos de plataforma: los que ya existen (`Municipalidad`, `Plan`, `Postulante`, `SolicitudDemo` y los demás globales de la 001 y la 002, que la tarea enumera al leer `app/Models`) más `Departamento` y `Provincia`. Un modelo nuevo de esta feature fuera de la lista y sin el trait hace fallar la prueba.
    - La lista de `sinAislamiento()` suma solo `app/Services/CatalogoDeConvocatorias.php` (R-70).
    - Las listas de SQL crudo y de `CURRENT_TIMESTAMP` no cambian: toda condición de hora usa `expresionAhora()`.
- **Revisión manual**: accesibilidad, diseño, peso y SSR del portal con Lighthouse, teclado y lector de pantalla, como en la 001 y la 002 (Complexity Tracking).

## R-80 Diseño de las pantallas (FR-035, Principio VIII)

- **Decisión**: el portal usa `publico-layout.tsx` con la barra y el pie de la landing (`barra-landing.tsx`, `pie-landing.tsx`), tuteo, botones de 44 px y tarjetas de `docs/design.md`; sin el lienzo enmarcado de la portada comercial, que es de la landing. Insignias de estado (píldora de 24 px con texto) para los ocho estados, con colores tomados de tokens existentes; si hacen falta tonos nuevos para «En postulación» o «Cancelada», se agregan como variables en `resources/css/app.css` con contraste ≥ 4,5:1. El panel de RRHH usa el layout del panel (`data-densidad="panel"`) y los componentes shadcn/ui ya ajustados, como las pantallas de usuarios y «Mi plan».
- **Sin prototipo nuevo**: `docs/design.md` no tiene prototipo del portal; las pantallas siguen sus reglas y el estilo existente. Si en la revisión manual aparece una decisión visual nueva, se documenta en `docs/design.md` con la versión siguiente.
- **Mobile-first y peso**: catálogo en tarjetas apiladas en 390 px y en tabla desde 1024 px; sin imágenes salvo el logo de cada municipalidad, servido con tamaño fijo y `loading="lazy"` en el listado. Meta de SC-010, medida como la fila 26 de la 003.

## R-81 Días hábiles de la difusión en Talento Perú (FR-009)

- **Decisión**: servicio puro `DiasHabiles::entre(CarbonImmutable $inicio, CarbonImmutable $fin): int`, que cuenta los días de lunes a viernes en hora de Lima entre la fecha de inicio y la de fin de la difusión, ambas incluidas, sin descontar feriados (Assumptions de la spec). El mínimo vive en `config('municas.difusion_minima_dias_habiles')` = 10. El rechazo dice cuántos días hábiles faltan. Pruebas unitarias con semanas completas, fines de semana en los extremos y cambio de mes.
- **Alternativa rechazada**: un calendario de feriados (no hay fuente oficial en el sistema y la spec lo deja por validar con RRHH).
