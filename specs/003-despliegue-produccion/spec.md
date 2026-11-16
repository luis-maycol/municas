# Feature Specification: Despliegue base de MuniCAS en producción

**Feature Branch**: `003-despliegue-produccion`

**Created**: 2026-11-08

**Status**: Draft

**Input**: User description: "Despliegue base de MuniCAS en producción (spec 003). Objetivo: que MuniCAS quede publicado en https://municas.site, detrás de Cloudflare, y que cada fusión a main se despliegue sola, para que las specs siguientes (convocatorias, postulación, evaluación) salgan a producción sin un «gran despliegue» al final. Es una spec corta: infraestructura y operación, sin funciones nuevas de negocio salvo una caché medible. Núcleo en un solo VPS Contabo Cloud VPS 4 (4 vCPU, 8 GB de RAM, 100 GB SSD, Estados Unidos Este, Ubuntu 24.04 LTS) con Nginx, PHP-FPM 8.3, MySQL 8.4 y Redis, preparado para separar la base de datos después cambiando solo variables de entorno, con un límite de memoria para MySQL. Borde en Cloudflare (plan gratuito): DNS con proxy, SSL Full (strict) con certificado de origen, Brotli y caché de recursos estáticos. R2 para respaldos (y, en otra spec, archivos de postulantes). Despliegue de Workers con wrangler solo preparado en el CI. D1 no se usa. Historias: US1 publicación con SSR y servidor endurecido; US2 despliegue continuo sin corte con vuelta atrás; US3 colas y programador siempre activos; US4 secretos, respaldos cifrados en R2 y correo real con SPF, DKIM y DMARC; US5 caché medible del catálogo de planes; US6 nueva medición de Lighthouse. Restricciones: sin dependencias nuevas de Composer o npm salvo aprobación; las pruebas automáticas no usan Redis, SSR ni R2; ningún dato personal real de postulantes en producción hasta un acuerdo de tratamiento de datos; las contraseñas y llaves las maneja el usuario. Fuera de alcance: alta disponibilidad, réplica de base de datos, pruebas E2E y k6, archivos de postulantes en R2 y el chatbot."

> **Nota (2026-11-15)**: el dominio `municas.site` del input ya no se compra. MuniCAS se publica en **el dominio configurado**, un subdominio de un dominio que el usuario ya tiene; ver la sesión 2026-11-15 de Clarifications.

## Clarifications

### Session 2026-11-08

- Q: ¿Cómo se impide el ingreso de datos reales de postulantes mientras no exista el acuerdo de tratamiento de datos? → A: Registro de postulantes con un interruptor por variable de entorno, cerrado por defecto en producción y abierto en local y en pruebas. Cerrado, la página de registro y su envío no crean cuentas y muestran «El registro de postulantes abrirá pronto», y no se ofrece «Crear cuenta». Para la demo de la presentación puede abrirse temporalmente con el aviso «usa solo datos ficticios». Cubierto con pruebas en los dos estados (FR-038 a FR-038c). La excepción a `AGENTS.md` se registra como decisión en `research.md`.
- Q: ¿Se confirman los valores iniciales? → A: Sí: retención de 30 días, 4 GB para la base de datos, cuenta de administración aparte con llave SSH y sudo con contraseña, y menos de 20 minutos de la fusión a producción (el CI actual tarda unos 3 minutos).
- Q: ¿Cómo se concilia la retención de 30 días con la retención diaria y semanal pedida en el plan? → A: 7 respaldos diarios y 4 semanales, con un máximo de 30 días (FR-031). Reemplaza el valor de la respuesta anterior.
- Q: Las sesiones también viven en Redis: ¿qué cubre el requisito de tolerancia a fallos de la caché? → A: Sesiones en Redis, como fija la constitución, con Redis supervisado y reiniciado solo. FR-042 y el escenario 3 de la historia 5 se limitan a la caché: si Redis falla al servir el catálogo de planes, se lee de MySQL sin error para el visitante.

### Session 2026-11-15

