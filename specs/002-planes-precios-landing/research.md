# Research: Planes con precio, cambio de plan y landing comercial

No quedaron marcas `NEEDS CLARIFICATION`: la spec se aclaró el 2026-10-31 (conservación de demos, descripción y recomendado, ahorro calculado, IGV incluido, 3 s de anti-spam, sin correo al solicitante). Este documento fija las decisiones técnicas que la spec dejó abiertas. Se numeran desde R-21 para no chocar con los R-01 a R-20 de la feature 001, que siguen vigentes.

## R-21 Dinero: céntimos enteros, IGV incluido y formato único (FR-001, FR-001b, FR-003)

- **Decisión**: los precios se guardan como `unsigned int` en céntimos (`precio_mensual_centimos`, `precio_trimestral_centimos`, `precio_anual_centimos` en `planes` y `precio_pactado_centimos` en `municipalidades` y en las solicitudes). Son montos finales con IGV; el impuesto no se calcula ni se guarda.
- **Entrada**: el Súper Admin escribe soles (`1680`, `1680.5`, `1680,50`). `GuardarPlanRequest::prepareForValidation()` cambia la coma decimal por punto y quita espacios; la regla es `regex:/^\d{1,7}(\.\d{1,2})?$/` con mensaje propio (más de dos decimales, negativo o vacío ⇒ campo y motivo, FR-003) y `> 0` tras convertir. La conversión a céntimos es por cadenas (parte entera × 100 + decimales rellenados a 2), nunca con `float`.
- **Salida**: formato «S/ 2,900.00 · incluye IGV»: coma para miles y punto decimal, el mismo que usan el SIAF y las órdenes de servicio que ya conoce el personal municipal. Variante corta para la landing: omite «.00» cuando los céntimos son 0 («S/ 2,900»); con céntimos se muestra completo («S/ 1,680.50»). En el frontend, `resources/js/lib/moneda.ts` (`formatearSoles(centimos)` y `formatearSolesCorto(centimos)`), probado con `vp test` como `fecha.ts`; en el servidor (correos), `App\Services\FormatoDeSoles::formatear(int $centimos)` y `formatearCorto(int $centimos)`, probados con Pest. El formato se construye por cadenas desde los céntimos enteros; no se usa `Intl.NumberFormat` para que el resultado no dependa de los datos de localización del navegador ni del servidor.
- **Alternativas**: `decimal(10,2)` (redondeos con `float` en PHP y JS); paquete de dinero (dependencia nueva, Principio V).

## R-22 Planes: descripción, recomendado, visibilidad, orden y edición concurrente (FR-001, FR-001a, FR-002, FR-004, FR-008)

- **Columnas nuevas** en `planes`: `descripcion` (varchar 120, obligatoria), `recomendado` (bool), `visible` (bool), `orden` (smallint unsigned), los tres precios y `version` (unsigned int, empieza en 1).
- **Un solo recomendado (FR-001a)**: lo garantiza MySQL con una columna generada `recomendado_unico` = `IF(recomendado, 1, NULL)` con `UNIQUE` (MySQL admite varios `NULL`), más un `CHECK (recomendado = 0 OR visible = 1)`. La acción `GuardarPlan` quita la marca al plan que la tenía en la misma transacción y audita ambos cambios (`plan.actualizado` del anterior con `recomendado: true → false`). Ocultar el plan recomendado le quita la marca en la misma operación.
- **Edición concurrente (FR-008)**: bloqueo optimista. El formulario envía la `version` que leyó; `GuardarPlan` actualiza con `Plan::whereKey($id)->where('version', $version)->update([... 'version' => $version + 1])`. Si afecta 0 filas responde un error de validación en `version`: «Otra persona cambió este plan mientras lo editabas. Recarga la página para ver los valores actuales.». No se pierde el cambio del primero ni se bloquean filas.
- **Eliminación (FR-004)**: se añade `DELETE /admin/planes/{plan}` (hoy no existe). La Policy `delete` exige que el plan no tenga municipalidades ni solicitudes de cambio que lo refieran; además las FK `restrictOnDelete` lo impiden en MySQL. Si está referido, el mensaje dice que solo puede ocultarse. Se audita `plan.eliminado`.
- **Auditoría (FR-005)**: `plan.creado`, `plan.actualizado` (con `antes`/`despues` solo de los campos modificados, precios en céntimos) y `plan.eliminado`, con `tenant_id` nulo como en la 001.
- **Carga inicial (FR-006)**: `PlanSeeder` (idempotente con `updateOrCreate` por nombre) fija descripciones, precios, `visible`, `orden` 1/2/3 y Estándar como recomendado, conservando los límites de la 001 (Provincial sigue con 50 usuarios; el prototipo muestra 40 solo como ejemplo).
- **Migración de datos existentes**: la migración añade los precios con los valores de la carga inicial para los tres planes por nombre; cualquier otro plan existente recibe los precios del Básico y `visible = false`, para que el Súper Admin los revise antes de mostrarlos. `descripcion` se rellena con «Plan por revisar» en ese caso.

