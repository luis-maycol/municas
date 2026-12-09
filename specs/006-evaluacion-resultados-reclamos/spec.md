# Feature Specification: Evaluación, resultados y reclamos

**Feature Branch**: `006-evaluacion-resultados-reclamos`

**Created**: 2026-12-07

**Status**: Draft

**Input**: User description: "Spec 006 – Evaluación, resultados y reclamos. Contexto: MuniCAS ya tiene convocatorias con cronograma, comité (presidente, secretario, vocal y resolución) y estados efectivos por reloj de BD (004), y postulaciones con ficha por requisito, sustentos en R2, bonificaciones declaradas, versiones y constancia (005, FR-011 liga cada declaración a la identidad del requisito). Esta spec cubre desde el cierre de la postulación hasta la publicación del resultado final. Fuente del flujo real: docs/validacion/visita-municipalidad-2026-11-20.md. Alcance: 1. Evaluación curricular: el comité marca «cumple» o «no cumple» por cada requisito mínimo de cada postulante, con observación obligatoria si no cumple, viendo la ficha y los sustentos (URL temporal). Solo después del cierre de postulación y dentro de las fechas de la etapa en el cronograma. Resultado: apto o no apto (eliminatorio). 2. Entrevista personal solo para aptos: puntaje por criterio (experiencia, conocimiento del puesto, cultura general, razonamiento) con puntaje mínimo aprobatorio configurable por convocatoria. 3. Resultados finales: puntaje final con bonificaciones de ley sobre el puntaje total (discapacidad y licenciado de FF. AA., porcentajes según la normativa vigente, a confirmar en clarify), solo si la convocatoria las tiene activas y el sustento fue aceptado. Desempate y orden de mérito; ganador y accesitario por puesto. 4. Publicación por etapa (resultados curriculares, de entrevista y finales) en el portal público, con enlace para compartir; los postulantes ven su resultado en «Mis postulaciones». Los resultados públicos muestran solo lo que la normativa permite (DNI parcialmente oculto o código de postulación). 5. Reclamos: el postulante presenta un reclamo por etapa publicada dentro de un plazo configurable en fecha y hora (por defecto el día siguiente a la publicación, 8:00 a 12:00, hora de Lima, reloj de BD); el comité lo resuelve (fundado o infundado, con respuesta) y si es fundado se corrige la evaluación con auditoría y se vuelve a publicar. 6. Actas en PDF por etapa (evaluación curricular, entrevista, resultados finales) generadas por el sistema; RRHH sube el escaneo firmado a mano con su huella SHA-256 y registro en auditoría (modalidad de transición del art. 47.1 del D. S. 029-2021-PCM). No se publica una etapa sin su acta firmada subida. 7. Permisos: solo miembros activos del comité de esa convocatoria evalúan; RRHH publica y sube actas; aislamiento multitenant como en 001–005; auditoría de cada evaluación, cambio, publicación y reclamo. Fuera de alcance (trabajo futuro): vistos buenos previos (RF-060), reporte de cuota del 5 % de personal con discapacidad, nueva convocatoria de una plaza ya convocada, miembro del área técnica en el comité, notificaciones por correo (007), firma digital con certificado. Restricciones: misma arquitectura y convenciones de 001–005 (Laravel 13, Inertia/React, R2, Redis, Pest/Vitest), sin dependencias nuevas sin aprobación. Plazo: la 006 debe quedar desplegada a más tardar el 10 de diciembre de 2026 (presentación el 15); priorizar P1 para que el flujo completo cierre de punta a punta."

## Clarifications

### Session 2026-12-07

- Q: ¿Qué puntaje curricular recibe un postulante apto? → A: El puntaje máximo de la etapa, automáticamente; el puntaje curricular con tabla de calificación queda como trabajo futuro (FR-009, FR-042).
- Q: ¿Qué datos de identidad muestran los resultados públicos? → A: Apellidos y nombres más el DNI parcialmente oculto; la página pública de resultados MUST pedir a los buscadores que no la indexen, con la meta etiqueta robots y la cabecera X-Robots-Tag «noindex» (FR-026, FR-028).
- Q: ¿Volver a publicar una etapa tras un reclamo fundado abre otro plazo de reclamos? → A: Sí, pero solo para los postulantes cuyo resultado de la etapa cambió por la corrección (FR-032).
- Bonificaciones confirmadas por el usuario: 15 % por discapacidad (Ley 29973) y 10 % por licenciado de las FF. AA. (Ley 29248), sobre el puntaje total, como en FR-012 de la 004 (FR-016).

## User Scenarios & Testing _(mandatory)_

### User Story 1 - El comité hace la evaluación curricular por requisito (Priority: P1)

Después del cierre de la postulación, y dentro de las fechas de la evaluación curricular del cronograma, un miembro vigente del comité abre la lista de postulaciones enviadas de un puesto y, una por una, revisa la ficha de la versión vigente y sus sustentos. Por cada requisito mínimo marca «cumple» o «no cumple»; si no cumple, escribe la observación. Si el postulante declaró una bonificación activa en la convocatoria, el comité la marca como «aceptada» o «no aceptada» (con observación). Cuando todos los requisitos están marcados, la postulación queda «Apta» si cumple todos y «No apta» si falla alguno.

**Why this priority**: es la etapa que más trabajo le cuesta a la municipalidad (visita del 20 de noviembre) y la que filtra a quién se entrevista; sin ella no existe ninguna de las etapas siguientes.

**Independent Test**: con la hora fijada respecto de la base de datos dentro de la evaluación curricular, un miembro del comité evalúa tres postulaciones de un puesto con cuatro requisitos: marca todo «cumple» en la primera (queda Apta), un «no cumple» con observación en la segunda (queda No apta) e intenta guardar un «no cumple» sin observación en la tercera (se rechaza). Un evaluador que no es del comité recibe 403 y un RRHH de otra municipalidad, 404.