- Q: ¿En qué dominio se publica MuniCAS? → A: En **el dominio configurado**: un subdominio de un dominio que el usuario ya tiene (por ejemplo `municas.<su-dominio>`), con DNS en Cloudflare: un registro con proxy si el dominio ya está en Cloudflare, o moviendo antes sus nameservers a Cloudflare. No se compra `municas.site`. El dominio vive solo en `APP_URL` y en la configuración del servidor; la documentación lo escribe con el marcador `<DOMINIO>`. El servidor sigue siendo el Contabo Cloud VPS 4 (4 vCPU, 8 GB, Ubuntu 24.04).
- Q: ¿Desde dónde sale el correo? → A: Desde direcciones del subdominio (`notificaciones@<DOMINIO>`), con SPF, DKIM y DMARC publicados para ese subdominio (FR-035, FR-036).
- Q: ¿Qué pasa con la variante `www`? → A: Solo existe si el dominio configurado es un dominio raíz. En un subdominio no se publica: el certificado gratuito del borde de Cloudflare no cubre un segundo nivel (`www.municas.<su-dominio>`). FR-002 queda condicionado a eso.
- Q: ¿Y si después se compra un dominio propio? → A: Migrar MUST requerir solo configuración (variables, DNS, certificado de origen y la plantilla de Nginx con el nuevo dominio), sin cambiar código, con el procedimiento documentado (FR-006a).

## User Scenarios & Testing _(mandatory)_

### User Story 1 - MuniCAS publicado y protegido (Priority: P1)

Un funcionario municipal escribe la dirección de MuniCAS (el dominio configurado) en su navegador y ve la landing con conexión segura y contenido ya dibujado desde la primera respuesta. El servidor solo atiende tráfico web que llega por Cloudflare y solo se puede administrar con llave.

**Why this priority**: sin publicación no hay nada que desplegar; y un servidor expuesto no puede quedar en línea ni un día.

**Independent Test**: abrir `https://<DOMINIO>` y su versión http desde una red externa (y `www.<DOMINIO>` si el dominio configurado es raíz); ver el HTML de la landing y del inicio de sesión sin ejecutar JavaScript; intentar entrar directo a la IP del servidor por web y por SSH con contraseña y como root.

**Acceptance Scenarios**:

1. **Given** un visitante, **When** abre `https://<DOMINIO>`, **Then** carga la landing con un certificado válido.
2. **Given** un visitante, **When** abre cualquier ruta en `http://<DOMINIO>` (o en `www.<DOMINIO>` si el dominio configurado es raíz), **Then** llega a la misma ruta y consulta en `https://<DOMINIO>` con una redirección permanente.
3. **Given** las páginas públicas (landing, inicio de sesión), **When** se pide su HTML sin ejecutar JavaScript, **Then** el contenido principal ya viene dibujado.
4. **Given** el proceso de dibujado en el servidor caído, **When** un visitante abre una página pública, **Then** la página sigue funcionando dibujada en el navegador.
5. **Given** una petición web directa a la IP del servidor que no viene de Cloudflare, **When** llega, **Then** no se atiende.
6. **Given** un intento de SSH con contraseña o como root, **When** se realiza, **Then** se rechaza; **and given** intentos fallidos repetidos desde un mismo origen, **then** ese origen queda bloqueado temporalmente.
7. **Given** dos visitantes con IP distintas detrás de Cloudflare, **When** uno agota el límite de intentos de inicio de sesión o de solicitudes de demo, **Then** el otro no queda limitado.
8. **Given** producción sin el interruptor de registro definido, **When** un visitante abre la página de registro o envía su formulario directamente, **Then** no se crea ninguna cuenta y ve «El registro de postulantes abrirá pronto».
9. **Given** el registro cerrado, **When** un visitante recorre la landing y el inicio de sesión, **Then** no se le ofrece «Crear cuenta».
10. **Given** el registro abierto temporalmente en producción para una demo, **When** un visitante abre la página de registro, **Then** puede crear su cuenta y ve el aviso «usa solo datos ficticios».
11. **Given** cualquier respuesta de `https://<DOMINIO>` (página, error o recurso de `/build/`), **When** se revisan sus cabeceras, **Then** incluye HSTS, `X-Content-Type-Options: nosniff`, la política de marcos y la política de referencia.

---

