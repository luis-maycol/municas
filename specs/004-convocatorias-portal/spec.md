# Feature Specification: Convocatorias CAS y portal público

**Feature Branch**: `004-convocatorias-portal`

**Created**: 2026-11-25

**Status**: Draft

**Input**: User description: "Convocatorias CAS y portal público de MuniCAS (requisitos RF-015 a RF-026 del informe, más hallazgos de la visita a la municipalidad del 20 de noviembre; ver docs/validacion/visita-municipalidad-2026-11-20.md). Objetivo: que RRHH de cada municipalidad registre, configure y publique sus convocatorias CAS (D. Leg. 1057), y que cualquier ciudadano las encuentre y consulte en un portal público, sin iniciar sesión. Panel de RRHH (por municipalidad, con el aislamiento por tenant existente): convocatoria con código (p. ej. CAS N.° 004-2026-MDS/CS), objeto y uno o más puestos; cada puesto con cargo, órgano o unidad orgánica, número de plazas, remuneración mensual, lugar de prestación, duración del contrato y requisitos mínimos (formación, experiencia general, experiencia específica, cursos y conocimientos) como lista de ítems verificables, porque el comité los cotejará uno por uno en la evaluación curricular. Cronograma por etapas con fecha y hora (publicación en Talento Perú 10 a 15 días antes, postulación con inicio y cierre, evaluación curricular, resultados curriculares, presentación de reclamos con hora de inicio y fin y su absolución, entrevista, resultados finales), con orden cronológico validado. Configuración de la evaluación: etapas, peso, puntaje mínimo aprobatorio y bonificaciones aplicables (discapacidad 15 %, licenciado de las FF. AA. 10 %). Comité de selección por convocatoria: presidente, secretario y vocal tomados de los usuarios municipales, más un representante opcional del área usuaria, con el número de la resolución de gerencia municipal que lo aprueba. Bases en PDF y formatos de declaración jurada en el almacenamiento de objetos. Estados: borrador, publicada, en postulación, cerrada, en evaluación, finalizada, desierta, cancelada, solo con transiciones definidas; las de postulación, cierre y evaluación las mueve el cronograma con la hora de la base de datos. Iniciada la postulación no se puede adelantar el cierre; solo prórroga con motivo y documento de sustento, publicada como comunicado y registrada en auditoría. Comunicados y fe de erratas visibles en el detalle público. Crear una convocatoria a partir de una anterior (copia puestos, requisitos y configuración, nunca fechas ni postulaciones). Límite de convocatorias activas del plan; una municipalidad suspendida no puede publicar. Portal público: catálogo de convocatorias publicadas de todas las municipalidades, servido desde caché e invalidado al publicar, modificar o cerrar; filtros por municipalidad, provincia, estado y cargo con paginación; detalle con puestos, requisitos, cronograma, comunicados y descarga de bases; cuenta regresiva con la hora del servidor; página pública por municipalidad bajo /{municipalidad:slug}; accesible (WCAG 2.1 AA), con SSR y las mismas cabeceras de seguridad. Fuera de alcance: postulación y expedientes (005); evaluación, resultados y reclamos (006); notificaciones, reportes, vistos buenos y chatbot (007). Restricciones: constitución del proyecto; sin dependencias nuevas salvo league/flysystem-aws-s3-v3; pruebas Pest contra MySQL; rutas con Wayfinder; textos en español."

## Clarifications

### Session 2026-11-25

- Q: ¿Qué puede cambiar RRHH en una convocatoria ya publicada? → A: Hasta el inicio de postulación, todo, pero cada cambio exige una fe de erratas que se publica sola; desde el inicio, puestos, requisitos, evaluación y documentos quedan fijos y solo caben la prórroga, las fechas posteriores al cierre con comunicado, comunicados y cambios del comité (FR-006, FR-006a).
- Q: ¿Cómo se ingresa la hora de fin de un plazo (cierre de postulación, reclamos, etc.) si los campos tienen precisión de minuto? → A: Regla única para todo fin de plazo con hora: RRHH ingresa el último minuto incluido y se guarda el minuto siguiente; el panel y el portal muestran «hasta las HH:MM:59». La ayuda del campo lo explica con un ejemplo: «23:59 acepta postulaciones hasta las 23:59:59» (FR-008, FR-010). Decisión del usuario tras el análisis.
- Q: ¿Cómo se trata la anticipación de la difusión en Talento Perú? → A: Bloquea la publicación: al menos 10 días hábiles de difusión (configurable) que terminan a más tardar al inicio de la postulación (FR-009).

## User Scenarios & Testing _(mandatory)_

### User Story 1 - RRHH registra una convocatoria con sus puestos y requisitos (Priority: P1)

Un usuario de RRHH crea una convocatoria en borrador con su código (por ejemplo, «CAS N.° 004-2026-MDS/CS») y su objeto, y le agrega uno o más puestos. Cada puesto lleva cargo, órgano o unidad orgánica, número de plazas, remuneración mensual, lugar de prestación, duración del contrato y sus requisitos mínimos, escritos como una lista de ítems verificables agrupados en formación, experiencia general, experiencia específica, cursos o especializaciones y conocimientos. Mientras está en borrador nadie fuera de su municipalidad la ve.

**Why this priority**: es la base de todo el ciclo CAS: sin convocatoria y puestos no hay portal, ni postulación (005), ni evaluación (006). Los requisitos como ítems separados son lo que el comité necesita para la evaluación curricular, la etapa que más trabajo le cuesta.

**Independent Test**: un RRHH crea un borrador con dos puestos y ocho requisitos en total; la lista de su municipalidad lo muestra en «Borrador», el portal público no lo muestra, y un RRHH de otra municipalidad que abre su dirección recibe «no encontrado» (404).