**Acceptance Scenarios**:

1. **Given** una convocatoria cuya postulación cerró y cuya evaluación curricular está en curso según la hora de la base de datos, **When** un miembro vigente del comité abre la lista de un puesto, **Then** ve las postulaciones enviadas (no retiradas) con su código, nombres, el avance de su evaluación (sin empezar, en curso, completa) y su resultado provisional.
2. **Given** una postulación, **When** el miembro la abre, **Then** ve cada requisito del puesto con su grupo y texto, la declaración del postulante para ese requisito, las entradas de perfil copiadas y sus sustentos (que se abren con un enlace temporal, como en la 005), junto a los controles «cumple» y «no cumple».
3. **Given** un requisito marcado «no cumple» sin observación, **When** el miembro guarda, **Then** el sistema lo rechaza indicando el requisito.
4. **Given** una postulación con todos sus requisitos marcados «cumple», **When** se guarda la última marca, **Then** la postulación queda «Apta»; **and given** al menos uno «no cumple», **then** queda «No apta».
5. **Given** una postulación con la bonificación por discapacidad declarada y activa en la convocatoria, **When** el miembro la marca «no aceptada» sin observación, **Then** se rechaza; **and when** la marca «aceptada», **then** queda registrada para el cálculo final.
6. **Given** una hora anterior al inicio o posterior al fin de la evaluación curricular según la base de datos, **When** un miembro intenta guardar una marca, **Then** el sistema lo rechaza indicando las fechas de la etapa.
7. **Given** un evaluador que no es miembro vigente del comité de esa convocatoria, **When** intenta abrir la evaluación, **Then** recibe «acceso denegado» (403); **and given** un usuario de otra municipalidad, **then** recibe «no encontrado» (404).
8. **Given** cada marca, observación o cambio, **When** se guarda, **Then** queda en la auditoría con el miembro, la postulación (por su código), el requisito, el valor anterior y el nuevo.

---

### User Story 2 - RRHH genera el acta, sube el escaneo firmado y publica los resultados de una etapa (Priority: P1)

Cuando todas las postulaciones de la etapa están evaluadas, RRHH genera el acta de la etapa en PDF, la imprime para que el comité la firme a mano y sube el escaneo firmado. Con el acta firmada subida, publica los resultados: aparecen en una página pública con enlace para compartir, enlazada desde el detalle de la convocatoria, y cada postulante ve su resultado en «Mis postulaciones». El mismo mecanismo sirve para las tres publicaciones: resultados curriculares, resultados de la entrevista (historia 6) y resultados finales.

**Why this priority**: publicar es lo que vuelve oficial la evaluación y lo que habilita la siguiente etapa y los reclamos; el acta firmada es la condición legal de la modalidad de transición (art. 47.1 del D. S. 029-2021-PCM).

**Independent Test**: con una evaluación curricular completa, RRHH intenta publicar sin acta y se rechaza; genera el acta, sube un PDF escaneado y publica; un visitante sin sesión abre el enlace compartido y ve la lista por puesto con apellidos y nombres, DNI parcialmente oculto y «Apto» o «No apto», y la respuesta lleva «noindex»; el postulante ve en «Mis postulaciones» su resultado y las observaciones de sus requisitos no cumplidos.

**Acceptance Scenarios**:

1. **Given** una etapa con alguna postulación sin evaluar por completo, **When** RRHH intenta generar el acta o publicar, **Then** el sistema lo impide indicando cuántas postulaciones faltan y de qué puestos.
2. **Given** una etapa evaluada por completo, **When** RRHH genera el acta, **Then** obtiene un PDF con la municipalidad, la convocatoria, la etapa, la fecha, los resultados por puesto y un espacio de firma para cada miembro vigente del comité con su nombre y cargo; la generación se audita.
3. **Given** un acta generada, **When** RRHH sube el escaneo firmado (PDF), **Then** el sistema comprueba que es un PDF real, guarda su tamaño y su huella SHA-256 y lo audita; un archivo que no es PDF o supera el tamaño máximo se rechaza con el motivo.
4. **Given** una etapa sin el escaneo firmado subido y verificado, **When** RRHH intenta publicar, **Then** el sistema lo rechaza indicando que falta el acta firmada.
5. **Given** una etapa con su acta firmada, **When** RRHH publica, **Then** los resultados aparecen en la página pública de resultados de la convocatoria con la fecha y hora de publicación en hora de Lima, el detalle de la convocatoria en el portal enlaza esa página, cada postulante ve su resultado en «Mis postulaciones» y la publicación se audita.
6. **Given** una evaluación modificada después de generar el acta, **When** RRHH intenta publicar, **Then** el sistema exige generar de nuevo el acta y subir su escaneo firmado, porque el acta ya no coincide con los resultados.
7. **Given** una etapa aún no publicada, **When** un postulante consulta «Mis postulaciones» o un visitante consulta el portal, **Then** no ve ningún resultado de esa etapa, solo «En evaluación».
8. **Given** un evaluador o un postulante, **When** intenta generar un acta, subir un escaneo o publicar, **Then** recibe «acceso denegado» (403).

---

### User Story 3 - El comité registra la entrevista personal de los aptos (Priority: P1)

Publicados los resultados curriculares y resueltos sus reclamos, durante las fechas de la entrevista del cronograma, el comité registra para cada postulante apto un puntaje por criterio: experiencia, conocimiento del puesto, cultura general y razonamiento. El sistema suma los criterios y marca la entrevista como «Aprobada» si alcanza el puntaje mínimo aprobatorio de la convocatoria o «Desaprobada» si no lo alcanza.