### User Story 2 - Cada fusión a main se publica sola (Priority: P1)

Al fusionar una rama a main, las verificaciones de calidad corren completas y, si pasan, la nueva versión queda en producción sin interrumpir a quien esté usando el sistema. Si la nueva versión no responde bien, el sistema vuelve solo a la anterior.

**Why this priority**: es el objetivo de la spec; evita el «gran despliegue» al final y hace seguras las entregas de las siguientes specs.

**Independent Test**: fusionar un cambio visible y verlo publicado mientras una sonda pide la landing cada segundo sin errores; luego fusionar una versión que falla la verificación de salud y comprobar que el sitio sigue en la versión anterior.

**Acceptance Scenarios**:

1. **Given** una fusión a main con las verificaciones en verde, **When** termina el flujo, **Then** la nueva versión está publicada, con migraciones aplicadas, configuración, rutas y vistas en caché, y colas y dibujado en el servidor reiniciados.
2. **Given** una fusión a main con alguna verificación en rojo, **When** termina el flujo, **Then** nada se despliega y producción no cambia.
3. **Given** una migración que falla, **When** corre el despliegue, **Then** la nueva versión no se activa y el servicio sigue en la versión anterior.
4. **Given** una versión activada que no pasa la verificación de salud, **When** vence el tiempo de verificación, **Then** se vuelve a la versión anterior, el sitio responde y el flujo queda marcado como fallido.
5. **Given** dos fusiones seguidas, **When** coinciden sus despliegues, **Then** se ejecutan uno tras otro, nunca al mismo tiempo.
6. **Given** una emergencia sin GitHub Actions disponible, **When** el operador sigue el procedimiento documentado, **Then** puede desplegar a mano o volver a una versión anterior.

---

### User Story 3 - Trabajos en segundo plano siempre activos (Priority: P2)

Los correos, las notificaciones y las tareas programadas (como la anonimización diaria de solicitudes de demo) se ejecutan sin que nadie vigile los procesos.

**Why this priority**: sin ellos las invitaciones no salen y se incumple el plazo de conservación de datos, pero el sitio ya se puede ver.

**Independent Test**: matar a propósito el proceso de la cola y el del programador, y reiniciar el servidor; en cada caso los procesos vuelven solos y un trabajo de prueba se ejecuta.

**Acceptance Scenarios**:

1. **Given** un trabajo en cola, **When** el procesador está activo, **Then** el trabajo se ejecuta en segundo plano.
2. **Given** un procesador que cae o un servidor que se reinicia, **When** pasa como máximo 1 minuto desde que el sistema vuelve a estar en pie, **Then** los procesos están corriendo otra vez sin intervención.
3. **Given** la hora programada, **When** llega, **Then** `municas:anonimizar-demos` se ejecuta una sola vez.
4. **Given** un despliegue, **When** se reinician las colas, **Then** los trabajos en curso terminan y ningún trabajo pendiente se pierde.

---

### User Story 4 - Secretos, respaldos y correo real (Priority: P2)

El operador sabe que ningún secreto está en el repositorio, que cada día hay un respaldo cifrado fuera del servidor que realmente se puede restaurar, y que las invitaciones y avisos llegan a la bandeja de entrada.

**Why this priority**: es lo que permite operar con datos reales más adelante. La parte de secretos aplica desde el primer despliegue.

**Independent Test**: restaurar el último respaldo en una base aparte y comparar conteos; enviar una invitación a cuentas de Gmail y Outlook y revisar la autenticación del mensaje; buscar secretos en todo el historial del repositorio.

**Acceptance Scenarios**:

1. **Given** el repositorio y su historial, **When** se buscan secretos, **Then** no hay ninguno.
2. **Given** un día normal, **When** corre el respaldo, **Then** aparece en el bucket privado un archivo nuevo, cifrado, ilegible sin la llave.
3. **Given** un respaldo más antiguo que la retención, **When** corre la limpieza, **Then** se elimina.
4. **Given** un respaldo que falla, **When** ocurre, **Then** el operador recibe un aviso ese mismo día.
5. **Given** el último respaldo, **When** se sigue el procedimiento documentado de restauración en una base aparte, **Then** los datos se recuperan completos y se registra cuánto tardó.
6. **Given** una invitación real, **When** se envía desde una dirección del dominio configurado, **Then** llega a la bandeja de entrada con SPF, DKIM y DMARC aprobados.