## R-23 Plan contratado de la municipalidad (FR-009, FR-010)

- **Decisión**: columnas `periodo` (enum `mensual`, `trimestral`, `anual`) y `precio_pactado_centimos` en `municipalidades`. Una sola acción fija los tres valores: `App\Actions\Municipalidades\AsignarPlan::ejecutar(Municipalidad, Plan, PeriodoContratado, origen)`, que copia el precio vigente del plan para ese periodo. La usan el alta (`RegistrarMunicipalidad`, ahora con `periodo` obligatorio), la edición directa del Súper Admin (`ActualizarMunicipalidadRequest` añade `periodo`; si cambian plan o periodo se llama a `AsignarPlan`) y la aprobación de un cambio (R-25). Se audita `municipalidad.plan_cambiado` con plan, periodo y precio antes y después.
- **Precio de lista vs. pactado**: editar el precio de un plan no toca `municipalidades` (FR-009). El Súper Admin puede asignar planes ocultos; RRHH solo puede pedir visibles.
- **Datos existentes**: la migración deja `periodo = anual` y `precio_pactado_centimos` = precio anual vigente del plan (Assumptions de la spec).
- **Enum** `PeriodoContratado` con `meses()` (1, 3, 12), `factorAnual()` (12, 4, 1), `columnaDePrecio()` y `etiqueta()`.

## R-24 Ahorro calculado (FR-012a)

- **Decisión**: lo calcula el servidor con enteros: `N = intdiv(100 × (mensual × meses − precio), mensual × meses)` para trimestral (3) y anual (12); si `N ≤ 0` se envía `null` y la tarjeta no muestra texto. Va como prop junto a cada precio para que el selector de periodo cambie sin otra petición. Con los datos iniciales: anual 16 % en los tres planes; trimestral 4 % (Básico) y 5 % (Estándar y Provincial).
- **Alternativa**: calcularlo en React (duplicaría la fórmula y no se probaría con Pest).

## R-25 Solicitud de cambio de plan: unicidad, carreras y aplicación (FR-023 a FR-032)