**Why this priority**: es la segunda y última etapa evaluable de la visita; sin ella no hay puntaje final ni ganador.

**Independent Test**: con la hora fijada dentro de la entrevista, en una convocatoria con entrevista de máximo 50 y mínimo 30, el comité registra 10, 8, 7 y 6 a un apto (31, Aprobada) y 5, 5, 5, 5 a otro (20, Desaprobada); un criterio por encima de su máximo se rechaza; un postulante no apto no aparece en la lista.

**Acceptance Scenarios**:

1. **Given** los resultados curriculares publicados y sin reclamos pendientes, y la entrevista en curso según la base de datos, **When** un miembro del comité abre la entrevista de un puesto, **Then** ve solo las postulaciones aptas, cada una con los cuatro criterios y su puntaje máximo.
2. **Given** un puntaje negativo, con más de dos decimales o mayor que el máximo del criterio, **When** el miembro guarda, **Then** el sistema lo rechaza indicando el criterio.
3. **Given** los cuatro criterios registrados, **When** se guarda, **Then** el puntaje de la entrevista es su suma y la entrevista queda «Aprobada» si la suma es mayor o igual que el mínimo aprobatorio, o «Desaprobada» si es menor.
4. **Given** un postulante apto que no se presentó, **When** el miembro lo marca «No se presentó», **Then** su entrevista queda «Desaprobada» sin puntaje, y así se publica.
5. **Given** una hora fuera de las fechas de la entrevista, o resultados curriculares no publicados, o reclamos curriculares sin resolver, **When** un miembro intenta registrar un puntaje, **Then** el sistema lo rechaza indicando el motivo.
6. **Given** cada puntaje o cambio, **When** se guarda, **Then** se audita con el miembro, el código de la postulación, el criterio, el valor anterior y el nuevo.

---

### User Story 4 - El sistema calcula los resultados finales y RRHH los publica (Priority: P1)

Con la entrevista completa, el sistema calcula para cada postulante con entrevista aprobada su puntaje total (con los pesos de la convocatoria), le suma las bonificaciones de ley que el comité aceptó, ordena por mérito cada puesto aplicando las reglas de desempate y declara ganadores (tantos como plazas tenga el puesto) y accesitarios. RRHH genera el acta de resultados finales, sube su escaneo firmado y publica. Vencido el plazo de reclamos y resueltos todos, RRHH concluye la convocatoria, que pasa a «Finalizada» (o a «Desierta» si ningún puesto tuvo ganador).

**Why this priority**: es el resultado que el ciudadano y la municipalidad esperan y el que cierra el ciclo CAS de punta a punta.

**Independent Test**: en un puesto de 1 plaza con pesos 40 % curricular y 60 % entrevista, tres postulantes aptos con entrevista aprobada, uno con discapacidad aceptada y otro con licenciado de FF. AA. no aceptada: el orden de mérito y los puntajes coinciden con el cálculo hecho a mano, el primero es «Ganador», el segundo «Accesitario» y el tercero «Aprobado no seleccionado»; publicada el acta, RRHH concluye y la convocatoria pasa a «Finalizada».

**Acceptance Scenarios**:

1. **Given** una entrevista con algún apto sin evaluar, **When** RRHH abre los resultados finales, **Then** el sistema indica que falta completar la entrevista y no los calcula.
2. **Given** un postulante con entrevista aprobada, **When** se calculan los resultados, **Then** su puntaje total es la suma, por etapa, del puntaje obtenido dividido entre el máximo de la etapa y multiplicado por el peso de la etapa (escala de 0 a 100), con dos decimales.
3. **Given** un postulante con bonificación aceptada por el comité y activa en la convocatoria, **When** se calcula su puntaje final, **Then** se suma el porcentaje de ley sobre su puntaje total; **and given** una bonificación declarada pero no aceptada, o no activa, **then** no se suma.
4. **Given** dos postulantes del mismo puesto con el mismo puntaje final, **When** se ordena por mérito, **Then** se aplican en orden las reglas de desempate (FR-024) y, si el empate persiste, el sistema lo señala y el comité fija el orden con una justificación que se audita y aparece en el acta.
5. **Given** un puesto de N plazas, **When** se ordena por mérito, **Then** los N primeros son «Ganador», los siguientes aprobados hasta N más son «Accesitario» y el resto «Aprobado no seleccionado»; los desaprobados en la entrevista y los no aptos aparecen como tales y sin orden de mérito.
6. **Given** un puesto sin ningún postulante con entrevista aprobada, **When** se publican los resultados finales, **Then** el puesto figura como «Desierto».
7. **Given** los resultados finales publicados, el plazo de reclamos vencido y ningún reclamo pendiente, **When** RRHH concluye la convocatoria, **Then** pasa a «Finalizada» si al menos un puesto tiene ganador, o a «Desierta» si ninguno lo tiene, y la transición se audita; **and given** un reclamo pendiente o el plazo aún abierto, **then** la acción se rechaza indicando el motivo.

---

### User Story 5 - El postulante presenta un reclamo y el comité lo resuelve (Priority: P2)

Publicada una etapa, el postulante que fue evaluado en ella puede presentar un reclamo desde «Mis postulaciones» dentro del plazo de reclamos de esa etapa, decidido con la hora de la base de datos. El comité lo resuelve como «fundado» o «infundado» con una respuesta escrita. Si es fundado, el comité corrige la evaluación de esa postulación en esa etapa (con auditoría que liga el cambio al reclamo) y RRHH vuelve a publicar la etapa con su acta rectificada firmada.

**Why this priority**: es un derecho del postulante y parte del proceso legal, pero el flujo de punta a punta funciona cuando nadie reclama; por eso va después de las historias P1, dado el plazo del 10 de diciembre.