---

### User Story 5 - Catálogo de planes en caché (Priority: P3)

La landing obtiene el catálogo público de planes desde la caché, y un cambio del Súper Admin se ve de inmediato. El equipo sabe cuánto mejora esto con una medición real.

**Why this priority**: mejora el tiempo de respuesta y demuestra el uso de la caché, pero la landing funciona sin ella.

**Independent Test**: editar el precio de un plan y recargar la landing; medir la landing con la caché activa y desactivada.

**Acceptance Scenarios**:

1. **Given** el catálogo en caché, **When** un visitante abre la landing, **Then** los planes no se consultan en la base de datos.
2. **Given** el Súper Admin que crea, edita, oculta, reordena o marca como recomendado un plan, **When** guarda, **Then** la siguiente carga de la landing muestra el cambio.
3. **Given** una falla de Redis al leer o guardar el catálogo en caché, **When** un visitante abre la landing, **Then** ve los planes leídos de MySQL, sin que esa falla le llegue como error.
4. **Given** la medición con y sin caché, **When** termina, **Then** queda registrada con mediana y percentil 95 de cada caso.

---

### User Story 6 - Rendimiento real de la landing (Priority: P3)

Con el sitio desplegado, con dibujado en el servidor y compresión, el equipo vuelve a medir la landing y deja el resultado por escrito, cumpla o no.

**Why this priority**: cierra una medición pendiente de la 002; no bloquea la operación.

**Independent Test**: correr Lighthouse móvil sobre `https://<DOMINIO>` y comparar con las metas de la 002.

**Acceptance Scenarios**:

1. **Given** la landing en producción, **When** se mide con las mismas condiciones de la 002 (móvil, 3G lenta, 390 px), **Then** quedan registrados el tiempo hasta el contenido útil, el peso sin tipografías y si cumplen la meta.

---

### Edge Cases

- Una migración incompatible con la versión anterior: la vuelta atrás no revierte migraciones, así que un cambio destructivo se reparte en dos despliegues (primero agregar, luego quitar).
- El primer despliegue no tiene versión anterior: si la salud falla, el flujo queda en rojo y no hay a dónde volver; el sitio aún no está anunciado.
- Un visitante con la página abierta durante un despliegue: en su siguiente navegación recibe la versión nueva con una recarga completa, sin error.
- Las sesiones abiertas sobreviven a un despliegue: nadie pierde su sesión por publicar una versión.
- Cloudflare agrega o cambia rangos de IP: hay un procedimiento documentado para actualizar la lista; si no se actualiza, el nuevo rango no llega al servidor.
- Se pierde la conexión SSH a mitad del despliegue: la versión activa no cambia hasta el paso de activación, que es atómico; los restos de la versión a medias se limpian en el siguiente despliegue.
- El disco se llena con versiones, registros o respaldos locales: se conserva un número limitado de versiones, los registros rotan y el respaldo local temporal se borra tras subirlo.
- Se despliega durante un cierre de convocatoria (cuando exista esa función): el despliegue no corta el servicio; el reloj de la decisión sigue siendo el de la base de datos.
- Un cambio de estructura del catálogo en una versión nueva: la caché escrita por la versión anterior no se reutiliza.
- La presión de memoria en la caché no descarta trabajos en cola ni sesiones.
- Un respaldo sigue conteniendo datos ya anonimizados hasta que vence su retención (máximo 30 días).
- El correo falla o el proveedor está caído: los trabajos se reintentan y los definitivamente fallidos quedan registrados para el operador.
- Se pide salud a través del borde: la respuesta nunca se sirve desde caché.
- La variable del registro falta o tiene un valor no reconocido en producción: el registro queda cerrado.
- Tras la demo se vuelve a cerrar el registro: las cuentas creadas con datos ficticios siguen existiendo y pueden iniciar sesión.
- Se cambia el dominio configurado: el dominio anterior redirige de forma permanente al nuevo; las sesiones abiertas se pierden y las llaves de acceso registradas con el dominio anterior dejan de servir (están ligadas a él), así que esas cuentas entran con contraseña y doble factor y registran otra llave.