- **Modelo**: `SolicitudCambioPlan` con `BelongsToTenant` (se añade al dataset `modelos_con_tenant`). Guarda una copia de plan, periodo y precio actuales al enviar, y el precio aplicado al aprobar.
- **Una pendiente por municipalidad (FR-025)**: columna generada `pendiente_por_tenant` = `IF(estado = 'pendiente', tenant_id, NULL)` con `UNIQUE`. `SolicitarCambioPlan` inserta y, si MySQL lanza `UniqueConstraintViolationException`, responde «Ya hay una solicitud de cambio de plan pendiente». Dos envíos simultáneos: solo uno entra, sin bloqueos.
- **Combinación igual a la actual**: se rechaza en el FormRequest comparando con `plan_id` y `periodo` leídos del Primary.
- **Municipalidad no activa (FR-026)**: suspendida ⇒ el middleware `solo.lectura` ya bloquea el `POST` (403 o toast); de baja ⇒ no entra. La acción vuelve a comprobar `estaActiva()` por defensa en profundidad.
- **Resolver una sola vez (FR-027)**: `ResolverCambioPlan` hace, en una transacción sobre el Primary, `SolicitudCambioPlan::whereKey($id)->where('estado', 'pendiente')->update([...])`; 0 filas ⇒ «La solicitud ya fue resuelta». La retirada usa la misma sentencia condicional.
- **Aprobación atómica (FR-026, FR-028)**: dentro de la misma transacción, `Municipalidad::whereKey($tenant)->where('estado', 'activa')->update([plan_id, periodo, precio_pactado_centimos])`; 0 filas ⇒ excepción y rollback («La municipalidad no está activa; la solicitud solo puede rechazarse»). No hace falta `lockForUpdate()`: la sentencia condicional es suficiente, y si una alta de usuario tiene la fila bloqueada (R-08 de la 001), la aprobación espera y los nuevos límites rigen desde la siguiente operación.
- **Precio que se aplicará**: la pantalla muestra el precio vigente y los límites que quedarían superados (`MetricasDeUso` frente a los límites del plan solicitado). El formulario envía `precio_esperado_centimos`; si al aprobar el precio vigente es otro (el Súper Admin cambió el plan en otra pestaña), se rechaza con «El precio del plan cambió desde la solicitud. Verificar el nuevo monto antes de aprobar.» (texto original «… revisa el nuevo monto …» cambiado a trato neutro por FR-038: el panel no tutea; decisión del usuario en la implementación de T198).
- **Hora**: `enviada_en`, `resuelta_en` y `retirada_en` se fijan con `RelojDeBaseDeDatos` inyectado (`$this->reloj->ahora()`; `ahora()` es un método de instancia).
- **Observación y comentario (pendiente menor resuelto)**: ambos texto plano de 1 a 1 000 caracteres; la observación es obligatoria al rechazar y no se admite al aprobar. Se muestran escapados (React no interpreta HTML).
- **Correo (FR-030)**: notificación `CambioPlanResuelto` a cada RRHH activo, `ShouldQueue` + `ShouldDispatchAfterCommit`, `ConTenant` con `tenantId` de la municipalidad. Una falla de envío reintenta en la cola sin revertir.
- **Auditoría (FR-031)**: `cambio_plan.solicitado`, `cambio_plan.retirado`, `cambio_plan.aprobado` (plan y periodo antes/después y precio aplicado) y `cambio_plan.rechazado`, con el `tenant_id` de la municipalidad y sin comentario ni observación en `detalle`.
- **Pantalla «Mi plan» de RRHH**: muestra el plan propio y los planes visibles. Esto relaja la regla de la 001 (T061: «RRHH no lee el catálogo global») solo para datos que ya son públicos en la landing (planes visibles) y para el plan de su propia municipalidad; la prueba de la 001 se ajusta para seguir prohibiendo `/admin/planes` y los planes ocultos ajenos.

## R-26 Solicitud de demostración: anti-spam, límite y estados (FR-017 a FR-022b)

