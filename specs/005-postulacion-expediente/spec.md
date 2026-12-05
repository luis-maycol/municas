# Feature Specification: Postulación y expediente del postulante

**Feature Branch**: `005-postulacion-expediente`

**Created**: 2026-11-30

**Status**: Draft

**Input**: User description: "Spec 005 – Postulación y expediente del postulante. Contexto: MuniCAS ya tiene registro/login de postulantes (spec 001) y convocatorias publicadas con portal público, cronograma, prórroga, comunicados y estados efectivos por reloj de BD (spec 004). Esta spec cubre desde que el postulante abre una convocatoria «En postulación» hasta que su expediente queda cerrado y visible para RRHH/comité. No incluye evaluación, resultados ni reclamos (eso es la 006). Alcance: 1. Postular solo mientras el estado efectivo sea «En postulación» (reloj de la BD, último minuto incluido; el envío que llega a las HH:MM:59 del cierre se acepta, uno a HH:MM+1:00 se rechaza aunque el formulario se abrió antes). Municipalidad suspendida: no acepta postulaciones nuevas. 2. Un solo puesto por convocatoria por postulante; puede corregir su expediente hasta el cierre y la última versión enviada es la válida; no puede postular dos veces. 3. Ficha de hoja de vida estructurada según los requisitos mínimos del puesto (formación, experiencia general, experiencia específica, cursos, conocimientos): por cada requisito el postulante declara cómo lo cumple y adjunta sustento en PDF (subida directa a R2 privado con URL prefirmada y verificación en segundo plano, reutilizando lo de la 004). Límites de tamaño por archivo y por expediente; el almacenamiento cuenta contra el plan de la municipalidad. 4. Bonificaciones de ley opcionales: discapacidad (certificado CONADIS o equivalente) y licenciado de las FF. AA., solo si la convocatoria las tiene activas; con sustento PDF. 5. Declaraciones juradas obligatorias (formato de la convocatoria + las de ley: no tener impedimento para contratar con el Estado, no tener antecedentes que impidan, veracidad de la información, nepotismo). Aceptación electrónica con registro auditable (usuario, fecha y hora del servidor, IP, hash del contenido aceptado). Firma Perú queda solo documentada, no se integra. 6. Consentimiento de tratamiento de datos personales (Ley 29733) antes de enviar. 7. Al enviar: constancia/ticket de postulación descargable en PDF con código único, convocatoria, puesto, fecha y hora del servidor, y hash del expediente; también visible en «Mis postulaciones». 8. «Mis postulaciones» del postulante: estado de cada postulación y acceso a su constancia. 9. Panel RRHH/comité: lista de postulantes por convocatoria y puesto, con su expediente en solo lectura (los sustentos se abren con URL temporal). Antes del cierre RRHH solo ve el conteo, no los expedientes (para no adelantar evaluación). Exportar la lista a Excel/CSV. 10. Aislamiento multitenant: un RRHH nunca ve postulantes de otra municipalidad; un postulante solo ve sus propias postulaciones. 11. Auditoría de envío, corrección y retiro de postulación. Restricciones: misma arquitectura y convenciones de las specs 001–004 (Laravel 13, Inertia/React, R2, Redis, Pest/Vitest). Nada de dependencias nuevas sin aprobación. Pensar en la carga del último minuto (la prueba k6 de la 006/sesión de carga medirá el envío)."

## Clarifications

### Session 2026-11-30

- Q: ¿Una postulación retirada puede volver a enviarse antes del cierre? → A: Sí; hasta el cierre puede reenviarse con el mismo código como una versión nueva (al mismo u otro puesto). El retiro y el reenvío se auditan; sigue habiendo una sola postulación por convocatoria (FR-010, FR-010a).
- Q: ¿Cambiar de puesto antes del cierre es una corrección o exige retirarse? → A: Es una corrección: misma postulación y código, versión nueva con la ficha rehecha según los requisitos del nuevo puesto; la auditoría guarda el puesto anterior y el nuevo (FR-008a).
- Q: ¿Qué pasa si la municipalidad llega al límite de almacenamiento de su plan durante la postulación? → A: Nunca se bloquea al postulante: las subidas se aceptan, RRHH recibe aviso al 80 % y al 100 %, y el exceso se ve en «Mi plan» y en las métricas del Súper Admin; se resuelve con un cambio de plan de la 002 (FR-017a).
- Revisión del plan (2026-11-30): la constancia es de una página, sin numeración; es la foto inmutable de su versión y no se regenera; el estado vigente lo muestran el QR y «Mis postulaciones» (FR-026).
- Supuestos confirmados por el usuario: 10 MB por archivo, 50 MB y 40 archivos por expediente; exportación CSV; borrado diferido de sustentos reemplazados conservando su huella; sustento rechazado tras el cierre visible como «rechazado» al comité.
- Dependencias: el QR de la constancia reutiliza `bacon/bacon-qr-code`, ya instalado por Fortify (no se agrega otra librería de QR); se aprueba agregar `barryvdh/laravel-dompdf` para el PDF, con su justificación en `plan.md`.

## User Scenarios & Testing _(mandatory)_

### User Story 1 - El postulante envía su postulación en plazo y recibe su constancia (Priority: P1)

Un ciudadano con cuenta de postulante y correo verificado abre en el portal una convocatoria «En postulación» y pulsa «Postular». Un asistente de pasos lo guía: Puesto → Datos → Declaraciones → Expediente → Revisión → Confirmación. Elige uno de los puestos, revisa sus datos personales, completa la ficha y las declaraciones, y envía. Si el envío llega antes del cierre según la hora de la base de datos, la postulación queda registrada y recibe una constancia con código único que puede descargar en PDF; si llega después, se rechaza aunque haya abierto el formulario a tiempo.

