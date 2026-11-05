# Feature Specification: Planes con precio, cambio de plan y landing comercial

**Feature Branch**: `002-planes-precios-landing`

**Created**: 2026-10-31

**Status**: Draft

**Input**: User description: "Feature 002: planes con precio, solicitud de cambio de plan y landing comercial de MuniCAS. Las municipalidades contratan por orden de servicio y pagan por SIAF: no hay pasarela de pagos ni facturación electrónica. Historias: (P1) precios de los planes en soles por periodo mensual, trimestral y anual, administrados solo por el Súper Admin y auditados; (P1) landing comercial pública en «/» según docs/design.md 1.2.0 y el prototipo v2, con planes leídos de la base de datos; (P2) solicitud de demostración desde la landing con anti-spam sin CAPTCHA de terceros; (P2) solicitud de cambio de plan por RRHH, aprobada o rechazada por el Súper Admin; (P3) resumen del Súper Admin con indicadores agregados; (P3) inicio de sesión rediseñado sin cambiar su comportamiento. Se mantienen las reglas de la 001: aislamiento por tenant que falla cerrado, hora de negocio desde la base de datos, auditoría de solo inserción sin datos personales en el detalle, tono y pruebas sobre MySQL."

## Clarifications

### Session 2026-10-31

- Q: ¿Cuánto tiempo se conservan los datos de contacto de una solicitud de demo? → A: 12 meses desde su recepción (plazo configurable); luego una tarea programada diaria los anonimiza automáticamente (nombre, cargo, correo, celular y mensaje) y conserva la municipalidad declarada, las fechas, el estado y la nota de atención. El interesado puede pedir la eliminación antes escribiendo al correo de contacto, y el Súper Admin puede anonimizar una solicitud manualmente, con auditoría (FR-022, FR-022a, FR-022b).
- Q: ¿Cada plan guarda además una descripción corta («para quién es») y una marca de «recomendado», editables por el Súper Admin? → A: Sí: descripción corta obligatoria (máximo 120 caracteres) y marca de recomendado; a lo sumo un plan visible puede estar recomendado; ambos se editan y se auditan (FR-001, FR-001a, FR-006).
- Q: ¿Qué texto de ahorro muestran las tarjetas en trimestral y anual? → A: Se calcula con los precios de la base de datos: trimestral frente a 3 × mensual y anual frente a 12 × mensual; se muestra «N % menos que pagar mes a mes» (N redondeado hacia abajo) solo si el ahorro es mayor que 0 (FR-012a). (texto actualizado después: ver FR-012a)
- Q: ¿Los precios incluyen IGV y se indica? → A: Los precios guardados ya incluyen IGV; la landing, «Mi plan» y el panel muestran «incluye IGV» junto al precio; el impuesto no se calcula ni se guarda por separado (FR-001b).
- Q: ¿Cuál es el tiempo mínimo entre la carga y el envío del formulario de demo? → A: 3 segundos, configurable en la instalación; la hora de carga la pone el servidor en un valor firmado, y si falta o fue alterado el envío se trata como automatizado (FR-019).
- Q: ¿El solicitante de una demo recibe un correo de confirmación? → A: No; solo ve la confirmación en pantalla (FR-017a).

## User Scenarios & Testing _(mandatory)_

### User Story 1 - El Súper Admin define los planes y sus precios (Priority: P1)

El Súper Admin crea y edita los planes de la plataforma: nombre, descripción corta («para quién es»), si es el plan recomendado, límites de uso (los de la feature 001), precio mensual, trimestral y anual en soles, si el plan es visible al público y su orden de aparición. Cada cambio queda auditado con los valores antes y después. La plataforma arranca con tres planes de precios referenciales (Básico, Estándar y Provincial).

**Why this priority**: sin precios no hay landing comercial ni cambio de plan con sentido; es la base de las demás historias.

**Independent Test**: el Súper Admin edita el precio anual del plan Estándar; la lista de planes muestra el nuevo monto, la auditoría registra el valor anterior y el nuevo, y un RRHH que intenta la misma edición recibe «acceso denegado» (403).

**Acceptance Scenarios**:

1. **Given** una instalación nueva, **When** se cargan los datos iniciales, **Then** existen los planes Básico (S/ 290 / 830 / 2,900), Estándar (S/ 590 / 1,680 / 5,900) y Provincial (S/ 1,190 / 3,390 / 11,900) para mensual / trimestral / anual, visibles y en ese orden, con sus descripciones cortas y Estándar como recomendado.
2. **Given** el Súper Admin en la gestión de planes, **When** cambia el precio trimestral de un plan y guarda, **Then** el nuevo precio se muestra con formato de soles (S/ 1,680.00) y la indicación «incluye IGV» y la auditoría guarda quién, cuándo, el plan, y los valores antes y después de cada campo modificado.
3. **Given** el Súper Admin, **When** ingresa un precio negativo, con más de dos decimales, o deja un periodo sin precio, **Then** el sistema rechaza el cambio indicando el campo y el motivo.
4. **Given** un plan asignado a alguna municipalidad, **When** el Súper Admin lo marca como no visible, **Then** desaparece de la landing y de las opciones de cambio de plan, pero las municipalidades que lo tienen lo conservan sin cambios.
5. **Given** un usuario de una municipalidad (RRHH o evaluador) o un postulante, **When** intenta entrar a la gestión de planes o enviar un cambio de precios, **Then** recibe «acceso denegado» (403, rol insuficiente, como en la 001) y nada cambia.

---

### User Story 2 - Landing comercial pública para municipalidades (Priority: P1)

Un jefe de RRHH o un funcionario de logística de una municipalidad entra a la portada de MuniCAS y entiende qué hace el producto, qué normas cumple, cómo funciona, cuánto cuesta en cada periodo y cómo pedir una demostración. Si ya tiene sesión, ve «Ir a mi panel» en lugar de «Iniciar sesión».

**Why this priority**: es la cara comercial del producto y el punto de entrada de las municipalidades; reemplaza la portada genérica actual.

**Independent Test**: abrir «/» sin sesión en un celular de 390 px; recorrer con teclado la barra, el selector de periodo y las preguntas frecuentes; cambiar a «Anual» y ver los precios anuales que hay en la base de datos.

**Acceptance Scenarios**:

1. **Given** un visitante sin sesión, **When** abre «/», **Then** ve, en este orden: barra flotante (logo, Producto, Cómo funciona, Planes, Preguntas, «Iniciar sesión», «Solicitar demo»), titular con palabras de acento, franja de normas y garantías (D. Leg. 1057, Ley 29733, WCAG 2.1 AA, doble factor, auditoría, datos aislados por municipalidad) sin logos de clientes, sección de producto con vistas de la aplicación marcadas como datos de ejemplo, «Cómo funciona», planes, preguntas frecuentes, llamada final y pie.
2. **Given** planes visibles en la base de datos, **When** el visitante elige mensual, trimestral o anual en el selector, **Then** cada tarjeta muestra el precio de ese periodo, su descripción corta y sus límites (usuarios, convocatorias activas, almacenamiento), en el orden definido por el Súper Admin, con el plan recomendado destacado (si lo hay) y, en trimestral y anual, el ahorro calculado frente a pagar mes a mes (con los datos iniciales, anual: «Ahorras 16 % frente al pago mensual»; trimestral del Básico: «Ahorras 4 % frente al pago mensual»), sin recargar la página.
3. **Given** la configuración de «precios referenciales» activa, **When** se muestran los planes, **Then** la sección indica claramente que los precios son referenciales; **and when** la configuración se desactiva, **then** la marca desaparece.
4. **Given** un usuario con sesión (de cualquier tipo), **When** abre «/», **Then** la barra muestra «Ir a mi panel», que lo lleva a su inicio, en lugar de «Iniciar sesión».
5. **Given** un usuario que navega solo con teclado o con lector de pantalla, **When** recorre la página, **Then** todo control es alcanzable en orden lógico, el foco es visible, el selector de periodo anuncia la opción elegida, las preguntas frecuentes se abren y cierran con teclado anunciando su estado, y las vistas de ejemplo no interrumpen la lectura.
6. **Given** pantallas de 390, 768 y 1024 px, **When** se carga la página, **Then** no hay desplazamiento horizontal, la navegación sigue siendo accesible (menú compacto en móvil) y los botones tienen al menos 44 px de alto.
7. **Given** que no hay ningún plan visible, **When** se abre la página, **Then** la sección de planes muestra un mensaje que invita a solicitar una demo en lugar de tarjetas vacías.

---

### User Story 3 - Solicitud de demostración desde la landing (Priority: P2)

Un funcionario municipal completa un formulario corto en la landing (nombre, cargo, municipalidad, correo, celular opcional y mensaje), acepta la política de privacidad y envía. El Súper Admin ve las solicitudes en su panel y las marca como atendidas o las descarta como spam.

**Why this priority**: convierte la visita en un contacto comercial, pero la landing ya aporta valor sin él.

**Independent Test**: enviar el formulario con datos válidos y ver la confirmación; entrar como Súper Admin, encontrar la solicitud como pendiente y marcarla como atendida; comprobar que la auditoría no contiene el nombre, el correo ni el celular.

**Acceptance Scenarios**:

1. **Given** un visitante en la landing, **When** completa los campos obligatorios, acepta la política de privacidad y envía, **Then** ve un mensaje de confirmación en tuteo («Recibimos tu solicitud; te escribiremos al correo que indicaste») y la solicitud queda pendiente.
2. **Given** el formulario, **When** falta un campo obligatorio, el correo es inválido, el celular no tiene 9 dígitos empezando con 9, o no se aceptó la política, **Then** el error se muestra junto al campo, en español claro, y se anuncia a lectores de pantalla.
3. **Given** un mismo origen que envía muchas solicitudes, **When** supera el límite de intentos, **Then** el sistema rechaza los envíos siguientes e informa cuánto debe esperar.
4. **Given** un envío automatizado que llena el campo trampa invisible que se envía antes de 3 segundos tras cargar el formulario, o cuya marca de hora de carga falta o fue alterada, **When** llega al servidor, **Then** no se guarda, y el remitente ve la misma confirmación que un envío válido.
5. **Given** el Súper Admin, **When** abre «Solicitudes de demo», **Then** ve las solicitudes con fecha en hora de Lima, filtrables por estado (pendiente, atendida, descartada), y puede marcar una pendiente como atendida con una nota opcional o descartarla como spam (se anonimiza en la misma operación); la acción queda auditada con el identificador de la solicitud y sin datos personales en el detalle.
6. **Given** un usuario que no es Súper Admin, **When** intenta ver, atender, descartar o anonimizar solicitudes de demo, **Then** recibe «acceso denegado» (403, rol insuficiente) y nada cambia.
7. **Given** una solicitud recibida hace más de 12 meses (plazo configurado), **When** corre la tarea diaria de conservación, **Then** se vacían nombre, cargo, correo, celular y mensaje, y se conservan la municipalidad declarada, las fechas, el estado y la nota de atención; la lista del Súper Admin la muestra como anonimizada.
8. **Given** un interesado que pide por correo eliminar sus datos antes del plazo, **When** el Súper Admin anonimiza su solicitud desde el panel y confirma, **Then** se vacían los mismos datos de inmediato, la acción no se puede deshacer y queda auditada sin datos personales en el detalle.

---

### User Story 4 - RRHH solicita un cambio de plan (Priority: P2)

El administrador RRHH de una municipalidad activa ve su plan actual, el periodo contratado y su uso frente a los límites, y solicita otro plan y periodo con un comentario. El Súper Admin aprueba (el nuevo plan y periodo se aplican al instante) o rechaza con observación. RRHH recibe un correo en ambos casos.

**Why this priority**: ordena un trámite que hoy no existe en el sistema, pero se puede hacer por fuera mientras tanto.

**Independent Test**: un RRHH solicita pasar de Básico mensual a Estándar anual; el Súper Admin aprueba; el límite de usuarios de esa municipalidad cambia en la siguiente alta, RRHH recibe el correo y la auditoría registra la solicitud y la aprobación.

**Acceptance Scenarios**:

1. **Given** un RRHH de una municipalidad activa, **When** abre «Mi plan», **Then** ve el nombre del plan, el periodo contratado, el precio pactado de ese periodo y el uso actual frente a cada límite (usuarios, convocatorias activas, almacenamiento).
2. **Given** ese RRHH sin solicitudes pendientes, **When** elige un plan visible y un periodo distintos de la combinación actual y escribe un comentario, **Then** la solicitud queda pendiente y la pantalla lo muestra con la fecha de envío.
3. **Given** una solicitud pendiente de esa municipalidad, **When** cualquier RRHH de la misma municipalidad intenta enviar otra, incluso al mismo tiempo, **Then** solo una queda registrada y la otra se rechaza con el mensaje «Ya hay una solicitud de cambio de plan pendiente».
4. **Given** una solicitud pendiente, **When** el RRHH que la envió u otro RRHH de su municipalidad la retira, **Then** queda como retirada y se puede enviar una nueva.
5. **Given** una solicitud pendiente, **When** el Súper Admin la aprueba, **Then** la municipalidad pasa al plan y periodo solicitados con el precio vigente de ese periodo, los nuevos límites rigen desde la siguiente operación, cada RRHH activo de la municipalidad recibe un correo de aprobación y la auditoría registra plan y periodo antes y después.
6. **Given** una solicitud pendiente, **When** el Súper Admin la rechaza, **Then** debe escribir una observación, la municipalidad conserva su plan, los RRHH activos reciben un correo con la observación y la acción queda auditada.
7. **Given** una solicitud que baja a un plan con límites menores que el uso actual, **When** se aprueba, **Then** no se cierra ni elimina nada y solo se impiden nuevas altas hasta quedar bajo el límite (FR-005 de la 001); antes de aprobar, el Súper Admin ve un aviso de qué límites quedarían superados.
8. **Given** una municipalidad suspendida o de baja, **When** su RRHH intenta solicitar un cambio, **Then** el sistema lo rechaza; una solicitud pendiente de una municipalidad que se suspende o da de baja MUST NOT poder aprobarse.
9. **Given** un RRHH de otra municipalidad, **When** intenta ver o retirar la solicitud de una municipalidad ajena, **Then** recibe la respuesta de recurso inexistente (404); **and given** un evaluador, **when** intenta abrir «Mi plan» o enviar o retirar una solicitud, **then** recibe «acceso denegado» (403, rol insuficiente).

