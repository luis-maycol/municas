# Feature Specification: Core multitenant y acceso

**Feature Branch**: `001-core-multitenant-acceso`

**Created**: 2026-10-18

**Status**: Draft

**Input**: User description: "Necesito la base multitenant de MuniCAS. Un Súper Admin registra municipalidades (razón social, RUC, ubigeo, tipo provincial o distrital, logo y un identificador corto para su dirección) y puede suspenderlas o darlas de baja sin perder su historial. Cada municipalidad tiene un plan con límites de convocatorias activas, usuarios y almacenamiento. Al registrarla se crea su primer administrador (RRHH), que recibe una invitación de un solo uso. RRHH crea y desactiva usuarios de su municipalidad y asigna evaluadores. Los ciudadanos se registran una sola vez en toda la plataforma con DNI único, nombres, fecha de nacimiento, correo y celular, y deben verificar su correo antes de postular; su formación y experiencia quedan guardadas para reutilizarlas. El personal municipal y el Súper Admin usan doble factor. Regla clave: ningún usuario de una municipalidad puede ver ni modificar nada de otra; si lo intenta, el sistema responde como si el recurso no existiera. El Súper Admin ve métricas de uso por municipalidad, pero no el contenido de los expedientes."

## Clarifications

### Session 2026-10-18

- Q: ¿Cómo debe identificarse la dirección web de cada municipalidad con su identificador corto? → A: Como ruta (`municas.pe/lima`); el identificador es único, en minúsculas y sin palabras reservadas (admin, api, login, convocatorias); la municipalidad se reconoce en un único punto para poder añadir subdominios más adelante.
- Q: Si una municipalidad está suspendida, ¿qué pasa con sus convocatorias publicadas y postulaciones en curso? → A: Siguen visibles con aviso pero no aceptan postulaciones nuevas; el cronograma no se modifica y, al reactivar, si el cierre ya pasó, RRHH registra una prórroga con motivo y documento; el personal entra solo en modo lectura a sus propios datos.
- Q: Si el personal pierde su dispositivo de doble factor y sus códigos de recuperación, ¿quién le restablece el factor? → A: RRHH al personal de su municipalidad y el Súper Admin a los RRHH; nadie se restablece a sí mismo; el restablecimiento invalida sesiones y códigos anteriores, obliga a configurar un nuevo factor en el siguiente inicio de sesión, avisa por correo y queda auditado.
- Q: ¿Qué datos de la cuenta del ciudadano puede cambiar después de registrarse? → A: Solo correo y celular; DNI, nombres y fecha de nacimiento se corrigen por solicitud revisada por el Súper Admin con auditoría. El correo nuevo no reemplaza al actual hasta verificarse y el anterior recibe aviso; no se corrigen datos de identidad con una postulación enviada en convocatoria abierta; cada postulación enviada conserva una copia de la identidad al enviarse.
- Q: ¿Puede una misma persona tener cuenta de personal y de postulante con el mismo correo, y trabajar en varias municipalidades? → A: No; cuentas separadas por tipo, el personal pertenece a una sola municipalidad y no comparte correo con una cuenta de postulante.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - El Súper Admin da de alta una municipalidad con su primer administrador (Priority: P1)

El Súper Admin registra una municipalidad con razón social, RUC, ubigeo, tipo (provincial o distrital), logo e identificador corto para su dirección. Al guardarla se le asigna un plan y se crea la cuenta del primer administrador de RRHH, que recibe una invitación de un solo uso para activar su cuenta.

**Why this priority**: Sin municipalidades no existe ningún tenant; es la puerta de entrada de todo el producto y desbloquea las demás historias.

**Independent Test**: Se prueba registrando una municipalidad de ejemplo y comprobando que existe, que tiene plan y que el administrador invitado puede activar su cuenta una única vez.

**Acceptance Scenarios**:

1. **Given** un Súper Admin autenticado con doble factor, **When** registra una municipalidad con datos válidos, **Then** la municipalidad queda activa con su plan y se envía una invitación de un solo uso al correo del primer administrador de RRHH.
2. **Given** una invitación ya utilizada o vencida, **When** alguien intenta usarla de nuevo, **Then** el sistema la rechaza con un mensaje claro y no crea ni modifica ninguna cuenta.
3. **Given** un RUC o un identificador corto ya registrado, **When** el Súper Admin intenta registrar otra municipalidad con ese valor, **Then** el sistema indica cuál dato está repetido y no crea la municipalidad.