**Why this priority**: es el objetivo central de MuniCAS y el punto de mayor carga (el último minuto antes del cierre). Sin un envío confiable y con constancia no hay concurso digital.

**Independent Test**: con la hora fijada respecto de la base de datos, un postulante envía una postulación completa a las 23:59:59 de un cierre ingresado como «23:59» y obtiene su constancia; otro envía a las 00:00:00 y recibe el rechazo por plazo; un tercero que ya postuló vuelve a enviar y recibe su misma constancia, sin una segunda postulación.

**Acceptance Scenarios**:

1. **Given** un postulante con correo verificado y una convocatoria cuyo estado efectivo es «En postulación», **When** completa todos los pasos y envía, **Then** la postulación queda registrada con la fecha y hora de la base de datos, recibe una constancia con código único y la ve en «Mis postulaciones».
2. **Given** una convocatoria con cierre ingresado como «23:59» (fin guardado 00:00:00 del día siguiente), **When** el envío llega a la base de datos a las 23:59:59.999, **Then** se acepta; **and when** llega a las 00:00:00.000, **then** se rechaza con el mensaje «La postulación cerró a las 23:59:59 del [fecha]» aunque el formulario se haya abierto antes del cierre.
3. **Given** un postulante que ya tiene una postulación enviada en esa convocatoria, **When** intenta iniciar otra (al mismo u otro puesto) o el mismo envío llega dos veces (doble clic, reintento por conexión lenta), **Then** no se crea una segunda postulación y se le muestra la constancia existente.
4. **Given** una convocatoria de una municipalidad suspendida o dada de baja, **When** un postulante intenta postular, **Then** el sistema no lo permite y explica que la municipalidad no recibe postulaciones por ahora.
5. **Given** un postulante con el correo sin verificar, **When** intenta postular, **Then** el sistema lo bloquea y explica cómo verificar su correo (FR-012 de la 001).
6. **Given** una convocatoria «Publicada» (antes del inicio) o cerrada, **When** un postulante abre su detalle, **Then** el botón «Postular» no está disponible y se indica cuándo abre o que ya cerró, según la hora del servidor.
7. **Given** una cuenta de personal municipal o de Súper Admin, **When** intenta postular, **Then** recibe «acceso denegado» (403, rol insuficiente).
8. **Given** una postulación enviada, **When** el postulante descarga su constancia, **Then** el PDF muestra el código único, la convocatoria, el puesto, los datos de identidad del postulante tal como estaban al enviar, la fecha y hora del envío en hora de Lima según el servidor y la huella del expediente, y un medio para verificar su integridad.

---

### User Story 2 - El postulante arma su ficha de hoja de vida y sube sus sustentos (Priority: P1)

En el paso «Expediente», el sistema le presenta los requisitos mínimos del puesto elegido, agrupados como en la convocatoria (formación académica, experiencia general, experiencia específica, cursos o especializaciones, conocimientos). Por cada requisito el postulante declara cómo lo cumple —apoyándose en la formación y experiencia guardadas en su perfil— y adjunta su sustento en PDF. Los archivos se suben directo al almacenamiento privado, desde el celular y con conexión lenta, y el sistema comprueba en segundo plano que sean PDF reales.

**Why this priority**: la ficha por requisito es lo que el comité coteja uno por uno en la evaluación curricular (006); sin ella el envío no tiene contenido evaluable.

**Independent Test**: un postulante con dos formaciones y tres experiencias en su perfil postula a un puesto con seis requisitos; la ficha muestra los seis, se prellena con sus datos guardados, sube un PDF por requisito y ve cada uno pasar a «verificado»; un archivo renombrado de .jpg a .pdf termina como «rechazado» con el motivo.

**Acceptance Scenarios**:

1. **Given** un puesto con requisitos de los cinco grupos, **When** el postulante abre el paso «Expediente», **Then** ve cada requisito con su texto exacto y, por cada uno, un campo para declarar cómo lo cumple y la opción de adjuntar uno o más PDF.
2. **Given** un postulante con formación y experiencia guardadas en su perfil, **When** completa un requisito de formación o de experiencia, **Then** puede elegir las entradas de su perfil que lo sustentan sin volver a escribirlas, y puede agregar al perfil una entrada nueva desde el mismo paso.
3. **Given** un archivo PDF dentro del tamaño permitido, **When** el postulante lo adjunta, **Then** se sube directo al almacenamiento privado mostrando el avance; la ficha lo marca «subido» y, cuando termina la comprobación, «verificado» con su número de páginas.
4. **Given** un archivo que no es PDF, que está dañado o protegido con contraseña, **When** termina la comprobación, **Then** queda «rechazado» con el motivo en lenguaje claro y no cuenta para el expediente.
5. **Given** un archivo que supera el tamaño máximo por archivo, o que haría superar el máximo del expediente, **When** el postulante intenta adjuntarlo, **Then** el sistema lo rechaza antes de subirlo indicando el límite y cuánto espacio le queda.
6. **Given** un requisito de formación, experiencia o cursos sin sustento, o cualquier requisito sin declaración, **When** el postulante pasa a «Revisión», **Then** el sistema lista los requisitos incompletos y no permite enviar.
7. **Given** un requisito de conocimientos, **When** el postulante lo declara, **Then** el sustento en PDF es opcional (los conocimientos se acreditan por declaración y se evalúan en la entrevista).
8. **Given** una subida interrumpida por la conexión, **When** el postulante vuelve a la ficha, **Then** el sistema le indica qué archivo falta y puede volver a adjuntarlo sin perder lo ya declarado.

