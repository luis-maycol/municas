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

### Session 2026-10-18 (revisión del checklist `seguridad-tenant-cuenta`)

- Q: ¿Qué límite de intentos se aplica al inicio de sesión y al doble factor? → A: 5 intentos por minuto por correo e IP, con bloqueo temporal de 15 minutos tras 10 fallos consecutivos, usando los limitadores de tasa de Laravel/Fortify (FR-014c).
- Q: ¿Puede cambiar el identificador corto? → A: Es inmutable una vez creado; solo el Súper Admin puede corregirlo mientras la municipalidad no tenga convocatorias publicadas (FR-002c).
- Q: ¿Qué cuenta contra el límite de usuarios del plan? → A: Los usuarios activos y las invitaciones pendientes; los desactivados no cuentan (FR-005).
- Q: ¿Qué mensajes evitan revelar si una cuenta existe? → A: El restablecimiento de contraseña y la recuperación de cuenta responden siempre con el mismo mensaje neutro; el registro informa que el correo ya está en uso solo después de pasar el limitador de tasa (FR-010e).
- Q: ¿Cuándo se corta el acceso de un usuario desactivado? → A: En su siguiente petición; SC-007 se mide con ese criterio.
- Q: ¿Qué pasa con la eliminación de cuenta y los derechos ARCO (Ley N.° 29733)? → A: El ciudadano puede solicitar rectificación o eliminación; la eliminación no borra datos de procesos ya enviados, que se conservan por transparencia del concurso; se atiende por solicitud revisada y auditada (FR-019).

### Session 2026-10-18 (cierre de los ítems abiertos del checklist)

- Q: ¿Qué se exige a la respuesta del acceso cruzado? → A: Igualdad de contenido y de código de estado (404 idéntico); no se exige igualdad de tiempos de respuesta (FR-015).
- Q: ¿Qué ve el Súper Admin de cada municipalidad? → A: Solo datos de la entidad y conteos agregados; nunca nombres ni datos de postulantes ni expedientes (FR-016).
- Q: ¿Qué registra la auditoría y quién la consulta? → A: Quién, qué acción, sobre qué, cuándo (UTC) y municipalidad; RRHH consulta la de su municipalidad y el Súper Admin la de acciones de plataforma (FR-018).
- Q: ¿Qué política de contraseña y de sesión aplica? → A: Contraseña de al menos 12 caracteres; sesión del personal de 60 minutos de inactividad y del postulante de 120 (FR-014d, FR-014e).
- Q: ¿Qué consentimiento se pide al registrarse? → A: Aceptar la política de privacidad y el tratamiento de datos para la gestión de concursos CAS, guardando fecha y versión (FR-010f).
- Q: ¿Qué puede hacer el personal con la municipalidad suspendida? → A: Iniciar y cerrar sesión, configurar su doble factor, leer y descargar sus documentos; toda escritura queda bloqueada (FR-004).
- Q: ¿Qué pasa con una municipalidad dada de baja de cara al público? → A: Sus convocatorias y resultados publicados siguen visibles con aviso, los postulantes conservan su historial y su personal no entra (FR-004c).
- Q: ¿Qué es una convocatoria activa y qué pasa si el plan baja? → A: Las que están publicada, en postulación, cerrada o en evaluación; no se cierra nada y solo se impide crear nuevas hasta quedar bajo el límite (FR-005).
- Q: ¿Qué reglas tiene el logo? → A: PNG, JPG o WebP (sin SVG) de hasta 1 MB; si falla la carga, mensaje claro e iniciales de la municipalidad (FR-001a).
- Q: ¿Cómo se normalizan los datos del registro? → A: Correo en minúsculas y sin espacios; nombres sin espacios sobrantes; DNI de 8 dígitos y celular de 9 que empieza con 9 (FR-010).
- Q: ¿Cuánto vale el enlace de verificación de correo? → A: 60 minutos, con hasta 6 reenvíos por hora (FR-012a).
- Q: ¿Qué puede hacer un postulante con el correo sin verificar? → A: Iniciar sesión y editar su perfil, pero no postular (FR-012).
- Q: ¿Cómo se tramita la corrección de identidad? → A: Con motivo y dato correcto, sin adjuntos; el Súper Admin la revisa en 5 días hábiles, valida con el postulante por correo, y el resultado se audita y notifica (FR-010a).
- Q: ¿Qué topes y datos obligatorios tienen formación y experiencia? → A: Máximo 20 formaciones y 30 experiencias; campos obligatorios definidos en FR-013.

## User Scenarios & Testing _(mandatory)_

### User Story 1 - El Súper Admin da de alta una municipalidad con su primer administrador (Priority: P1)