- **Modelo**: `SolicitudDemo`, dato de plataforma sin `tenant_id` (como `Plan`), fuera de `BelongsToTenant`.
- **Campos y largos (FR-017)**: `nombre` 150, `cargo` 100, `municipalidad_declarada` 200, `correo` 255 (normalizado a minúsculas), `celular` opcional `^9\d{8}$`, `mensaje` 2 000; aceptación obligatoria de la política con `politica_aceptada_en` y `politica_version`.
- **Sin correo al solicitante (FR-017a)**: el envío no despacha notificaciones; una prueba lo verifica con `Notification::fake()` y `Mail::fake()`.
- **Límite (FR-018)**: limitador `demo` con `RateLimiter::for` y dos límites: 3 por hora por IP y 3 por hora por correo normalizado. Al superarlo responde 429 con el tiempo de espera en minutos, en español. Cuenta todos los envíos, incluidos los descartados por el anti-spam.
- **Anti-spam (FR-019)**: (1) campo trampa `sitio_web`, oculto con CSS fuera de pantalla, `tabindex="-1"`, `autocomplete="off"` y `aria-hidden="true"` en su contenedor; (2) marca de carga: el controlador de la landing envía `marca = Crypt::encryptString((string) REQUEST_TIME)`. Al recibir, si la trampa trae texto, la marca falta, no se puede descifrar o pasaron menos de `config('municas.demo_segundos_minimos')` (3) segundos, se descarta sin guardar ni auditar y se responde exactamente igual que un envío válido (mismo redirect y mismo toast). La hora es de PHP (`$request->server('REQUEST_TIME')`), como la inactividad de sesión de R-19: no es hora de negocio, y así se respeta la prueba de arquitectura que prohíbe `now(` en `app/`. El cifrado de Laravel autentica el contenido (no se puede alterar sin la clave).
- **Estados (pendiente menor resuelto)**: enum `EstadoSolicitudDemo` = `pendiente`, `atendida`, `descartada`. El Súper Admin puede **descartar** una pendiente que pasó los filtros pero es spam: pide confirmación, cambia el estado y, en la misma transacción, anonimiza la solicitud (minimización de datos, Ley 29733), porque no hay motivo para conservar datos de contacto de un envío no legítimo. Se audita `demo.descartada` con el identificador. Una descartada no vuelve a pendiente.
- **Atender (FR-020)**: nota opcional de hasta 1 000 caracteres; se audita `demo.atendida`. Una anonimizada pendiente puede atenderse (edge case).
- **Auditoría (FR-021, FR-022b)**: `demo.recibida`, `demo.atendida`, `demo.descartada`, `demo.anonimizada` (manual) y `demo.anonimizacion_programada` (con `cantidad` e `ids`); `tenant_id` nulo; nunca nombre, correo, celular ni mensaje. El actor de `demo.recibida` y de la tarea programada es nulo.

## R-27 Conservación y anonimización programada (FR-022, FR-022a)

- **Decisión**: comando `municas:anonimizar-demos`, programado en `routes/console.php` con `Schedule::command('municas:anonimizar-demos')->dailyAt('03:00')->timezone('America/Lima')->withoutOverlapping()`. Calcula el límite con la hora de la BD: `$limite = $reloj->ahora()->subMonthsNoOverflow(config('municas.demo_conservacion_meses'))` (12; `RelojDeBaseDeDatos $reloj` inyectado en `handle()`; sin desbordamiento de mes, igual que `INTERVAL n MONTH` de MySQL) y anonimiza con `SolicitudDemo::whereNull('anonimizada_en')->where('recibida_en', '<=', $limite)`, en lotes con `chunkById`. Vacía `nombre`, `cargo`, `correo`, `celular` y `mensaje` y fija `anonimizada_en` con la hora de la BD.
- **Repetible y recupera días perdidos**: el filtro `anonimizada_en IS NULL` hace que una segunda ejecución no cambie nada, y como compara con «hoy menos 12 meses», un día sin ejecutar se recupera en la siguiente. Cada ejecución se audita, también con `cantidad: 0`.
- **Manual (FR-022a)**: `AnonimizarSolicitudDemo` (la misma lógica, para una solicitud), con diálogo de confirmación; si ya estaba anonimizada responde «Esta solicitud ya estaba anonimizada» sin auditar de nuevo.
- **Integridad**: `CHECK ((nombre IS NOT NULL AND cargo IS NOT NULL AND correo IS NOT NULL AND mensaje IS NOT NULL) OR anonimizada_en IS NOT NULL)`, como en `postulantes` (R-18).
- **Pruebas**: la antigüedad se fija con la BD (`UPDATE solicitudes_demo SET recibida_en = CURRENT_TIMESTAMP(6) - INTERVAL 12 MONTH - INTERVAL 1 SECOND` en la prueba), no con `travelTo()`; se prueba que el comando está programado con `Schedule::events()`.
- **Alternativa**: job en cola despachado por el scheduler (más piezas sin beneficio; el volumen es bajo).

