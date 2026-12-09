# Research: Evaluación, resultados y reclamos

Decisiones de diseño de la feature 006. Continúa la numeración de la 005 (R-82 a R-98). La regla general es la que pidió el usuario: reutilizar al máximo lo de la 004 y la 005 (acciones, servicios y Policies; subida directa con verificación en cola; dompdf; auditoría; reloj de la BD; datasets de aislamiento), sin dependencias nuevas.

## R-99 Dónde vive la evaluación (FR-004 a FR-013)

- **Decision**: una fila `evaluaciones` por postulación enviada (`UNIQUE (postulacion_id)`), ligada a la versión vigente al cierre (`version_postulacion_id`) y a su puesto. La fila guarda el estado curricular, la decisión sobre cada bonificación (columnas `discapacidad_aceptada`/`_observacion` y `ffaa_aceptada`/`_observacion`), los cuatro puntajes de la entrevista en centésimas, «no se presentó», el estado de la entrevista y la prioridad de desempate con su justificación. Las marcas por requisito van en `marcas_requisito` (`UNIQUE (evaluacion_id, requisito_id)`), porque un puesto tiene un número variable de requisitos. La fila se crea con `createOrFirst` en la primera escritura; la lista muestra «Sin evaluar» con un `LEFT JOIN` a las postulaciones enviadas.
- **Rationale**: la versión vigente ya está congelada al cierre (FR-008 de la 005) y su `contenido` trae la ficha por requisito ligada a la identidad del requisito (FR-011 de la 005). Así el comité evalúa exactamente lo que se envió. Hay solo dos bonificaciones de ley, fijas, así que una tabla aparte no aporta nada; los cuatro criterios también son fijos (supuesto de la spec).
- **Alternatives considered**: una tabla por etapa (`evaluaciones_curriculares`, `entrevistas`): duplica las claves y el bloqueo optimista sin ganar nada. Una tabla `decisiones_bonificacion`: generalidad que la ley no pide. Crear todas las filas al cierre con un job: añade un proceso en segundo plano solo para mostrar «Sin evaluar».

## R-100 Exclusión mutua sin bloquear la convocatoria y bloqueo optimista (FR-039, FR-022, FR-024)

- **Decision**:
    1. Tabla `procesos_seleccion`, con una fila por convocatoria creada con `createOrFirst`. Toda escritura de evaluación, corrección, desempate, generación de acta, publicación, resolución de reclamo, conclusión y declaración de desierta abre una transacción y toma `lockForUpdate()` **sobre esa fila**, nunca sobre `convocatorias` (Regla 2).
    2. Dentro de la transacción se comprueban las guardas (ventana de la etapa, etapa no publicada o reclamo fundado pendiente, comité vigente) y se escribe.
    3. FR-039: cada `evaluaciones` lleva `version`. El formulario la envía y la escritura es un `UPDATE ... WHERE id = ? AND version = ?` que la incrementa. Si afecta 0 filas, responde 422 en `version` con «Otro miembro del comité cambió esta evaluación. Recarga la página para ver la versión actual», como `revision` en la 005 (R-85).
- **Rationale**: con la fila de proceso, la publicación no puede intercalarse con una marca a medio guardar. La publicación compara la huella del acta con los resultados actuales (R-103) dentro del mismo candado, así que no puede publicarse un resultado distinto del firmado. El bloqueo optimista cubre el caso de dos miembros del comité con la misma postulación abierta en dos pantallas. Solo escribe un comité de 3 o 4 personas por convocatoria, así que serializar es barato.
- **Alternatives considered**: `lockForUpdate()` sobre la convocatoria: prohibido por la Regla 2, y además bloquearía el portal y las transiciones automáticas. Un contador de revisión por convocatoria como vigencia del acta: un cambio ajeno (por ejemplo, un desempate) invalidaría el acta curricular. Sin candado y solo con la huella: la carrera entre «calcular la huella» y «guardar la marca» sigue abierta en `REPEATABLE READ`.

## R-101 Ventanas de cada etapa con la hora de la BD (FR-002, FR-003, FR-024, FR-029)

