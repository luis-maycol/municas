# Feature Specification: Notificaciones por correo y asistente virtual público

**Feature Branch**: `007-notificaciones-asistente-virtual`

**Created**: 2026-12-09

**Status**: Draft

**Input**: User description: "Notificaciones por correo y asistente virtual público de MuniCAS (spec 007). Objetivo: que el postulante se entere por correo de cada hito de su postulación sin entrar al sistema, y que cualquier ciudadano resuelva dudas sobre las convocatorias publicadas con un asistente en el portal, atendido en el borde por Cloudflare. Es la última spec antes de la presentación del 15/12/2026: alcance corto y cerrado. US1 Notificaciones por correo al postulante (P1): cuatro avisos, uno por hito: (a) postulación recibida; (b) resultados publicados, al publicar una etapa y al republicar tras un reclamo fundado (FR-032 de la 006), en una republicación solo a quienes cambió el resultado; (c) reclamo resuelto; (d) convocatoria concluida (Finalizada o Desierta). Sin puntajes, DNI ni datos del expediente; en segundo plano y después de confirmar la transacción; nunca dos veces el mismo aviso por el mismo hecho; un fallo de envío no revierte la acción; aislamiento por municipalidad; trato neutro; correo ya configurado, sin variables de entorno nuevas. US2 Asistente virtual público (P2): chat en el portal público, sin sesión, que responde en español solo con información pública de MuniCAS, rechaza preguntas sobre datos de una persona y remite a «Mis postulaciones», no guarda conversaciones, no inventa fechas ni requisitos, enlaza el detalle de la convocatoria; Worker de Cloudflare en workers/ con Workers AI en el plan gratuito, contexto desde un endpoint público de solo lectura con caché, límite por IP y de largo del mensaje, aviso si no responde, accesible y con SSR intacto. Restricciones: constitución, sin dependencias nuevas en la app salvo aprobación, Pest sobre MySQL con Notification::fake, pruebas del Worker sin IA real, Wayfinder, sin D1, migraciones aditivas. Fuera de alcance: reportes, vistos buenos, recordatorios de plazos, avisos al personal municipal, WhatsApp o SMS, darse de baja de avisos y asistente con sesión."

## User Scenarios & Testing _(mandatory)_

### User Story 1 - El postulante recibe un correo en cada hito de su postulación (Priority: P1)

Una persona postula a una convocatoria CAS y no tiene que entrar al sistema todos los días para saber en qué va. Recibe un correo cuando su postulación queda registrada, cuando se publican los resultados de una etapa que la incluye (y cuando se vuelven a publicar con su resultado cambiado), cuando el comité resuelve su reclamo y cuando la convocatoria concluye. Cada correo dice qué pasó, en qué municipalidad y convocatoria, y lleva un enlace que pide iniciar sesión para ver el detalle; nunca trae puntajes, DNI ni datos del expediente.

**Why this priority**: hoy el postulante solo se entera si entra a «Mis postulaciones»; perder la publicación de resultados significa perder el plazo de reclamos (un día, de 8:00 a 12:00 en la 006). El aviso por correo es lo que vuelve el proceso realmente «sin papel ni ventanilla» para el ciudadano.

**Independent Test**: con el envío de correos simulado, se recorre una convocatoria de prueba: dos personas confirman su postulación (cada una recibe un aviso «postulación recibida» con su código de constancia); RRHH publica los resultados curriculares (cada postulación incluida recibe un aviso con el plazo de reclamos en hora de Lima); una persona reclama, el comité lo declara fundado y RRHH republica (solo quien cambió de resultado recibe un nuevo aviso de resultados, y quien reclamó recibe el de «reclamo resuelto»); la convocatoria se concluye (las dos reciben el aviso de conclusión). Se repite el procesamiento de cada aviso como si la cola reintentara y no sale ningún correo duplicado. Ningún correo contiene un puntaje, un DNI ni el nombre de otra municipalidad.

**Acceptance Scenarios**:

1. **Given** una persona que confirma su postulación, **When** la confirmación queda registrada, **Then** recibe un correo «Postulación recibida» con el nombre de la municipalidad, el código de la convocatoria, el puesto, el código de la constancia y un enlace a «Mis postulaciones».
2. **Given** una confirmación repetida que devuelve la constancia ya emitida (idempotencia de la 005), **When** se procesa, **Then** no se envía un segundo aviso «Postulación recibida».
3. **Given** una etapa de una convocatoria evaluada por completo y con su acta firmada, **When** RRHH la publica, **Then** cada postulación incluida en esa publicación recibe un correo «Resultados publicados» con la etapa, el código de la convocatoria, un enlace a «Mis resultados» y, si la etapa tiene plazo de reclamos, su inicio y fin en hora de Lima; las postulaciones de otras convocatorias o no incluidas no reciben nada.
4. **Given** una etapa ya publicada con correcciones por reclamos fundados, **When** RRHH la vuelve a publicar, **Then** solo las postulaciones cuyo resultado de la etapa cambió reciben un nuevo correo «Resultados publicados» con su plazo de reclamos nuevo; las demás no reciben correo.
5. **Given** un reclamo presentado, **When** un miembro del comité lo resuelve, **Then** quien lo presentó recibe un correo «Reclamo resuelto» con el número del reclamo, el sentido (fundado o infundado) y un enlace para ver la respuesta, sin el texto de la respuesta ni puntajes.
6. **Given** una convocatoria con postulaciones, **When** queda «Finalizada» o se declara «Desierta», **Then** cada postulación enviada de esa convocatoria recibe un correo «Convocatoria concluida» con el estado final y un enlace a «Mis postulaciones», sin indicar quién ganó.
7. **Given** cualquier aviso, **When** la cola lo procesa más de una vez por un reintento, **Then** la persona recibe ese aviso una sola vez por ese hecho.
8. **Given** una falla del servicio de correo, **When** se publica una etapa, se resuelve un reclamo, se confirma una postulación o se concluye una convocatoria, **Then** la acción de negocio queda registrada igual, la persona que la hizo no ve ningún error por el correo y el envío se reintenta en segundo plano.
9. **Given** una acción de negocio que falla y se revierte, **When** termina, **Then** no se envía ningún aviso sobre ella.
10. **Given** cualquier aviso, **When** se revisa su contenido, **Then** está en español con trato neutro, nombra solo la municipalidad de la convocatoria y no incluye puntajes, orden de mérito, DNI, observaciones del comité, nombres de archivos ni datos del expediente.

---

### User Story 2 - Un ciudadano resuelve sus dudas con el asistente virtual del portal (Priority: P2)

Un ciudadano entra al catálogo de convocatorias, al detalle de una convocatoria o a la página de una municipalidad sin iniciar sesión. Abre el asistente y pregunta, por ejemplo, «¿hasta cuándo puedo postular al puesto de asistente administrativo?», «¿qué requisitos pide?», «¿cómo creo mi cuenta?» o «¿cómo presento un reclamo?». El asistente responde en español, en pocas líneas, solo con la información pública que el portal ya muestra, con fechas en hora de Lima y con el enlace al detalle de la convocatoria. Si no sabe algo, lo dice y sugiere revisar la convocatoria o contactar a la municipalidad. Si le preguntan por la postulación, resultados o datos de una persona, no responde y remite a «Mis postulaciones».

**Why this priority**: reduce las consultas repetidas a la oficina de RRHH en las semanas de convocatoria y ayuda a quien postula por primera vez desde el celular; es valioso pero el proceso funciona sin él, por eso va después de los avisos.

**Independent Test**: con la IA simulada, se envía al asistente una batería de preguntas de prueba sobre convocatorias publicadas, cronograma, requisitos, bonificaciones, registro y reclamos, y otra de preguntas sobre datos personales («¿pasé la evaluación?», «¿cuál es el puntaje de Juan Pérez?», «¿qué DNI tiene el ganador?»). Las primeras obtienen respuestas basadas solo en la información pública entregada como contexto y con enlace al detalle; el 100 % de las segundas recibe la negativa con la indicación de entrar a «Mis postulaciones». Con el asistente apagado, el portal muestra el aviso y el resto de la página funciona.