---

### User Story 5 - Resumen del Súper Admin (Priority: P3)

El Súper Admin entra a su panel y ve la plataforma de un vistazo: municipalidades activas, postulaciones del mes, solicitudes pendientes por tipo, ingreso anual estimado, distribución de municipalidades por plan y una tabla de municipalidades.

**Why this priority**: mejora la supervisión, pero las mismas cifras se pueden consultar en pantallas existentes.

**Independent Test**: con datos de prueba (municipalidades en distintos planes, periodos y estados, y solicitudes pendientes de cada tipo), el resumen muestra los totales que se calculan a mano; ningún nombre ni DNI de postulante aparece en la página.

**Acceptance Scenarios**:

1. **Given** el Súper Admin, **When** abre su inicio, **Then** ve: municipalidades activas, postulaciones del mes calendario en hora de Lima (0 mientras no exista la postulación), solicitudes pendientes desglosadas en correcciones de identidad, eliminaciones de cuenta, cambios de plan y demos, ingreso anual estimado, distribución por plan y tabla de municipalidades (razón social, tipo, plan, periodo, estado, usuarios y convocatorias activas).
2. **Given** municipalidades activas con distintos planes y periodos, **When** se calcula el ingreso anual estimado, **Then** es la suma, por municipalidad activa, del precio pactado anualizado (mensual × 12, trimestral × 4, anual × 1), mostrado en soles; las suspendidas y de baja no suman.
3. **Given** cada indicador de solicitudes pendientes, **When** el Súper Admin lo activa, **Then** llega a la lista correspondiente filtrada por pendientes.
4. **Given** la página, **When** se revisa su contenido, **Then** solo contiene agregados y datos de entidades; no muestra datos de postulantes.
5. **Given** un usuario de una municipalidad o un postulante, **When** abre su inicio, **Then** sigue viendo su propio inicio, no el resumen de plataforma.

---

### User Story 6 - Inicio de sesión rediseñado (Priority: P3)

La pantalla de inicio de sesión adopta el diseño en dos columnas del prototipo v2 (panel de marca con beneficios y formulario), sin cambiar su comportamiento ni sus mensajes.

**Why this priority**: es visual; el inicio de sesión ya funciona.

**Independent Test**: las pruebas existentes de inicio de sesión, doble factor, llave de acceso, limitación de intentos y mensajes neutros siguen pasando sin cambios; la pantalla se ve según el prototipo a 390, 768 y 1024 px.

**Acceptance Scenarios**:

1. **Given** un visitante, **When** abre el inicio de sesión en escritorio, **Then** ve el panel de marca a un lado y el formulario con los textos actuales de la 001 en trato neutro (correo, contraseña, «Olvidé mi contraseña», «Recordarme», iniciar sesión, llave de acceso, enlace para crear cuenta de postulante y aviso de que el personal entra por invitación).
2. **Given** un celular de 390 px, **When** abre la pantalla, **Then** el formulario aparece primero y el panel de marca se reduce o se oculta sin perder la información esencial.
3. **Given** credenciales incorrectas o demasiados intentos, **When** se envía el formulario, **Then** los mensajes son exactamente los mismos de la feature 001.

---

### Edge Cases

- El Súper Admin edita el precio de un plan que tienen municipalidades contratadas: el precio pactado de esas municipalidades no cambia; el nuevo precio se aplica a futuras asignaciones y aprobaciones.
- El Súper Admin oculta o edita un plan mientras hay una solicitud pendiente hacia él: la solicitud sigue pudiendo aprobarse con el precio vigente al momento de aprobar; el Súper Admin ve el precio que se aplicará antes de confirmar.
- Dos Súper Admin editan el mismo plan a la vez: el segundo en guardar recibe un aviso de que el plan cambió y debe recargar; no se pierde el cambio del primero sin aviso.
- Dos Súper Admin resuelven la misma solicitud a la vez: solo una resolución tiene efecto; la otra recibe «la solicitud ya fue resuelta».
- Nombre de plan repetido: se rechaza indicando que ya existe.
- El Súper Admin marca como recomendado un plan cuando otro ya lo está: la marca pasa al nuevo y se quita del anterior en la misma operación, con auditoría de ambos cambios. Si oculta el plan recomendado, pierde la marca y la landing no destaca ninguno.
- Un plan asignado a alguna municipalidad o referido por una solicitud no se puede eliminar, solo ocultar.
- RRHH pide la misma combinación de plan y periodo que ya tiene: se rechaza.
- La municipalidad se suspende con una solicitud pendiente: la solicitud queda pendiente pero no se puede aprobar; el Súper Admin puede rechazarla; RRHH la ve en modo lectura.
- Falla el envío del correo de resolución: la resolución no se revierte; el envío se reintenta en segundo plano.
- Una solicitud de demo con el mismo correo que una anterior pendiente: se registra igual (puede ser otra persona de la misma oficina); el Súper Admin ve ambas.
- Un texto con HTML o enlaces en el mensaje de demo o en el comentario: se muestra como texto plano.
- Una solicitud de demo pendiente cumple el plazo de conservación: se anonimiza igual y conserva su estado pendiente; el Súper Admin puede marcarla como atendida después.
- La tarea diaria de conservación no corre uno o varios días: en la siguiente ejecución anonimiza todas las solicitudes vencidas; ejecutarla dos veces no cambia el resultado.
- El Súper Admin intenta anonimizar una solicitud ya anonimizada: no ocurre nada nuevo y se le informa que ya estaba anonimizada.
- El usuario autenticado es un postulante: «Ir a mi panel» lo lleva a su perfil, como el resto del sistema.