**Independent Test**: con la hora fijada respecto de la base de datos, un postulante No apto presenta un reclamo a las 11:59:59 del plazo «8:00 a 11:59» y se acepta; otro a las 12:00:00 y se rechaza; un segundo reclamo del mismo postulante en la misma etapa devuelve el ya presentado. El comité lo declara fundado, cambia el requisito a «cumple» y el postulante queda Apto; RRHH sube el acta rectificada y vuelve a publicar; la página pública muestra «Actualizado el …» y el postulante ve la respuesta.

**Acceptance Scenarios**:

1. **Given** una etapa publicada y la hora de la base de datos dentro de su plazo de reclamos [inicio, fin), **When** un postulante evaluado en esa etapa envía un reclamo con su texto, **Then** queda registrado con la fecha y hora de la base de datos y recibe un número de reclamo visible en «Mis postulaciones».
2. **Given** la hora de la base de datos antes del inicio o en el fin del plazo o después, **When** el postulante envía el reclamo, **Then** se rechaza con el plazo en hora de Lima («Los reclamos se recibieron hasta las 11:59:59 del 10/12/2026»), aunque haya abierto el formulario a tiempo.
3. **Given** un reclamo ya presentado por el postulante en esa etapa, **When** envía otro, **Then** el sistema le muestra el ya presentado y no crea uno nuevo.
4. **Given** un reclamo presentado, **When** un miembro vigente del comité lo resuelve como «fundado» o «infundado» con su respuesta, **Then** el postulante ve la resolución y la respuesta en «Mis postulaciones», y la resolución se audita; una resolución sin respuesta se rechaza.
5. **Given** un reclamo fundado, **When** el comité corrige la evaluación de esa postulación en esa etapa, **Then** la corrección se audita con el valor anterior, el nuevo y el número de reclamo; las evaluaciones de otras postulaciones no se pueden cambiar por ese reclamo.
6. **Given** una etapa con correcciones por reclamos fundados, **When** RRHH genera el acta rectificada, sube su escaneo firmado y vuelve a publicar, **Then** la página pública muestra los resultados corregidos con «Actualizado el …», la publicación anterior queda en el historial y solo los postulantes cuyo resultado cambió tienen un plazo de reclamos nuevo, que ven en «Mis postulaciones».
7. **Given** reclamos sin resolver o un plazo de reclamos aún abierto en una etapa, **When** se intenta empezar la etapa siguiente (registrar entrevistas, publicar resultados finales o concluir), **Then** el sistema lo impide indicando cuántos reclamos faltan resolver.
8. **Given** un reclamo de otra municipalidad o de otro postulante, **When** alguien intenta abrirlo, **Then** recibe «no encontrado» (404).

---

### User Story 6 - RRHH publica por separado los resultados de la entrevista (Priority: P3)

Si las bases de la convocatoria lo indican, RRHH publica los resultados de la entrevista antes de los finales, con su acta firmada y su propio plazo de reclamos. Si no lo hace, los resultados finales incluyen los puntajes de la entrevista y sus reclamos cubren ambas etapas.

**Why this priority**: el cronograma de la 004 no tiene una fecha para publicar la entrevista y en la práctica muchas convocatorias publican solo el resultado final; es útil, pero el flujo cierra sin ella.

**Independent Test**: RRHH publica los resultados de la entrevista con su acta firmada y un plazo de reclamos; los resultados finales no se pueden publicar hasta que ese plazo venza y sus reclamos estén resueltos. En otra convocatoria, RRHH publica directamente los finales y la página pública muestra los puntajes de la entrevista dentro de ellos.

**Acceptance Scenarios**:

1. **Given** una entrevista completa con su acta firmada, **When** RRHH publica sus resultados, **Then** aparecen en la página pública con el puntaje de cada apto y «Aprobada» o «Desaprobada», y se abre su plazo de reclamos.
2. **Given** resultados de entrevista publicados, **When** RRHH intenta publicar los finales antes de que venza ese plazo o con reclamos pendientes, **Then** se rechaza indicando el motivo.
3. **Given** una convocatoria sin publicación de la entrevista, **When** RRHH publica los resultados finales, **Then** un reclamo sobre los finales puede referirse también al puntaje de la entrevista.

---

### Edge Cases

- El comité no termina la evaluación curricular dentro de sus fechas: después del fin ya no puede marcar; RRHH debe mover las etapas posteriores al cierre del cronograma con comunicado (FR-006a de la 004) y luego el comité continúa.
- RRHH quiere publicar los resultados curriculares cuando el plazo de reclamos del cronograma ya empezó: se rechaza, porque el postulante perdería parte de su plazo; RRHH primero mueve esas fechas con comunicado (FR-006a de la 004).
- Dos miembros del comité guardan a la vez la evaluación de la misma postulación: el segundo recibe un aviso de que cambió y debe recargar; no se pierde ninguna marca sin aviso.
- Un miembro del comité es reemplazado durante la evaluación (FR-014 de la 004): sus marcas se conservan con su autoría; desde ese momento ya no puede evaluar y el acta lista a los miembros vigentes al generarla.
- Un sustento quedó «rechazado» por la comprobación técnica después del envío (FR-015 de la 005): el comité lo ve como «rechazado» y decide; el sistema no marca «no cumple» automáticamente.
- Una postulación retirada antes del cierre no aparece en ninguna etapa ni en los resultados.
- Una convocatoria cerró sin ninguna postulación enviada, o tras los reclamos curriculares no queda ningún apto en ningún puesto: RRHH la declara «Desierta» con motivo, y se audita.
- Un puesto queda sin aptos pero otros puestos sí tienen: la convocatoria sigue y ese puesto figura como «Desierto» en los resultados finales.
- La municipalidad se suspende con un plazo de reclamos abierto: los postulantes sí pueden presentar reclamos dentro del plazo (es un derecho del ciudadano); el personal no puede evaluar, publicar ni resolver hasta la reactivación (modo solo lectura de la 001).
- El postulante intenta reclamar una etapa en la que no fue evaluado (por ejemplo, la entrevista siendo no apto): la opción no aparece y el envío directo se rechaza.
- El acta firmada se sube y después alguien cambia una evaluación por un reclamo fundado: el acta anterior queda en el historial con su huella; la nueva publicación exige el acta rectificada.
- El postulante eliminó su cuenta después de postular (FR-039 de la 005): su postulación se evalúa y publica igual con la copia de identidad de su versión enviada (nombres y DNI parcial); no puede presentar reclamos porque ya no entra.
- Los textos de observaciones, reclamos y respuestas traen HTML o enlaces: se muestran como texto plano.
- Muchos postulantes abren los resultados públicos en el momento de la publicación: la página responde rápido, sin errores, y muestra la última publicación en la siguiente carga.