- **Decision**: las guardas de tiempo comparan columnas del cronograma con `RelojDeBaseDeDatos::expresionAhora()` dentro de la consulta (`whereKey($convocatoria)->where('curricular_inicio_en', '<=', $reloj->expresionAhora())->where('curricular_fin_en', '>', ...)->exists()`, con `useWritePdo()`), igual que `PostulacionPolicy::yaCerro()`. Son guardas de servidor, no solo de interfaz:

    | Acción                           | Guarda de tiempo (hora de la BD)                                                                                                                                 |
    | -------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- |
    | Marcar requisito o bonificación  | cierre pasado y dentro de [`curricular_inicio_en`, `curricular_fin_en`)                                                                                          |
    | Registrar entrevista             | dentro de [`entrevista_inicio_en`, `entrevista_fin_en`), resultados curriculares publicados, plazo de su publicación vigente vencido y sin reclamos `presentado` |
    | Publicar resultados curriculares | antes de `reclamos_inicio_en` del cronograma                                                                                                                     |
    | Publicar entrevista o finales    | `reclamos_inicio_en` ingresado posterior a la hora de la BD                                                                                                      |
    | Corrección por reclamo fundado   | sin ventana: basta con el reclamo `fundado` de esa postulación y etapa sin publicación posterior (FR-031)                                                        |
    | Concluir                         | plazo de la publicación vigente de finales vencido y sin reclamos `presentado`                                                                                   |

    El fin de plazo que ingresa RRHH sigue la regla de la 004 (FR-008: se ingresa el último minuto incluido y se guarda el minuto siguiente), con `CronogramaDeLima`.

- **Rationale**: es el Principio II. La interfaz muestra los mismos límites con `hora_servidor`, pero decide el servidor.
- **Alternatives considered**: comparar con `now()`: lo prohíbe la prueba de arquitectura. Usar el `estado` guardado de la convocatoria: el cambio automático puede atrasarse hasta un minuto (FR-018 de la 004).

## R-102 Cálculo puro y determinista de los resultados (FR-009, FR-011, FR-012, FR-015 a FR-019, SC-003) — decisión 1

- **Decision**: `App\Services\CalculadoraDeResultados`, una clase sin dependencias: no lee la BD, el reloj ni la configuración. Recibe objetos de valor (`ConfiguracionDeCalculo` con pesos, máximos, mínimo de la entrevista, bonificaciones activas y plazas por puesto; y una lista de `EntradaDeCalculo` por postulación) y devuelve `ResultadoDeCalculo` por postulación más la lista de empates sin resolver. Reglas:
    - **Unidades**: todo en centésimas enteras (`int`), sin `float`, como `GuardarEvaluacionRequest::centesimas()`.
    - **Máximo por criterio**: `intdiv(maxEntrevista, 4)` para los tres primeros; el cuarto se lleva el residuo (FR-011). Ejemplo: 50,00 → 12,50 × 4; 50,01 → 12,50, 12,50, 12,50 y 12,51.
    - **Curricular**: un apto obtiene el máximo de la etapa (FR-009). Su aporte al total es exactamente el peso curricular.
    - **Puntaje total**: `Σ obtenido × peso × 100 / máximo` como fracción exacta (numerador y denominador enteros, común a las dos etapas), redondeada una sola vez al final, a centésimas, con medio hacia arriba (FR-015). Escala de 0 a 100.
    - **Bonificaciones**: cada una se redondea por separado, medio hacia arriba: `round_half_up(total × 15 / 100)` y `round_half_up(total × 10 / 100)`. Solo cuentan si están activas en la convocatoria y aceptadas por el comité. El puntaje final es `total + bonificaciones` (FR-016). Así la suma publicada se comprueba a mano (total, cada bonificación y final).
    - **Orden**: puntaje final descendente; luego entrevista descendente; luego curricular descendente (con FR-009 empata siempre, pero la regla queda por si la etapa puntúa en el futuro); luego `prioridad_desempate` ascendente si el comité la fijó. Si dos postulaciones siguen empatadas sin prioridad, se devuelven en `empates` y el orden entre ellas queda «sin resolver» (FR-017). Mientras haya empates sin resolver que crucen el límite de ganadores o de accesitarios, no se puede generar el acta de finales. Si el empate queda dentro del mismo grupo, no impide nada: el orden se fija igual.
    - **Condición**: los N primeros son `ganador`, los N siguientes `accesitario` y el resto `aprobado_no_seleccionado` (FR-018). Desaprobado, no se presentó y no apto no tienen orden de mérito. Un puesto sin ganador es `desierto`.
    - **Determinismo**: a igualdad total (sin prioridad), el orden de salida es por `postulacion_id` solo para que la salida sea estable, y se marca como empate.