## R-28 Landing pública y «Ir a mi panel» (FR-011 a FR-016)

- **Ruta**: `GET /` pasa de `Route::inertia('/', 'welcome')` a `LandingController` (página `landing.tsx`; `welcome.tsx` se elimina). Props: planes visibles (lectura, puede ir a la réplica), `precios_referenciales`, `marca` anti-spam, versión de la política, meses de conservación, correo de contacto y `inicio` (ver abajo). Mismo layout público de la 001, sin barra lateral.
- **«Ir a mi panel» (FR-014)**: el servidor envía `inicio: 'postulante' | 'panel' | null` y React elige la función de Wayfinder (`postulante.perfil.show` o `dashboard`; el Súper Admin llega al resumen porque `InicioSegunRol` lo redirige desde `/dashboard`); no hay URLs escritas a mano (Regla 8).
- **Precios referenciales (FR-007)**: `config('municas.precios_referenciales')` desde `MUNICAS_PRECIOS_REFERENCIALES` (por defecto `true`). Aplica a la landing; el panel no lo muestra.
- **Accesibilidad (FR-015)**: selector de periodo como `ToggleGroup` de Radix ya instalado (`type="single"`, `aria-label`, anuncia el elegido); preguntas frecuentes con `Collapsible` ya instalado (`aria-expanded`); menú compacto en móvil con `Sheet`/`Dialog` ya instalados. Las vistas del producto llevan la etiqueta visible «Datos de ejemplo» y `aria-hidden` en sus partes decorativas, con un resumen en texto para lectores de pantalla.
- **Peso (FR-016, SC-003)**: sin imágenes de foto ni video; vistas dibujadas con componentes. La página se carga como su propio _chunk_ de Vite. Se mide con Lighthouse de Chrome (sin dependencias) en modo móvil con «Slow 3G».
- **Tipografía**: `@fontsource/instrument-serif` (única dependencia nueva, aprobada por el usuario) importando solo `400-italic.css` desde `landing.tsx` y `auth/login.tsx`, para no cargarla en el panel. Colores nuevos de la landing (`#CFE5E6`, `#F4F5F4`, `#1F4A4F`) se añaden como variables CSS en `resources/css/app.css` (`--landing-lienzo`, `--landing-contenedor`, `--landing-contraste`), no como literales en componentes (Principio VIII).
- **Portal de convocatorias**: el enlace «Ver convocatorias abiertas» se omite mientras no exista la ruta (`/convocatorias`).
- **Slugs reservados**: la nueva ruta de primer nivel `demo` se añade a `config('municas.slugs_reservados')`; la prueba de paridad de la 001 lo exige.

## R-29 Resumen del Súper Admin (FR-033 a FR-036)