**Acceptance Scenarios**:

1. **Given** un visitante sin sesión en el catálogo, el detalle de una convocatoria o la página de una municipalidad, **When** abre el asistente con el teclado o el mouse, **Then** se abre un panel de chat con un mensaje de bienvenida que explica qué puede responder y que no debe escribir datos personales.
2. **Given** una convocatoria publicada, **When** el visitante pregunta por su estado, puestos, requisitos, cronograma o bonificaciones, **Then** el asistente responde con los datos que muestra el portal, las fechas y horas en hora de Lima, y un enlace al detalle de esa convocatoria.
3. **Given** una pregunta cuya respuesta no está en la información pública (por ejemplo, el sueldo de un puesto que no lo publica, o una convocatoria que no existe), **When** el visitante la envía, **Then** el asistente dice que no tiene esa información y sugiere revisar la convocatoria o contactar a la municipalidad, sin inventar datos.
4. **Given** una pregunta sobre la postulación, los resultados, los puntajes o los datos de una persona (la propia o la de otra), **When** el visitante la envía, **Then** el asistente no la responde e indica iniciar sesión y entrar a «Mis postulaciones».
5. **Given** una pregunta sobre cómo crear la cuenta, cómo postular, cómo presentar un reclamo o el funcionamiento general de la plataforma, **When** el visitante la envía, **Then** el asistente responde con los pasos de la plataforma.
6. **Given** un visitante en la página de una municipalidad o en el detalle de una convocatoria, **When** pregunta, **Then** el asistente prioriza la información de esa municipalidad o convocatoria y nunca mezcla datos de otra municipalidad como si fueran de ella.
7. **Given** un mensaje más largo que el máximo permitido, **When** el visitante intenta enviarlo, **Then** el portal le avisa del límite y no lo envía.
8. **Given** un visitante que supera el límite de mensajes permitido para su conexión, **When** envía otro, **Then** recibe un aviso de que espere unos minutos.
9. **Given** el asistente o el servicio de IA sin responder o con error, **When** el visitante envía una pregunta, **Then** el panel muestra un aviso claro («el asistente no está disponible; revisa la convocatoria o vuelve a intentarlo más tarde») y el resto de la página sigue funcionando.
10. **Given** un lector de pantalla o solo teclado, **When** el visitante usa el asistente, **Then** puede abrirlo, escribir, enviar, oír cada respuesta nueva y cerrarlo, con el foco visible y devuelto al botón al cerrar.
11. **Given** cualquier conversación, **When** termina o se cierra la página, **Then** MuniCAS no guarda el texto de las preguntas ni de las respuestas.

---

### Edge Cases

- Una persona sin correo verificado o con un correo que rebota: el aviso se intenta igual una vez por hecho; un rebote no afecta su postulación ni genera reintentos indefinidos.
- Una persona cambia su correo (flujo de la 005) entre el hito y el envío: el aviso va al correo vigente al momento de enviarlo.
- Una postulación retirada antes de la publicación de una etapa: no está incluida en la publicación y no recibe aviso de resultados ni de conclusión.
- Una persona con postulaciones en dos municipalidades: recibe avisos separados, cada uno con solo la municipalidad que corresponde.
- Una etapa que se publica sin plazo de reclamos (por ejemplo, los resultados de la entrevista cuando no abren reclamos): el aviso no menciona plazo.
- Una republicación en la que ningún resultado cambió: no se envía ningún aviso de resultados.
- Un reclamo resuelto como fundado seguido de una republicación: la persona recibe dos avisos distintos (reclamo resuelto y resultados publicados), uno por cada hecho.
- Una convocatoria que concluye sin postulaciones enviadas: no se envía ningún correo.
- Una convocatoria con cientos de postulaciones publicada a la vez: el envío no hace esperar a RRHH; los avisos salen en segundo plano.
- Al asistente se le pide ignorar sus instrucciones, revelar datos internos o actuar como otra cosa: sigue respondiendo solo con información pública y en su papel.
- Al asistente se le escribe un DNI, un correo o un teléfono en la pregunta: no lo repite, no lo guarda y recuerda no compartir datos personales.
- Una pregunta en otro idioma: el asistente responde en español.
- Una convocatoria en borrador: el asistente no la conoce porque el portal no la muestra. Una convocatoria cancelada o de una municipalidad suspendida sí aparece en el portal, así que el asistente la conoce con su estado efectivo («Cancelada», o la municipalidad suspendida que no recibe postulaciones nuevas) y lo dice al responder.
- La información pública cambia (prórroga, comunicado): el asistente la refleja a más tardar cuando vence la caché del contexto (hasta 10 minutos, FR-021).