## Requirements _(mandatory)_

### Functional Requirements

**Publicación y borde**

- **FR-001**: MuniCAS MUST responder en `https://<DOMINIO>`, el dominio configurado en `APP_URL`, con un certificado válido y redirigir HTTP a HTTPS.
- **FR-002**: Si el dominio configurado es un dominio raíz, `www.<DOMINIO>` MUST redirigir de forma permanente a `https://<DOMINIO>`, conservando ruta y consulta. En un subdominio no se publica variante `www`.
- **FR-003**: La conexión entre Cloudflare y el servidor MUST ir cifrada y con el certificado de origen validado (modo Full strict).
- **FR-004**: La landing y el inicio de sesión MUST entregar su contenido dibujado desde el servidor. Si ese proceso no está disponible, las páginas MUST seguir funcionando dibujadas en el navegador.
- **FR-005**: El borde MUST comprimir con Brotli y guardar en caché solo recursos estáticos versionados. El HTML, las respuestas con sesión y la verificación de salud MUST NOT guardarse en la caché del borde.
- **FR-005a**: Toda respuesta HTTPS del sitio, incluidas las de error, las redirecciones y los recursos estáticos, MUST llevar las cabeceras de seguridad que promete RNF-10, definidas en la plantilla de Nginx: `Strict-Transport-Security` (HSTS), `X-Content-Type-Options: nosniff`, una política de marcos que impida mostrar el sitio dentro de páginas ajenas (`X-Frame-Options` y `frame-ancestors`) y una política de referencia (`Referrer-Policy`). La verificación MUST estar en la guía de puesta en marcha.
- **FR-006**: La aplicación MUST correr en modo producción, sin información de depuración visible, y las funciones que dependen del dominio (cookies seguras, llaves de acceso, enlaces en correos) MUST funcionar con el dominio configurado.
- **FR-006a**: Cambiar el dominio configurado, por ejemplo al migrar a un dominio propio, MUST requerir solo configuración: `APP_URL` y las variables de correo y contacto, los registros DNS, el certificado de origen y la plantilla de Nginx generada con el nuevo dominio. MUST NOT requerir cambios de código. El procedimiento MUST estar documentado, incluida la redirección permanente del dominio anterior y el efecto sobre las llaves de acceso ya registradas.
- **FR-007**: La aplicación MUST identificar la IP real del visitante detrás de Cloudflare, de modo que los límites por IP existentes (inicio de sesión, solicitudes de demo) distingan visitantes, y MUST confiar en ese dato solo cuando la petición viene de Cloudflare.

**Endurecimiento del servidor**

- **FR-008**: El servidor MUST atender tráfico web solo desde los rangos de IP publicados por Cloudflare. El procedimiento para actualizar esa lista MUST estar documentado.
- **FR-009**: El acceso SSH MUST ser solo con llave, sin contraseña y sin entrada directa como root. El despliegue MUST usar un usuario sin privilegios de root.
- **FR-010**: El firewall MUST rechazar por defecto todo lo que no sea web y SSH; la base de datos y el servicio de caché MUST NOT ser accesibles desde Internet.
- **FR-011**: Los orígenes con intentos de acceso fallidos repetidos MUST bloquearse temporalmente.
- **FR-012**: El servidor MUST mantener su reloj sincronizado por NTP (Principio II) y operar en UTC.
- **FR-013**: La base de datos MUST tener un límite de memoria de como máximo 4 GB, para que los demás servicios de la misma máquina no se queden sin memoria.
- **FR-014**: Separar la base de datos a otra máquina MUST requerir solo cambios de variables de entorno, incluida la conexión de lectura y escritura. El procedimiento MUST estar documentado.

**Despliegue continuo**