## Requirements _(mandatory)_

### Functional Requirements

**Acceso y momento de cada etapa**

- **FR-001**: Solo los miembros vigentes del comité de la convocatoria (FR-013 y FR-014 de la 004) MUST poder registrar o cambiar evaluaciones y resolver reclamos. RRHH MUST poder ver el avance y los resultados, generar actas, subir sus escaneos, publicar y concluir, pero MUST NOT evaluar salvo que también sea miembro vigente del comité. Un evaluador que no es miembro vigente y los postulantes MUST recibir «acceso denegado» (403); el acceso desde otra municipalidad MUST responder «no encontrado» (404); el Súper Admin MUST NOT acceder.
- **FR-002**: La evaluación curricular MUST poder registrarse solo cuando el cierre de la postulación pasó y la hora de la base de datos está dentro de [inicio, fin) de la evaluación curricular del cronograma. La entrevista MUST poder registrarse solo dentro de [inicio, fin) de la entrevista, con los resultados curriculares publicados, su plazo de reclamos vencido y todos sus reclamos resueltos.
- **FR-003**: Fuera de esas ventanas, y después de publicar una etapa, la evaluación de esa etapa MUST cambiar solo por la corrección de un reclamo fundado (FR-031).
- **FR-004**: Solo MUST evaluarse la versión vigente de las postulaciones enviadas (no retiradas) al cierre; las retiradas MUST NOT aparecer en ninguna etapa ni en los resultados.

**Evaluación curricular**

- **FR-005**: Por cada postulación, el comité MUST marcar cada requisito mínimo del puesto (ligado a su identidad, FR-011 de la 005) como «cumple» o «no cumple»; «no cumple» MUST llevar una observación (máximo 1 000 caracteres).
- **FR-006**: La pantalla de evaluación MUST mostrar, por requisito, su grupo y texto, la declaración del postulante, las entradas de perfil copiadas y sus sustentos con su estado, que se abren con un enlace temporal (FR-031 de la 005).
- **FR-007**: Por cada bonificación declarada y activa en la convocatoria, el comité MUST marcarla «aceptada» o «no aceptada»; «no aceptada» MUST llevar una observación. Una bonificación no activa en la convocatoria MUST ignorarse.
- **FR-008**: Una postulación MUST quedar «Apta» si todos sus requisitos están marcados «cumple» y toda bonificación declarada y activa está decidida; «No apta» solo cuando todos los requisitos y bonificaciones están decididos y alguno es «no cumple»; «Sin evaluar» si no tiene ninguna marca; y «En curso» mientras falte alguna marca de requisito o de bonificación (aunque ya haya un «no cumple»).
- **FR-009**: Una postulación apta MUST recibir automáticamente el puntaje máximo de la evaluación curricular de la convocatoria (FR-011 de la 004); el comité no lo ingresa ni lo cambia. Una postulación no apta MUST NOT tener puntaje y queda eliminada.

**Entrevista personal**

- **FR-010**: La entrevista MUST registrarse solo para las postulaciones aptas según los resultados curriculares vigentes (incluidas las que pasaron a aptas por un reclamo fundado).
- **FR-011**: La entrevista MUST tener cuatro criterios: experiencia, conocimiento del puesto, cultura general y razonamiento. Cada criterio MUST tener como máximo un cuarto del puntaje máximo de la entrevista de la convocatoria (FR-011 de la 004), en centésimas, y el último criterio absorbe el residuo del redondeo para que los cuatro máximos sumen exactamente el máximo de la etapa.
- **FR-012**: Cada puntaje de criterio MUST estar entre 0 y su máximo, con a lo sumo dos decimales. El puntaje de la entrevista MUST ser la suma de los cuatro, y la entrevista MUST quedar «Aprobada» si la suma es mayor o igual que el mínimo aprobatorio de la convocatoria y «Desaprobada» si es menor.
- **FR-013**: El comité MUST poder marcar a un apto como «No se presentó»; su entrevista queda «Desaprobada» sin puntaje.

**Resultados finales**