- **Ruta**: `GET /admin` (`admin.inicio`, `Admin\ResumenController`). `/dashboard` redirige al Súper Admin a `admin.inicio`: el middleware `PostulanteAlPerfil` se generaliza como `InicioSegunRol` (postulante ⇒ perfil, Súper Admin ⇒ resumen, personal ⇒ sigue). Así el destino de Fortify (`home => /dashboard`) no cambia y el inicio de RRHH y evaluadores sigue igual (US5 escenario 5).
- **Indicadores** (servicio `ResumenDePlataforma`, lecturas a la réplica, sin datos de postulantes):
    - Municipalidades activas: `COUNT` por estado.
    - Postulaciones del mes: nuevo puerto `PostulacionesDelPeriodo::contar(CarbonImmutable $desde, CarbonImmutable $hasta): int` con adaptador por defecto `SinPostulaciones` (devuelve 0). Los límites del mes salen de `RelojDeBaseDeDatos` inyectado (`$this->reloj->ahora()`) convertido a `America/Lima`, inicio de mes, y de vuelta a UTC (FR-036).
    - Pendientes por tipo: `COUNT` de correcciones, eliminaciones, cambios de plan y demos en estado pendiente; cada cifra enlaza a su lista (`admin.correcciones.index`, `admin.eliminaciones.index`, `admin.cambios-plan.index?estado=pendiente`, `admin.demos.index?estado=pendiente`).
    - Ingreso anual estimado (FR-034): tres sumas de `precio_pactado_centimos` de municipalidades activas por periodo, multiplicadas por `factorAnual()`; rotulado «estimado».
    - Distribución por plan: `Plan::withCount` de municipalidades activas.
    - Tabla: `MetricasDeUso::porMunicipalidades` (ya existe) más plan y periodo, paginada de 20.
- **Fuera de alcance del resumen**: el gráfico de postulaciones por mes y la variación «frente al mes anterior» del prototipo, porque la postulación no existe y FR-033 no los pide; se añaden con la feature de postulaciones.

## R-30 Inicio de sesión rediseñado (FR-037)

- **Decisión**: solo cambian `resources/js/pages/auth/login.tsx` y un layout de dos columnas (`layouts/auth/auth-dos-columnas-layout.tsx`). Los campos, sus nombres, la acción de Fortify, passkeys, el enlace de registro y los mensajes no cambian. Las pruebas de la 001 (`Auth/*`, `Acceso/*`) se ejecutan sin modificarlas (SC-009); se añade una prueba de que la página Inertia `auth/login` sigue recibiendo los mismos props.

## R-31 Pruebas de interfaz y accesibilidad

- **Decisión**: igual que en la 001 (Complexity Tracking), la accesibilidad, el foco, los anuncios y el desplazamiento horizontal se verifican por revisión manual con teclado, lector de pantalla y la auditoría de accesibilidad de Lighthouse en Chrome a 390, 768 y 1024 px (SC-002), sin dependencias nuevas. Lo verificable en el servidor tiene Pest (props de la landing, precios, ahorro, orden, «Ir a mi panel», anti-spam). `moneda.ts` tiene prueba con `vp test`.

## R-32 Auditoría de `demo.recibida` en una ruta pública sin contexto (FR-021)

- **Problema**: `POST /demo` es público y no tiene municipalidad ni contexto global. `Auditoria` usa `BelongsToTenant`, que falla cerrado, así que `demo.recibida` no puede escribirse en ese contexto.
- **Decisión**: `App\Actions\Demos\RegistrarSolicitudDemo` envuelve en `MunicipalidadActual::sinAislamiento()` **solo** la llamada al `Auditor` de `demo.recibida`. La creación de `SolicitudDemo` queda fuera porque no tiene tenant. La acción se agrega a la lista cerrada de llamadores de `sinAislamiento()`, vigilada por `tests/Arch/AislamientoTest.php`. Una prueba comprueba que, durante `POST /demo` y fuera de esa llamada, el contexto sigue sin definirse: una consulta a un modelo con tenant falla cerrado.
- **Alternativa rechazada**: agregar `demo.store` a `ContextoGlobal::RUTAS`, como `register.store`. No se usa porque la petición pública entera correría en contexto global. `ContextoGlobal::RUTAS` no cambia.

## R-33 `AsignarPlan` como única vía para el plan de una municipalidad (US4, amplía R-23 y R-25)