El Súper Admin registra una municipalidad con razón social, RUC, ubigeo, tipo (provincial o distrital), logo e identificador corto para su dirección. Al guardarla se le asigna un plan y se emite una invitación de un solo uso al primer administrador de RRHH; su cuenta se crea cuando acepta la invitación.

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
2. **Given** un usuario activo, **When** RRHH lo desactiva, **Then** pierde el acceso desde su siguiente petición y su historial se conserva.
3. **Given** una municipalidad cuyos usuarios activos más invitaciones pendientes alcanzan el límite de usuarios de su plan, **When** RRHH intenta crear otro, **Then** el sistema lo impide e informa el límite alcanzado.

---

### User Story 4 - El ciudadano crea su cuenta única y verifica su correo (Priority: P2)

Un ciudadano se registra una sola vez en toda la plataforma con DNI, nombres, fecha de nacimiento, correo y celular. Debe verificar su correo antes de poder postular. Su formación y experiencia quedan guardadas para reutilizarlas en futuras postulaciones.

**Why this priority**: Sin postulantes verificados no hay postulaciones; la cuenta global evita registros repetidos en cada municipalidad.

**Independent Test**: Un ciudadano se registra, intenta postular sin verificar y es bloqueado; verifica su correo, completa su perfil y su formación y experiencia quedan disponibles para reutilizar.

**Acceptance Scenarios**:

1. **Given** un ciudadano sin cuenta, **When** se registra con datos válidos, **Then** se crea una cuenta de postulante (nunca de personal municipal) y recibe un correo de verificación.
2. **Given** un ciudadano con correo sin verificar, **When** intenta postular, **Then** el sistema se lo impide y le indica cómo verificar su correo.
3. **Given** un DNI ya registrado, **When** otra persona intenta registrarse con ese DNI y ya pasó el limitador de tasa, **Then** el sistema lo rechaza con un mensaje claro (FR-010e).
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

### Escenarios de aceptación complementarios

Cubren los requisitos que no tenían escenario propio en las historias anteriores.