- **Pruebas**: `tests/Unit/CalculadoraDeResultadosTest.php` con un dataset de casos calculados a mano, escritos en la prueba como tabla (entrada → total, bonificaciones, final, orden, condición), entre ellos:
    1. Pesos 40/60, entrevista con máximo 50 y mínimo 30, 1 plaza; tres aptos con 45, 40 y 31: totales 94,00, 88,00 y 77,20.
    2. Bonificación por discapacidad sobre 77,20: 11,58 → 88,78, que supera al 88,00.
    3. Las dos bonificaciones sobre 80,00: 12,00 + 8,00 → 100,00.
    4. Bonificación declarada pero no aceptada, o no activa: no suma.
    5. Redondeo medio hacia arriba en el límite: total 66,665 → 66,67.
    6. Máximos de criterio con residuo.
    7. Empate resuelto por la entrevista; empate persistente que el comité resuelve con prioridad; empate persistente sin prioridad que cruza el límite de ganadores.
    8. Dos plazas con tres aprobados (2 ganadores y 1 accesitario); un puesto desierto.
    9. Entrevista en el mínimo exacto (aprobada) y una centésima por debajo (desaprobada).

    Las mismas cifras se usan en la prueba de punta a punta (SC-003).

- **Rationale**: SC-003 exige que el sistema coincida con el cálculo a mano. Un servicio puro se prueba sin BD ni fábricas y no se ve afectado por la hora ni por la réplica. Las centésimas enteras evitan los errores de `float` en un resultado que decide un contrato.
- **Alternatives considered**: calcular en SQL: no se puede probar como unidad y el redondeo depende de MySQL. Usar `float` con `round()`: 0,1 + 0,2 no da 0,3 en binario. `bcmath`: no hace falta con números de este tamaño (cabe holgado en 64 bits) y sería otra extensión que exigir en el servidor.

## R-103 Instantánea de resultados, huella y vigencia del acta (FR-020, FR-022, FR-024)

- **Decision**: `App\Services\ResultadosDeEtapa::instantanea(Convocatoria, EtapaDeResultados): array` arma, para una etapa, la lista por puesto (en el orden de los puestos y, dentro de cada uno, por orden de mérito o por código) con los datos que van al acta y a la publicación:
    - **Curricular**: código, nombres y DNI parcial de la copia de identidad de la versión, resultado, marcas con observaciones y decisión de bonificaciones.
    - **Entrevista**: criterios, suma, estado.
    - **Finales**: lo que devuelve `CalculadoraDeResultados` más la justificación de cada desempate.

    La huella es `SHA-256` de `HuellaDeExpediente::canonica($instantanea)`, que se reutiliza sin cambios. Un acta es **vigente** si es la de mayor número de su etapa y su `huella_resultados` coincide con la huella de la instantánea actual. Así no hace falta invalidar actas a mano: cualquier cambio en los resultados las deja no vigentes (FR-022).

- **Rationale**: la vigencia se decide por el contenido y no por contadores. El mismo armado alimenta el PDF del acta y las filas publicadas, así que lo publicado es exactamente lo que se firmó.
- **Alternatives considered**: un flag `vigente` que se apaga en cada escritura: es fácil olvidarlo en una acción nueva. Un contador de revisión: ver R-100.

## R-104 Actas en PDF con el generador de la constancia (FR-020) — decisión 2

- **Decision**:
    - **Renderizador común**: se extrae de `GeneradorDeConstancia` un `App\Services\RenderizadorDePdf::pdf(string $html, ?string $pie = null): string` con las mismas opciones de dompdf (sin carga remota, sin PHP ni JavaScript, con subconjunto de fuentes, DejaVu Sans, A4). `GeneradorDeConstancia` pasa a usarlo sin cambiar su salida; su prueba lo confirma.
    - **Generador del acta**: `GeneradorDeActa::pdf(Acta): string` renderiza `resources/views/pdf/acta.blade.php` desde la instantánea congelada en `actas.resultados` (no desde las tablas vivas). Es de varias páginas, en vertical, con una tabla por puesto que repite su encabezado en cada página. Lleva el pie «Acta <etapa> N.° <n> — Página X de Y — huella <12 primeros caracteres>», que se dibuja con `Canvas::page_text()` después de `render()` (es API de dompdf; no exige `isPhpEnabled`). Al final van el bloque de firmas con el nombre, el cargo y la resolución de cada miembro vigente del comité y la huella completa.
    - **Generación en cola**: `GenerarActa` corre en la cola `constancias` (no hay colas nuevas). Guarda el PDF con `AlmacenDeDocumentos::guardar()` bajo `tenants/{tenant_id}/convocatorias/{convocatoria_id}/{uuid}.pdf` y llena `pdf_clave`, `pdf_bytes`, `pdf_sha256` y `pdf_generado_en` con un `whereNull`. Es idempotente y `ShouldBeUnique` por acta, como `GenerarConstancia`. La descarga es una redirección a una URL temporal `inline` de 5 minutos.