---

### User Story 3 - El postulante acepta las declaraciones juradas y el tratamiento de sus datos (Priority: P1)

Antes de enviar, el postulante lee y acepta, una por una, las declaraciones juradas de ley (no tener impedimento para contratar con el Estado, no tener antecedentes que lo impidan, veracidad de la información y nepotismo) y los formatos de declaración jurada que la convocatoria adjuntó. También acepta el tratamiento de sus datos personales para este concurso (Ley 29733). Cada aceptación queda registrada de forma verificable: quién, cuándo según el servidor, desde qué dirección IP y la huella del texto o documento exacto que aceptó.

**Why this priority**: sin declaraciones juradas y consentimiento la postulación no es válida según las bases CAS ni la Ley 29733; es requisito del envío.

**Independent Test**: un postulante intenta enviar sin marcar la declaración de nepotismo y se le impide; luego acepta todo y envía; el registro de la postulación contiene una aceptación por cada declaración y el consentimiento, cada una con fecha y hora del servidor, IP y huella del contenido, y la huella coincide con la del texto vigente.

**Acceptance Scenarios**:

1. **Given** una convocatoria con dos formatos de declaración jurada, **When** el postulante llega al paso «Declaraciones», **Then** ve las cuatro declaraciones de ley con su texto completo y los dos formatos de la convocatoria para leer o descargar, cada uno con su casilla de aceptación sin marcar.
2. **Given** alguna declaración o el consentimiento sin aceptar, **When** el postulante intenta enviar, **Then** el sistema lo impide señalando qué falta.
3. **Given** el postulante acepta todo y envía, **When** se registra el envío, **Then** cada aceptación guarda el usuario, la fecha y hora de la base de datos, la IP y la huella del contenido aceptado, y forma parte de la versión enviada.
4. **Given** el texto de una declaración de ley cambia de versión después de un envío, **When** se consulta esa postulación, **Then** se ve la versión exacta que el postulante aceptó, verificable con su huella.
5. **Given** el paso «Declaraciones», **When** el postulante lo consulta, **Then** una nota explica que la aceptación electrónica tiene valor de declaración jurada y que la firma digital oficial no se usa en esta versión.

---

### User Story 4 - El postulante corrige o retira su postulación antes del cierre (Priority: P2)

Hasta el cierre, el postulante puede volver a su postulación, corregir declaraciones, cambiar o agregar sustentos y volver a enviar; la última versión enviada es la que vale y recibe una constancia actualizada con el mismo código. También puede retirar su postulación con confirmación. Todo queda en la auditoría.

**Why this priority**: los errores en el expediente son frecuentes y corregirlos evita reclamos posteriores; es importante, pero el envío inicial ya da valor sin esta historia.

**Independent Test**: un postulante envía, cambia el sustento de un requisito y reenvía antes del cierre; la constancia conserva el código, muestra la versión 2 con su nueva huella y nueva hora; RRHH, tras el cierre, ve solo la versión 2; un reenvío después del cierre se rechaza y la versión 2 sigue vigente.

**Acceptance Scenarios**:

1. **Given** una postulación enviada y la convocatoria en postulación, **When** el postulante edita su expediente, **Then** la versión enviada sigue vigente mientras edita; los cambios no cuentan hasta que vuelva a enviar.
2. **Given** cambios guardados sin reenviar, **When** llega el cierre, **Then** vale la última versión enviada y los cambios no enviados se descartan; el postulante lo ve explicado en «Mis postulaciones».
3. **Given** un reenvío antes del cierre, **When** se registra, **Then** la constancia conserva el código, indica el número de versión, la nueva fecha y hora del servidor y la nueva huella, y la auditoría registra la corrección.
4. **Given** un reenvío que llega a la base de datos después del cierre, **When** se procesa, **Then** se rechaza con el motivo y la versión anterior sigue vigente sin cambios.
5. **Given** una postulación enviada antes del cierre, **When** el postulante la retira confirmando, **Then** queda «Retirada», deja de contar para RRHH y la auditoría lo registra.
6. **Given** una postulación enviada, **When** el postulante intenta cambiar de puesto dentro de la misma convocatoria, **Then** se permite como corrección: la ficha se rehace con los requisitos del nuevo puesto, al reenviar se crea una versión nueva con el mismo código, y la auditoría guarda el puesto anterior y el nuevo.
7. **Given** una postulación retirada y la convocatoria aún en postulación, **When** el postulante vuelve a enviarla (al mismo u otro puesto), **Then** se registra como una versión nueva con el mismo código, vuelve a «Enviada» y la auditoría registra el reenvío.

---

### User Story 5 - El postulante consulta «Mis postulaciones» (Priority: P2)

El postulante ve en un solo lugar todas sus postulaciones de todas las municipalidades: convocatoria, municipalidad, puesto, estado de su postulación, estado efectivo de la convocatoria, fecha y hora del último envío y su constancia.

**Why this priority**: da tranquilidad al ciudadano y evita consultas a RRHH; complementa el envío.

**Independent Test**: un postulante con postulaciones en dos municipalidades (una enviada en plazo, una en borrador y una retirada) ve las tres con su estado correcto y descarga la constancia de la enviada; otro postulante que manipula el identificador de una de ellas recibe «no encontrado».

**Acceptance Scenarios**:

1. **Given** postulaciones en varias municipalidades, **When** el postulante abre «Mis postulaciones», **Then** las ve ordenadas por cierre más próximo primero, con estado de la postulación («Borrador», «Enviada», «Retirada»), estado efectivo de la convocatoria y fecha del último envío en hora de Lima.
2. **Given** una postulación en borrador cuya convocatoria sigue abierta, **When** el postulante la ve en la lista, **Then** tiene un aviso con el tiempo restante (hora del servidor) y un acceso para continuarla.
3. **Given** una postulación de otro postulante, **When** alguien intenta abrirla o descargar su constancia o sus sustentos por dirección directa, **Then** recibe «no encontrado» (404).
4. **Given** una municipalidad suspendida o dada de baja, **When** el postulante consulta sus postulaciones en ella, **Then** las sigue viendo con sus constancias (FR-004a y FR-004c de la 001).

---

### User Story 6 - RRHH y el comité consultan los postulantes y sus expedientes (Priority: P2)

Mientras la convocatoria está abierta, RRHH solo ve cuántas postulaciones enviadas hay por puesto. Desde el cierre, RRHH y los miembros del comité de esa convocatoria ven la lista de postulantes por puesto, abren cada expediente en solo lectura (ficha, declaraciones, bonificaciones y sustentos, que se abren con un enlace temporal) y exportan la lista para trabajarla en una hoja de cálculo.

**Why this priority**: es el puente hacia la evaluación (006); la municipalidad lo necesita después del cierre, no antes.

**Independent Test**: antes del cierre, un RRHH ve «Puesto A: 12 postulaciones» sin nombres, y abrir la dirección de un expediente da «acceso denegado»; después del cierre, ve los 12, abre un expediente, abre un sustento cuyo enlace deja de funcionar tras su vigencia y exporta la lista; un RRHH de otra municipalidad que abre la misma dirección recibe «no encontrado».

**Acceptance Scenarios**:

1. **Given** una convocatoria con estado efectivo «En postulación», **When** RRHH abre su panel de postulaciones, **Then** ve solo el número de postulaciones enviadas por puesto y el total, sin nombres, DNI ni expedientes, y sin opción de exportar.
2. **Given** una convocatoria cuyo cierre ya pasó según la hora de la base de datos (aunque el cambio automático de estado no haya corrido), **When** RRHH o un miembro vigente del comité abre la lista, **Then** ve por puesto a cada postulante con su postulación enviada: código de constancia, DNI, nombres, fecha y hora del último envío, bonificaciones declaradas y estado de verificación de sus sustentos.
3. **Given** la lista después del cierre, **When** abre un expediente, **Then** ve en solo lectura la versión vigente: ficha por requisito con sus declaraciones y sustentos, bonificaciones, declaraciones juradas aceptadas y la copia de identidad del envío; cada sustento se abre con un enlace temporal y cada apertura queda auditada.
4. **Given** la lista después del cierre, **When** exporta, **Then** obtiene un archivo que abre correctamente en Excel con tildes y eñes, con una fila por postulación enviada, y la exportación queda auditada.
5. **Given** un evaluador que no es miembro del comité de esa convocatoria, **When** intenta abrir la lista o un expediente, **Then** recibe «acceso denegado» (403); **and given** un usuario de otra municipalidad, **when** lo intenta, **then** recibe «no encontrado» (404).
6. **Given** las postulaciones retiradas, **When** RRHH consulta la lista después del cierre, **Then** no aparecen entre los postulantes y solo se informa su número.

---

### User Story 7 - El postulante declara bonificaciones de ley (Priority: P3)

Si la convocatoria tiene activas las bonificaciones por discapacidad (Ley 29973) o por licenciado de las Fuerzas Armadas (Ley 29248), el postulante puede declararlas y adjuntar su sustento (certificado del CONADIS o equivalente; documento de licenciamiento). Son opcionales.

**Why this priority**: es un derecho legal que afecta el puntaje final, pero la mayoría de postulantes no la usa y el cálculo ocurre en la 006.

**Independent Test**: en una convocatoria con solo la bonificación de FF. AA. activa, el postulante ve solo esa opción, la declara con su PDF y envía; la constancia y el expediente la muestran; en una convocatoria sin bonificaciones activas, el paso no muestra ninguna.

**Acceptance Scenarios**:

1. **Given** una convocatoria con ambas bonificaciones activas, **When** el postulante llega a ese paso, **Then** ve ambas como opcionales, con una explicación breve de cada una y su porcentaje.
2. **Given** el postulante marca una bonificación, **When** intenta enviar sin su sustento PDF, **Then** el sistema lo impide indicando el sustento que falta.
3. **Given** una convocatoria sin una bonificación activa, **When** se arma el expediente, **Then** esa bonificación no se ofrece ni se acepta aunque se envíe por manipulación.

---

### Edge Cases