---

### User Story 2 - Aislamiento total entre municipalidades (Priority: P1)

Ningún usuario de una municipalidad puede ver ni modificar información de otra. Si intenta acceder a un recurso ajeno (por enlace directo o manipulando identificadores), el sistema responde como si ese recurso no existiera.

**Why this priority**: Es la regla clave del producto y de la constitución; una fuga entre municipalidades invalida el SaaS.

**Independent Test**: Con dos municipalidades con datos, un usuario de la primera intenta consultar, editar y eliminar recursos de la segunda y siempre recibe la respuesta de «no encontrado».

**Acceptance Scenarios**:

1. **Given** un usuario de la municipalidad A, **When** solicita un recurso de la municipalidad B, **Then** recibe la misma respuesta que para un recurso inexistente.
2. **Given** un usuario de la municipalidad A, **When** intenta modificar o desactivar a un usuario de la municipalidad B, **Then** la operación se rechaza como «no encontrado» y nada cambia.
3. **Given** los listados de usuarios de una municipalidad, **When** RRHH los consulta, **Then** solo aparecen usuarios de su propia municipalidad.

---

### User Story 3 - RRHH administra los usuarios de su municipalidad (Priority: P2)

RRHH crea usuarios de su municipalidad por invitación, los desactiva y asigna a quienes actuarán como evaluadores.

**Why this priority**: Permite que cada municipalidad arme su equipo sin depender del Súper Admin; es necesario antes de convocatorias y evaluación.

**Independent Test**: RRHH invita a un usuario, este activa su cuenta, RRHH lo marca como evaluador y luego lo desactiva; el usuario desactivado ya no puede ingresar.

**Acceptance Scenarios**:

1. **Given** RRHH autenticado con doble factor, **When** crea un usuario con su rol, **Then** el usuario recibe una invitación de un solo uso y, al activarla, queda asociado solo a esa municipalidad.
2. **Given** un usuario activo, **When** RRHH lo desactiva, **Then** pierde el acceso de inmediato y su historial se conserva.
3. **Given** una municipalidad que alcanzó el límite de usuarios de su plan, **When** RRHH intenta crear otro, **Then** el sistema lo impide e informa el límite alcanzado.

---

### User Story 4 - El ciudadano crea su cuenta única y verifica su correo (Priority: P2)

Un ciudadano se registra una sola vez en toda la plataforma con DNI, nombres, fecha de nacimiento, correo y celular. Debe verificar su correo antes de poder postular. Su formación y experiencia quedan guardadas para reutilizarlas en futuras postulaciones.

**Why this priority**: Sin postulantes verificados no hay postulaciones; la cuenta global evita registros repetidos en cada municipalidad.

**Independent Test**: Un ciudadano se registra, intenta postular sin verificar y es bloqueado; verifica su correo, completa su perfil y su formación y experiencia quedan disponibles para reutilizar.

**Acceptance Scenarios**:

1. **Given** un ciudadano sin cuenta, **When** se registra con datos válidos, **Then** se crea una cuenta de postulante (nunca de personal municipal) y recibe un correo de verificación.
2. **Given** un ciudadano con correo sin verificar, **When** intenta postular, **Then** el sistema se lo impide y le indica cómo verificar su correo.
3. **Given** un DNI ya registrado, **When** otra persona intenta registrarse con ese DNI, **Then** el sistema lo rechaza con un mensaje claro.
4. **Given** un postulante con formación y experiencia guardadas, **When** inicia una nueva postulación en cualquier municipalidad, **Then** puede reutilizar esos datos sin volver a escribirlos.

---

### User Story 5 - Doble factor para personal municipal y Súper Admin (Priority: P2)

El personal municipal (RRHH, evaluadores) y el Súper Admin deben configurar y usar un segundo factor de autenticación para acceder.

**Why this priority**: Protege los datos personales de los postulantes (Ley N.° 29733) y las cuentas con más privilegios.

**Independent Test**: Un usuario de RRHH sin segundo factor configurado no puede acceder a funciones de su rol hasta configurarlo; un postulante no está obligado a usarlo.