- **Rationale**: es lo que pidió el usuario: mismo motor, mismas opciones y mismo flujo en cola, sin dependencias nuevas. Generar en cola evita que un acta de cientos de filas ocupe PHP-FPM. Congelar la instantánea hace que el PDF sea reproducible.
- **Alternatives considered**: generar el acta en cada descarga: no sería inmutable y cargaría la petición. Una segunda configuración de dompdf: duplicaría opciones de seguridad. Firmar el acta con `FirmadorDocumental`: la firma de esta etapa es manuscrita (art. 47.1, modalidad de transición). La huella impresa basta para ligar el papel con el sistema.

## R-105 Escaneo firmado: el flujo de documentos de la 004 sin cambios (FR-021, FR-023)

- **Decision**: el escaneo es un `DocumentoConvocatoria` con un `TipoDocumento` nuevo, `ActaFirmada`. Se reutilizan:
    - `IniciarSubidaDeDocumento`: URL prefirmada y `PUT` directo a R2.
    - `ConfirmarSubidaDeDocumento`: auditoría y despacho de la verificación.
    - `VerificarDocumento`: tamaño, `%PDF-` y SHA-256 en la cola `verificacion`, con la misma ruta de almacenamiento.

    Cambios mínimos:
    1. `VerificarDocumento` toma el máximo según el tipo: `config('municas.acta_max_bytes')`, de 20 MB, para `ActaFirmada`, y `documento_max_bytes` para el resto. El `CHECK` de 50 MB de la tabla no cambia.
    2. `actas.escaneo_documento_id` se llena al confirmar la subida. Un escaneo nuevo de la misma acta reemplaza al anterior (`reemplazado_en`, como `reemplazaId`). El anterior se conserva con su huella (FR-022).
    3. `ActaFirmada` no entra a `CatalogoDeConvocatorias::DOCUMENTOS_DEL_DETALLE`, así que la descarga pública responde 404 (FR-023). Una prueba de regresión lo fija.
    4. El escaneo lo ven RRHH y el comité por `seleccion.actas.escaneo`, con redirección a una URL temporal.

- **Rationale**: la verificación en cola, la huella y la auditoría ya están probadas. Es exactamente «como los sustentos y los documentos», como pidió el usuario.
- **Alternatives considered**: una tabla propia de escaneos con su job: duplicaría `VerificarDocumento`. Reutilizar `Sustento`: pertenece a una postulación y cuenta contra el expediente del postulante.

## R-106 Publicación: filas congeladas y plazo de reclamos (FR-024 a FR-027, FR-029, FR-032) — decisión 3

- **Decision**: `PublicarEtapa` hace, dentro del candado de R-100:
    1. Comprueba que la etapa esté completa, que el acta sea vigente con su escaneo verificado, las guardas de R-101 y que no haya reclamos `presentado` de una publicación anterior de la misma etapa.
    2. Inserta `publicaciones`: `numero` siguiente de esa etapa, `acta_id` y `publicada_en` con la hora de la BD (`expresionAhora()` en el `INSERT` con el constructor de consultas, sin SQL crudo). El plazo de reclamos es la copia de `reclamos_inicio_en`/`reclamos_fin_en` del cronograma para la curricular, o el que ingresa RRHH para la entrevista y los finales (por defecto, el día siguiente de 08:00 a 11:59 de Lima).
    3. Inserta una fila de `resultados_publicados` por postulación de la etapa, desde la misma instantánea de R-103. La parte pública (nombres, DNI parcial, resultado, puntajes, orden y condición) va en columnas y `publico`; la parte privada (observaciones, criterios, decisión de bonificaciones), en `detalle`.
    4. Calcula `puede_reclamar`: en la primera publicación, `true` para todo evaluado en la etapa (en la entrevista y los finales, solo para los aptos). En una publicación posterior, `true` solo si la parte pública o `detalle` de esa postulación cambió respecto de la publicación vigente anterior (Q3 de la sesión del 2026-12-07; también vale para quien reclamó). Si nadie cambió, el plazo de reclamos no es obligatorio.
    5. Audita, invalida la caché del portal de esa convocatoria (`CatalogoDeConvocatorias::invalidarConvocatoria`, porque el detalle enlaza los resultados) y responde.

    La publicación **vigente** de una etapa es la de mayor `numero`. Las anteriores son el historial (FR-032).