- **FR-014**: Los resultados finales MUST calcularse solo cuando todas las entrevistas aptas estén registradas y, si se publicaron los resultados de la entrevista (FR-034), con su plazo de reclamos vencido y sus reclamos resueltos.
- **FR-015**: Para cada postulación con entrevista aprobada, el puntaje total MUST ser Σ por etapa (puntaje obtenido ÷ puntaje máximo de la etapa × peso de la etapa), en escala de 0 a 100, redondeado a dos decimales una sola vez al final.
- **FR-016**: El puntaje final MUST ser el puntaje total más, por cada bonificación activa en la convocatoria y aceptada por el comité, su porcentaje de ley calculado sobre el puntaje total: 15 % por discapacidad (Ley 29973) y 10 % por licenciado de las Fuerzas Armadas (Ley 29248), como fija FR-012 de la 004. Si aplican las dos, ambas se calculan sobre el puntaje total y se suman. El resultado MUST mostrar el puntaje total, cada bonificación aplicada y el puntaje final.
- **FR-017**: Cada puesto MUST ordenarse por puntaje final de mayor a menor. En caso de empate MUST aplicarse en este orden: (1) mayor puntaje en la entrevista; (2) mayor puntaje en la evaluación curricular; (3) si persiste, el sistema MUST señalarlo y el comité MUST fijar el orden con una justificación escrita, que se audita y se imprime en el acta.
- **FR-018**: En un puesto de N plazas, los N primeros del orden de mérito MUST quedar como «Ganador», los siguientes aprobados, hasta N más, como «Accesitario», y el resto de aprobados como «Aprobado no seleccionado». Los desaprobados en la entrevista y los no aptos MUST figurar con esa condición y sin orden de mérito. Un puesto sin ganadores MUST figurar como «Desierto».
- **FR-019**: Los cálculos MUST repetirse automáticamente ante cualquier corrección por reclamo fundado y MUST dar siempre el mismo resultado para los mismos datos.

**Actas**

- **FR-020**: Por cada etapa (evaluación curricular, entrevista y resultados finales), RRHH MUST poder generar el acta en PDF cuando la etapa está evaluada por completo. El acta MUST incluir la municipalidad (con su logo), la convocatoria, la etapa, la fecha de generación en hora de Lima, por puesto la lista de postulaciones con código, nombres, DNI parcialmente oculto y resultado de la etapa (con observaciones de los requisitos no cumplidos en la curricular, puntajes por criterio en la entrevista, y puntajes, bonificaciones, orden de mérito y condición en los finales), las justificaciones de desempate, y un espacio de firma con el nombre y cargo de cada miembro vigente del comité y el número de la resolución que lo aprueba.
- **FR-021**: RRHH MUST poder subir el escaneo firmado a mano del acta: un PDF de hasta 20 MB por defecto (configurable, con el tope de plataforma de 50 MB), subido directo al almacenamiento de objetos privado bajo la carpeta de la municipalidad y la convocatoria, comprobado en segundo plano (PDF real y legible) y con su tamaño y huella SHA-256 registrados, con el mismo mecanismo de documentos de la 004. La subida MUST auditarse con la huella.
- **FR-022**: Un acta MUST quedar ligada a los resultados con los que se generó; si una evaluación de la etapa cambia después, el acta y su escaneo MUST quedar como no vigentes y MUST exigirse generar y subir una nueva. Las actas y escaneos anteriores MUST conservarse en el historial, sin borrarse.
- **FR-023**: Los escaneos de actas MUST verse solo por RRHH y el comité de la convocatoria, con enlace temporal; MUST NOT publicarse en el portal en esta feature.

**Publicación**

- **FR-024**: RRHH MUST poder publicar una etapa solo si está evaluada por completo y tiene su acta vigente con el escaneo firmado subido y verificado. La publicación de los resultados curriculares MUST hacerse antes del inicio del plazo de reclamos del cronograma; en otro caso MUST rechazarse indicando que primero se muevan esas fechas.
- **FR-025**: Cada publicación MUST registrar la fecha y hora de la base de datos y aparecer en una página pública de resultados de la convocatoria, con un enlace estable para compartir, accesible sin sesión y enlazada desde el detalle de la convocatoria en el portal (FR-031 de la 004). La página MUST mostrar cada etapa publicada por puesto, con su fecha y hora de publicación en hora de Lima y, si se volvió a publicar, «Actualizado el …».
- **FR-026**: Los resultados públicos MUST identificar a cada postulante con sus apellidos y nombres y su DNI parcialmente oculto (como en la constancia de la 005), tomados de la copia de identidad de su versión enviada (FR-036 de la 005), y MUST mostrar solo el resultado de la etapa (apto o no apto; puntaje de la entrevista y aprobada o desaprobada; puntaje total, bonificaciones aplicadas, puntaje final, orden de mérito y condición). Las observaciones del comité, las declaraciones, los sustentos y el tipo de bonificación declarada pero no aceptada MUST NOT publicarse.
- **FR-027**: En «Mis postulaciones» (FR-027 de la 005), el postulante MUST ver, por cada etapa publicada, su resultado completo: en la curricular, el resultado por requisito con las observaciones de los no cumplidos y la decisión sobre sus bonificaciones; en la entrevista, el puntaje por criterio; en los finales, su puntaje total, bonificaciones, puntaje final, orden de mérito y condición; además, el plazo de reclamos de la etapa en hora de Lima y el acceso para reclamar mientras esté abierto. Antes de publicar una etapa MUST ver solo «En evaluación».
- **FR-028**: La página pública de resultados MUST pedir a los buscadores que no la indexen ni sigan sus enlaces, con la meta etiqueta robots «noindex» y la cabecera X-Robots-Tag «noindex» en cada respuesta, y MUST NOT figurar en el mapa del sitio. MUST reflejar una publicación en la siguiente carga, cumplir WCAG 2.1 AA, funcionar sin desplazamiento horizontal a 390, 768 y 1024 px y llevar las cabeceras de seguridad del sitio (003), como el portal de la 004.

**Reclamos**