- **Decisión**: `App\Actions\Municipalidades\AsignarPlan` es la única clase que escribe `plan_id`, `periodo` y `precio_pactado_centimos` en `municipalidades`. `ejecutar()` sirve al alta y a la edición directa del Súper Admin; `ejecutarSiEstaActiva()` aplica una solicitud aprobada con la sentencia condicional `UPDATE … WHERE estado = 'activa'`, sin bloquear filas, y devuelve `false` sin cambiar ni auditar nada si no afectó filas. `ResolverCambioPlan` corre la aprobación dentro de una transacción: si la municipalidad ya no está activa lanza `ValidationException` (422 «La municipalidad no está activa; la solicitud solo puede rechazarse»), que revierte también la resolución de la solicitud.
- **Vigilancia**: `Municipalidad` no incluye esos campos en `#[Fillable]`, y una prueba de arquitectura (`tests/Arch/AsignarPlanTest.php`) falla si otra clase de `app/` los escribe (asignación de propiedad, `forceFill`, `fill`, `update`, `create` u otras escrituras con esas claves).

## R-34 Continuación del inicio de sesión en dos columnas (amplía R-30, FR-037)

- **Decisión**: el desafío de doble factor (`auth/two-factor-challenge`), «Olvidé mi contraseña» (`auth/forgot-password`) y restablecer contraseña (`auth/reset-password`) usan también `layouts/auth/auth-dos-columnas-layout.tsx`, porque son continuación del inicio de sesión. Sus campos, acciones y textos no cambian; el formulario va en una tarjeta blanca como en el login. Registro (`PublicoLayout`) y confirmar contraseña (`AuthLayout`) quedan como están. Una prueba (`resources/js/lib/layout-de-pagina.test.tsx`) fija el layout de cada pantalla de acceso.

## R-35 Prototipo `login-v3.html` como referencia del inicio de sesión (amplía R-30 y R-34, FR-037)

- **Decisión**: `docs/design/prototipo/v2/login-v3.html` reemplaza a `login-v2.html` como referencia visual de `auth-dos-columnas-layout.tsx` y de `auth/login.tsx`. Se implementa con los tokens y componentes del proyecto, sin copiar su CSS, y sin cambiar campos, acciones ni textos existentes; solo se agregan los textos nuevos del prototipo, en trato neutro (el separador de la llave de acceso conserva «O continuar con el correo»).
- **Logo**: variante `sobre-oscuro` de `LogoMuniCAS`, centrada y sin recuadro: emblema en un círculo blanco con doble aro dorado (104 px; 76 px en celular) y el nombre de 40 px (30 px) en blanco con «CAS» en dorado claro `#E2C17A` (7,2:1 sobre el verde; 5,6:1 en el punto más claro del degradado).
- **Panel**: texto alineado a la izquierda, degradados suaves dorado y salvia, cuadrícula tenue y el emblema como marca de agua decorativa (`aria-hidden`); etiqueta «Contratación CAS · D. Leg. 1057», titular con «al resultado» en Instrument Serif cursiva dorada, bajada, los tres beneficios en tarjetas con ícono y dos etiquetas al pie. En celular el panel se reduce a una **cabecera compacta arriba** (logo, etiqueta y titular) y el formulario va debajo: reemplaza el orden de T211 («en móvil el formulario va primero»).
- **Tarjeta del formulario**: el layout dibuja la tarjeta con título y descripción; el login añade el saludo «Hola de nuevo» en Instrument Serif, la llave de acceso dentro, campos y botón de 48 px, sombra en el botón y la línea «Conexión cifrada · el personal confirma con doble factor». El desafío de doble factor, «Olvidé mi contraseña» y restablecer contraseña usan la misma tarjeta (R-34).
- **Ajustes de accesibilidad frente al prototipo**: las etiquetas del pie usan blanco al 70 % (no 60 %, que da 4,3:1 sobre la zona salvia) y el saludo mide 24 px (texto grande), porque el salvia sobre blanco da 4,4:1.
- **Excepciones a `docs/design.md` 1.3.1**, recogidas en 1.4.0: degradados suaves solo en el panel de marca del inicio de sesión; Instrument Serif también en el saludo y el titular del panel; sombra en el botón principal y la tarjeta solo en esa pantalla.