**Acceptance Scenarios**:

1. **Given** un RRHH de una municipalidad activa, **When** registra el código, el objeto y un puesto con todos sus datos y guarda, **Then** la convocatoria queda en «Borrador», con el puesto y sus requisitos en el orden en que se escribieron, y la acción queda en la auditoría de la municipalidad.
2. **Given** un borrador, **When** RRHH agrega, edita, reordena o quita puestos e ítems de requisitos, **Then** los cambios se guardan sin publicar nada.
3. **Given** un código ya usado por otra convocatoria de la misma municipalidad, **When** RRHH intenta guardarlo, **Then** el sistema rechaza el código indicando que ya existe; **and** el mismo código en otra municipalidad sí se acepta.
4. **Given** un puesto con 0 plazas, remuneración no positiva o sin ningún requisito de formación, **When** RRHH intenta guardarlo, **Then** el sistema indica el campo y el motivo.
5. **Given** un evaluador o un postulante, **When** intenta crear o editar una convocatoria, **Then** recibe «acceso denegado» (403, rol insuficiente); **and given** un RRHH de otra municipalidad, **when** intenta abrirla o editarla, **then** recibe «no encontrado» (404).
6. **Given** un borrador, **When** RRHH lo elimina con confirmación, **Then** desaparece con sus puestos y documentos; una convocatoria que alguna vez se publicó no se puede eliminar.

---

### User Story 2 - RRHH configura el cronograma, la evaluación, el comité y los documentos, y publica (Priority: P1)

RRHH completa el borrador con el cronograma por etapas (difusión en Talento Perú, postulación, evaluación curricular, resultados curriculares, presentación y absolución de reclamos, entrevista y resultados finales), la configuración de la evaluación (pesos, puntaje mínimo aprobatorio y bonificaciones de ley), el comité de selección con su resolución de gerencia municipal, las bases en PDF y los formatos de declaración jurada. Cuando todo está completo y es coherente, la publica y aparece en el portal.

**Why this priority**: publicar es lo que convierte el borrador en una convocatoria real que el ciudadano puede ver; junto con la historia 1 forma el producto mínimo del lado municipal.

**Independent Test**: un RRHH con un borrador completo pulsa «Publicar»; la convocatoria pasa a «Publicada», aparece en el portal con su cronograma en hora de Lima y sus bases descargables, y la auditoría registra la publicación. Con una fecha fuera de orden o sin bases, «Publicar» se rechaza explicando qué falta.

**Acceptance Scenarios**:

1. **Given** un borrador con al menos un puesto, cronograma completo y en orden, configuración de evaluación válida, comité completo con su resolución y bases adjuntas, **When** RRHH lo publica, **Then** pasa a «Publicada», queda visible en el portal y la publicación se audita.
2. **Given** un cronograma donde una etapa empieza antes de que termine la anterior, o una etapa termina antes de empezar, **When** RRHH guarda o publica, **Then** el sistema rechaza el cronograma señalando la etapa y el motivo.
3. **Given** un cronograma cuyo inicio de postulación ya pasó según la hora del servidor, **When** RRHH intenta publicar, **Then** el sistema lo rechaza indicando que el inicio de postulación debe ser futuro.
4. **Given** una configuración de evaluación cuyos pesos no suman 100 % o con un puntaje mínimo mayor que el máximo de la etapa, **When** RRHH guarda, **Then** el sistema rechaza la configuración indicando el error.
5. **Given** una difusión en Talento Perú de menos de 10 días hábiles o que termina después del inicio de la postulación, **When** RRHH intenta publicar, **Then** el sistema lo impide indicando cuántos días hábiles faltan.
6. **Given** un comité con el mismo usuario en dos cargos, o con un usuario desactivado, o sin número de resolución, **When** RRHH guarda o publica, **Then** el sistema lo rechaza indicando el problema; **and** el representante del área usuaria es opcional.
7. **Given** un archivo de bases que no es PDF o supera el tamaño máximo, **When** RRHH lo adjunta, **Then** el sistema lo rechaza con el motivo.
8. **Given** una municipalidad cuyo plan permite N convocatorias activas y ya tiene N, **When** RRHH intenta publicar otra, **Then** el sistema lo rechaza indicando el límite (sin nombrar el plan) y la convocatoria sigue en borrador; **and** dos publicaciones simultáneas nunca superan el límite.
9. **Given** una municipalidad suspendida o dada de baja, **When** su RRHH intenta publicar, **Then** la acción se rechaza (modo solo lectura de la 001).
10. **Given** una convocatoria publicada antes del inicio de postulación, **When** RRHH cambia la remuneración de un puesto y escribe la fe de erratas, **Then** el cambio se guarda, la fe de erratas aparece en el detalle público y la auditoría guarda el valor anterior y el nuevo; **and given** una convocatoria en postulación, **when** intenta el mismo cambio, **then** se rechaza.

---

### User Story 3 - El ciudadano encuentra y consulta convocatorias en el portal público (Priority: P1)

Cualquier persona, sin iniciar sesión, entra al portal de convocatorias y ve las convocatorias publicadas de todas las municipalidades. Filtra por municipalidad, provincia, estado y cargo, pasa de página y abre el detalle: puestos con requisitos y remuneración, cronograma en hora de Lima, comunicados y fe de erratas, y las bases para descargar. Si la postulación está abierta, ve una cuenta regresiva al cierre basada en la hora del servidor.

**Why this priority**: es la razón de ser pública del sistema y donde se concentra el tráfico antes del cierre; sin portal, la publicación no llega al ciudadano.