- Cientos de postulantes envían en el último minuto: cada envío se acepta o rechaza solo por la hora de la base de datos al registrarse; ninguno se pierde, ninguno se duplica, ninguno se bloquea esperando a otro y la decisión de plazo no depende de que la cola de verificación esté al día.
- Un sustento se sube a las 23:59:50 y su comprobación termina después del cierre: el envío se acepta si el archivo ya estaba subido al enviar; la comprobación termina después y, si lo rechaza, el expediente muestra ese sustento como «rechazado» al comité y al postulante, sin reabrir el plazo.
- El postulante envía con la conexión cortada y reintenta: el reintento devuelve la misma constancia (si el primero llegó) o registra el envío si aún está en plazo.
- La prórroga mueve el cierre mientras un postulante llena el formulario: vale el cierre vigente en la base de datos al momento del envío.
- La reapertura por suspensión (FR-024 de la 004) devuelve la convocatoria a «En postulación»: los postulantes pueden enviar o corregir hasta el nuevo cierre.
- La municipalidad se suspende con postulaciones en borrador: no se pueden enviar mientras dure la suspensión; las ya enviadas conservan su constancia.
- La convocatoria se cancela: las postulaciones quedan conservadas con su constancia y «Mis postulaciones» muestra la convocatoria como «Cancelada»; no se pueden enviar ni corregir.
- Un postulante intenta subir sustentos a una convocatoria o puesto ajeno manipulando identificadores: se responde «no encontrado».
- Un archivo subido nunca se asocia a un envío (el postulante abandona): se elimina pasado un plazo y deja de contar para el almacenamiento.
- El postulante borra de su perfil una formación que usó en una postulación enviada: la versión enviada conserva su copia; el perfil no altera expedientes enviados.
- El postulante pide corregir su DNI teniendo una postulación enviada en una convocatoria abierta: se rechaza hasta el cierre (FR-010c de la 001).
- El texto de una declaración del postulante trae HTML o enlaces: se muestra como texto plano.
- Un miembro del comité es reemplazado (FR-014 de la 004): pierde el acceso a los expedientes desde ese momento; el nuevo miembro lo obtiene.
- La municipalidad alcanza el límite de almacenamiento de su plan durante la postulación: nunca se bloquea al postulante; las subidas se aceptan, RRHH recibe aviso al 80 % y al 100 %, y el exceso se ve en «Mi plan» y en las métricas del Súper Admin (FR-017a).
- El enlace temporal de un sustento se comparte fuera del sistema: deja de funcionar al vencer su vigencia corta.
- El postulante abre la constancia de una versión anterior: el PDF es el mismo que se emitió; la verificación por QR y «Mis postulaciones» indican que fue reemplazada y cuál es la vigente.

## Requirements _(mandatory)_

### Functional Requirements

**Plazo y condiciones para postular**

- **FR-001**: Solo un postulante con correo verificado MUST poder enviar una postulación, y solo a una convocatoria cuyo estado efectivo (FR-018a de la 004) sea «En postulación» y cuya municipalidad esté activa. El personal municipal y el Súper Admin MUST recibir «acceso denegado» (403).
- **FR-002**: La decisión de «en plazo» de todo envío (inicial o corrección) y de todo retiro MUST tomarla únicamente la hora de la base de datos en la misma operación que registra el dato, con intervalo semiabierto [inicio, cierre) sobre el cierre vigente (incluidas las prórrogas). Un envío que llega antes del fin guardado se acepta y uno que llega en el fin o después se rechaza, sin importar cuándo se abrió el formulario ni la hora del dispositivo.
- **FR-003**: El rechazo por plazo MUST explicar el motivo con el último instante admitido en hora de Lima («La postulación cerró a las 23:59:59 del 15/12/2026») y MUST conservar sin cambios la versión enviada anterior, si la hay.
- **FR-004**: Mientras la municipalidad esté suspendida o dada de baja, el sistema MUST NOT aceptar envíos nuevos ni correcciones, y MUST explicarlo al postulante; las postulaciones y constancias existentes MUST conservarse y seguir visibles para su dueño.
- **FR-005**: El asistente de postulación MUST mostrar la cuenta regresiva al cierre calculada con la hora del servidor (FR-032 de la 004) y avisar cuando falten 15 minutos o menos, recomendando enviar cuanto antes.

**Unicidad, idempotencia y versiones**

- **FR-006**: Un postulante MUST tener como máximo una postulación por convocatoria, sin importar el puesto, y esta regla MUST garantizarla la base de datos también ante envíos simultáneos.
- **FR-007**: Un envío repetido de la misma versión (doble clic, reintento) MUST devolver la constancia ya emitida sin crear otra postulación ni otra versión.
- **FR-008**: Hasta el cierre, el postulante MUST poder editar su expediente y reenviarlo; cada reenvío aceptado crea una nueva versión enviada y la última es la única válida. Los cambios guardados y no enviados MUST NOT tener efecto y se descartan al cierre. Al cierre, la versión vigente MUST quedar fija.
- **FR-008a**: Hasta el cierre, el postulante MUST poder cambiar de puesto dentro de la misma convocatoria como una corrección: misma postulación y código, ficha rehecha según los requisitos del nuevo puesto (se conserva lo que aplique, como las entradas de perfil) y versión nueva al reenviar. La auditoría MUST registrar el puesto anterior y el nuevo.
- **FR-009**: El postulante MUST poder guardar su avance como borrador y retomarlo desde cualquier dispositivo; un borrador MUST NOT contar como postulación para RRHH.
- **FR-010**: Hasta el cierre, el postulante MUST poder retirar su postulación enviada con confirmación; la postulación queda «Retirada» y sin efecto para la evaluación; la verificación a la que lleva el QR de sus constancias y «Mis postulaciones» lo indican, y los PDF ya emitidos no cambian (FR-026).
- **FR-010a**: Hasta el cierre, una postulación retirada MUST poder volver a enviarse (al mismo u otro puesto) como una versión nueva con el mismo código, volviendo a «Enviada»; aplica FR-002 y la auditoría MUST registrar el reenvío. Después del cierre, el retiro es definitivo.

**Ficha de hoja de vida y sustentos**