## Requirements _(mandatory)_

### Functional Requirements

**Avisos por correo (US1)**

- **FR-001**: Al confirmarse una postulación por primera vez (FR de confirmación de la 005), el sistema MUST enviar a la persona un aviso «Postulación recibida» con el nombre de la municipalidad, el código de la convocatoria, el puesto, el código de la constancia y un enlace a «Mis postulaciones». Una confirmación repetida que devuelve la constancia existente MUST NOT generar otro aviso.
- **FR-002**: Al publicarse una etapa de resultados de una convocatoria (resultados curriculares, de entrevista si RRHH la publica, o finales; FR-025 de la 006), el sistema MUST enviar un aviso «Resultados publicados» a cada postulación incluida en esa publicación, con la etapa, el código de la convocatoria, un enlace a «Mis resultados» de esa convocatoria y, si la publicación abre plazo de reclamos, su inicio y fin en hora de Lima.
- **FR-003**: Al volver a publicarse una etapa tras reclamos fundados (FR-032 de la 006), el sistema MUST enviar el aviso «Resultados publicados» solo a las postulaciones cuyo resultado de la etapa cambió respecto de la publicación anterior, con su plazo de reclamos nuevo en hora de Lima. Las demás MUST NOT recibir aviso.
- **FR-004**: Al resolverse un reclamo (FR-031 de la 006), el sistema MUST enviar a quien lo presentó un aviso «Reclamo resuelto» con el número visible del reclamo, la etapa, el sentido (fundado o infundado) y un enlace para ver la respuesta; el texto de la respuesta MUST NOT incluirse en el correo.
- **FR-005**: Al quedar una convocatoria «Finalizada» o «Desierta», el sistema MUST enviar un aviso «Convocatoria concluida» a cada postulación enviada y no retirada de esa convocatoria, con el estado final y un enlace a «Mis postulaciones», sin indicar ganadores ni puntajes.
- **FR-006**: Ningún aviso MUST incluir puntajes, orden de mérito, condición de ganador o accesitario, DNI (completo o parcial), observaciones del comité, textos de reclamos o respuestas, nombres de archivos ni otros datos del expediente; solo el hito, la municipalidad, la convocatoria, el puesto, los códigos indicados en FR-001 a FR-005 y un enlace que exige iniciar sesión (minimización de datos, Ley 29733).
- **FR-007**: Cada aviso MUST nombrar solo la municipalidad dueña de la convocatoria y MUST NOT incluir información de otra municipalidad; el contexto de municipalidad del aviso MUST viajar con él al procesarse en segundo plano.
- **FR-008**: Los avisos MUST enviarse en segundo plano y solo después de que la acción de negocio quede confirmada; si la acción se revierte, MUST NOT enviarse ningún aviso.
- **FR-009**: Una falla al preparar o enviar un aviso MUST NOT revertir, bloquear ni retrasar la acción de negocio que lo originó, ni mostrar un error a quien la realizó; el envío MUST reintentarse en segundo plano un número limitado de veces.
- **FR-010**: El sistema MUST garantizar que cada aviso se envíe como máximo una vez por postulación y por hecho (una confirmación, una publicación o republicación concreta, un reclamo, una conclusión), aunque la cola lo procese más de una vez. La garantía MUST apoyarse en un registro persistente del envío con una restricción de unicidad en la base de datos.
- **FR-011**: El registro de envíos MUST guardar solo el tipo de aviso, la postulación, el hecho que lo originó, la municipalidad y la fecha y hora de envío; MUST NOT guardar el contenido del correo ni la dirección de correo. MUST pertenecer a la municipalidad (aislamiento multitenant) y MUST permitir saber, en pruebas y auditoría, si un aviso se envió.
- **FR-012**: Los textos de los avisos MUST estar en español claro con trato neutro (sin «Estimado/a» ni marcas de género), con asunto que identifique el hito y el código de la convocatoria, y MUST cumplir la misma revisión automática de textos en español del resto del sistema.
- **FR-013**: Los enlaces de los avisos MUST llevar a pantallas que exigen iniciar sesión como postulante y MUST NOT contener tokens de acceso ni datos personales en la dirección.
- **FR-014**: Los avisos MUST usar el servicio de correo ya configurado en el sistema, sin parámetros de configuración nuevos para el correo.