**Independent Test**: sin sesión, en un celular de 390 px, abrir el portal, filtrar por una provincia y por «En postulación», abrir una convocatoria, descargar sus bases y ver la cuenta regresiva; con el reloj del dispositivo adelantado una hora, la cuenta regresiva no cambia.

**Acceptance Scenarios**:

1. **Given** convocatorias en varios estados de varias municipalidades, **When** un visitante abre el portal, **Then** ve las publicadas, en postulación, cerradas, en evaluación, finalizadas, desiertas y canceladas (nunca borradores), con código, municipalidad, cargos, estado y fecha de cierre en hora de Lima, ordenadas primero las que están en postulación por cierre más próximo.
2. **Given** el portal, **When** el visitante combina filtros de municipalidad, provincia, estado y texto de cargo, **Then** ve solo las convocatorias que cumplen todos los filtros, paginadas, y los filtros quedan en la dirección para poder compartirla.
3. **Given** una convocatoria en postulación, **When** el visitante abre su detalle, **Then** ve el objeto, cada puesto con sus datos y su lista de requisitos por grupo, el cronograma completo con fecha y hora de Lima, los comunicados y fe de erratas en orden cronológico, los enlaces de descarga de las bases y formatos, y una cuenta regresiva al cierre.
4. **Given** un dispositivo con el reloj desfasado, **When** se muestra la cuenta regresiva, **Then** se calcula con la hora del servidor y, al llegar a cero, muestra «Postulación cerrada» sin recargar la página.
5. **Given** una convocatoria cuyo cierre ya pasó según la hora del servidor, **When** el visitante abre el portal o el detalle, **Then** se muestra como cerrada aunque el cambio automático de estado todavía no se haya ejecutado.
6. **Given** una convocatoria de una municipalidad suspendida o dada de baja, **When** se muestra en el portal, **Then** sigue visible con un aviso del estado de la municipalidad (FR-004a y FR-004c de la 001).
7. **Given** una dirección de convocatoria en borrador o inexistente, **When** un visitante la abre, **Then** recibe «no encontrado» (404).

---

### User Story 4 - El cronograma mueve los estados y protege el cierre (Priority: P1)

Una vez publicada, la convocatoria cambia sola de estado según su cronograma y la hora de la base de datos: pasa a «En postulación» al inicio de la postulación, a «Cerrada» al cierre y a «En evaluación» al inicio de la evaluación curricular. Iniciada la postulación, nadie puede adelantar el cierre; solo se admite una prórroga con motivo y documento de sustento, que se publica como comunicado y queda en la auditoría.

**Why this priority**: es la garantía de legalidad y confianza del proceso (Principio II de la constitución): el ciudadano debe poder confiar en que el cierre anunciado no se mueve en su contra.

**Independent Test**: con la hora fijada respecto de la base de datos, una convocatoria publicada con inicio en 1 minuto pasa a «En postulación» al cumplirse la hora y a «Cerrada» al cierre; un intento de adelantar el cierre se rechaza; una prórroga con motivo y PDF mueve el cierre, crea un comunicado visible y un registro de auditoría con el cierre anterior y el nuevo.

**Acceptance Scenarios**:

1. **Given** una convocatoria publicada, **When** la hora de la base de datos alcanza el inicio de postulación, **Then** pasa a «En postulación», y al alcanzar el cierre pasa a «Cerrada», cada transición registrada en la auditoría como automática.
2. **Given** una convocatoria cerrada, **When** la hora alcanza el inicio de la evaluación curricular, **Then** pasa a «En evaluación».
3. **Given** una convocatoria en postulación, **When** RRHH intenta poner un cierre anterior al vigente, **Then** el sistema lo rechaza indicando que el cierre no se puede adelantar.
4. **Given** una convocatoria en postulación, **When** RRHH registra una prórroga con un cierre posterior al vigente, un motivo y un PDF de sustento, **Then** el cierre cambia, las etapas posteriores se ajustan para conservar el orden, se publica un comunicado de prórroga en el detalle y la auditoría guarda el cierre anterior, el nuevo, el motivo y el documento.
5. **Given** una prórroga sin motivo o sin documento, **When** RRHH la envía, **Then** el sistema la rechaza.
6. **Given** una convocatoria en cualquier estado, **When** se intenta una transición no definida (por ejemplo, de «Cerrada» a «Publicada» o de «Cancelada» a cualquier otro), **Then** el sistema la rechaza y el estado no cambia.
7. **Given** el proceso de transiciones automáticas no se ejecutó durante un tiempo, **When** vuelve a ejecutarse, **Then** pone al día todas las convocatorias atrasadas en el orden correcto, y ejecutarlo dos veces no cambia el resultado.

---

### User Story 5 - RRHH publica comunicados y fe de erratas, y puede cancelar (Priority: P2)

Durante la vida de una convocatoria publicada, RRHH publica comunicados (avisos generales) y fe de erratas (correcciones de las bases), cada uno con título, texto y un PDF opcional; aparecen en el detalle público en orden cronológico y no se pueden borrar. Si la convocatoria debe anularse, RRHH la cancela con motivo y documento, lo que publica un comunicado de cancelación.

**Why this priority**: la transparencia exige que todo cambio después de publicar quede a la vista del ciudadano; es necesaria para operar, pero la convocatoria existe y se consulta sin ella.

**Independent Test**: RRHH publica una fe de erratas con PDF; el detalle público la muestra con fecha y hora de Lima; RRHH intenta borrarla y no puede; luego cancela la convocatoria con motivo y documento y el portal la muestra como «Cancelada» con el comunicado.