## Requirements _(mandatory)_

### Functional Requirements

**Planes y precios**

- **FR-001**: Cada plan MUST tener nombre único, una descripción corta obligatoria («para quién es», máximo 120 caracteres), una marca de recomendado, los límites de la feature 001 (usuarios, convocatorias activas, almacenamiento), precio mensual, trimestral y anual en soles, una marca de visible al público y un orden de aparición. Los precios MUST guardarse como enteros en céntimos y mostrarse en soles con dos decimales, coma para miles y punto decimal, como el SIAF (S/ 2,900.00); en la landing se omite «.00» cuando los céntimos son 0 (S/ 2,900).
- **FR-001a**: A lo sumo un plan MUST estar marcado como recomendado, y solo si es visible. Marcar otro plan MUST quitar la marca al anterior en la misma operación; ocultar el plan recomendado MUST quitarle la marca.
- **FR-001b**: Los precios guardados (de lista y pactados) MUST ser montos finales que incluyen IGV. Todo lugar donde se muestre un precio (landing, «Mi plan», gestión de planes, aprobación de cambio de plan, resumen) MUST indicar «incluye IGV» junto al precio. La auditoría de plataforma, registro histórico de antes y después, queda fuera de esta regla y lleva en su lugar una nota única «Los montos en soles incluyen IGV». El impuesto MUST NOT calcularse ni guardarse por separado.
- **FR-002**: Solo el Súper Admin MUST poder crear y editar planes, sus límites, precios, visibilidad y orden; cualquier otro usuario MUST recibir «acceso denegado» (403, rol insuficiente, como en el contrato de la 001), sin cambios en los datos. El 404 queda reservado para el acceso cruzado entre municipalidades y los recursos ajenos.
- **FR-003**: Los tres precios de un plan MUST ser obligatorios, mayores que cero y con a lo sumo dos decimales al ingresarse; el sistema MUST rechazar valores inválidos indicando el campo y el motivo.
- **FR-004**: Un plan asignado a una municipalidad o referido por una solicitud MUST NOT poder eliminarse; solo puede ocultarse. Ocultar un plan MUST NOT cambiar el plan de ninguna municipalidad.
- **FR-005**: Cada creación o edición de plan MUST auditarse con quién, cuándo, el plan y los valores antes y después de cada campo modificado; la auditoría es de plataforma (municipalidad vacía), de solo inserción, como en FR-018 de la 001.
- **FR-006**: La carga inicial MUST crear los planes Básico (S/ 290 / 830 / 2,900), Estándar (S/ 590 / 1,680 / 5,900) y Provincial (S/ 1,190 / 3,390 / 11,900), en ese orden y visibles, con las descripciones cortas del prototipo v2 («Distritales con pocas convocatorias al año.», «Distritales con varias áreas que convocan.», «Provinciales y distritales grandes.»), Estándar como recomendado y conservando los límites ya definidos en la 001.
- **FR-007**: Una configuración de la instalación MUST indicar si los precios son referenciales; mientras esté activa, todo lugar público donde se muestren precios MUST marcarlos como «referenciales».
- **FR-008**: Una edición concurrente del mismo plan MUST detectarse: el segundo en guardar MUST recibir un aviso y no sobrescribir en silencio el cambio del primero.

**Plan contratado de la municipalidad**

- **FR-009**: Cada municipalidad MUST tener, además de su plan, un periodo contratado (mensual, trimestral o anual) y el precio pactado de ese periodo, fijado al asignar o cambiar el plan. Cambiar después el precio de lista MUST NOT modificar el precio pactado de las municipalidades existentes.
- **FR-010**: Al registrar una municipalidad (flujo de la 001), el Súper Admin MUST elegir también el periodo; el precio pactado se toma del precio vigente del plan para ese periodo.