- **FR-002b** (historia 2): **Dado** una petición a `/{identificador}/...`, **cuando** el sistema la procesa, **entonces** la municipalidad se obtiene en un único punto; **y dado** un identificador que no existe, **cuando** se solicita, **entonces** responde 404 igual que un recurso inexistente.
- **FR-002c** (historia 1): **Dado** una municipalidad sin convocatorias publicadas, **cuando** el Súper Admin corrige su identificador corto, **entonces** el cambio se aplica y se audita; **y dado** una con convocatorias publicadas, **cuando** lo intenta, **entonces** se rechaza con el motivo.
- **FR-001a** (historia 1): **Dado** un logo SVG o mayor de 1 MB, **cuando** el Súper Admin lo sube, **entonces** se rechaza indicando el motivo; **y dado** un logo que falla al cargar, **cuando** se muestra la municipalidad, **entonces** aparece un mensaje claro y sus iniciales.
- **FR-004** (historia 6): **Dado** una municipalidad suspendida, **cuando** su personal inicia sesión, cierra sesión, configura su doble factor, cambia su contraseña, gestiona sus passkeys o descarga sus documentos, **entonces** la operación procede; **y cuando** intenta cualquier escritura, **entonces** se rechaza.
- **FR-004a** (historia 6): **Dado** una municipalidad suspendida, **cuando** se consulta su estado, **entonces** `aceptaPostulaciones()` devuelve falso. _La parte pública (convocatoria publicada visible con aviso, sin postulaciones nuevas y con los tickets previos conservados) se valida en la feature 002._
- **FR-004c** (historia 6): **Dado** una municipalidad dada de baja, **cuando** su personal intenta entrar, **entonces** se le impide. _La parte pública (convocatorias y resultados publicados visibles con aviso de baja) se valida en la feature 002._
- **FR-005** (historia 3): **Dado** un plan que baja sus límites por debajo del uso actual, **cuando** RRHH intenta crear un usuario, **entonces** se rechaza; **y** ningún usuario ni convocatoria existente se cierra.
- **FR-007** (historia 1): **Dado** una invitación pendiente, **cuando** dos personas la aceptan a la vez, **entonces** solo una cuenta queda activada y la otra recibe el mensaje de invitación inválida.
- **FR-009** (historia 3): **Dado** una municipalidad con un solo administrador RRHH activo, **cuando** se intenta desactivarlo o cambiarle el rol, **entonces** se rechaza; **y cuando** un RRHH intenta desactivarse a sí mismo, **entonces** también se rechaza.
- **FR-010a** (historia 4): **Dado** un postulante sin postulaciones enviadas, **cuando** solicita corregir su DNI con motivo y dato correcto, **entonces** el Súper Admin la revisa en 5 días hábiles, valida con el postulante por correo, y el resultado queda auditado y se le notifica.
- **FR-010b** (historia 4): **Dado** un postulante que pide un correo nuevo, **cuando** aún no lo confirma, **entonces** su correo actual sigue vigente; **y cuando** lo confirma, **entonces** el correo anterior recibe un aviso.
- **FR-010c** (historia 4): **Dado** un postulante con una postulación enviada en una convocatoria abierta, **cuando** solicita corregir su identidad, **entonces** la solicitud se rechaza hasta que la convocatoria cierre.
- **FR-010e** (historia 4): **Dado** un correo registrado y otro que no lo está, **cuando** se solicita restablecer la contraseña de cada uno, **entonces** se muestra el mismo mensaje neutro; **y cuando** el registro excede 5 intentos por minuto por correo e IP, **entonces** se bloquea sin informar si el DNI o el correo existen.
- **FR-010f** (historia 4): **Dado** un registro sin aceptar la política de privacidad, **cuando** se envía, **entonces** no se crea la cuenta; **y** con la aceptación se guardan la fecha y la versión.
- **FR-011 y FR-011a** (historia 5): **Dado** un correo que ya pertenece a una cuenta de personal, **cuando** un ciudadano intenta registrarse con él, **entonces** el registro se rechaza; **y** no existe ninguna ruta pública que cree personal o Súper Admin.
- **FR-012a** (historia 4): **Dado** un enlace de verificación con más de 60 minutos, **cuando** se usa, **entonces** se rechaza y se ofrece reenviarlo; **y cuando** se piden más de 6 reenvíos en una hora, **entonces** se informa cuánto esperar.
- **FR-013** (historia 4): **Dado** un postulante con 20 formaciones, **cuando** intenta añadir otra, **entonces** se rechaza indicando el tope; **y** una experiencia sin fecha de fin ni marca «actual» se rechaza.
- **FR-014a y FR-014b** (historia 5): **Dado** un evaluador sin acceso a su doble factor, **cuando** RRHH de su municipalidad lo restablece, **entonces** sus sesiones y códigos anteriores dejan de valer, recibe un aviso por correo, debe configurar un factor nuevo al iniciar sesión y existe registro de auditoría; **y** nadie puede restablecer su propio factor.
- **FR-014c** (historia 5): **Dado** un usuario que falla el inicio de sesión, **cuando** hace un 6.º intento en un minuto, **entonces** se rechaza con el tiempo de espera; **y tras** 10 fallos consecutivos, **entonces** queda bloqueado 15 minutos.
- **FR-014d y FR-014e** (historia 5): **Dado** una contraseña de 11 caracteres, **cuando** se define, **entonces** se rechaza; **y dado** una sesión de personal inactiva por más de 60 minutos (120 en postulante), **cuando** hace una petición, **entonces** debe iniciar sesión de nuevo.
- **FR-015a** (historia 2): **Dado** un trabajo en cola o un comando sin municipalidad definida, **cuando** intenta leer o escribir datos de un tenant, **entonces** falla sin tocar datos de ninguna municipalidad.
- **FR-016** (historia 6): **Dado** el detalle de una municipalidad en el panel del Súper Admin, **cuando** lo consulta, **entonces** ve datos de la entidad y conteos agregados, y no ve nombres ni datos de postulantes ni expedientes.
- **FR-018** (historia 6): **Dado** una suspensión, una baja o una desactivación, **cuando** ocurre, **entonces** existe un registro con quién, qué acción, sobre qué, cuándo (UTC) y municipalidad (la afectada, aunque actúe el Súper Admin); **y** RRHH ve solo el de su municipalidad.
- **FR-019** (historia 4): **Dado** un ciudadano que solicita eliminar su cuenta, **cuando** el Súper Admin la aprueba, **entonces** la cuenta se anonimiza (DNI, nombres, correo y celular vacíos; formación, experiencia y cambios de correo borrados; sin poder iniciar sesión), el DNI y el correo pueden usarse en un registro nuevo, los datos de procesos enviados se conservan, y la solicitud y su resolución quedan auditadas.
- **FR-017** (transversal): **Dado** una fecha guardada en UTC, **cuando** se muestra en pantalla, **entonces** aparece en hora de Lima; **y dado** un formulario, **cuando** falla la validación, **entonces** cada error se anuncia a lectores de pantalla junto a su campo.
- Nota: el escenario de FR-010d (copia de identidad al enviar la postulación) se especifica en la feature de postulaciones.

---

### Edge Cases