**Acceptance Scenarios**:

1. **Given** una convocatoria publicada o posterior, **When** RRHH publica un comunicado o una fe de erratas, **Then** aparece en el detalle público con su tipo, fecha y hora de Lima, y se audita.
2. **Given** un comunicado publicado, **When** RRHH intenta editarlo o borrarlo, **Then** no puede; para corregirlo publica otro comunicado.
3. **Given** una convocatoria publicada, en postulación, cerrada o en evaluación, **When** RRHH la cancela con motivo y PDF de sustento, **Then** pasa a «Cancelada», se publica un comunicado de cancelación y deja de contar para el límite del plan.
4. **Given** una convocatoria en borrador, **When** RRHH intenta publicar un comunicado, **Then** la opción no está disponible.

---

### User Story 6 - RRHH crea una convocatoria a partir de una anterior (Priority: P2)

Cuando una plaza debe volver a convocarse (por ejemplo, porque el jefe inmediato no dio su conformidad con la persona seleccionada, o porque quedó desierta), RRHH elige una convocatoria anterior de su municipalidad y crea un borrador nuevo que copia los puestos, los requisitos y la configuración de evaluación, sin fechas, comité, documentos, comunicados ni postulaciones.

**Why this priority**: ahorra el trabajo más largo (puestos y requisitos) en un caso frecuente según la visita; no es imprescindible para el primer ciclo.

**Independent Test**: desde una convocatoria finalizada con dos puestos, RRHH elige «Nueva convocatoria a partir de esta», escribe el código nuevo y obtiene un borrador con los mismos puestos y requisitos, cronograma vacío, comité vacío y sin documentos.

**Acceptance Scenarios**:

1. **Given** una convocatoria de su municipalidad en cualquier estado, **When** RRHH crea una nueva a partir de ella con un código nuevo, **Then** se crea un borrador con copia de objeto, puestos, requisitos y configuración de evaluación, y nada más.
2. **Given** el borrador copiado, **When** RRHH edita sus puestos, **Then** la convocatoria original no cambia.
3. **Given** una convocatoria de otra municipalidad, **When** RRHH intenta copiarla, **Then** recibe «no encontrado» (404).
4. **Given** el borrador copiado, **When** se audita, **Then** el registro indica de qué convocatoria proviene.

---

### User Story 7 - Página pública de cada municipalidad (Priority: P3)

Cada municipalidad tiene su página pública en `/{identificador}` con su nombre, su logo y la lista de sus convocatorias publicadas, para enlazarla desde su web institucional y su Facebook.

**Why this priority**: la visita mostró que la municipalidad difunde en su web y en Facebook; un enlace propio facilita esa difusión, pero el portal general ya cubre la consulta.

**Independent Test**: abrir `/{identificador}` sin sesión: se ven el nombre, el logo y solo las convocatorias de esa municipalidad; un identificador inexistente da 404.

**Acceptance Scenarios**:

1. **Given** una municipalidad activa con convocatorias publicadas, **When** un visitante abre su página, **Then** ve su razón social, su logo y sus convocatorias con los mismos datos y filtros (salvo el de municipalidad) que el portal.
2. **Given** una municipalidad suspendida o de baja, **When** se abre su página, **Then** se muestra con el aviso de su estado y sus convocatorias publicadas.
3. **Given** un identificador que no existe, **When** se abre, **Then** se responde «no encontrado» (404).

---

### Edge Cases

- Dos RRHH de la misma municipalidad editan la misma convocatoria a la vez: el segundo en guardar recibe un aviso de que cambió y debe recargar; no se pierde el cambio del primero sin aviso.
- Dos RRHH publican a la vez las dos últimas convocatorias que permite el plan: solo una se publica; la otra recibe el motivo del límite.
- RRHH publica justo cuando el inicio de postulación está a segundos: si el inicio ya pasó según la hora del servidor al momento de publicar, se rechaza.
- La municipalidad se suspende con una convocatoria en postulación: sigue visible con aviso y las transiciones automáticas continúan según el cronograma; las postulaciones nuevas las bloquea la 005 (FR-004a de la 001). Al reactivarse, si el cierre ya pasó y la evaluación curricular no empezó, RRHH puede registrar una prórroga que reabre la postulación (de «Cerrada» a «En postulación»), con motivo y documento.
- RRHH edita un puesto de una convocatoria publicada sin escribir la fe de erratas: el cambio se rechaza (FR-006).
- Una prórroga después del cierre en cualquier otro caso (sin suspensión de por medio) se rechaza.
- Un usuario del comité se desactiva después de publicar: la convocatoria conserva el registro del comité; el panel avisa que un miembro está desactivado y RRHH puede reemplazarlo con una nueva resolución, lo que queda auditado.
- Se baja el plan de la municipalidad por debajo de sus convocatorias activas: las existentes siguen su curso; solo se impide publicar nuevas (FR-005 de la 001).
- El texto de un requisito, de un comunicado o del objeto trae HTML o enlaces: se muestra como texto plano.
- Muchos visitantes consultan el portal en el último minuto antes de un cierre: el catálogo sigue respondiendo rápido y el estado mostrado coincide con la hora del servidor.
- La caché del catálogo no está disponible: el portal sigue funcionando leyendo los datos directamente, más lento, sin mostrar errores.
- El archivo de unas bases no está en el almacenamiento: no ocurre por diseño. El enlace de descarga solo aparece para documentos verificados (el sistema comprobó que el archivo existe) y ningún documento verificado de una convocatoria que salió de borrador se borra; la descarga no hace una consulta extra al almacenamiento.
- Un identificador corto de municipalidad coincide con una ruta nueva de primer nivel de esta feature: la lista de palabras reservadas de la 001 se amplía y su prueba lo detecta.
- RRHH intenta corregir el identificador corto de una municipalidad con convocatorias que alguna vez se publicaron: se rechaza (FR-002c de la 001, que esta feature hace efectiva).
- Cambio de horario: Perú no tiene horario de verano; toda fecha se ingresa y se muestra en hora de Lima (UTC−5) y se guarda en UTC.