- **FR-011**: La ficha MUST presentar todos los requisitos mínimos del puesto elegido (FR-003 de la 004) con su grupo y texto exactos y en su orden, y MUST registrar por cada uno la declaración del postulante sobre cómo lo cumple (máximo 1 000 caracteres), ligada a la identidad del requisito para que la 006 registre «cumple» o «no cumple» por ítem.
- **FR-012**: En los requisitos de formación académica, experiencia general, experiencia específica y cursos o especializaciones, el postulante MUST poder elegir las entradas de formación y experiencia de su perfil (FR-013 de la 001) que los sustentan, y MUST adjuntar al menos un PDF de sustento. En los de conocimientos, el sustento MUST ser opcional.
- **FR-013**: Cada versión enviada MUST conservar una copia de las entradas de perfil elegidas tal como estaban al enviar; editar o borrar el perfil después MUST NOT alterar expedientes enviados.
- **FR-014**: Los sustentos MUST ser PDF, subirse directo al almacenamiento de objetos privado sin pasar por el servidor de la aplicación, bajo la carpeta de la municipalidad y la convocatoria, y comprobarse en segundo plano (PDF real, legible y sin contraseña), registrando tamaño, número de páginas y huella SHA-256, con el mismo mecanismo de documentos de la 004.
- **FR-015**: Cada sustento MUST mostrar su estado: «subiendo», «subido», «verificado» o «rechazado» (con motivo). Un envío MUST exigir que todos sus sustentos estén al menos «subidos»; un sustento «rechazado» antes del envío MUST impedirlo hasta reemplazarlo. Si la comprobación rechaza un sustento después del envío, el sustento MUST mostrarse como «rechazado» al postulante y al comité, sin anular el envío ni reabrir el plazo.
- **FR-016**: El sistema MUST aplicar un tamaño máximo por archivo (10 MB por defecto) y por expediente (50 MB por defecto, como máximo el tope de plataforma de 50 MB) y un máximo de 40 archivos por expediente, configurables en la instalación, y MUST rechazar antes de subir un archivo que los supere, indicando el espacio restante.
- **FR-017**: El tamaño de los sustentos de las versiones vigentes MUST contar contra el almacenamiento del plan de la municipalidad (FR-016 de la 001 y «Mi plan» de la 002). Los archivos que no pertenecen a ninguna versión enviada ni a un borrador activo MUST eliminarse pasado un plazo y dejar de contar.
- **FR-017a**: Llegar o superar el límite de almacenamiento del plan MUST NOT bloquear las subidas ni los envíos de los postulantes. RRHH MUST recibir un aviso en su panel al alcanzar el 80 % y el 100 % del límite, y el exceso MUST verse en «Mi plan» (002) y en las métricas del Súper Admin (FR-016 de la 001); se resuelve con un cambio de plan.

**Bonificaciones**

- **FR-018**: El postulante MUST poder declarar, de forma opcional, solo las bonificaciones activas en la convocatoria (FR-012 de la 004): discapacidad, con certificado del CONADIS o documento equivalente, y licenciado de las Fuerzas Armadas, con su documento de licenciamiento; cada bonificación declarada MUST llevar al menos un sustento PDF. Una bonificación no activa MUST rechazarse aunque se envíe por manipulación.

**Declaraciones juradas y consentimiento**

- **FR-019**: Antes de enviar, el postulante MUST aceptar una por una: (a) las cuatro declaraciones juradas de ley —no tener impedimento para contratar con el Estado, no tener antecedentes penales ni judiciales que impidan la contratación, veracidad de la información y documentos presentados, y ausencia de nepotismo—, y (b) cada formato de declaración jurada que la convocatoria adjuntó (FR-015 de la 004). Ninguna casilla MUST venir marcada.
- **FR-020**: Antes de enviar, el postulante MUST otorgar su consentimiento al tratamiento de sus datos personales para este concurso, según la Ley 29733, con un texto que indique la municipalidad responsable, la finalidad, el plazo de conservación y cómo ejercer sus derechos (ARCO).
- **FR-021**: Cada aceptación y el consentimiento MUST registrarse con el postulante, la fecha y hora de la base de datos, la dirección IP, la huella SHA-256 del contenido exacto aceptado (texto de la declaración en su versión o PDF del formato) y la versión enviada a la que pertenece; estos registros MUST NOT editarse ni borrarse.
- **FR-022**: Los textos de las declaraciones de ley y del consentimiento MUST estar versionados: un cambio crea una versión nueva y las aceptaciones anteriores siguen apuntando a la versión que se aceptó.
- **FR-023**: La aceptación electrónica MUST explicarse como declaración jurada; la firma digital oficial (Firma Perú) MUST NOT integrarse en esta feature y solo se documenta como evolución futura.

**Constancia**

- **FR-024**: Cada envío aceptado MUST emitir una constancia con: código único de la postulación (el mismo en todas sus versiones, legible y fácil de dictar), número de versión, municipalidad, convocatoria, puesto, nombres y DNI parcialmente oculto, fecha y hora del envío según la base de datos (mostrada en hora de Lima), huella del expediente de esa versión y un medio para verificar su integridad, emitida a través del sello de integridad documental del sistema.
- **FR-025**: La huella del expediente MUST calcularse de forma reproducible sobre el contenido de la versión enviada (puesto, declaraciones por requisito, entradas de perfil copiadas, bonificaciones, huellas de los sustentos y aceptaciones), de modo que cualquier cambio posterior la haga no coincidir.
- **FR-026**: La constancia MUST poder descargarse en PDF desde la confirmación y desde «Mis postulaciones» las veces que se quiera. Es la foto inmutable de su versión: MUST NOT regenerarse ni cambiar cuando la versión se reemplaza o la postulación se retira. El estado vigente (versión actual, reemplazada o retirada) MUST mostrarse en la verificación a la que lleva su QR y en «Mis postulaciones». La constancia ocupa una sola página, sin numeración de páginas.

**Mis postulaciones**