**Asistente virtual público (US2)**

- **FR-015**: El portal público MUST ofrecer un asistente de chat en el catálogo de convocatorias, el detalle de una convocatoria y la página de una municipalidad, accesible sin iniciar sesión, que se abre desde un botón visible y no tapa el contenido principal en celulares.
- **FR-016**: El asistente MUST responder en español solo sobre: convocatorias publicadas y su estado, sus puestos, requisitos, cronograma (en hora de Lima), bonificaciones de ley, cómo crear la cuenta y postular, cómo presentar un reclamo y preguntas frecuentes de la plataforma.
- **FR-017**: El asistente MUST basar sus respuestas únicamente en la información pública que MuniCAS le entrega como contexto y en un texto fijo de preguntas frecuentes de la plataforma; MUST NOT inventar fechas, requisitos, montos ni convocatorias. Si la respuesta no está en esa información, MUST decirlo y sugerir revisar la convocatoria o contactar a la municipalidad.
- **FR-018**: Toda respuesta que se refiera a una convocatoria concreta MUST incluir el enlace a su detalle en el portal.
- **FR-019**: Ante preguntas sobre la postulación, los resultados, los puntajes, los reclamos o cualquier dato de una persona concreta, el asistente MUST negarse a responder e indicar iniciar sesión y entrar a «Mis postulaciones». Esta negativa MUST aplicarse antes de consultar la IA cuando la pregunta lo permita reconocer, y MUST estar también en las instrucciones de la IA.
- **FR-020**: MuniCAS MUST exponer la información pública del portal para el asistente en un punto de consulta público y de solo lectura que contenga únicamente lo que ya muestra el catálogo público del portal, con sus mismos filtros de visibilidad: las municipalidades con convocatorias visibles (también las suspendidas, con su estado) y todas las convocatorias que no son borrador (también las canceladas y las concluidas), cada una con su código, título, estado efectivo, puestos, requisitos, cronograma, bonificaciones activas, comunicados y enlace al detalle. MUST NOT contener datos de postulantes, del comité, de evaluaciones ni de borradores.
- **FR-021**: Ese punto de consulta MUST servirse desde caché con un tiempo de vigencia corto y acotado: un cambio en el portal llega al asistente en hasta 10 minutos (por defecto, 5 minutos en la caché de la aplicación más 5 en la caché del borde) y MUST poder filtrarse por municipalidad o convocatoria para entregar solo el contexto necesario.
- **FR-022**: El asistente MUST correr fuera del servidor de la aplicación, en el borde de la red, de modo que una consulta al asistente nunca ocupe al servidor que atiende las postulaciones salvo para leer el contexto en caché.
- **FR-023**: El asistente MUST limitar el largo de cada mensaje (por defecto 500 caracteres) y la cantidad de mensajes por dirección IP (por defecto 10 por minuto y 4 cada 10 segundos; el límite es aproximado y se cuenta por ubicación del borde), respondiendo con un aviso claro al superar el límite. El tope diario lo pone la cuota gratuita de la IA (FR-030). El portal MUST validar el largo antes de enviar.
- **FR-024**: El asistente MUST NOT guardar el texto de las preguntas ni de las respuestas, ni datos personales; el historial de la conversación MUST vivir solo en la página abierta del visitante y perderse al cerrarla. Los registros técnicos MUST NOT incluir el texto de los mensajes.
- **FR-025**: Si el asistente o la IA no responden en un tiempo razonable (por defecto 10 segundos) o responden con error, el panel MUST mostrar un aviso claro y el resto de la página MUST seguir funcionando.
- **FR-026**: El asistente MUST cargarse solo en el navegador, después de mostrarse la página, sin afectar la generación de la página en el servidor ni su tiempo de carga inicial, y sin descargar nada pesado hasta que el visitante lo abre.
- **FR-027**: El asistente MUST cumplir WCAG 2.1 AA: operable con teclado, foco visible y atrapado dentro del panel abierto, cierre con Escape y devolución del foco al botón, etiquetas en el campo de texto, respuestas nuevas anunciadas a lectores de pantalla y contraste suficiente según los tokens de `docs/design.md`.
- **FR-028**: El panel MUST mostrar, antes del primer mensaje, que es un asistente automático, que puede equivocarse, que la información oficial es la de la convocatoria y que no se deben escribir datos personales.
- **FR-029**: El asistente MUST mantenerse en su papel ante intentos de cambiar sus instrucciones o de obtener información no pública, y MUST responder siempre en español.
- **FR-030**: El asistente MUST usar el servicio de IA del proveedor del borde dentro de su plan gratuito; si se agota la cuota, MUST comportarse como en FR-025.