- **FR-015**: Cada fusión a main MUST ejecutar las verificaciones completas del repositorio y desplegar solo si todas pasan.
- **FR-016**: Cada versión MUST prepararse aparte y activarse con un cambio atómico, sin interrumpir las peticiones en curso.
- **FR-017**: Las migraciones MUST ejecutarse antes de activar la versión; si fallan, la versión MUST NOT activarse.
- **FR-018**: Cada despliegue MUST dejar en caché la configuración, las rutas y las vistas, y reiniciar las colas y el dibujado en el servidor.
- **FR-019**: Tras activar la versión, el flujo MUST comprobar por la URL pública una ruta de salud que confirme que la aplicación responde y alcanza la base de datos y la caché, con reintentos durante un máximo de 60 segundos. La ruta MUST NOT revelar detalles internos.
- **FR-020**: Si la comprobación falla, el flujo MUST volver automáticamente a la versión anterior y quedar marcado como fallido, de modo que el equipo reciba el aviso.
- **FR-021**: Las migraciones MUST ser compatibles con la versión anterior de la aplicación, porque la vuelta atrás no las revierte. La regla MUST estar documentada.
- **FR-022**: Los despliegues MUST ejecutarse de a uno.
- **FR-023**: MUST conservarse al menos las 5 últimas versiones para volver atrás; los datos persistentes y la configuración del servidor MUST compartirse entre versiones.
- **FR-024**: El despliegue manual de emergencia y la vuelta atrás MUST estar documentados y probados al menos una vez.
- **FR-025**: El flujo MUST dejar preparado el despliegue de Workers con wrangler, inactivo mientras no exista un Worker en el repositorio y sin agregar dependencias a la aplicación. Esta spec MUST NOT implementar ningún Worker ni usar D1.

**Procesos en segundo plano**

- **FR-026**: Los procesadores de cola y el programador de tareas MUST estar siempre activos y reiniciarse solos ante una caída o un reinicio del servidor, en un máximo de 1 minuto.
- **FR-027**: Reiniciar las colas MUST NOT perder trabajos pendientes ni cortar los que están en curso. Los trabajos que fallen definitivamente MUST quedar registrados para el operador.

**Secretos**

- **FR-028**: Ningún secreto MUST estar en el repositorio ni en su historial. La configuración de producción MUST vivir solo en el servidor, con lectura restringida, y los secretos del despliegue solo en GitHub.
- **FR-029**: Las contraseñas y llaves MUST manejarlas únicamente las personas responsables; MUST NOT aparecer en el chat ni en archivos del repositorio. La documentación se refiere a ellas solo por su nombre.

**Respaldos**

- **FR-030**: La base de datos MUST respaldarse a diario en la madrugada de Lima, de forma consistente y sin interrumpir el servicio, cifrada antes de salir del servidor y guardada en un bucket privado de Cloudflare R2, sin dependencias nuevas en la aplicación.
- **FR-030a**: Los archivos que la aplicación guarda en el servidor (`shared/storage/app`, hoy los logos de las municipalidades) MUST respaldarse en la misma corrida, cifrados con la misma llave, en el mismo bucket y con la misma retención que la base de datos (FR-031). La prueba de restauración MUST comprobar también esos archivos.
- **FR-031**: Los respaldos MUST tener retención diaria y semanal: 7 diarios y 4 semanales, ninguno por más de 30 días (plazos configurables), y MUST eliminarse automáticamente al vencer.
- **FR-032**: La llave para descifrar MUST guardarse fuera del servidor y fuera de R2, de modo que siga disponible si el servidor se pierde.
- **FR-033**: Un respaldo fallido MUST avisar al operador el mismo día.
- **FR-034**: La restauración MUST estar documentada y probada al menos una vez en una base separada de producción, registrando el resultado y la duración.

**Correo**

- **FR-035**: El correo saliente MUST enviarse por un proveedor SMTP real desde una dirección del dominio configurado; cambiar de proveedor MUST requerir solo cambios de configuración.
- **FR-036**: El dominio configurado MUST publicar sus propios SPF, DKIM y DMARC (en un subdominio, a nombre del subdominio), y los mensajes enviados MUST aprobar los tres.
- **FR-037**: La dirección de contacto publicada en la landing y la política de privacidad (FR-022b de la 002) MUST poder recibir correo.

**Datos en producción**