- **Rationale**: lo publicado no cambia aunque el comité corrija después; la página pública, «Mis postulaciones» y los reclamos leen la misma foto. El aviso «Actualizado el …» sale de `numero > 1`.
- **Alternatives considered**: leer los resultados vivos y filtrar por «publicada»: mostraría correcciones no publicadas. Un JSON único por publicación: obliga a leer todo para mostrar un postulante y no se puede paginar.

## R-107 Página pública de resultados con `noindex` (FR-025, FR-026, FR-028, SC-006, SC-008)

- **Decision**: ruta `GET /{municipalidad}/convocatorias/{convocatoria}/resultados` en `routes/portal.php`, con el middleware `municipalidad` (resuelve el tenant por el identificador, como la verificación de constancias). No necesita `sinAislamiento()`.
    - **Contenido**: lee la publicación vigente de cada etapa y sus `resultados_publicados`, paginados de a 50 por puesto (`?puesto=&etapa=`). Muestra nombres, DNI parcial (`****1234`, como la constancia), resultado y puntajes. Nunca observaciones, sustentos ni la bonificación declarada y no aceptada.
    - **Cabeceras**: un middleware `sin.indexar` agrega `X-Robots-Tag: noindex, nofollow` y la página pone `<meta name="robots" content="noindex, nofollow">` con `<Head>` de Inertia, que sale en el SSR. `robots.txt` no cambia: un `Disallow` impediría que los buscadores lean el `noindex`. El proyecto no tiene mapa del sitio, así que no hay nada que quitar (una prueba lo deja asentado). Lleva `Cache-Control: no-store`, porque tiene datos personales y debe verse actualizada en la siguiente carga (R-93), y las cabeceras de seguridad de la 003.
    - **Enlace**: el detalle de la convocatoria en el portal (004) enlaza la página cuando hay alguna publicación, con un botón para copiar el enlace (Web Share en el celular).
    - **Rendimiento**: con los índices `(publicacion_id, puesto_id, orden)` y la página paginada son 3 o 4 consultas por clave. Se lee del Primary con `leer.primary`, para ver la publicación en la siguiente carga. La sesión de carga de k6 de la 005 suma un escenario de 500 visitantes (SC-008).
- **Rationale**: la decisión de la sesión de clarificación (Q2) pone los nombres a la vista, pero fuera de los buscadores. El `noindex` doble (meta y cabecera) cubre las respuestas que no son HTML y las vistas previas.
- **Alternatives considered**: caché en Redis o en Cloudflare: guardaría datos personales en una caché compartida (contra R-93) y podría mostrar un resultado ya corregido. `Disallow` en `robots.txt`: no saca de los índices una URL que ya se enlazó.

## R-108 Reclamos con la hora de la BD (FR-029, FR-030, FR-041, SC-004) — decisión 4

- **Decision**: `App\Actions\Reclamos\RegistrarReclamo` sigue el patrón de `ConfirmarPostulacion`:
    - **Transacción**: usa la misma `enLecturaConfirmada(Closure)` (`READ COMMITTED`), así que no deja candados compartidos sobre la publicación.
    - **Sentencia única**: `INSERT INTO reclamos (...) SELECT ... FROM resultados_publicados rp JOIN publicaciones p ON p.id = rp.publicacion_id WHERE p.id = ? AND p.tenant_id = ? AND rp.postulacion_id = ? AND rp.puede_reclamar = 1 AND p.id = (publicación vigente de la etapa) AND p.reclamos_inicio_en <= CURRENT_TIMESTAMP(6) AND p.reclamos_fin_en > CURRENT_TIMESTAMP(6)`. `presentado_en` sale de `CURRENT_TIMESTAMP(6)` en la misma sentencia.
    - **Idempotencia**: `UNIQUE (publicacion_id, postulacion_id)`. Antes de insertar se busca el reclamo existente; un `1062` por carrera devuelve el ya presentado.
    - **Motivo del rechazo**: si se insertaron 0 filas, una consulta de diagnóstico lo explica: fuera de plazo (con el plazo en hora de Lima, «Los reclamos se recibieron hasta las 11:59:59 del 10/12/2026»), sin derecho a reclamar o publicación no vigente.

    `RegistrarReclamo` ya está en la Regla 1 de `AGENTS.md` como excepción de SQL crudo y entra a la lista cerrada de la prueba de arquitectura. Las rutas del postulante no pasan por el modo solo lectura (`ModoSoloLectura` ignora al postulante), así que una municipalidad suspendida sigue recibiendo reclamos (FR-041). Las acciones del personal sí quedan bloqueadas.