**Acceptance Scenarios**:

1. **Given** una cuenta de personal municipal o Súper Admin recién activada, **When** inicia sesión, **Then** debe configurar su segundo factor antes de acceder a cualquier función.
2. **Given** una cuenta con segundo factor, **When** inicia sesión, **Then** debe ingresar el código además de su contraseña.
3. **Given** una cuenta de postulante, **When** inicia sesión, **Then** no se le exige el segundo factor.

---

### User Story 6 - El Súper Admin suspende o da de baja municipalidades y revisa métricas de uso (Priority: P3)

El Súper Admin puede suspender una municipalidad (acceso bloqueado, reversible) o darla de baja sin perder su historial. También ve métricas de uso por municipalidad (por ejemplo, usuarios, convocatorias activas y almacenamiento frente a los límites de su plan), pero nunca el contenido de los expedientes.

**Why this priority**: Es gestión operativa de la plataforma; importante pero posterior al alta y al acceso.

**Independent Test**: Se suspende una municipalidad y su personal solo puede consultar; se reactiva y recupera la edición. Las métricas se muestran sin ningún acceso a expedientes.

**Acceptance Scenarios**:

1. **Given** una municipalidad activa, **When** el Súper Admin la suspende, **Then** su personal solo puede consultar sus propios datos (sin crear ni modificar nada), sus convocatorias publicadas siguen visibles con aviso sin aceptar postulaciones nuevas, y sus datos se conservan intactos.
2. **Given** una municipalidad suspendida, **When** el Súper Admin la reactiva, **Then** su personal recupera el acceso completo con los mismos datos, las fechas del cronograma no han cambiado y, si un cierre ya pasó, RRHH debe registrar una prórroga con motivo y documento para reabrir la postulación.
3. **Given** una municipalidad dada de baja, **When** se consulta su historial, **Then** sus registros siguen existiendo pero no admite nuevas operaciones.
4. **Given** el panel del Súper Admin, **When** consulta una municipalidad, **Then** ve cifras de uso y consumo frente a su plan, y no existe ninguna forma de abrir expedientes.

---

### Edge Cases