- Se reutiliza una invitación vencida, ya usada o enviada a un correo distinto del invitado.
- Dos personas (o dos pestañas) intentan aceptar la misma invitación a la vez: solo una aceptación tiene éxito y la otra recibe el mensaje de invitación inválida.
- El primer administrador pierde su invitación: el Súper Admin puede emitir una nueva y la anterior deja de ser válida.
- Se suspende una municipalidad mientras su personal tiene sesión abierta: la sesión pasa a modo solo lectura desde su siguiente petición.
- Se reactiva una municipalidad cuyo cierre de postulación ya pasó: la postulación no se reabre hasta que RRHH registre la prórroga.
- Un usuario de municipalidad intenta cambiar su identificador de municipalidad en una petición.
- Un ciudadano intenta registrarse con un DNI o correo ya existente, o con un DNI de formato inválido.
- Un postulante cambia su correo: el actual sigue vigente (y verificado) hasta que confirme el nuevo, y el correo anterior recibe un aviso.
- Un postulante pide corregir su DNI, nombres o fecha de nacimiento teniendo una postulación enviada en una convocatoria abierta: la solicitud se rechaza hasta que la convocatoria cierre.
- Un usuario de personal pierde su dispositivo de segundo factor y sus códigos de recuperación: otra persona con rol superior lo restablece (FR-014a); nunca él mismo.
- Un Súper Admin pierde su segundo factor y no hay otro Súper Admin: el restablecimiento queda como operación de plataforma a cargo del equipo de plataforma, fuera de esta feature.
- RRHH desactiva al único otro administrador o a sí mismo: la municipalidad nunca debe quedar sin un administrador activo.
- El plan de la municipalidad baja sus límites por debajo del uso actual: lo ya existente se conserva y no se cierra nada; solo se impiden nuevas altas hasta quedar bajo el límite (FR-005).
- El Súper Admin intenta corregir el identificador corto de una municipalidad que ya tiene convocatorias publicadas: se rechaza (FR-002c).
- El identificador corto tiene mayúsculas o coincide con una palabra reservada (admin, api, login, convocatorias): se rechaza indicando el motivo.

## Requirements _(mandatory)_

### Functional Requirements