- **Rationale**: es el mismo principio que la postulación: el plazo lo decide la sentencia que registra el dato, con el intervalo semiabierto, y el último segundo queda incluido (SC-004).
- **Alternatives considered**: leer la hora y luego insertar: entre ambas puede vencer el plazo. Comparar con la hora de PHP: prohibido.

## R-109 Resolución, corrección y nueva publicación (FR-031 a FR-033)

- **Decision**:
    - **Resolver**: `ResolverReclamo` (comité vigente): `presentado → fundado | infundado` con su respuesta, mediante un `UPDATE` condicional sobre `estado = 'presentado'` (una sola resolución).
    - **Corregir**: las acciones de evaluación (`GuardarEvaluacionCurricular`, `GuardarEntrevista`, `FijarDesempate`) aceptan un `reclamo_id` opcional. Con él, la guarda de tiempo se sustituye por: reclamo `fundado` de **esta** postulación, de una publicación de **esta** etapa (o de los finales, que pueden corregir la entrevista o las bonificaciones, FR-034), sin una publicación posterior de esa etapa. La auditoría guarda el valor anterior, el nuevo y el número de reclamo (`detalle.reclamo_id`).
    - **Volver a publicar**: es `PublicarEtapa` otra vez, que exige un acta vigente (la «rectificada» es simplemente el acta siguiente, con la huella nueva) y calcula `puede_reclamar` según R-106.
    - **Bloqueo de la etapa siguiente (FR-033)**: lo aplican las guardas de R-101: plazo vencido y ningún reclamo `presentado`. Un reclamo `fundado` con corrección sin publicar también bloquea: la etapa siguiente exige que la huella actual coincida con la de la publicación vigente.
- **Rationale**: no hace falta un flujo paralelo de «rectificación». Las mismas acciones, el mismo candado y la misma acta resuelven el caso.
- **Alternatives considered**: una pantalla separada de rectificación: duplicaría formularios y reglas.

## R-110 Conclusión, desierta y transiciones de la 004 (FR-035, FR-036)

- **Decision**:
    - **Concluir**: `ConcluirConvocatoria` pasa `en_evaluacion → finalizada | desierta` con la guarda condicional de estado y `version` de la 004 (R-66), dentro del candado de R-100. Exige la publicación de finales vigente, su plazo vencido y ningún reclamo pendiente.
    - **Declarar desierta**: `DeclararDesierta` pasa `cerrada | en_evaluacion → desierta` con motivo obligatorio y publica un comunicado con un `TipoComunicado` nuevo de sistema, `Desierta`, que no se crea a mano (FR-026 de la 004).
    - **Comunes a ambas**: las dos auditan, invalidan la caché del catálogo y siguen la tabla de transiciones de FR-017 de la 004 (que asigna estos destinos a «la 006») con un `UPDATE` condicional sobre el estado de origen, como las demás acciones de la 004. `EstadoEfectivo` no cambia: «finalizada» y «desierta» ya son estados finales que se muestran tal cual.
- **Rationale**: los estados y sus transiciones ya están definidos en la 004. Solo faltaban las acciones que los disparan.
- **Alternatives considered**: concluir automáticamente al vencer el plazo de finales: RRHH perdería el control de un acto con efectos legales y haría falta otro proceso programado.

## R-111 Resultados en «Mis postulaciones» (FR-027)

- **Decision**:
    - **Resumen en la lista**: `PostulacionesDelPostulante::listar()` (ADR-10, el único lector entre municipalidades) agrega a cada `ResumenDePostulacion` la última etapa publicada, su resultado resumido y si tiene un plazo de reclamo abierto (leídos de `resultados_publicados` de la publicación vigente, filtrados por las postulaciones del postulante).
    - **Detalle**: es una página nueva dentro del grupo de postulación (`postulacion.resultados.show`), con el tenant resuelto por el identificador. Muestra por etapa publicada el `detalle` privado, el plazo de reclamos en hora de Lima, el formulario de reclamo y la resolución con su respuesta.
    - **Antes de publicar**: se muestra «En evaluación» y nunca se leen las tablas de evaluación (FR-027).