- **FR-027**: El postulante MUST ver la lista de sus postulaciones de todas las municipalidades con convocatoria, municipalidad, puesto, estado de la postulación (borrador, enviada, retirada), estado efectivo de la convocatoria, fecha y hora del último envío en hora de Lima y acceso a su constancia y a su expediente en solo lectura.
- **FR-028**: Un postulante MUST ver y descargar solo sus propias postulaciones, constancias y sustentos; cualquier otro acceso MUST responder «no encontrado» (404).

**Panel de RRHH y comité**

- **FR-029**: Mientras el estado efectivo de la convocatoria sea «Publicada» o «En postulación», RRHH MUST ver solo el número de postulaciones enviadas por puesto y el total; MUST NOT ver nombres, DNI, expedientes ni exportar, y el acceso directo a un expediente MUST responder «acceso denegado» (403).
- **FR-030**: Desde que el cierre pasó según la hora de la base de datos, RRHH de la municipalidad y los miembros vigentes del comité de esa convocatoria MUST poder ver la lista de postulaciones enviadas (no retiradas) por puesto, con código, DNI, nombres, fecha y hora del último envío, bonificaciones declaradas y estado de verificación de los sustentos, con búsqueda por DNI o nombre y paginación.
- **FR-031**: RRHH y el comité MUST poder abrir el expediente de la versión vigente en solo lectura; cada sustento MUST abrirse con un enlace temporal de vigencia corta (5 minutos por defecto) generado al pedirlo. Nadie del personal municipal MUST poder modificar un expediente.
- **FR-032**: RRHH y el comité MUST poder exportar la lista de una convocatoria (todos o un puesto) a un archivo de texto separado por punto y coma que abra en Excel con caracteres en español correctos, con una fila por postulación enviada.
- **FR-033**: Los evaluadores que no son miembros vigentes del comité de esa convocatoria MUST recibir «acceso denegado» (403); el Súper Admin MUST NOT acceder a expedientes ni listas (FR-016 de la 001) y solo ve conteos agregados.

**Aislamiento, auditoría y carga**

- **FR-034**: Las postulaciones, versiones, sustentos, aceptaciones y constancias MUST pertenecer a la municipalidad de la convocatoria y aislarse como en la 001: el acceso cruzado responde «no encontrado» (404), también en trabajos en cola, enlaces temporales, descargas y exportaciones. La cuenta del postulante sigue siendo global.
- **FR-035**: MUST auditarse en la auditoría de la municipalidad: cada envío, corrección (con versión anterior y nueva), cambio de puesto (con el anterior y el nuevo), retiro, reenvío tras un retiro, rechazo por plazo, apertura de expediente o sustento por el personal y exportación. Los registros MUST identificar la postulación por su código y MUST NOT contener DNI completo, nombres ni contenido del expediente (FR-018 de la 001).
- **FR-036**: Cada versión enviada MUST conservar una copia de los datos de identidad del postulante tal como estaban al enviarla (FR-010d de la 001).
- **FR-037**: El envío MUST hacer en la operación del usuario solo lo indispensable (decidir el plazo, registrar la versión y emitir el código); la comprobación de archivos, la generación del PDF de la constancia y otras tareas lentas MUST hacerse después, sin que el usuario espere por ellas para tener su código.
- **FR-038**: Todo el asistente MUST cumplir WCAG 2.1 AA y funcionar en celular de 390 px con conexión lenta: etiquetas en todos los campos, errores anunciados, foco visible, progreso de las subidas anunciado y avance guardado entre pasos.
- **FR-039**: Esta feature MUST NOT incluir la evaluación curricular, los puntajes, los resultados ni los reclamos (006), ni las notificaciones por correo de cambios de estado (007).

#### Eliminación de la cuenta y retención (decisión del usuario del 2026-12-04)

- **FR-039**: Al aprobarse la eliminación de la cuenta de un postulante (FR-019 de la 001), además de anonimizarla, el sistema MUST borrar en ese momento sus borradores nunca enviados, con sus sustentos, y los cambios sin enviar de sus postulaciones enviadas. Las postulaciones enviadas, también las retiradas, MUST quedar bloqueadas: el postulante ya no entra, y solo las ven quienes las necesitan para el proceso (RRHH y el comité, según FR-029 a FR-033) y la auditoría. Mientras tenga una postulación enviada en una convocatoria abierta (ni cerrada según la hora de la BD, ni cancelada), el sistema MUST impedir solicitar y aprobar la eliminación y mostrar el motivo al postulante y al Súper Admin; las retiradas y los borradores no bloquean, y rechazar la solicitud siempre se puede.
- **FR-040**: Cumplidos `postulaciones_retencion_anios` años desde el cierre de la postulación de la convocatoria, un comando programado MUST eliminar de las postulaciones de cuentas eliminadas el contenido personal (identidad, ficha, declaraciones, bonificaciones e IP), los sustentos y las constancias en PDF. La verificación pública MUST seguir mostrando el código, las versiones y su estado, sin datos personales. El plazo es provisional y está pendiente de confirmar con un especialista.

### Key Entities _(include if feature involves data)_