- **FR-001**: El Súper Admin MUST poder registrar una municipalidad con razón social, RUC, ubigeo, tipo (provincial o distrital), logo e identificador corto único para su dirección.
- **FR-001a**: El logo MUST ser PNG, JPG o WebP (SVG no se admite) de hasta 1 MB. Si la imagen falla al cargar, el sistema MUST mostrar un mensaje claro y, como reemplazo, las iniciales de la municipalidad; la imagen MUST llevar texto alternativo con la razón social.
- **FR-002**: El sistema MUST rechazar RUC o identificador corto repetidos y validar el formato del RUC (11 dígitos, empieza con `20`, dígito verificador módulo 11) y del ubigeo (6 dígitos), indicando cuál dato es inválido.
- **FR-002a**: El identificador corto MUST ser único, tener entre 3 y 40 caracteres entre minúsculas, dígitos y guion, y no coincidir con palabras reservadas del sistema (al menos: admin, api, login, convocatorias); la lista completa vive en la configuración del sistema (`config/municas.php`) y una prueba la compara con las rutas existentes para que no se desfase. La dirección de cada municipalidad MUST ser una ruta (`municas.pe/{identificador}`).
- **FR-002c**: El identificador corto MUST ser inmutable una vez creado. Solo el Súper Admin puede corregirlo, y únicamente mientras la municipalidad no tenga convocatorias publicadas; con convocatorias publicadas la corrección MUST rechazarse. Como la corrección solo es posible antes de publicar, no hay direcciones públicas de convocatorias que dejen de funcionar.
- **FR-002b**: La municipalidad a la que pertenece una petición MUST determinarse en un único punto del sistema, de modo que añadir subdominios más adelante no obligue a cambiar el resto de la funcionalidad.
- **FR-003**: El Súper Admin MUST poder suspender (reversible) y dar de baja una municipalidad; en ambos casos el historial MUST conservarse y nunca borrarse. La baja es definitiva: una municipalidad de baja MUST NOT volver a otro estado.
- **FR-004**: Una municipalidad suspendida MUST permitir a su personal entrar solo en modo lectura a sus propios datos: puede iniciar y cerrar sesión, configurar su doble factor, y leer y descargar sus propios documentos; toda escritura (crear, modificar, desactivar, invitar, publicar) MUST quedar bloqueada. Excepción: la seguridad de la propia cuenta (cambiar su contraseña y gestionar sus passkeys) MUST seguir permitida, porque la suspensión protege los datos de la municipalidad y no la cuenta, y el restablecimiento de contraseña por correo ya lo permite; estas operaciones siguen exigiendo el doble factor configurado (FR-014). La municipalidad dada de baja se rige por FR-004c. El Súper Admin conserva sus operaciones de plataforma en ambos estados. El modo solo lectura MUST aplicarse desde la siguiente petición del personal tras el cambio de estado.
- **FR-004a**: Mientras una municipalidad esté suspendida, sus convocatorias publicadas MUST seguir visibles en el portal público con un aviso y MUST NOT aceptar postulaciones nuevas; los postulantes MUST conservar sus datos y tickets.
- **FR-004c**: Una municipalidad dada de baja MUST NOT admitir ninguna operación de su personal ni su ingreso; sus convocatorias y resultados ya publicados MUST seguir visibles al público con un aviso de baja (parte pública en la feature 002, ver Assumptions), y los postulantes MUST conservar su historial.
- **FR-004b**: La suspensión MUST NOT modificar las fechas del cronograma. Si al reactivar la municipalidad el cierre ya pasó, RRHH MUST registrar una prórroga con motivo y documento, igual que cualquier otra prórroga.
- **FR-005**: Cada municipalidad MUST tener un plan con límites de convocatorias activas, usuarios y almacenamiento, y el sistema MUST impedir nuevas altas que excedan esos límites informando el motivo. El límite de usuarios cuenta los usuarios activos y las invitaciones pendientes (no usadas, no reemplazadas y no vencidas); los usuarios desactivados no cuentan. Reactivar a un usuario desactivado se trata como una alta y está sujeto al mismo límite. Una «convocatoria activa» es la que está en estado publicada, en postulación, cerrada o en evaluación. Si el plan baja sus límites por debajo del uso actual, el sistema MUST NOT cerrar ni eliminar nada existente y solo MUST impedir nuevas altas hasta quedar bajo el límite. El almacenamiento se mide en MB y cuenta solo los expedientes; el logo de la municipalidad no consume almacenamiento del plan. El control del límite de almacenamiento se implementa en la feature de expedientes.
- **FR-006**: Al registrar una municipalidad, el sistema MUST emitir una invitación de un solo uso para su primer administrador (RRHH), con vigencia de 7 días (valor por defecto configurable); la cuenta del administrador se crea al aceptar la invitación (FR-007).
- **FR-007**: Una invitación MUST poder usarse una única vez, también ante intentos simultáneos (solo uno tiene éxito); usada, vencida o reemplazada, MUST rechazarse con un mensaje claro que no distingue la causa. El correo del invitado queda fijo: el formulario de activación MUST NOT permitir cambiarlo.
- **FR-008**: RRHH MUST poder crear (por invitación) y desactivar usuarios de su propia municipalidad, y asignar el rol de evaluador.
- **FR-009**: Un usuario desactivado MUST perder el acceso desde su siguiente petición y su historial MUST conservarse. La municipalidad MUST NOT quedar sin un administrador activo: la regla se aplica a desactivar usuarios y a cambiar roles, incluso con operaciones simultáneas, y nadie puede desactivarse a sí mismo. Restablecer un doble factor no altera esta regla. El personal MUST NOT poder borrar su propia cuenta: se da de baja desactivándola, y su historial se conserva.
- **FR-010**: Los ciudadanos MUST poder registrarse una sola vez en toda la plataforma con DNI único (8 dígitos), nombres, fecha de nacimiento (edad entre 18 y 100 años), correo y celular (9 dígitos que empieza con 9); el registro público MUST crear únicamente cuentas de postulante. Antes de validar, el sistema MUST normalizar el correo (minúsculas, sin espacios) y los nombres (sin espacios sobrantes). Todo error de validación MUST mostrarse en español claro, indicando el campo y el motivo.
- **FR-010a**: El postulante MUST poder cambiar libremente su correo y su celular; DNI, nombres y fecha de nacimiento MUST quedar bloqueados y corregirse solo mediante una solicitud revisada por el Súper Admin, con auditoría. La solicitud MUST llevar el motivo y el dato correcto, sin adjuntos en esta feature. El Súper Admin MUST revisarla en un plazo de 5 días hábiles (lunes a viernes, sin descontar feriados; por validar con RRHH), validar con el postulante por correo, y el resultado MUST quedar auditado y notificarse al postulante.
- **FR-010b**: Un correo nuevo MUST NOT reemplazar al actual hasta verificarse, y el correo anterior MUST recibir un aviso del cambio.
- **FR-010c**: Mientras el ciudadano tenga una postulación enviada en una convocatoria abierta, el sistema MUST NOT corregir su DNI, nombres ni fecha de nacimiento.
- **FR-010d**: Cada postulación enviada MUST conservar una copia de los datos de identidad del postulante tal como estaban al enviarse; este requisito se aplica al implementar las postulaciones.
- **FR-010e**: El restablecimiento de contraseña MUST responder siempre con el mismo mensaje neutro, exista o no el correo. El registro MUST informar que el DNI o el correo ya están en uso solo después de pasar el limitador de tasa (el de FR-014c, 5 intentos por minuto por correo e IP). El inicio de sesión fallido MUST usar un mensaje genérico que no indica si el correo existe.
- **FR-010f**: Al registrarse, el ciudadano MUST aceptar la política de privacidad y el tratamiento de sus datos personales para la gestión de concursos CAS; el sistema MUST guardar la fecha (UTC) y la versión de la política aceptada, y MUST NOT crear la cuenta sin esa aceptación.
- **FR-011**: El personal municipal y el Súper Admin MUST NOT poder autoregistrarse; sus cuentas se crean solo por invitación con rol asignado.
- **FR-011a**: Las cuentas de personal municipal y de postulante MUST ser distintas: el personal pertenece a una sola municipalidad y su correo MUST NOT coincidir con el de una cuenta de postulante; quien quiera postular usa una cuenta de postulante con otro correo.
- **FR-012**: Un postulante MUST verificar su correo antes de poder postular; mientras no lo haga, el sistema MUST bloquear la postulación y explicar cómo verificarlo, y MUST permitirle iniciar sesión y editar su perfil.
- **FR-012a**: El enlace de verificación de correo MUST valer 60 minutos y poder reenviarse hasta 6 veces por hora; superado el límite, el sistema MUST informar cuánto debe esperar.
- **FR-013**: La formación y la experiencia del postulante MUST guardarse en su cuenta, poder editarse y eliminarse por su dueño, y estar disponibles para reutilizarse en cualquier municipalidad. Cada postulante MUST poder tener como máximo 20 formaciones y 30 experiencias. La formación MUST exigir nivel, institución, carrera o grado y fecha de obtención; la experiencia MUST exigir entidad, cargo, fecha de inicio y fecha de fin o la marca «actual».
- **FR-014**: El personal municipal y el Súper Admin MUST usar doble factor para acceder; los postulantes no están obligados.
- **FR-014a**: RRHH MUST poder restablecer el doble factor del personal de su municipalidad (evaluadores y otros RRHH), y el Súper Admin el de los administradores RRHH y de otros Súper Admin; nadie MUST poder restablecer el suyo propio.
- **FR-014b**: Un restablecimiento MUST ejecutarse como una sola operación atómica (igual que el reemplazo de una invitación pendiente al emitir otra) que invalide las sesiones abiertas y los códigos de recuperación anteriores del usuario, obligarlo a configurar un nuevo factor en su siguiente inicio de sesión, avisarle por correo y quedar registrado en auditoría.
- **FR-014c**: El inicio de sesión y el desafío de doble factor MUST limitar los intentos a 5 por minuto por correo e IP, con bloqueo temporal de 15 minutos tras 10 fallos consecutivos de esa misma combinación (un acceso exitoso reinicia la cuenta de fallos). El límite MUST implementarse con los limitadores de tasa de Laravel/Fortify, sin dependencias nuevas. Al bloquear, el sistema MUST informar en español claro cuánto debe esperar el usuario.
- **FR-014d**: Toda contraseña MUST tener al menos 12 caracteres.
- **FR-014e**: La sesión del personal municipal y del Súper Admin MUST expirar tras 60 minutos de inactividad y la del postulante tras 120 minutos, con la configuración de sesiones de Laravel y sin dependencias nuevas.
- **FR-015**: Ningún usuario de una municipalidad MUST poder ver ni modificar recursos de otra; todo acceso cruzado MUST responder igual que un recurso inexistente (mismo código de estado y mismo contenido); no se exige igualdad de tiempos de respuesta. Esto cubre toda lectura o escritura de un recurso con municipalidad: pantallas, listados, detalle, edición, desactivación, descargas, exportaciones y acciones masivas, tanto por enlace directo como por identificadores manipulados.
- **FR-015a**: El aislamiento MUST aplicarse también a trabajos en cola, notificaciones y comandos de consola: sin municipalidad definida ni contexto global declarado, la operación MUST fallar en vez de leer o escribir datos de otras municipalidades.
- **FR-016**: El Súper Admin MUST poder ver métricas de uso por municipalidad (usuarios, convocatorias activas, almacenamiento frente a su plan) y MUST NOT tener acceso al contenido de los expedientes. En las vistas de municipalidades y métricas, el Súper Admin MUST ver solo los datos de la entidad (razón social, RUC, ubigeo, tipo, plan y estado) y conteos agregados (usuarios, convocatorias, almacenamiento); MUST NOT ver nombres ni datos de postulantes. El Súper Admin ve el DNI y los nombres de un postulante solo en las pantallas de revisión de correcciones de identidad (FR-010a) y de eliminaciones de cuenta (FR-019); en la consulta de auditoría el DNI MUST mostrarse enmascarado.
- **FR-017**: Las fechas MUST guardarse en UTC y mostrarse en hora de Lima; los textos y mensajes MUST estar en español claro y la interfaz MUST ser accesible (WCAG 2.1 AA) y usable en celular.
- **FR-018**: El sistema MUST registrar quién y cuándo realizó las altas, suspensiones, bajas, invitaciones y desactivaciones. Cada registro de auditoría MUST contener quién, qué acción, sobre qué, cuándo (UTC) y la municipalidad, sin tokens ni contraseñas. La municipalidad es la del tenant afectado, también cuando quien actúa es el Súper Admin (alta, invitación, suspensión, reactivación, baja, corrección del identificador, restablecimiento del doble factor de un RRHH); queda vacía solo en las acciones de plataforma puras (planes, cuentas de Súper Admin y solicitudes de postulantes). RRHH MUST poder consultar la auditoría de su municipalidad, incluidas las acciones del Súper Admin sobre ella, y el Súper Admin la de acciones de plataforma y las realizadas por un Súper Admin sobre cualquier municipalidad; nadie puede editar ni borrar registros. El plazo de conservación se valida con asesoría legal (ver Assumptions).
- **FR-019**: El ciudadano MUST poder solicitar la rectificación o la eliminación de sus datos (derechos ARCO, Ley N.° 29733). La rectificación de identidad sigue FR-010a; la eliminación MUST atenderse como solicitud revisada y auditada. Al aprobarse, la cuenta MUST anonimizarse: se vacían DNI, nombres, correo y celular (el DNI y el correo quedan libres para un registro futuro), se vacían el valor actual, el valor solicitado y el motivo de sus solicitudes de corrección de identidad, se borran formación, experiencia y cambios de correo, y la cuenta ya no puede iniciar sesión. La eliminación MUST NOT borrar datos de procesos ya enviados, que se conservan por transparencia del concurso, ni los registros de auditoría y las filas de las solicitudes. Los registros de auditoría MUST NOT guardar nunca el DNI completo, solo enmascarado (`****5678`). Los plazos de atención y de retención, y el alcance de la supresión, no se fijan aquí y se validan con asesoría legal (ver Assumptions). Desde la 005, aprobar también borra lo no enviado y las postulaciones enviadas se suprimen al cumplir su plazo de retención (FR-039 y FR-040 de la 005). No se solicita ni se aprueba con una postulación enviada en una convocatoria abierta (FR-039 de la 005).