- **Rationale**: no se agrega ningún llamador de `sinAislamiento()`. El detalle vive en el contexto de una municipalidad, como el asistente.
- **Alternatives considered**: leer `evaluaciones` directamente: mostraría resultados no publicados o correcciones en curso.

## R-112 Permisos: comité vigente y RRHH (FR-001, FR-037)

- **Decision**:
    - **`EvaluacionPolicy`**:
        - `evaluar(User, Convocatoria)`: el usuario es miembro vigente del comité (`ComiteMiembro` con `reemplazado_en` nulo) de esa convocatoria y de su municipalidad, **con cualquier rol del personal**. La 004 admite RRHH en el comité; la 005 solo miraba a evaluadores porque RRHH ya veía todo.
        - `verAvance`: RRHH o comité vigente, con el cierre ya pasado.
        - `gestionar` (actas, publicación, conclusión, desierta): solo RRHH.
        - `resolverReclamo`: igual que `evaluar`.
    - **Comprobación del tenant**: todas vuelven a comparar `tenant_id`. La Policy se comprueba en el FormRequest, y la acción vuelve a comprobar la vigencia del comité dentro del candado (un reemplazo a mitad de sesión no deja evaluar).
    - **Postulante**: `ReclamoPolicy::presentar(Postulante, Postulacion)`: es su postulación y no está bloqueada (FR-039 de la 005).
- **Rationale**: es FR-001. La vigencia se decide en la base de datos al momento de escribir, no al cargar la página.
- **Alternatives considered**: reutilizar `PostulacionPolicy::esDelComite()`: excluye a un RRHH que es miembro del comité.

## R-113 Auditoría (FR-038, SC-010)

- **Decision**: todo pasa por `Auditor::registrar()` con el sujeto `Convocatoria` o `Reclamo` y `detalle` con el `codigo` de la postulación (nunca nombres ni DNI completo; el `Auditor` ya enmascara cualquier `dni`). Acciones:
    - **Evaluación**: `evaluacion.requisito_marcado`, `evaluacion.bonificacion_decidida`, `evaluacion.entrevista_registrada` y `evaluacion.desempate_fijado`. Llevan `antes`/`despues` y, si es una corrección, `reclamo_id`.
    - **Actas**: `acta.generada` (con la huella), `acta.pdf_listo`, `acta.escaneo_subido` y `acta.escaneo_verificado` (con su `sha256`).
    - **Publicación y cierre**: `etapa.publicada` (con etapa, número, `acta_id` y plazo), `convocatoria.concluida` y `convocatoria.desierta`.
    - **Reclamos**: `reclamo.presentado`, `reclamo.rechazado_por_plazo` y `reclamo.resuelto`.
- **Rationale**: SC-010 exige rastrear cada cambio posterior a una publicación hasta su reclamo.
- **Alternatives considered**: una tabla de historial propia: la auditoría de la 001 ya cumple esa función.

## R-114 Supresión por retención (FR-040 de la 005)

- **Decision**: `municas:suprimir-postulaciones` (R-98) se amplía. En las postulaciones que suprime también vacía `nombres` y `detalle` de sus `resultados_publicados`, el `texto` y la `respuesta` de sus reclamos y las observaciones de sus marcas. Conserva el código, el DNI parcial, los puntajes y la condición, porque el orden de mérito publicado debe seguir siendo comprobable. Las actas en PDF y los escaneos se conservan: son documentos del proceso y su retención la decide el archivo de la municipalidad (fuera de alcance).
- **Rationale**: es coherente con la política de la 005 y no rompe la verificación del resultado.
- **Alternatives considered**: no tocar los resultados: dejaría nombres de cuentas eliminadas en una página pública.

## R-115 Pruebas (Principio VI)