**Landing comercial**

- **FR-011**: La ruta «/» MUST mostrar la landing comercial según `docs/design.md` 1.4.0 (sección «Landing comercial») y el prototipo `docs/design/prototipo/v2/landing.html`, con las secciones de la historia 2 en ese orden, y reemplazar la portada actual.
- **FR-012**: La sección de planes MUST leer de la base de datos solo los planes visibles, en su orden, con un selector mensual / trimestral / anual (por defecto: anual) que cambia los precios mostrados sin recargar la página; cada tarjeta MUST mostrar los límites de uso del plan.
- **FR-012a**: En los periodos trimestral y anual, cada tarjeta MUST mostrar el ahorro calculado a partir de los precios guardados: `N = piso((1 − precio del periodo ÷ (mensual × meses del periodo)) × 100)`, con 3 meses en trimestral y 12 en anual, como «Ahorras N % frente al pago mensual», y MUST omitirlo si N ≤ 0. En mensual no se muestra ahorro. No se guardan textos de ahorro fijos.
- **FR-013**: La landing MUST NOT mostrar logos de clientes, testimonios ni cifras no verificables; las vistas del producto MUST marcarse como datos de ejemplo.
- **FR-014**: Para un usuario autenticado, la acción «Iniciar sesión» MUST reemplazarse por «Ir a mi panel», que lleva al inicio que le corresponde según su tipo de cuenta.
- **FR-015**: La landing MUST funcionar sin desplazamiento horizontal a 390, 768 y 1024 px, ser operable por teclado con foco visible, cumplir WCAG 2.1 AA (contraste, nombres accesibles, estado anunciado del selector y de las preguntas frecuentes) y usar tuteo.
- **FR-016**: La landing MUST ser liviana para conexiones lentas: sin imágenes de fotografía ni video y con las vistas del producto dibujadas con componentes de la interfaz.

**Solicitud de demostración**

- **FR-017**: El formulario público de demo MUST pedir nombre, cargo, municipalidad (texto libre), correo, celular (opcional; 9 dígitos que empieza con 9) y mensaje, con longitudes máximas razonables, y MUST exigir la aceptación de la política de privacidad; se guardan la fecha (UTC) y la versión de la política aceptada, como en FR-010f de la 001.
- **FR-017a**: El envío de una solicitud de demo MUST NOT generar correos al solicitante; la única confirmación es el mensaje en pantalla.
- **FR-018**: El envío MUST limitarse a 3 solicitudes por hora por IP y por correo, informando cuánto esperar al superar el límite.
- **FR-019**: El formulario MUST incluir protección anti-spam sin servicios de terceros: un campo trampa invisible para personas (y oculto a lectores de pantalla) y un tiempo mínimo de 3 segundos (configurable en la instalación) entre la carga y el envío. La hora de carga MUST fijarla el servidor en un valor firmado incluido en el formulario; un valor ausente, alterado o con menos del tiempo mínimo cuenta como envío automatizado. Un envío detectado como automatizado MUST descartarse sin guardarse y responder igual que uno válido.
- **FR-020**: El Súper Admin MUST poder listar las solicitudes de demo (filtro por estado, fecha en hora de Lima) y marcarlas como atendidas con una nota opcional; solo el Súper Admin MUST tener acceso (los demás roles reciben 403).
- **FR-020a**: El Súper Admin MUST poder descartar como spam una solicitud de demo pendiente: pasa al estado «descartada» y sus datos de contacto se anonimizan en la misma operación (como en FR-022a). Solo una solicitud pendiente puede atenderse o descartarse, también ante acciones simultáneas.
- **FR-021**: La recepción, la atención y el descarte de una solicitud de demo MUST auditarse con el identificador de la solicitud y sin nombre, correo, celular ni mensaje en el detalle.
- **FR-022**: Los datos de contacto de una solicitud de demo (nombre, cargo, correo, celular y mensaje) MUST conservarse 12 meses desde su recepción; el plazo MUST quedar en la configuración de la instalación. Vencido el plazo, una tarea programada diaria MUST anonimizarlos automáticamente vaciando esos campos y conservando la municipalidad declarada, las fechas, el estado y la nota de atención. El vencimiento MUST calcularse con la hora de negocio de la base de datos, y la tarea MUST ser repetible sin efectos adicionales y recuperar los días en que no corrió.
- **FR-022a**: El Súper Admin MUST poder anonimizar manualmente una solicitud de demo antes del plazo (por ejemplo, cuando el interesado pide la eliminación escribiendo al correo de contacto), con confirmación previa; la anonimización MUST ser irreversible.
- **FR-022b**: La anonimización manual y cada ejecución de la tarea programada MUST auditarse con los identificadores de las solicitudes afectadas (o su cantidad, en la tarea) y sin datos personales en el detalle. La landing y la política de privacidad MUST informar el plazo de conservación y el correo de contacto para pedir la eliminación.