- **FR-038**: Producción MUST NOT contener datos personales reales de postulantes hasta que exista un acuerdo de tratamiento de datos. Para hacerlo cumplir, el registro de postulantes MUST tener un interruptor por variable de entorno (abierto o cerrado): sin definirla, MUST estar cerrado en producción y abierto en local y en pruebas.
- **FR-038a**: Con el registro cerrado, la página de registro y su envío MUST NOT crear cuentas, también ante un envío directo sin pasar por el formulario, y MUST mostrar en tuteo «El registro de postulantes abrirá pronto». La landing y el inicio de sesión MUST NOT ofrecer «Crear cuenta». El ingreso del personal por invitación y el inicio de sesión MUST NOT verse afectados.
- **FR-038b**: Con el registro abierto en producción, por ejemplo para la demo de la presentación, la página de registro MUST mostrar el aviso «usa solo datos ficticios». La apertura es temporal y el procedimiento para abrir y volver a cerrar MUST estar documentado.
- **FR-038c**: El comportamiento MUST cubrirse con pruebas automáticas en los dos estados del interruptor.
- **FR-039**: La primera puesta en marcha MUST cargar solo los datos iniciales de planes y crear el Súper Admin con el procedimiento documentado; MUST NOT cargar usuarios ni datos de prueba.

**Caché del catálogo**

- **FR-040**: El catálogo público de planes MUST servirse desde Redis.
- **FR-041**: Toda creación o edición de un plan que afecte al catálogo (precio, datos, visibilidad, orden o recomendado) MUST invalidar la caché después de confirmarse el cambio, de modo que la siguiente carga lo muestre (SC-004 de la 002). La caché MUST rellenarse con datos del Primary y tener además un vencimiento como red de seguridad.
- **FR-042**: Si Redis falla al leer o guardar el catálogo en caché, el catálogo MUST leerse de MySQL sin que esa falla llegue como error al visitante. El requisito se limita a la caché: las sesiones también viven en Redis, así que Redis MUST estar supervisado y reiniciarse solo; una caída total mientras se recupera afecta a todas las páginas con sesión.
- **FR-043**: La caché del catálogo MUST poder desactivarse por configuración, para medir.
- **FR-044**: El tiempo de respuesta de la landing MUST medirse con y sin caché en las mismas condiciones, con al menos 100 peticiones por caso, y registrarse la mediana y el percentil 95.

**Medición y restricciones**

- **FR-045**: Lighthouse MUST volver a medirse sobre la landing desplegada contra las metas de rendimiento de la 002 (SC-003 en su `spec.md`: contenido útil en menos de 3 s en 3G lenta y menos de 500 KB sin tipografías; la verificación manual de la 002 lo llama SC-002), con la mediana de 3 corridas, y el resultado MUST registrarse cumpla o no.
- **FR-046**: Esta feature MUST NOT agregar dependencias de Composer o npm sin aprobación.
- **FR-047**: Las pruebas automáticas MUST NOT requerir Redis, dibujado en el servidor ni R2.

### Key Entities _(include if feature involves data)_

- **Versión desplegada**: una copia inmutable de la aplicación, identificada por su commit; una sola está activa y las anteriores permiten volver atrás.
- **Respaldo**: copia cifrada de la base de datos y de los archivos del servidor (`storage/app`), con fecha, ubicación en el bucket y vencimiento.
- **Catálogo público en caché**: copia de los planes visibles, sin datos de municipalidades ni personales; no pertenece a ningún tenant.

## Success Criteria _(mandatory)_

### Measurable Outcomes