## Requirements _(mandatory)_

### Functional Requirements

**Convocatoria y puestos**

- **FR-001**: Un RRHH MUST poder crear una convocatoria en borrador con código (obligatorio, máximo 60 caracteres, único dentro de su municipalidad) y objeto (obligatorio, máximo 1 000 caracteres). La convocatoria pertenece a la municipalidad del usuario.
- **FR-002**: Cada convocatoria MUST tener uno o más puestos antes de publicarse. Cada puesto MUST tener cargo, órgano o unidad orgánica, número de plazas (entero de 1 a 99), remuneración mensual en soles (mayor que cero; guardada en céntimos y mostrada como en la 002, p. ej. S/ 2,500.00), lugar de prestación del servicio y duración del contrato (texto corto, p. ej. «Hasta el 31 de diciembre de 2026, renovable»).
- **FR-003**: Cada puesto MUST tener sus requisitos mínimos como una lista ordenada de ítems verificables, cada uno con su grupo (formación académica, experiencia general, experiencia específica, cursos o especializaciones, conocimientos) y su descripción (máximo 500 caracteres). Cada puesto MUST tener al menos un ítem de formación académica. Cada ítem MUST conservar una identidad propia para que la evaluación curricular (006) registre «cumple» o «no cumple» por ítem.
- **FR-004**: Un borrador MUST poder editarse libremente y eliminarse con confirmación. Una convocatoria que alguna vez se publicó MUST NOT eliminarse.
- **FR-005**: Solo el personal de RRHH de la municipalidad MUST poder crear, editar, publicar, prorrogar, cancelar y publicar comunicados; los evaluadores y los postulantes MUST recibir «acceso denegado» (403, rol insuficiente) y el acceso desde otra municipalidad MUST responder «no encontrado» (404), como en FR-015 de la 001.
- **FR-006**: Mientras la convocatoria esté «Publicada» (antes del inicio de postulación), RRHH MUST poder editar sus puestos, requisitos, cronograma, configuración de evaluación y documentos, pero cada guardado MUST exigir el texto de una fe de erratas, que se publica automáticamente en el detalle con la misma operación y se audita con los valores antes y después; la convocatoria MUST seguir cumpliendo FR-019 después del cambio.
- **FR-006a**: Desde que la convocatoria está «En postulación», sus puestos, requisitos, configuración de evaluación, bases y formatos MUST quedar fijos. Solo se admiten la prórroga (FR-023), el cambio de las etapas posteriores al cierre con un comunicado publicado automáticamente (respetando FR-008), los comunicados y fe de erratas de texto (FR-025) y el reemplazo de miembros del comité (FR-014).

**Cronograma**

- **FR-007**: El cronograma MUST tener, en este orden, las etapas: difusión en Talento Perú (inicio y fin), postulación (inicio y cierre), evaluación curricular (inicio y fin), publicación de resultados curriculares (fecha y hora), presentación de reclamos (inicio y fin), absolución de reclamos (inicio y fin), entrevista personal (inicio y fin) y publicación de resultados finales (fecha y hora). Todas son obligatorias para publicar.
- **FR-008**: Cada etapa con inicio y fin MUST cumplir inicio < fin, y cada etapa MUST empezar en o después del fin de la anterior. Los intervalos son semiabiertos [inicio, fin): la postulación admite hasta un instante antes del cierre. En todo fin de plazo con hora (difusión, cierre de postulación, evaluación curricular, reclamos, absolución y entrevista), RRHH MUST ingresar el último minuto incluido y el sistema MUST guardar el minuto siguiente como fin del intervalo (ingresar 23:59 guarda 00:00:00 del día siguiente). Los inicios y las publicaciones de resultados se guardan tal como se ingresan. El sistema MUST señalar la etapa y el motivo de cada incumplimiento.
- **FR-009**: La difusión en Talento Perú MUST durar al menos 10 días hábiles (lunes a viernes, sin descontar feriados; valor configurable en la instalación) y terminar a más tardar al inicio de la postulación; si no se cumple, el sistema MUST impedir publicar e indicar cuántos días hábiles faltan.
- **FR-010**: Las fechas y horas MUST ingresarse y mostrarse en hora de Lima y guardarse en UTC. Todo fin de plazo MUST mostrarse en el panel, el portal y los comunicados como «hasta las HH:MM:59» del último minuto incluido, y el campo MUST explicarlo con el ejemplo «23:59 acepta postulaciones hasta las 23:59:59»; al editar, el campo muestra otra vez el minuto que RRHH ingresó. Al publicar, el inicio de postulación MUST ser posterior a la hora de la base de datos.

**Configuración de la evaluación**

- **FR-011**: Cada convocatoria MUST configurar sus etapas evaluables (evaluación curricular y entrevista personal), con un peso por etapa cuya suma sea 100 %, un puntaje máximo y un puntaje mínimo aprobatorio por etapa (0 ≤ mínimo ≤ máximo).
- **FR-012**: La configuración MUST indicar las bonificaciones aplicables sobre el puntaje final: 15 % por discapacidad (Ley 29973) y 10 % por licenciado de las Fuerzas Armadas (Ley 29248), ambas activadas por defecto. Los porcentajes son los de ley y no se editan. El cálculo se hace en la 006.