- Se reutiliza una invitación vencida, ya usada o enviada a un correo distinto del invitado.
- El primer administrador pierde su invitación: el Súper Admin puede emitir una nueva y la anterior deja de ser válida.
- Se suspende una municipalidad mientras su personal tiene sesión abierta: la sesión pasa de inmediato a modo solo lectura.
- Se reactiva una municipalidad cuyo cierre de postulación ya pasó: la postulación no se reabre hasta que RRHH registre la prórroga.
- Un usuario de municipalidad intenta cambiar su identificador de municipalidad en una petición.
- Un ciudadano intenta registrarse con un DNI o correo ya existente, o con un DNI de formato inválido.
- Un postulante cambia su correo: el actual sigue vigente (y verificado) hasta que confirme el nuevo, y el correo anterior recibe un aviso.
- Un postulante pide corregir su DNI, nombres o fecha de nacimiento teniendo una postulación enviada en una convocatoria abierta: la solicitud se rechaza hasta que la convocatoria cierre.
- Un usuario de personal pierde su dispositivo de segundo factor y sus códigos de recuperación: otra persona con rol superior lo restablece (FR-014a); nunca él mismo.
- Un Súper Admin pierde su segundo factor y no hay otro Súper Admin: el restablecimiento queda como operación de plataforma fuera de esta feature.
- RRHH desactiva al único otro administrador o a sí mismo: la municipalidad nunca debe quedar sin un administrador activo.
- El plan de la municipalidad baja sus límites por debajo del uso actual: lo ya existente se conserva, pero no se permiten nuevas altas.
- El identificador corto tiene mayúsculas o coincide con una palabra reservada (admin, api, login, convocatorias): se rechaza indicando el motivo.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: El Súper Admin MUST poder registrar una municipalidad con razón social, RUC, ubigeo, tipo (provincial o distrital), logo e identificador corto único para su dirección.
- **FR-002**: El sistema MUST rechazar RUC o identificador corto repetidos y validar el formato del RUC y del ubigeo, indicando cuál dato es inválido.
- **FR-002a**: El identificador corto MUST ser único, estar en minúsculas y no coincidir con palabras reservadas del sistema (al menos: admin, api, login, convocatorias); la dirección de cada municipalidad MUST ser una ruta (`municas.pe/{identificador}`).
- **FR-002b**: La municipalidad a la que pertenece una petición MUST determinarse en un único punto del sistema, de modo que añadir subdominios más adelante no obligue a cambiar el resto de la funcionalidad.
- **FR-003**: El Súper Admin MUST poder suspender (reversible) y dar de baja una municipalidad; en ambos casos el historial MUST conservarse y nunca borrarse.
- **FR-004**: Una municipalidad suspendida MUST permitir a su personal entrar solo en modo lectura a sus propios datos, sin poder crear ni modificar nada; una dada de baja MUST NOT admitir nuevas operaciones.
- **FR-004a**: Mientras una municipalidad esté suspendida, sus convocatorias publicadas MUST seguir visibles en el portal público con un aviso y MUST NOT aceptar postulaciones nuevas; los postulantes MUST conservar sus datos y tickets.
- **FR-004b**: La suspensión MUST NOT modificar las fechas del cronograma. Si al reactivar la municipalidad el cierre ya pasó, RRHH MUST registrar una prórroga con motivo y documento, igual que cualquier otra prórroga.
- **FR-005**: Cada municipalidad MUST tener un plan con límites de convocatorias activas, usuarios y almacenamiento, y el sistema MUST impedir nuevas altas que excedan esos límites informando el motivo.
- **FR-006**: Al registrar una municipalidad, el sistema MUST crear a su primer administrador (RRHH) y enviarle una invitación de un solo uso con vigencia limitada.
- **FR-007**: Una invitación MUST poder usarse una única vez; usada, vencida o reemplazada, MUST rechazarse con un mensaje claro.
- **FR-008**: RRHH MUST poder crear (por invitación) y desactivar usuarios de su propia municipalidad, y asignar el rol de evaluador.
- **FR-009**: Un usuario desactivado MUST perder el acceso de inmediato y su historial MUST conservarse; la municipalidad MUST NOT quedar sin un administrador activo.
- **FR-010**: Los ciudadanos MUST poder registrarse una sola vez en toda la plataforma con DNI único, nombres, fecha de nacimiento, correo y celular; el registro público MUST crear únicamente cuentas de postulante.
- **FR-010a**: El postulante MUST poder cambiar libremente su correo y su celular; DNI, nombres y fecha de nacimiento MUST quedar bloqueados y corregirse solo mediante una solicitud revisada por el Súper Admin, con auditoría.
- **FR-010b**: Un correo nuevo MUST NOT reemplazar al actual hasta verificarse, y el correo anterior MUST recibir un aviso del cambio.
- **FR-010c**: Mientras el ciudadano tenga una postulación enviada en una convocatoria abierta, el sistema MUST NOT corregir su DNI, nombres ni fecha de nacimiento.
- **FR-010d**: Cada postulación enviada MUST conservar una copia de los datos de identidad del postulante tal como estaban al enviarse; este requisito se aplica al implementar las postulaciones.
- **FR-011**: El personal municipal y el Súper Admin MUST NOT poder autoregistrarse; sus cuentas se crean solo por invitación con rol asignado.
- **FR-011a**: Las cuentas de personal municipal y de postulante MUST ser distintas: el personal pertenece a una sola municipalidad y su correo MUST NOT coincidir con el de una cuenta de postulante; quien quiera postular usa una cuenta de postulante con otro correo.
- **FR-012**: Un postulante MUST verificar su correo antes de poder postular; mientras no lo haga, el sistema MUST bloquear la postulación y explicar cómo verificarlo.
- **FR-013**: La formación y la experiencia del postulante MUST guardarse en su cuenta y estar disponibles para reutilizarse en cualquier municipalidad.
- **FR-014**: El personal municipal y el Súper Admin MUST usar doble factor para acceder; los postulantes no están obligados.
- **FR-014a**: RRHH MUST poder restablecer el doble factor del personal de su municipalidad, y el Súper Admin el de los administradores RRHH y de otros Súper Admin; nadie MUST poder restablecer el suyo propio.
- **FR-014b**: Un restablecimiento MUST invalidar las sesiones abiertas y los códigos de recuperación anteriores del usuario, obligarlo a configurar un nuevo factor en su siguiente inicio de sesión, avisarle por correo y quedar registrado en auditoría.
- **FR-015**: Ningún usuario de una municipalidad MUST poder ver ni modificar recursos de otra; todo acceso cruzado MUST responder igual que un recurso inexistente.
- **FR-016**: El Súper Admin MUST poder ver métricas de uso por municipalidad (usuarios, convocatorias activas, almacenamiento frente a su plan) y MUST NOT tener acceso al contenido de los expedientes.
- **FR-017**: Las fechas MUST guardarse en UTC y mostrarse en hora de Lima; los textos y mensajes MUST estar en español claro y la interfaz MUST ser accesible (WCAG 2.1 AA) y usable en celular.
- **FR-018**: El sistema MUST registrar quién y cuándo realizó las altas, suspensiones, bajas, invitaciones y desactivaciones.