- **SC-001**: El sitio se abre con conexión segura válida desde redes externas, y el 100 % de las variantes de dirección probadas (http, www, con ruta y consulta) terminan en la dirección principal.
- **SC-002**: La landing y el inicio de sesión muestran su contenido principal sin ejecutar JavaScript.
- **SC-003**: El 100 % de los intentos directos al servidor sin pasar por Cloudflare, por contraseña o como root se rechazan.
- **SC-004**: Una fusión a main llega a producción en menos de 20 minutos sin intervención manual.
- **SC-005**: Durante un despliegue, con una petición por segundo a la landing, 0 peticiones fallan.
- **SC-006**: Ante una versión defectuosa, el sitio vuelve a la versión anterior en menos de 2 minutos desde la activación.
- **SC-007**: Tras la caída forzada de cada proceso en segundo plano y tras un reinicio del servidor, todos vuelven a funcionar en menos de 1 minuto, sin intervención, en el 100 % de las pruebas.
- **SC-008**: Una revisión de todo el historial del repositorio encuentra 0 secretos.
- **SC-009**: Durante 7 días seguidos hay un respaldo por día, y la restauración del último recupera el 100 % de las tablas y filas comparadas; nunca se pierden más de 24 horas de datos.
- **SC-010**: Los correos de prueba a Gmail y Outlook llegan a la bandeja de entrada, con SPF, DKIM y DMARC aprobados.
- **SC-011**: Un cambio de plan se ve en la siguiente carga de la landing en el 100 % de los casos, y queda publicada la comparación con y sin caché; con caché el tiempo no es peor que sin ella.
- **SC-012**: El resultado de la landing desplegada frente a las metas de la 002 queda registrado por escrito, indicando si cumple o no.
- **SC-013**: Con el registro cerrado, el 100 % de los intentos de registro, incluidos los envíos directos, terminan sin crear ninguna cuenta.
- **SC-014**: El 100 % de las respuestas revisadas (landing, inicio de sesión, un error 404 y un recurso de `/build/`) llevan todas las cabeceras de seguridad de FR-005a (las cinco de `contracts/rutas-http.md`).

## Assumptions

- La cuenta de Cloudflare, el VPS, el dominio y el proveedor SMTP los gestiona el usuario. El dominio ya existe y no se compra: MuniCAS usa un subdominio suyo. Si la zona de Cloudflare la comparten otros sitios del usuario, los ajustes de esta spec se limitan al subdominio con reglas por nombre de host cuando Cloudflare lo permite; los que son de toda la zona se documentan como tales; todo paso que requiera credenciales lo ejecuta el usuario.
- El proveedor SMTP se elige antes de implementar la parte de correo; los requisitos no dependen de cuál sea.
- Además del usuario de despliegue habrá una cuenta personal de administración, con llave SSH y sudo con contraseña, porque sin root por SSH alguien debe poder administrar el servidor; la consola de Contabo queda como último recurso.
- Cerrar el registro en producción es una excepción temporal a la regla de `AGENTS.md` («el registro público de Fortify queda ACTIVO»); se registra como decisión en `research.md` del plan. Con el registro abierto (local y pruebas) el inicio de sesión conserva su enlace «Crear cuenta», como en la 002.
- El puerto SSH sigue abierto a Internet porque las IP de GitHub Actions cambian; lo protegen la llave única y el bloqueo por intentos fallidos.
- Producción usa Redis para caché, colas y sesiones, como fija el stack de la constitución; `.env.example` sigue siendo el de desarrollo.
- El límite de 4 GB para la base de datos es un valor inicial para 8 GB compartidos; se ajustará con la semana de carga.
- La retención de 7 diarios y 4 semanales es un valor inicial. Los datos anonimizados permanecen en respaldos anteriores hasta su vencimiento.
- El aviso de respaldo fallido llega por correo al operador. El monitoreo general (paneles, alertas de disco, disponibilidad) queda fuera de alcance, salvo lo que esta spec pide.
- Las actualizaciones de seguridad del sistema operativo quedan con la configuración automática estándar de Ubuntu.
- La solicitud de demo sigue activa: recoge datos de funcionarios, no de postulantes, y ya tiene política de privacidad y plazo de conservación.
- El servidor está en Estados Unidos: el flujo transfronterizo de datos (Ley 29733) debe evaluarse dentro del acuerdo de tratamiento de datos, antes de admitir datos reales.
- Los requisitos de infraestructura se verifican con una lista de verificación manual, como en la 002, y no con Pest; esto y el nodo único frente al «Primary-Replica» de la constitución se justifican en `plan.md` (Principios V y VI). R2 cumple con el «almacenamiento compatible con S3» del stack.
- Fuera de alcance: alta disponibilidad, réplica de base de datos (semana de carga), pruebas E2E y k6, archivos de postulantes en R2 (spec de postulación) y el chatbot (spec propia).