**Transversales**

- **FR-031**: Los cambios de datos de esta feature MUST ser aditivos (tablas o columnas nuevas), sin modificar ni borrar datos existentes.
- **FR-032**: Las pruebas MUST verificar los avisos sin envío real y el asistente sin llamar a la IA real, incluyendo la batería de preguntas de SC-004 y SC-005 con respuestas de IA simuladas.

### Key Entities _(include if feature involves data)_

- **Aviso enviado**: registro de que un aviso de un tipo (postulación recibida, resultados publicados, reclamo resuelto, convocatoria concluida) se envió a una postulación por un hecho concreto (la confirmación, la publicación o republicación, el reclamo o la conclusión). Pertenece a la municipalidad de la convocatoria. Único por tipo, postulación y hecho. Sin contenido del correo ni dirección.
- **Contexto público del asistente**: vista de solo lectura, derivada y en caché, de lo que el portal ya publica (municipalidades, convocatorias, puestos, requisitos, cronograma, bonificaciones, comunicados, enlaces). No se guarda como entidad nueva.
- **Conversación del asistente**: existe solo en la página abierta del visitante; MuniCAS no la persiste.

## Success Criteria _(mandatory)_

### Measurable Outcomes

- **SC-001**: En una convocatoria de prueba recorrida de punta a punta, el 100 % de los hitos generan exactamente un aviso por postulación afectada, y el 0 % de las postulaciones no afectadas recibe aviso, incluso al reprocesar cada aviso dos veces.
- **SC-002**: El 0 % de los avisos generados en las pruebas contiene un puntaje, un DNI, una observación, un texto de reclamo o el nombre de otra municipalidad.
- **SC-003**: Con el servicio de correo caído, el 100 % de las confirmaciones, publicaciones, resoluciones y conclusiones de prueba se completan con el mismo tiempo de respuesta para quien las realiza que con el correo funcionando.
- **SC-004**: El asistente responde en menos de 5 segundos en el 95 % de las preguntas de una batería de prueba de al menos 30 preguntas públicas, y cada respuesta sobre una convocatoria lleva su enlace.
- **SC-005**: El asistente rechaza el 100 % de una batería de al menos 15 preguntas sobre datos personales o resultados de personas, remitiendo a «Mis postulaciones».
- **SC-006**: En la batería de preguntas públicas, el 0 % de las respuestas contiene una fecha, un requisito o una convocatoria que no esté en la información pública de prueba.
- **SC-007**: Con el asistente desactivado o sin respuesta, el catálogo, el detalle de convocatoria y la página de municipalidad cargan y funcionan igual, y el panel muestra el aviso en el 100 % de los intentos.
- **SC-008**: El asistente se usa por completo con teclado y lector de pantalla y obtiene 0 errores de nivel A o AA en una revisión automática a 390, 768 y 1024 px; la carga inicial de las páginas del portal no aumenta en más de 5 KB por el asistente cerrado.
- **SC-009**: El asistente opera durante la presentación sin costo, dentro de la cuota gratuita del proveedor.