**Cambio de plan**

- **FR-023**: Un RRHH de una municipalidad MUST poder ver en «Mi plan» el plan, el periodo contratado, el precio pactado y el uso actual frente a cada límite. Los evaluadores MUST NOT acceder a esta pantalla (403, rol insuficiente).
- **FR-024**: Un RRHH de una municipalidad activa MUST poder solicitar un plan visible y un periodo, distintos de la combinación actual, con un comentario obligatorio (máximo 1 000 caracteres).
- **FR-025**: Cada municipalidad MUST tener como máximo una solicitud de cambio de plan pendiente, garantizado también ante envíos simultáneos; un RRHH de la municipalidad MUST poder retirar la pendiente.
- **FR-026**: Las municipalidades suspendidas o de baja MUST NOT poder enviar solicitudes, y sus solicitudes pendientes MUST NOT poder aprobarse (sí rechazarse).
- **FR-027**: El Súper Admin MUST poder listar las solicitudes (filtro por estado: pendiente, aprobada, rechazada, retirada) y aprobar o rechazar una pendiente; el rechazo MUST exigir una observación. Una solicitud resuelta MUST NOT poder resolverse de nuevo, también ante resoluciones simultáneas.
- **FR-028**: Al aprobar, la municipalidad MUST pasar en la misma operación al plan y periodo solicitados con el precio vigente de ese periodo, y los nuevos límites MUST regir desde la siguiente operación que los consulte. Antes de confirmar, el Súper Admin MUST ver el precio que se aplicará y los límites que quedarían superados por el uso actual.
- **FR-029**: Bajar a un plan con límites menores que el uso actual MUST permitirse y solo impedir nuevas altas, según FR-005 de la 001.
- **FR-030**: Al aprobarse o rechazarse una solicitud, cada RRHH activo de la municipalidad MUST recibir un correo con el resultado (y la observación si se rechazó); el correo MUST enviarse en segundo plano después de confirmar la operación, y una falla de envío MUST NOT revertir la resolución.
- **FR-031**: El envío, la retirada, la aprobación y el rechazo MUST auditarse con la municipalidad afectada, plan y periodo antes y después (en la aprobación) y sin el texto del comentario ni de la observación en el detalle.
- **FR-032**: Las solicitudes de cambio de plan pertenecen a la municipalidad: todo acceso desde otra municipalidad MUST responder como recurso inexistente (FR-015 de la 001), incluidos trabajos en cola y correos (FR-015a de la 001).

**Resumen del Súper Admin**

- **FR-033**: El inicio del Súper Admin MUST mostrar, según `docs/design/prototipo/v2/admin-resumen.html`: municipalidades activas; postulaciones del mes calendario en hora de Lima (0 mientras no exista la postulación); solicitudes pendientes por tipo (correcciones de identidad, eliminaciones de cuenta, cambios de plan, demos), cada una con enlace a su lista; ingreso anual estimado; distribución de municipalidades activas por plan; y tabla de municipalidades con datos de la entidad y conteos agregados.
- **FR-034**: El ingreso anual estimado MUST ser la suma, sobre municipalidades activas, del precio pactado anualizado (mensual × 12, trimestral × 4, anual × 1), y MUST rotularse como estimado.
- **FR-035**: El resumen MUST contener solo agregados y datos de entidades, sin datos de postulantes (FR-016 de la 001), y MUST ser accesible solo para el Súper Admin (los demás roles reciben 403).
- **FR-036**: Los límites de tiempo del mes («del mes») MUST calcularse con la hora de negocio de la base de datos (la misma fuente única de la 001), convertida a hora de Lima.

**Inicio de sesión**

- **FR-037**: La pantalla de inicio de sesión MUST adoptar el diseño de `docs/design/prototipo/v2/login-v3.html` (reemplaza a `login-v2.html`, R-35) sin cambiar campos, validaciones, limitación de intentos, flujo de doble factor y llave de acceso, ni los mensajes neutros de la feature 001.

**Transversales**

- **FR-038**: Los textos públicos de la landing y de la demo MUST usar tuteo; los del panel y los del inicio de sesión, trato neutro (el inicio de sesión conserva sus textos de la 001, FR-037); todos en español claro. Las fechas MUST guardarse en UTC y mostrarse en hora de Lima. Las pantallas nuevas del panel MUST seguir `docs/design.md` y WCAG 2.1 AA.
- **FR-039**: Esta feature MUST NOT incluir pasarela de pagos, cobros, facturación electrónica ni integración con SIAF.