### Key Entities _(include if feature involves data)_

- **Municipalidad**: el tenant. Razón social, RUC, ubigeo, tipo (provincial/distrital), logo, identificador corto, estado (activa, suspendida, de baja) y plan asignado.
- **Plan**: límites de convocatorias activas, usuarios y almacenamiento aplicables a una municipalidad.
- **Usuario de municipalidad**: personal que pertenece a una sola municipalidad, con rol (administrador RRHH, evaluador), estado activo/desactivado y segundo factor.
- **Súper Admin**: usuario de plataforma, no pertenece a ninguna municipalidad; usa doble factor.
- **Invitación**: acceso de un solo uso, con destinatario, rol, municipalidad, vigencia y estado (pendiente, usada, vencida, reemplazada).
- **Postulante**: ciudadano con cuenta global (DNI único, nombres, fecha de nacimiento, correo, celular, correo verificado); no pertenece a ninguna municipalidad.
- **Solicitud de eliminación de cuenta**: pedido del ciudadano para eliminar sus datos (FR-019), con estado (pendiente, aprobada, rechazada), revisor y observación; queda auditada. Su aprobación anonimiza la cuenta en lugar de borrar filas.
- **Formación y experiencia del postulante**: antecedentes académicos y laborales guardados en el perfil del postulante para reutilizarse.
- **Cambio de correo**: pedido de un correo nuevo del postulante, pendiente hasta que se verifica; mientras tanto el correo actual sigue vigente (FR-010b).
- **Solicitud de corrección de identidad**: pedido del postulante para corregir DNI, nombres o fecha de nacimiento, con motivo, dato correcto, estado (pendiente, aprobada, rechazada), revisor, plazo de revisión y fecha de notificación (FR-010a).
- **Registro de auditoría**: quién, qué acción, sobre qué, cuándo (UTC) y municipalidad afectada (vacía en acciones de plataforma puras); no se edita ni se borra (FR-018).