**Comité de selección**

- **FR-013**: Cada convocatoria MUST registrar su comité de selección: presidente, secretario y vocal, cada uno un usuario activo (RRHH o evaluador) de la misma municipalidad, los tres distintos, y opcionalmente un representante del área usuaria, también usuario activo de la municipalidad y distinto de los anteriores. El comité MUST llevar el número de la resolución de gerencia municipal que lo aprueba (máximo 80 caracteres) y su fecha. El comité completo es obligatorio para publicar.
- **FR-014**: RRHH MUST poder reemplazar un miembro del comité después de publicar, registrando una nueva resolución; cada cambio MUST auditarse con el miembro anterior y el nuevo. El portal MUST NOT mostrar los nombres del comité.

**Documentos**

- **FR-015**: RRHH MUST poder adjuntar las bases (un PDF obligatorio para publicar) y cero o más formatos de declaración jurada (PDF), cada uno de hasta 10 MB, con un nombre visible. El sistema MUST verificar que el archivo sea un PDF real y guardar su tamaño y su huella SHA-256. Los archivos MUST guardarse en el almacenamiento de objetos bajo la carpeta de la municipalidad y de la convocatoria, nunca en el servidor de la aplicación ni en la base de datos.
- **FR-016**: Las descargas públicas de bases, formatos y documentos de comunicados MUST funcionar sin sesión y solo para convocatorias no borrador; un documento de un borrador o de otra convocatoria MUST responder 404.

**Estados y transiciones**

- **FR-017**: Una convocatoria MUST estar en uno de estos estados: borrador, publicada, en postulación, cerrada, en evaluación, finalizada, desierta o cancelada. Solo se permiten estas transiciones:

    | Desde                                       | Hacia          | Quién lo decide                                   |
    | ------------------------------------------- | -------------- | ------------------------------------------------- |
    | Borrador                                    | Publicada      | RRHH, si se cumplen FR-019 y FR-020               |
    | Publicada                                   | En postulación | Automático, al inicio de postulación              |
    | En postulación                              | Cerrada        | Automático, al cierre                             |
    | Cerrada                                     | En postulación | RRHH, solo por la prórroga de reapertura (FR-024) |
    | Cerrada                                     | En evaluación  | Automático, al inicio de la evaluación curricular |
    | Cerrada o en evaluación                     | Desierta       | Feature 006                                       |
    | En evaluación                               | Finalizada     | Feature 006                                       |
    | Publicada, en postulación, cerrada o en ev. | Cancelada      | RRHH, con motivo y documento (FR-027)             |

    Finalizada, desierta y cancelada son estados finales. Cualquier otra transición MUST rechazarse sin cambiar el estado.

- **FR-018**: Las transiciones automáticas MUST decidirse con la hora de la base de datos (Principio II), nunca con la hora del servidor de aplicación ni del navegador, y MUST ejecutarse a más tardar 1 minuto después de la hora del cronograma. El proceso MUST ser repetible sin efectos adicionales, poner al día las convocatorias atrasadas y auditar cada transición como automática.
- **FR-018a**: Mientras una transición automática esté pendiente, todo lo que se muestra al público y al panel (estado, cuenta regresiva, avisos) MUST reflejar la hora de la base de datos: una convocatoria cuyo cierre ya pasó MUST mostrarse como cerrada aunque su estado guardado aún diga «En postulación».
- **FR-019**: Publicar MUST exigir: municipalidad activa (FR-004 de la 001), al menos un puesto con requisitos, cronograma completo y en orden (FR-007 a FR-010), configuración de evaluación válida (FR-011), comité completo con resolución (FR-013) y bases adjuntas (FR-015). El rechazo MUST listar todo lo que falta.
- **FR-020**: Publicar MUST respetar el límite de convocatorias activas del plan (FR-005 de la 001): cuentan las convocatorias publicadas, en postulación, cerradas y en evaluación; los borradores y los estados finales no cuentan. El límite MUST mantenerse ante publicaciones simultáneas y el mensaje de rechazo MUST dar el límite sin nombrar el plan. Las métricas de uso del Súper Admin y «Mi plan» de la 002 MUST mostrar esta misma cifra.
- **FR-021**: Publicar, cada transición y cada cancelación MUST auditarse con el estado anterior y el nuevo.

**Cierre inmutable y prórroga**

- **FR-022**: Desde que la convocatoria está en postulación, el cierre MUST NOT poder adelantarse ni el inicio de postulación modificarse por ninguna vía.
- **FR-023**: RRHH MUST poder registrar una prórroga de una convocatoria en postulación con un cierre nuevo posterior al vigente y posterior a la hora de la base de datos, un motivo obligatorio (máximo 1 000 caracteres) y un PDF de sustento obligatorio. En la misma operación, las etapas posteriores MUST ajustarse para conservar el orden (RRHH las indica; si no cumplen FR-008, se rechaza todo), MUST publicarse automáticamente un comunicado de prórroga con el cierre anterior y el nuevo, y MUST auditarse el cierre anterior, el nuevo, el motivo y el documento.
- **FR-024**: Una prórroga de una convocatoria cerrada (reapertura) MUST permitirse solo si la municipalidad estuvo suspendida en algún momento de su periodo de postulación y la evaluación curricular aún no empezó; cumple las mismas reglas de FR-023 y devuelve la convocatoria a «En postulación». En cualquier otro caso MUST rechazarse.

**Comunicados, fe de erratas y cancelación**