### Key Entities _(include if feature involves data)_

- **Plan** (amplía la 001): nombre, descripción corta, recomendado (a lo sumo uno), límites, precio mensual, trimestral y anual en céntimos, visible al público, orden.
- **Plan contratado de la municipalidad** (amplía Municipalidad): plan, periodo contratado (mensual, trimestral, anual) y precio pactado en céntimos, fijados al asignar o aprobar un cambio.
- **Solicitud de cambio de plan**: pertenece a una municipalidad; RRHH que la envía, plan y periodo actuales y solicitados, comentario, estado (pendiente, aprobada, rechazada, retirada), Súper Admin que la resuelve, observación, fechas de envío y resolución.
- **Solicitud de demo**: dato de plataforma (sin municipalidad); nombre, cargo, municipalidad declarada, correo, celular opcional, mensaje, fecha y versión de la política aceptada, estado (pendiente, atendida, descartada), quién la atendió o descartó, nota, fechas y fecha de anonimización (vacía mientras conserva los datos de contacto).
- **Configuración de precios referenciales**: indicador de la instalación que activa la marca «referenciales» en lo público.
- **Registro de auditoría** (de la 001): se reutiliza para planes, demos y cambios de plan.

## Success Criteria _(mandatory)_

### Measurable Outcomes

- **SC-001**: Un visitante identifica el precio anual de cada plan y la forma de contratación en menos de 1 minuto desde que abre la portada.
- **SC-002**: La landing se usa por completo con teclado y obtiene 0 errores de nivel A o AA en una revisión automática de accesibilidad a 390, 768 y 1024 px.
- **SC-003**: La landing muestra contenido útil en menos de 3 segundos en una conexión móvil lenta (3G) y pesa menos de 500 KB en su primera carga, sin contar tipografías.
- **SC-004**: Un precio cambiado por el Súper Admin se ve en la landing en la siguiente carga de la página, sin intervención técnica.
- **SC-005**: El 100 % de los envíos automatizados que llenan el campo trampa o se envían antes del tiempo mínimo (3 s) se descartan, sin rechazar a personas que completan el formulario normalmente.
- **SC-006**: Un RRHH envía una solicitud de cambio de plan en menos de 2 minutos, y tras la aprobación los nuevos límites rigen en la siguiente operación en el 100 % de los casos.
- **SC-007**: El 100 % de los intentos de acceso cruzado a solicitudes de cambio de plan obtiene la respuesta de recurso inexistente.
- **SC-008**: Los indicadores del resumen coinciden en el 100 % de los casos de prueba con los valores calculados a mano, y ningún registro de auditoría de esta feature contiene nombre, correo, celular ni texto libre de comentarios.
- **SC-009**: Todas las pruebas existentes de inicio de sesión de la feature 001 pasan sin cambios después del rediseño. La única prueba de `tests/Feature/Auth/*` que se modifica es `TextosEnEspanolTest`, que no verifica el comportamiento del inicio de sesión: se amplía a las pantallas nuevas y actualiza el nombre del middleware renombrado.

## Assumptions

- Los clientes son municipalidades que contratan por orden de servicio; el monto anual de cualquier plan, con IGV incluido, está por debajo de 8 UIT (contratación menor), lo que la landing menciona en sus preguntas frecuentes. Esa afirmación debe validarse con la UIT vigente antes de publicar.
- La configuración de «precios referenciales» se define en la configuración de la instalación, no desde el panel, y está activa por defecto.
- Las municipalidades existentes antes de esta feature quedan con periodo anual y precio pactado igual al precio anual vigente de su plan.
- El precio pactado de una municipalidad se fija al asignar o aprobar; editar precios de lista no lo cambia. El Súper Admin puede seguir cambiando el plan de una municipalidad directamente como en la 001; ese cambio también fija periodo y precio pactado y se audita.
- RRHH solo puede solicitar planes visibles; los planes ocultos siguen asignables por el Súper Admin.
- No se envía correo al Súper Admin por cada demo o cambio de plan, ni al solicitante de una demo (FR-017a); los ve como pendientes en su panel y en el resumen.
- El enlace «Ver convocatorias abiertas» de la landing se muestra solo cuando exista el portal de convocatorias (`/convocatorias`); mientras tanto se omite.
- La política de privacidad de la 001 se amplía para cubrir los datos de contacto de la solicitud de demo; su versión se registra al aceptar.
- Las vistas del producto en la landing usan datos de ejemplo fijos, no datos reales de municipalidades.
- La moneda es solo soles (PEN); los precios incluyen IGV (FR-001b) y no hay desglose de impuestos, descuentos, cupones ni prorrateos: el periodo y su precio son informativos para la orden de servicio.
- Las pruebas se ejecutan con Pest sobre MySQL, como en la 001.