## Success Criteria _(mandatory)_

### Measurable Outcomes

- **SC-001**: Un Súper Admin puede registrar una municipalidad y emitir la invitación a su primer administrador en menos de 3 minutos.
- **SC-002**: El 100 % de los intentos de acceso cruzado entre municipalidades obtiene la respuesta de «no encontrado», sin revelar si el recurso existe.
- **SC-003**: Un ciudadano completa su registro y la verificación de su correo en menos de 5 minutos desde un celular.
- **SC-004**: El 100 % de las invitaciones funcionan una sola vez; ningún segundo uso crea ni modifica una cuenta.
- **SC-005**: El 100 % de las cuentas de personal municipal y Súper Admin acceden únicamente con doble factor activo.
- **SC-006**: Ninguna pantalla ni reporte del Súper Admin permite abrir o descargar el contenido de un expediente.
- **SC-007**: En el 100 % de los casos, la primera petición de un usuario desactivado posterior a la desactivación es rechazada, y la primera petición de escritura del personal de una municipalidad suspendida posterior a la suspensión es rechazada, sin pérdida de datos.
- **SC-008**: Al menos el 90 % de los ciudadanos de prueba completa el registro a la primera, sin ayuda. El protocolo de medición (tarea, muestra y criterio de éxito) está en `quickstart.md`.