- **FR-025**: RRHH MUST poder publicar en una convocatoria no borrador comunicados y fe de erratas con título (máximo 150 caracteres), texto (máximo 5 000 caracteres) y un PDF opcional de hasta 10 MB. Se publican al guardarse, se muestran en el detalle público en orden cronológico con su tipo y fecha y hora de Lima, y MUST NOT editarse ni borrarse.
- **FR-026**: Los comunicados generados por el sistema (prórroga, cancelación) MUST distinguirse por su tipo y MUST NOT poder crearse a mano.
- **FR-027**: RRHH MUST poder cancelar una convocatoria publicada, en postulación, cerrada o en evaluación con motivo y PDF de sustento obligatorios; se publica un comunicado de cancelación y la convocatoria deja de contar para el límite del plan.

**Nueva convocatoria a partir de otra**

- **FR-028**: RRHH MUST poder crear un borrador a partir de cualquier convocatoria de su municipalidad, con un código nuevo, copiando objeto, puestos, requisitos y configuración de evaluación. MUST NOT copiarse fechas, comité, documentos, comunicados, estados ni postulaciones. La copia es independiente de la original y su auditoría MUST indicar la convocatoria de origen.

**Portal público**

- **FR-029**: El portal MUST listar sin sesión las convocatorias no borrador de todas las municipalidades, con código, municipalidad (nombre y logo), cargos, estado, fecha de cierre y, si está en postulación, el tiempo restante; orden por defecto: en postulación primero por cierre más próximo, luego publicadas por inicio más próximo, luego el resto por fecha de publicación descendente.
- **FR-030**: El portal MUST permitir filtrar por municipalidad, provincia (derivada del ubigeo de la municipalidad, mostrada con su nombre), estado y texto de cargo, combinables entre sí, con paginación de 20 por página y los filtros reflejados en la dirección.
- **FR-031**: El detalle público MUST mostrar objeto, puestos con todos sus datos y sus requisitos por grupo, cronograma completo en hora de Lima, comunicados y fe de erratas, enlaces de descarga de bases y formatos, el estado y, si corresponde, el aviso de municipalidad suspendida o de baja.
- **FR-032**: La cuenta regresiva MUST calcularse con la hora del servidor (desfase entre la hora del servidor y la del dispositivo medido al cargar), nunca solo con el reloj del dispositivo; en «Publicada» cuenta hasta el inicio de postulación y en «En postulación», hasta el cierre. Al llegar a cero MUST mostrar el estado siguiente sin recargar. Para lectores de pantalla MUST anunciar el tiempo restante sin interrumpir cada segundo.
- **FR-033**: Cada municipalidad MUST tener su página pública en `/{identificador}` (ruta de la 001) con razón social, logo y sus convocatorias no borrador, con los mismos datos y filtros que el portal salvo el de municipalidad. Un identificador inexistente MUST responder 404.
- **FR-034**: El catálogo público MUST servirse desde una caché compartida y MUST invalidarse en cada publicación, edición visible, prórroga, comunicado, cancelación y transición automática, de modo que el cambio se vea en la siguiente carga. Si la caché falla, el portal MUST seguir respondiendo con los datos de la base.
- **FR-035**: Las páginas públicas MUST mostrarse con su contenido ya renderizado desde el servidor, llevar las mismas cabeceras de seguridad que el resto del sitio (003), cumplir WCAG 2.1 AA, funcionar sin desplazamiento horizontal a 390, 768 y 1024 px y usar tuteo, como la landing de la 002.
- **FR-036**: La landing de la 002 MUST mostrar el enlace «Ver convocatorias abiertas» hacia el portal (supuesto de la 002 que esta feature cumple).
- **FR-037**: Los textos libres (objeto, requisitos, comunicados, motivos) MUST mostrarse como texto plano, sin interpretar HTML.

**Transversales**

- **FR-038**: Toda entidad de esta feature (salvo lo que es público por diseño) MUST pertenecer a la municipalidad y aislarse como en la 001: el acceso cruzado responde 404, también en trabajos en cola y descargas. Las rutas nuevas de primer nivel MUST agregarse a las palabras reservadas del identificador corto (FR-002a de la 001).
- **FR-039**: Toda creación, edición, publicación, transición, prórroga, cancelación, comunicado, cambio de comité y copia MUST auditarse en la auditoría de la municipalidad (FR-018 de la 001), con valores antes y después donde aplique y sin datos personales de postulantes.
- **FR-040**: La regla de FR-002c de la 001 (no corregir el identificador corto con convocatorias publicadas) MUST tomar como publicadas las convocatorias que alguna vez salieron de borrador.
- **FR-041**: Esta feature MUST NOT incluir la postulación ni los expedientes (005), la evaluación, los resultados ni los reclamos (006), ni las notificaciones por correo, reportes, vistos buenos o chatbot (007). La publicación en Talento Perú la hace RRHH fuera del sistema; aquí solo se registran sus fechas.

### Key Entities _(include if feature involves data)_