### Key Entities *(include if feature involves data)*

- **Municipalidad**: el tenant. Razón social, RUC, ubigeo, tipo (provincial/distrital), logo, identificador corto, estado (activa, suspendida, de baja) y plan asignado.
- **Plan**: límites de convocatorias activas, usuarios y almacenamiento aplicables a una municipalidad.
- **Usuario de municipalidad**: personal que pertenece a una sola municipalidad, con rol (administrador RRHH, evaluador), estado activo/desactivado y segundo factor.
- **Súper Admin**: usuario de plataforma, no pertenece a ninguna municipalidad; usa doble factor.
- **Invitación**: acceso de un solo uso, con destinatario, rol, municipalidad, vigencia y estado (pendiente, usada, vencida, reemplazada).
- **Postulante**: ciudadano con cuenta global (DNI único, nombres, fecha de nacimiento, correo, celular, correo verificado); no pertenece a ninguna municipalidad.
- **Formación y experiencia del postulante**: antecedentes académicos y laborales guardados en el perfil del postulante para reutilizarse.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: Un Súper Admin puede registrar una municipalidad y emitir la invitación a su primer administrador en menos de 3 minutos.
- **SC-002**: El 100 % de los intentos de acceso cruzado entre municipalidades obtiene la respuesta de «no encontrado», sin revelar si el recurso existe.
- **SC-003**: Un ciudadano completa su registro y la verificación de su correo en menos de 5 minutos desde un celular.
- **SC-004**: El 100 % de las invitaciones funcionan una sola vez; ningún segundo uso crea ni modifica una cuenta.
- **SC-005**: El 100 % de las cuentas de personal municipal y Súper Admin acceden únicamente con doble factor activo.
- **SC-006**: Ninguna pantalla ni reporte del Súper Admin permite abrir o descargar el contenido de un expediente.
- **SC-007**: Un usuario desactivado pierde el acceso, y el personal de una municipalidad suspendida pasa a solo lectura, en menos de 1 minuto, sin pérdida de datos.
- **SC-008**: Al menos el 90 % de los ciudadanos de prueba completa el registro a la primera, sin ayuda.

## Assumptions

- Hay un único Súper Admin inicial creado por el equipo de plataforma; las altas posteriores de Súper Admin quedan fuera de esta feature.
- Los planes son pocos y los define el Súper Admin; el cobro y la facturación están fuera de alcance.
- Los roles de esta feature son Súper Admin, administrador RRHH, evaluador y postulante; el comité de evaluación y sus permisos finos se detallan en la feature de evaluación.
- La validación de DNI es de formato (8 dígitos) y unicidad; no se consulta RENIEC en esta versión.
- El «correo verificado» se confirma con un enlace enviado al correo del ciudadano.
- Las invitaciones vencen a los 7 días por defecto.
- «Dar de baja» es una baja lógica: nunca se borran registros históricos.
- Al configurar el segundo factor se entregan códigos de recuperación de un solo uso; si también se pierden, aplica el restablecimiento por un rol superior (FR-014a).
- Cuando una persona del personal quiera postular a una convocatoria, deberá usar una cuenta de postulante con otro correo; impedir que evalúe su propia postulación se especifica en la feature de evaluación.
- Las convocatorias, postulaciones, expedientes, reclamos y evaluaciones se especifican en otras features; aquí solo se establece la base de identidad, tenancy y límites.