- **FR-029**: Cada etapa publicada MUST tener un plazo de reclamos [inicio, fin). Para los resultados curriculares es el de «presentación de reclamos» del cronograma (FR-007 de la 004). Para la entrevista (si se publica) y los resultados finales, RRHH MUST fijarlo al publicar; el formulario MUST proponer por defecto el día siguiente a la publicación de 08:00 a 11:59 (hora de Lima, último minuto incluido, guardado según FR-008 de la 004), y el inicio MUST ser posterior a la publicación. Una vez empezado, el plazo MUST NOT acortarse ni moverse.
- **FR-030**: Un postulante evaluado en una etapa publicada MUST poder presentar un reclamo sobre esa etapa con un texto (máximo 3 000 caracteres). La decisión de «en plazo» MUST tomarla únicamente la hora de la base de datos en la misma operación que registra el reclamo, con intervalo semiabierto; fuera de plazo MUST rechazarse explicando el plazo en hora de Lima. Un postulante MUST tener como máximo un reclamo por etapa y publicación, garantizado por la base de datos; un envío repetido MUST devolver el reclamo ya presentado.
- **FR-031**: Un miembro vigente del comité MUST poder resolver un reclamo como «fundado» o «infundado» con una respuesta obligatoria (máximo 3 000 caracteres). Si es fundado, el comité MUST poder corregir la evaluación de esa postulación en esa etapa —también fuera de la ventana de la etapa—, y cada corrección MUST auditarse con el valor anterior, el nuevo y el número de reclamo. Un reclamo MUST NOT permitir cambiar otras postulaciones.
- **FR-032**: Una etapa con correcciones por reclamos fundados MUST volver a publicarse con su acta rectificada (FR-022) antes de pasar a la etapa siguiente. La nueva publicación MUST conservar la anterior en el historial y MUST abrir un plazo de reclamos nuevo solo para los postulantes cuyo resultado de la etapa cambió respecto de la publicación anterior (resultado apto o no apto; puntaje o condición de la entrevista; puntaje final, orden de mérito o condición en los finales), incluido el que reclamó. RRHH lo fija al volver a publicar, con el mismo valor por defecto y las mismas reglas de FR-029. Los demás postulantes MUST NOT poder reclamar de nuevo; el sistema MUST mostrar a cada uno si tiene un plazo nuevo.
- **FR-033**: Mientras una etapa tenga su plazo de reclamos abierto o reclamos sin resolver, el sistema MUST impedir empezar la siguiente (registrar entrevistas, publicar resultados de entrevista o finales) y concluir la convocatoria.

**Publicación opcional de la entrevista y conclusión**

- **FR-034**: RRHH MUST poder publicar los resultados de la entrevista como etapa propia (con acta, publicación y plazo de reclamos), o no hacerlo. Si no se publica, los resultados finales MUST incluir los puntajes de la entrevista y un reclamo sobre los finales MAY referirse también a la entrevista.
- **FR-035**: Con los resultados finales publicados, su plazo de reclamos vencido y ningún reclamo pendiente, RRHH MUST poder concluir la convocatoria: pasa a «Finalizada» si al menos un puesto tiene ganador o a «Desierta» si ninguno lo tiene (FR-017 de la 004).
- **FR-036**: RRHH MUST poder declarar «Desierta» una convocatoria cerrada o en evaluación, con motivo obligatorio, cuando no hubo postulaciones enviadas o, con los resultados curriculares publicados y sus reclamos resueltos, no queda ningún apto en ningún puesto. La declaración MUST auditarse y publicar un comunicado de tipo sistema en el detalle de la convocatoria (FR-026 de la 004).

**Transversales**

- **FR-037**: Toda entidad de esta feature (evaluaciones, actas, publicaciones, reclamos) MUST pertenecer a la municipalidad de la convocatoria y aislarse como en la 001: el acceso cruzado responde 404, también en trabajos en cola, enlaces temporales y descargas. La página pública de resultados es pública por diseño.
- **FR-038**: MUST auditarse en la auditoría de la municipalidad: cada marca, puntaje, decisión de bonificación y cambio (con valor anterior y nuevo y su autor), cada justificación de desempate, la generación de actas, la subida de escaneos (con su huella), cada publicación y nueva publicación, cada reclamo presentado y rechazado por plazo, cada resolución, cada corrección por reclamo, la conclusión y la declaración de desierta. Los registros MUST identificar la postulación por su código y MUST NOT contener DNI completo ni nombres.
- **FR-039**: Cuando dos miembros guardan la misma evaluación a la vez, el segundo MUST recibir un aviso de que cambió y MUST recargar; ninguna marca se pierde sin aviso.
- **FR-040**: Las pantallas del comité, de RRHH y del postulante MUST cumplir WCAG 2.1 AA, usar el sistema de diseño (`docs/design.md`) y funcionar en celular de 390 px; los textos libres MUST mostrarse como texto plano.
- **FR-041**: Mientras la municipalidad esté suspendida o dada de baja, el personal MUST NOT evaluar, generar actas, publicar, resolver ni concluir (modo solo lectura de la 001); los postulantes MUST poder seguir presentando reclamos dentro de un plazo abierto y viendo sus resultados.
- **FR-042**: Esta feature MUST NOT incluir: vistos buenos previos (RF-060), reporte de la cuota del 5 % de personal con discapacidad, nueva convocatoria de una plaza ya convocada, miembro del área técnica en el comité, notificaciones por correo (007) ni firma digital con certificado (RF-058), ni el puntaje curricular con tabla de calificación (puntaje por formación o experiencia adicional al mínimo), que queda como trabajo futuro: en esta feature todo apto recibe el máximo de la etapa (FR-009).

### Key Entities _(include if feature involves data)_