- **Convocatoria**: pertenece a una municipalidad; código (único en la municipalidad), objeto, estado, fecha de publicación, cierre vigente, convocatoria de origen (si se copió), indicador de haber sido publicada alguna vez.
- **Puesto**: pertenece a una convocatoria; cargo, órgano o unidad orgánica, plazas, remuneración mensual en céntimos, lugar de prestación, duración del contrato, orden.
- **Requisito mínimo**: pertenece a un puesto; grupo (formación, experiencia general, experiencia específica, cursos o especializaciones, conocimientos), descripción, orden. Es la unidad que el comité cotejará en la 006.
- **Etapa del cronograma**: pertenece a una convocatoria; tipo (las ocho de FR-007), inicio y fin (o un solo instante para las publicaciones de resultados), en UTC.
- **Configuración de la evaluación**: por convocatoria; por etapa evaluable, peso, puntaje máximo y mínimo aprobatorio; bonificaciones aplicables.
- **Miembro del comité** (`ComiteMiembro`): pertenece a una convocatoria; usuario de la municipalidad, cargo en el comité (presidente, secretario, vocal, representante del área usuaria), número y fecha de la resolución, vigencia (para conservar los reemplazos).
- **Documento de la convocatoria**: pertenece a una convocatoria; tipo (bases, formato de declaración jurada, sustento de prórroga, sustento de cancelación, adjunto de comunicado), nombre visible, ubicación en el almacenamiento, tamaño y huella SHA-256.
- **Comunicado**: pertenece a una convocatoria; tipo (comunicado, fe de erratas, prórroga, cancelación), título, texto, documento opcional, fecha de publicación; inmutable.
- **Prórroga**: pertenece a una convocatoria; cierre anterior y nuevo, motivo, documento de sustento, comunicado generado, usuario y fecha.
- **Municipalidad** (de la 001): aporta nombre, logo, identificador, ubigeo (del que se deriva la provincia), estado y límite del plan.
- **Registro de auditoría** (de la 001): se reutiliza.

## Success Criteria _(mandatory)_

### Measurable Outcomes

- **SC-001**: Un RRHH registra y publica una convocatoria de un puesto con ocho requisitos, cronograma, evaluación, comité y bases en menos de 20 minutos la primera vez.
- **SC-002**: Crear una convocatoria a partir de otra de tres puestos toma menos de 5 minutos hasta tener el borrador listo para completar fechas, y copia el 100 % de los puestos y requisitos sin ninguna fecha.
- **SC-003**: El 95 % de las consultas al catálogo y al detalle responden en menos de 1 segundo con 1 000 visitantes simultáneos en el último minuto antes de un cierre, sin errores del servidor.
- **SC-004**: Un cambio publicado por RRHH (publicación, prórroga, comunicado, cancelación) se ve en el portal en la siguiente carga de la página en el 100 % de los casos.
- **SC-005**: En el 100 % de las pruebas, las transiciones automáticas ocurren a más tardar 1 minuto después de la hora del cronograma y ninguna convocatoria se muestra abierta después de su cierre según la hora del servidor.
- **SC-006**: Con el reloj del dispositivo desfasado hasta 24 horas, la cuenta regresiva difiere de la hora del servidor en menos de 2 segundos.
- **SC-007**: El 100 % de los intentos de adelantar un cierre se rechazan y el 100 % de las prórrogas tienen su comunicado público y su registro de auditoría.
- **SC-008**: El 100 % de los intentos de acceso cruzado entre municipalidades a convocatorias, documentos y comunicados obtienen «no encontrado».
- **SC-009**: Las páginas del portal se usan por completo con teclado y obtienen 0 errores de nivel A o AA en una revisión automática a 390, 768 y 1024 px.
- **SC-010**: El portal muestra contenido útil en menos de 3 segundos en una conexión móvil lenta y pesa menos de 500 KB en su primera carga sin tipografías, medido con el mismo método de la fila 26 de la 003.
- **SC-011**: Un ciudadano encuentra una convocatoria abierta de su provincia y descarga sus bases en menos de 1 minuto desde que entra al portal.

## Assumptions

- Los modelos de bases y formatos de declaración jurada los prepara la municipalidad (la visita recomienda los de SERVIR); el sistema no los genera en esta feature.
- La provincia se obtiene de los 4 primeros dígitos del ubigeo de la municipalidad; el nombre de cada provincia sale de un catálogo de ubigeos del INEI que se carga como datos del sistema (no es una dependencia nueva).
- Las etapas evaluables de esta feature son la evaluación curricular y la entrevista personal, las de la visita; otras etapas (por ejemplo, una evaluación de conocimientos) quedan para una versión futura.
- El representante del área usuaria se registra como usuario de la municipalidad (por ejemplo, con rol de evaluador) porque en la 006 registrará puntajes.
- Las fechas de la difusión en Talento Perú las registra RRHH: publica allí fuera del sistema y no hay integración con Talento Perú.
- Los días hábiles de FR-009 se cuentan de lunes a viernes sin descontar feriados, como en FR-010a de la 001 (por validar con RRHH); el mínimo de 10 se toma de la visita y es configurable.
- El tamaño máximo de 10 MB por documento de la convocatoria es un valor por defecto configurable en la instalación, hasta un tope de plataforma de 50 MB que la base de datos garantiza; no consume el límite de almacenamiento del plan hasta la feature de expedientes, como el logo en la 001.
- El estado «desierta» y el estado «finalizada» se definen aquí pero solo los alcanza la 006; en esta feature ninguna acción de RRHH lleva a ellos.
- Las convocatorias de una municipalidad suspendida siguen sus transiciones automáticas; el bloqueo de postulaciones nuevas lo aplica la 005.
- Restricciones técnicas del pedido para el plan: caché del catálogo en Redis con el patrón del catálogo de planes de la 002; documentos en Cloudflare R2 con el adaptador S3 de Flysystem (`league/flysystem-aws-s3-v3`, única dependencia nueva aprobada); rutas con Wayfinder; pruebas Pest sobre MySQL, con la hora fijada respecto de la base de datos.
- Esta feature cubre los RF-015 a RF-025 del informe; el RF-026 (resultados por etapa) pasa a la 006.
- La parte pública de FR-004a y FR-004c de la 001, que esa spec asignó a «la feature de convocatorias», se cumple aquí (historias 3 y 7).