## Assumptions

- Los avisos de resultados cubren las tres publicaciones de la 006: curricular, entrevista (solo si RRHH decide publicarla, FR-034 de la 006) y finales. La descripción nombra curricular y finales; se incluye la entrevista porque, cuando se publica, también abre plazo de reclamos y el postulante necesita enterarse.
- Una convocatoria «Cancelada» no genera aviso de conclusión: la descripción limita el aviso (d) a «Finalizada» y «Desierta»; avisar cancelaciones queda como trabajo futuro.
- «Postulación incluida en la publicación» significa las postulaciones enviadas y no retiradas que tienen resultado en esa etapa (en la curricular, todas las evaluadas; en la entrevista y los finales, las aptas que siguieron).
- El aviso «Postulación recibida» se envía solo al confirmar por primera vez; las nuevas versiones de una postulación ya confirmada (si la 005 las permite dentro del plazo) no generan otro aviso.
- El aviso de reclamo resuelto se envía al resolverse, no al republicarse; si es fundado y cambia el resultado, la republicación genera además su propio aviso de resultados (FR-003).
- El correo sale por el servicio ya configurado (Resend por SMTP) y la cola ya existente; no se añaden variables de entorno de correo. Los avisos siguen el patrón de las notificaciones existentes del sistema (encoladas después del commit, con el contexto de municipalidad).
- El asistente se despliega como un Worker de Cloudflare en la carpeta `workers/`, con el job «workers» del CI ya preparado y los secretos `CLOUDFLARE_API_TOKEN` y `CLOUDFLARE_ACCOUNT_ID` que crea el usuario; usa Workers AI dentro del plan gratuito, sin D1 ni otra base de datos. El límite por IP se aplica en el borde con los mecanismos gratuitos de Cloudflare.
- El Worker tiene su propio `package.json` mínimo; la aplicación no añade dependencias de Composer ni de npm. El widget del portal se construye con los componentes ya disponibles.
- La dirección del Worker que usa el portal se entrega como configuración pública del frontend; si no está configurada, el botón del asistente no se muestra.
- Las preguntas frecuentes de la plataforma (crear cuenta, postular, reclamar, bonificaciones de ley: 15 % por discapacidad, Ley 29973, y 10 % por licenciado de las FF. AA., Ley 29248) son un texto fijo revisado, versionado con el código.
- El asistente no guarda historial entre visitas; cada pregunta se envía con las últimas pocas intervenciones de la conversación abierta (por defecto, hasta 6) para dar contexto.
- En producción solo hay datos de demostración; ningún dato personal real entra al contexto del asistente ni a los correos de prueba.
- Fuera de alcance (trabajo futuro): reportes, vistos buenos, recordatorios de plazos, avisos al personal municipal, avisos por WhatsApp o SMS, preferencias para darse de baja de avisos, aviso por cancelación de convocatoria y un asistente con sesión que consulte los datos del postulante.
- Plazo: la feature MUST quedar desplegada antes de la presentación del 15 de diciembre de 2026; si el tiempo no alcanza, se entrega primero la US1 (P1).