## Assumptions

- Hay un único Súper Admin inicial creado por el equipo de plataforma; las altas posteriores de Súper Admin quedan fuera de esta feature.
- Los planes son pocos y los define el Súper Admin; el cobro y la facturación están fuera de alcance.
- Los roles de esta feature son Súper Admin, administrador RRHH, evaluador y postulante; el comité de evaluación y sus permisos finos se detallan en la feature de evaluación.
- La validación de DNI es de formato (8 dígitos) y unicidad; no se consulta RENIEC en esta versión.
- El «correo verificado» se confirma con un enlace enviado al correo del ciudadano, válido 60 minutos (FR-012a).
- Las invitaciones vencen a los 7 días por defecto.
- «Dar de baja» es una baja lógica: nunca se borran registros históricos.
- Al configurar el segundo factor se entregan códigos de recuperación de un solo uso; si también se pierden, aplica el restablecimiento por un rol superior (FR-014a).
- Cuando una persona del personal quiera postular a una convocatoria, deberá usar una cuenta de postulante con otro correo; impedir que evalúe su propia postulación se especifica en la feature de evaluación.
- Las convocatorias publicadas de una municipalidad se consultan mediante un puerto cuyo adaptador por defecto devuelve que no hay ninguna (FR-002c); la feature de convocatorias lo reemplazará.
- La parte pública de FR-004a (convocatorias publicadas de una municipalidad suspendida visibles con aviso, sin aceptar postulaciones nuevas y con los tickets conservados) y de FR-004c (convocatorias y resultados publicados de una municipalidad de baja visibles con aviso) se implementa y se prueba en la feature 002, porque esta feature no crea convocatorias ni portal público; aquí solo se exponen `EstadoMunicipalidad` y `aceptaPostulaciones()`, y se bloquea al personal.
- La prórroga obligatoria al reactivar una municipalidad con cierre vencido (FR-004b) se especifica e implementa en la feature de convocatorias; esta feature solo expone el estado y `aceptaPostulaciones()`, y queda como dependencia declarada.
- Hasta que exista la feature de postulaciones, el adaptador por defecto de «postulaciones abiertas del postulante» devuelve que no hay ninguna (FR-010c), por lo que las correcciones de identidad no se bloquean por ese motivo.
- El restablecimiento del doble factor del último Súper Admin es una operación de plataforma a cargo del equipo de plataforma, fuera de esta feature.
- Plazos de conservación, retención y atención de solicitudes ARCO, y el alcance de la supresión al anonimizar una cuenta (FR-019): por validar con RRHH y asesoría legal. No se fijan plazos en esta feature.
- El plazo de conservación de los registros de auditoría: por validar con asesoría legal.
- Los 5 días hábiles de revisión de las correcciones de identidad (FR-010a) son un plazo de servicio de esta feature, distinto de los plazos ARCO por validar. «Día hábil» = lunes a viernes, sin descontar feriados; la regla está por validar con RRHH.
- El texto y la versión de la política de privacidad (FR-010f) los provee el área legal; esta feature solo registra la aceptación.
- Las convocatorias, postulaciones, expedientes, reclamos y evaluaciones se especifican en otras features; aquí solo se establece la base de identidad, tenancy y límites.