- **Evaluación curricular** (`Evaluacion`): por postulación; estado (sin evaluar, en curso, apta, no apta), puntaje curricular si aplica, versión evaluada.
- **Marca de requisito**: por evaluación y requisito (identidad de la 004); «cumple» o «no cumple», observación, autor y fecha.
- **Decisión de bonificación**: por postulación y bonificación declarada; «aceptada» o «no aceptada», observación, autor.
- **Entrevista**: por postulación apta; puntaje por cada uno de los cuatro criterios, «no se presentó», suma, aprobada o desaprobada.
- **Resultado final**: por postulación con entrevista aprobada; puntaje total, bonificaciones aplicadas, puntaje final, orden de mérito, condición (ganador, accesitario, aprobado no seleccionado) y justificación de desempate si la hubo. Se recalcula, no se edita a mano.
- **Acta**: por convocatoria y etapa; versión, resultados con los que se generó (huella), PDF generado, escaneo firmado (ubicación, tamaño, huella SHA-256, estado de comprobación), quién la subió y cuándo, vigencia.
- **Publicación de etapa**: por convocatoria y etapa; versión, fecha y hora de la base de datos, acta vigente, plazo de reclamos [inicio, fin), publicación anterior a la que reemplaza.
- **Reclamo** (`Reclamo`): por postulación y publicación de etapa; número, texto, fecha y hora de la base de datos, estado (presentado, fundado, infundado), respuesta, quién lo resolvió y cuándo, correcciones ligadas.
- **Postulación, versión, requisito, comité, cronograma y configuración de evaluación** (de la 004 y la 005): se reutilizan.
- **Registro de auditoría** (de la 001): se reutiliza.

## Success Criteria _(mandatory)_

### Measurable Outcomes

- **SC-001**: Un miembro del comité evalúa una postulación de un puesto con ocho requisitos y dos sustentos por requisito en menos de 5 minutos, sin salir de la pantalla de evaluación.
- **SC-002**: Una convocatoria de prueba con dos puestos y 30 postulaciones se recorre de punta a punta (evaluación curricular, actas, publicaciones, entrevista, resultados finales y conclusión) solo con el sistema, sin hojas de cálculo aparte, en una sesión de demostración de menos de 45 minutos.
- **SC-003**: En el 100 % de los casos de prueba, el puntaje final, el orden de mérito y la condición de cada postulante coinciden con el cálculo hecho a mano con las mismas reglas.
- **SC-004**: El 100 % de los reclamos enviados fuera de plazo según la hora de la base de datos se rechazan, y el 100 % de los enviados dentro se aceptan, también en el último segundo del plazo.
- **SC-005**: El 100 % de los intentos de publicar sin acta firmada vigente se rechazan, y cada publicación tiene su acta con huella SHA-256 en la auditoría.
- **SC-006**: Ninguna página pública de resultados muestra un DNI completo, una observación del comité ni un sustento.
- **SC-007**: El 100 % de los intentos de acceso cruzado entre municipalidades a evaluaciones, actas, publicaciones y reclamos obtienen «no encontrado».
- **SC-008**: Una publicación se ve en la página pública y en «Mis postulaciones» en la siguiente carga en el 100 % de los casos, y la página pública responde en menos de 1 segundo para el 95 % de las consultas con 500 visitantes simultáneos.
- **SC-009**: Las pantallas de evaluación, de resultados públicos y de reclamos se usan por completo con teclado y obtienen 0 errores de nivel A o AA en una revisión automática a 390, 768 y 1024 px.
- **SC-010**: Todo cambio de una evaluación después de publicada se puede rastrear hasta su reclamo fundado y su autor en la auditoría.

## Assumptions

- Las bonificaciones son las ya fijadas en FR-012 de la 004 (15 % por discapacidad, Ley 29973; 10 % por licenciado de las FF. AA., Ley 29248), sobre el puntaje total y acumulables; confirmadas por el usuario el 2026-12-07. Otras bonificaciones (por ejemplo, deportista calificado) quedan fuera.
- La evaluación es colegiada: el comité registra una sola marca o puntaje consensuado por requisito o criterio (como en el acta física), que guarda cualquiera de sus miembros vigentes y queda auditado con su autor; no hay puntajes individuales por miembro que se promedien.
- Los cuatro criterios de la entrevista son fijos y valen lo mismo (un cuarto del máximo cada uno); ponderarlos distinto queda para una versión futura, porque la configuración de la evaluación queda fija desde la postulación (FR-006a de la 004).
- Desempate: los criterios de FR-017 son un valor por defecto razonable (la visita no lo detalló); la decisión final ante un empate persistente queda en manos del comité, con justificación en el acta.
- Accesitarios: hasta tantos como plazas tenga el puesto, en orden de mérito.
- El acta es interna: incluye nombres y DNI parcialmente oculto y no se publica en el portal en esta feature; la publicación del acta firmada queda como mejora futura.
- La publicación de los resultados de la entrevista es opcional porque el cronograma de la 004 no tiene esa fecha; para los finales y la entrevista el plazo de reclamos se fija al publicar (la 004 solo programa el de los resultados curriculares). La «absolución de reclamos» del cronograma es una referencia para el comité; el sistema solo exige que todo reclamo esté resuelto antes de seguir.
- Después de publicar, el comité solo corrige evaluaciones mediante reclamos fundados; un error detectado de oficio se tramita con un reclamo o queda para una versión futura.
- El PDF del acta se genera con la librería de PDF ya aprobada en la 005 (`barryvdh/laravel-dompdf`) y el escaneo se sube con el mismo mecanismo de subida directa y comprobación de la 004 y la 005; no se necesitan dependencias nuevas.
- El reclamo se presenta solo con texto; adjuntar un PDF al reclamo queda como mejora futura para cumplir el plazo del 10 de diciembre.
- La convocatoria pasa a «En evaluación» automáticamente al inicio de la evaluación curricular (004); esta feature no cambia esa transición.
- Esta feature cumple el RF-026 del informe (resultados por etapa), que la 004 le traspasó.
- Plazo: desplegada a más tardar el 10 de diciembre de 2026. Si no alcanza el tiempo, se entregan primero las historias P1 (flujo de punta a punta sin reclamos), luego la P2 (reclamos) y al final la P3.