- **Decision**:
    - **Pest sobre MySQL**, en `tests/Feature/Evaluacion/`, `tests/Feature/Reclamos/` y `tests/Feature/Portal/ResultadosPublicosTest.php`, con la hora fijada respecto de `SELECT CURRENT_TIMESTAMP(6)`. Ejemplo: `curricular_inicio_en = ahora − 1 h`. Para el último segundo del plazo de reclamos, `reclamos_fin_en = ahora + 1 s` frente a `= ahora`.
    - **Unitarias**: `CalculadoraDeResultados`, por R-102.
    - **Aislamiento**: los modelos nuevos (`Evaluacion`, `MarcaRequisito`, `ProcesoSeleccion`, `Acta`, `Publicacion`, `ResultadoPublicado`, `Reclamo`) entran al dataset `modelos_con_tenant`. Así las pruebas genéricas de aislamiento existentes los cubren sin escribir otras.
    - **Pruebas de 404 cruzado**: una por ruta nueva.
    - **Arquitectura**: `RegistrarReclamo` entra a la lista de SQL crudo, con el título de la prueba actualizado. Ninguna clase nueva usa `sinAislamiento()` ni `now()`.
    - **Fábricas con estados**: `Evaluacion` (`apta`, `noApta`, `conEntrevista(...)`), `Acta` (`conEscaneoVerificado`), `Publicacion` (`curricular`, `finales`, `conPlazoAbierto`, `conPlazoVencido`) y `Reclamo` (`presentado`, `fundado`, `infundado`).
    - **Escenario de punta a punta**: una prueba que recorre las historias P1 con las cifras del caso 1 de R-102 (SC-002, SC-003).
    - **Vitest**: solo para el helper del plazo por defecto («día siguiente, 08:00 a 11:59 de Lima»), si se hace en el cliente.
    - **Revisión manual**: la accesibilidad y el aspecto del acta, como en la 001 a la 005.
- **Rationale**: mantiene la matriz requisito → prueba y la cobertura de aislamiento sin repetir código.

## R-116 Diseño de las pantallas (FR-040, Principio VIII)

- **Decision**:
    - **Evaluación curricular**: en una sola pantalla y una columna en el celular, cada requisito es una tarjeta con su grupo, texto, declaración, entradas copiadas y sustentos (que se abren en otra pestaña con la URL temporal). Debajo va un `RadioGroup` «Cumple / No cumple», y el `Textarea` de observación aparece y pasa a obligatorio con «No cumple». Hay un botón «Guardar» por postulación (no por requisito, para no multiplicar las escrituras), la navegación «Anterior / Siguiente postulación» y el avance «12 de 30 evaluadas».
    - **Entrevista**: una tabla de aptos con cuatro campos numéricos y su máximo visible, que en el celular pasa a tarjetas.
    - **Panel de RRHH**: el avance de cada etapa con un `Stepper`: evaluación → acta → escaneo → publicación → plazo de reclamos.
    - **Página pública**: una tabla por puesto, legible a 390 px.
    - **Diseño y accesibilidad**: se usan componentes shadcn/ui y los tokens de `docs/design.md`, y no hay colores literales. Los errores se anuncian con `aria-live` y el foco es visible.
    - **Trato**: tuteo con el postulante y trato neutro con el personal, como en la 004 y la 005.
- **Rationale**: la evaluación curricular es la etapa que más trabajo cuesta (visita); una pantalla por postulación con todo a la vista es lo que permite cumplir SC-001.

## R-117 Fases y despliegue antes del 10 de diciembre (pedido del usuario)

- **Decision**: el orden de `tasks.md` es:
    1. **Base**: migraciones, modelos, fábricas, dataset, enums, Policy, `CalculadoraDeResultados` con sus pruebas unitarias, `ResultadosDeEtapa` y `RenderizadorDePdf`.
    2. **US1** (evaluación curricular).
    3. **US2** (actas, escaneo, publicación, página pública y resultados en «Mis postulaciones»).
    4. **US3** (entrevista).
    5. **US4** (finales, conclusión y desierta).
    6. **US5** (reclamos, P2).
    7. **Punto de despliegue** (decisión del usuario del 2026-12-07): con las fases anteriores, hasta la US5, se despliega. Es el corte mínimo para producción.
    8. **US6** (publicación separada de la entrevista, P3, **opcional**).
    9. **Cierre**: accesibilidad, quickstart y despliegue final.

    La tabla `reclamos` se crea en la base aunque su interfaz llegue con la US5, para que las guardas de FR-033 («sin reclamos pendientes») ya existan y no cambien después. Todas las migraciones son aditivas y compatibles con la versión anterior (R-78 de la 004). No hay colas, servicios ni variables de entorno nuevos, salvo `acta_max_bytes` con su valor por defecto.

- **Rationale**: es lo que pidió el usuario: si falta tiempo, se omite la P3 (opcional) y se despliega con la P2. Solo si la P2 no llega se despliega con las fases hasta la US4, y los reclamos van por mesa de partes.
- **Alternatives considered**: implementar los reclamos antes que la entrevista: retrasaría el primer flujo completo.