- **Postulacion**: pertenece a la municipalidad de la convocatoria; une un postulante, una convocatoria y un puesto; código único legible, estado (borrador, enviada, retirada), versión vigente, fecha del primer y del último envío (hora de la base de datos), fecha de retiro. Única por convocatoria y postulante.
- **Version enviada**: pertenece a una postulación; número, fecha y hora de la base de datos, huella del expediente, copia de identidad del postulante, IP. Inmutable.
- **Respuesta a requisito**: pertenece a una versión (o al borrador); requisito de la 004 al que responde, declaración del postulante, copia de las entradas de perfil elegidas y sus sustentos.
- **Expediente (sustento)**: archivo PDF de la postulación en el almacenamiento privado; requisito o bonificación al que sustenta, ubicación, tamaño, páginas, huella SHA-256, estado de comprobación y motivo de rechazo.
- **Bonificacion declarada**: pertenece a una versión; tipo (discapacidad, licenciado de las FF. AA.) y sus sustentos.
- **Aceptacion de declaracion**: pertenece a una versión; tipo (declaración de ley, formato de la convocatoria, consentimiento de datos), versión del texto o documento aceptado, huella del contenido, fecha y hora de la base de datos, IP. Inmutable.
- **Texto legal versionado**: textos de las declaraciones de ley y del consentimiento, con versión, vigencia y huella.
- **Constancia**: representación verificable de una versión enviada, emitida por el sello de integridad documental; código de la postulación, versión, huella.
- **Convocatoria, Puesto, Requisito, Documento de la convocatoria, ComiteMiembro** (de la 004), **Postulante, Formacion academica, Experiencia laboral, Municipalidad, Plan, Registro de auditoria** (de la 001 y 002): se reutilizan.

## Success Criteria _(mandatory)_

### Measurable Outcomes

- **SC-001**: Un postulante que ya tiene su perfil completo y sus PDF a mano termina una postulación de un puesto con seis requisitos desde un celular en menos de 15 minutos la primera vez.
- **SC-002**: En el 100 % de las pruebas de borde, un envío registrado un instante antes del cierre se acepta y uno registrado en el cierre o después se rechaza, sin importar la hora del dispositivo ni cuándo se abrió el formulario.
- **SC-003**: Con 500 postulantes enviando dentro del último minuto antes del cierre, el 95 % recibe su código de constancia en menos de 2 segundos, ningún envío en plazo se pierde, ninguno se duplica y el servidor no devuelve errores.
- **SC-004**: El 100 % de los envíos repetidos de una misma postulación (doble clic, reintentos, envíos simultáneos) terminan en una sola postulación y la misma constancia.
- **SC-005**: El 100 % de los intentos de acceso cruzado entre municipalidades y entre postulantes a postulaciones, sustentos, constancias y exportaciones obtienen «no encontrado».
- **SC-006**: Antes del cierre, el 100 % de los intentos del personal municipal de ver nombres o expedientes se rechazan; después del cierre, RRHH y el comité ven el 100 % de las postulaciones enviadas en su versión vigente.
- **SC-007**: El 100 % de las postulaciones enviadas tienen una aceptación registrada por cada declaración jurada y el consentimiento, con hora del servidor, IP y huella que coincide con el contenido aceptado.
- **SC-008**: La huella de cualquier constancia emitida se puede volver a verificar contra el expediente vigente; cualquier alteración del expediente hace que no coincida en el 100 % de los casos.
- **SC-009**: El 95 % de los sustentos subidos termina su comprobación en menos de 2 minutos fuera de los picos, y la carga del último minuto no retrasa la aceptación de los envíos.
- **SC-010**: Las pantallas del asistente y de «Mis postulaciones» se usan por completo con teclado y obtienen 0 errores de nivel A o AA en una revisión automática a 390, 768 y 1024 px.
- **SC-011**: Ningún contenido de expediente pasa por el servidor de la aplicación: el 100 % de los sustentos se sube directo al almacenamiento.

## Assumptions

- La postulación usa la cuenta global del postulante de la 001 (correo verificado, perfil con formación y experiencia reutilizable) y las convocatorias, puestos, requisitos, bonificaciones, formatos de declaración jurada, comité y estado efectivo de la 004; no se cambian sus reglas.
- Los límites por defecto (10 MB por archivo, 50 MB y 40 archivos por expediente, vigencia de 5 minutos para enlaces temporales) son configurables en la instalación; el tope de 50 MB por PDF de la constitución se respeta.
- Las declaraciones de ley y el texto de consentimiento son textos de la plataforma, iguales para todas las municipalidades, redactados por el equipo y por validar con asesoría legal; la municipalidad aparece en el consentimiento como responsable del tratamiento.
- Los formatos de declaración jurada de la convocatoria se aceptan electrónicamente tal como los adjuntó RRHH (su huella identifica lo aceptado); el postulante no los llena ni los vuelve a subir firmados en esta versión.
- La huella del expediente y el sello de la constancia usan el sello de integridad documental existente (SHA-256 + código de verificación), detrás de la interfaz de firma del sistema; no se integra Firma Perú.
- El código QR de la constancia reutiliza `bacon/bacon-qr-code`, ya instalado por Fortify; no se agrega otra librería de QR. El PDF de la constancia se genera con `barryvdh/laravel-dompdf`, dependencia nueva aprobada por el usuario el 2026-11-30, que se justifica en `plan.md` (Principio V).
- La exportación es CSV en UTF-8 legible por Excel; no se genera un archivo .xlsx nativo para no agregar dependencias.
- Solo se conservan los archivos de la versión vigente (y del borrador en curso); los sustentos reemplazados por una corrección se eliminan pasado un plazo, pero sus huellas quedan en la versión que los usó y en la auditoría.
- Las notificaciones por correo (confirmación de envío, recordatorios) quedan para la 007; la confirmación se ve en pantalla y en «Mis postulaciones».
- La medición de carga con k6 del envío en el último minuto se hará en la sesión de carga de la 006; esta feature define la meta (SC-003) y deja el envío listo para medirse.
- El personal ve el DNI completo solo en la lista y el expediente posteriores al cierre, por necesidad de la evaluación; en constancias y auditoría se muestra parcialmente oculto.
