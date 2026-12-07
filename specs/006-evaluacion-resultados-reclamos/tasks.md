---
description: 'Lista de tareas de la feature 006: evaluación, resultados y reclamos'
---

# Tasks: Evaluación, resultados y reclamos

**Input**: documentos de diseño en `/specs/006-evaluacion-resultados-reclamos/`

**Prerequisites**: [plan.md](./plan.md), [spec.md](./spec.md), [research.md](./research.md), [data-model.md](./data-model.md), [contracts/](./contracts/), [quickstart.md](./quickstart.md)

**Tests**: SÍ se incluyen, **primero en cada historia** (Principio VI y la matriz de [quickstart.md](./quickstart.md)): Pest sobre MySQL para el servidor y Vitest para la interfaz y los helpers, como en la 005. Cada prueba se escribe antes y queda en rojo hasta la tarea indicada. Lo visual, la accesibilidad, el acta impresa y la infraestructura se verifican a mano en `checklists/verificacion-manual.md` (Complexity Tracking de `plan.md`).

**Organization**: una fase por historia, en el orden de R-117 (US1 a US4 son P1; US5, P2; US6, P3 y **opcional**). Las tareas manuales llevan la marca 🧑 USUARIO. La numeración sigue a la 005 (que terminó en T461) y empieza en T462.

**Punto mínimo para producción**: el despliegue (T563) va **al final de la US5**, no al final de la US4 (decisión del usuario del 2026-12-07; ajusta la tabla de fases de `plan.md` y R-117, T462). La US6 es opcional y se hace después, solo si hay tiempo.

## Formato: `[ID] [P?] [Story] Descripción`

- **[P]**: puede ejecutarse en paralelo (archivos distintos, sin dependencias pendientes)
- **[Story]**: historia a la que pertenece (US1…US6)
- **🧑 USUARIO**: la ejecuta el usuario, en los paneles o el servidor indicados
- Cada tarea cita su requisito (FR/SC/R) y es un commit propio: `T4NN: descripción` o `T5NN: descripción`, en español (Principio IX)

## Convenciones que aplican a TODAS las tareas

- `tmp-impl-reglas.md`: un commit por tarea, con la casilla marcada en el mismo commit; sin `git push`; pruebas primero; `composer check` y `npm run check` antes de cada commit, salvo el rojo esperado ya declarado. Al cambiar rutas, regenerar Wayfinder.
- **Hora de negocio**: solo de `App\Services\RelojDeBaseDeDatos` (`ahora()` para mostrar o redactar mensajes, `expresionAhora()` dentro de la consulta para decidir); nunca `now()` ni `Carbon::now()` (R-101).
- **Candados**: toda escritura de la feature toma `lockForUpdate()` sobre la fila de `procesos_seleccion` (R-100) y **nunca** sobre `convocatorias` (Regla 2). Las escrituras de evaluación usan `evaluaciones.version` (FR-039).
- **Pruebas de plazo y de ventana**: crean las fechas relativas a `SELECT CURRENT_TIMESTAMP(6)` y nunca usan `travelTo()` para fijar un plazo (`reclamos_fin_en = ahora + 1 s` frente a `= ahora`).
- **SQL crudo**: solo en `app/Actions/Reclamos/RegistrarReclamo.php` (lista cerrada de `tests/Arch/AislamientoTest.php`, Regla 1), con `tenant_id` explícito en el `WHERE`. Los `CHECK` viven en las migraciones.
- **Modelos con tenant**: todo modelo nuevo usa `BelongsToTenant`, declara `#[Table('...')]` con el nombre de su migración, `#[Fillable]`, `@property` y `casts()`, tiene factory y entra al dataset `tests/Datasets/ModelosConTenant.php` (R-115).
- **Puntajes**: en centésimas enteras (`int`), nunca `float`; un solo redondeo, medio hacia arriba (R-102).
- **Acciones**: una transacción por acción; guarda de tiempo y de comité vigente dentro del candado; auditoría con `App\Services\Auditor` que identifica la postulación por su código, nunca con DNI completo ni nombres (FR-038, R-113).
- **Jobs**: `ConTenant`, `ShouldQueue` y `ShouldDispatchAfterCommit`, con solo IDs en la carga (Regla 5).
- **Datos personales**: nada de resultados ni reclamos pasa por `Cache::`. Toda respuesta de las rutas nuevas lleva `Cache-Control: no-store, private` (`sin.cache`) y se lee del Primary (`leer.primary`). La página pública agrega `sin.indexar`. Nada se guarda en `localStorage` ni en `sessionStorage` (R-93, R-107).
- **Acceso**: acceso cruzado ⇒ 404; rol insuficiente o evaluador fuera del comité ⇒ 403 (FR-001, FR-037).
- **Restricciones de la 003 en pruebas**: no requieren Redis, SSR ni R2. Se usan el almacén `array`, la cola `sync`, `INERTIA_SSR_ENABLED=false` y `Storage::fake('archivos')`.
- **Interfaz**: según `docs/design.md` (R-116), con colores solo como tokens de `resources/css/app.css` y rutas solo con Wayfinder (`@/actions/...`, `@/routes/...`). Tuteo con el postulante y trato neutro con el personal. Fechas con `resources/js/lib/fecha.ts` (hora de Lima) y `hora_servidor` para los plazos, nunca el reloj del dispositivo. Los textos libres se muestran como texto plano.
- **Sesiones**: Regla 11 de `AGENTS.md`. Las pantallas con sesión las revisa el usuario; nunca se crean sesiones a mano.
- **Tareas 🧑 USUARIO**: no llevan contraseñas, llaves ni tokens al chat ni a ningún archivo. Su commit solo marca la casilla y registra la evidencia.

---

## Phase 1: Setup (infraestructura compartida)

**Purpose**: decisión de fases y configuración.

- [ ] T462 Registrar la decisión del 2026-12-07 sobre el despliegue y la US6 (sin cambiar requisitos):
    - `plan.md`: en «Orden de las fases (R-117)», mover la marca «Desplegable: Sí, corte mínimo para el 10 de diciembre» de la fase 5 (US4) a la fase 6 (US5), y marcar la fase 7 (US6) como **opcional**. Ajustar el Resumen («punto de despliegue») y el primer punto de Riesgos.
    - `research.md` R-117: el punto 6 pasa después de la US5; la US6 queda opcional. Actualizar la alternativa de recorte: si el tiempo no alcanza, se despliega con la US5 y se omite la US6.
    - `quickstart.md`, «Despliegue», paso 1: «con las fases de base y US1 a US5 terminadas».
- [ ] T463 [P] Ampliar `config/municas.php` con un bloque comentado «Evaluación, resultados y reclamos» (FR-021, FR-029, R-107):
    - `acta_max_bytes = 20971520` (20 MB, bajo el tope de plataforma de 50 MB).
    - `reclamos_hora_inicio_defecto = '08:00'` y `reclamos_hora_fin_defecto = '11:59'` (último minuto incluido).
    - `resultados_por_pagina = 50`.

---

## Phase 2: Foundational (prerrequisitos que bloquean las historias)

**Purpose**: tablas, modelos, enums, cálculo puro, candado, Policy, instantánea de resultados y renderizador de PDF.

**⚠️ CRITICAL**: ninguna historia empieza antes de terminar esta fase.

### Tests (Foundational) ⚠️

- [ ] T464 [P] Prueba `tests/Unit/CalculadoraDeResultadosTest.php` (rojo hasta T477) con un dataset de casos hechos a mano, escritos como tabla (entrada → total, bonificaciones, final, orden, condición), según R-102 y SC-003:
    - Pesos 40/60, entrevista con máximo 50 y mínimo 30, 1 plaza; tres aptos con 45, 40 y 31: totales 94,00, 88,00 y 77,20.
    - Bonificación por discapacidad sobre 77,20: 11,58 → 88,78, que supera al 88,00.
    - Las dos bonificaciones sobre 80,00: 12,00 + 8,00 → 100,00.
    - Bonificación declarada pero no aceptada, o no activa: no suma.
    - Redondeo medio hacia arriba en el límite: total 66,665 → 66,67.
    - `maximosDeCriterio`: 50,00 → 12,50 × 4; 50,01 → 12,50, 12,50, 12,50 y 12,51.
    - Empate resuelto por la entrevista; empate persistente que el comité resuelve con prioridad; empate persistente sin prioridad que cruza el límite de ganadores (se devuelve en `empates`).
    - Dos plazas con tres aprobados (2 ganadores y 1 accesitario); un puesto desierto.
    - Entrevista en el mínimo exacto (aprobada) y una centésima por debajo (desaprobada).
    - La clase no usa BD, reloj ni configuración (la prueba la instancia sin framework).
- [ ] T465 [P] Prueba `tests/Unit/RenderizadorDePdfTest.php` (rojo hasta T478), con `Storage::fake('archivos')` (R-104): `pdf()` devuelve bytes que empiezan con `%PDF-`; con `$pie` dibuja «Página X de Y» en cada página; ni carga remota, ni PHP, ni JavaScript. Las pruebas existentes de `GeneradorDeConstancia` siguen en verde con la misma salida.
- [ ] T466 [P] Prueba `tests/Migraciones/EvaluacionTablasTest.php` (rojo hasta T472) con las restricciones de `data-model.md`, probadas con inserciones directas que deben fallar:
    - `UNIQUE` de `procesos_seleccion.convocatoria_id`, `evaluaciones.postulacion_id`, (`evaluacion_id`, `requisito_id`), (`convocatoria_id`, `etapa`, `numero`) en `actas` y `publicaciones`, `publicaciones.acta_id`, (`publicacion_id`, `postulacion_id`) en `resultados_publicados` y en `reclamos`.
    - `CHECK` de observación obligatoria («no cumple» y bonificación no aceptada), de entrevista coherente (no se presentó sin puntajes; aprobada o desaprobada con los cuatro puntajes), de prioridad con justificación, del plazo (`reclamos_inicio_en < reclamos_fin_en` y ambos nulos o ambos con valor) y de la resolución del reclamo (`estado = 'presentado'` ⇔ `resuelto_en` nulo; resuelto con respuesta).
    - Las claves foráneas usan `restrictOnDelete`.
- [ ] T467 [P] Prueba `tests/Feature/Evaluacion/EvaluacionPolicyTest.php` (rojo hasta T479) (FR-001, FR-037, R-112): `evaluar` y `resolverReclamo` solo para miembros vigentes del comité con cualquier rol del personal (un RRHH miembro sí; uno que no es miembro no); un miembro reemplazado (`reemplazado_en`) no; `gestionar` solo RRHH; `verAvance` solo con el cierre ya pasado según la BD; otro `tenant_id` no pasa aunque coincida el rol; el Súper Admin y el postulante no.
- [ ] T468 [P] Prueba `tests/Feature/Evaluacion/GuardaDeEvaluacionTest.php` (rojo hasta T480) con la hora relativa a la BD (R-100, R-101):
    - `bloquear` crea la fila de `procesos_seleccion` con `createOrFirst` una sola vez y la bloquea.
    - `comprobarVentana` acepta [inicio, fin) de la etapa y rechaza con las fechas en hora de Lima cuando falta un segundo para el inicio o el fin ya llegó.
    - `comprobarComite` vuelve a comprobar la vigencia dentro del candado.
- [ ] T469 [P] Prueba `tests/Feature/Evaluacion/ResultadosDeEtapaTest.php` (rojo hasta T481), etapa curricular (R-103): `instantanea` trae por puesto código, nombres y DNI parcial de la copia de identidad de la versión, resultado, marcas con observaciones y decisión de bonificaciones; excluye las retiradas; `huella` es estable con otro orden de claves y cambia al cambiar una marca; `completa` cuenta las postulaciones sin evaluar por puesto; `actaVigente` es la de mayor número cuya huella coincide con la actual.
- [ ] T470 [P] Ampliar `tests/Arch/AislamientoTest.php` (R-115); debe quedar en verde desde ahora:
    - Lista cerrada de SQL crudo y `CURRENT_TIMESTAMP`: suma `app/Actions/Reclamos/RegistrarReclamo.php` y actualiza el título de la prueba.
    - Ninguna clase de `app/Actions/Evaluacion`, `app/Actions/Reclamos`, `app/Services` nueva ni controlador nuevo usa `now()`, `Carbon::now()` ni `sinAislamiento()`.
    - `lockForUpdate()` solo aparece sobre `ProcesoSeleccion` en `app/Actions/Evaluacion` y `app/Actions/Reclamos`, nunca sobre `Convocatoria` (Regla 2).

### Implementation (Foundational)

- [ ] T471 [P] Crear en `app/Enums` los enums nuevos con `label()` en español (data-model.md): `EtapaDeResultados`, `EstadoCurricular`, `EstadoEntrevista`, `CriterioEntrevista` (con `columna()` y `etiqueta()`), `CondicionFinal` y `EstadoReclamo`. Ampliar `TipoDocumento` con `ActaFirmada` (`acta_firmada`), que **no** entra a `DOCUMENTOS_DEL_DETALLE`, y `TipoComunicado` con `Desierta` (`desierta`, tipo de sistema). Si alguna de esas columnas es un `ENUM` de MySQL y no `VARCHAR`, la migración de T472 la amplía de forma aditiva.
- [ ] T472 Crear las 7 migraciones `2026_12_07_0000NN_` según `data-model.md` (solo tablas, índices y claves foráneas, compatibles con la versión anterior, R-78 de la 004), en este orden: `procesos_seleccion`, `evaluaciones`, `marcas_requisito`, `actas`, `publicaciones`, `resultados_publicados` y `reclamos`. Fechas `DATETIME(6)` en UTC, puntajes en centésimas `INT UNSIGNED`, claves foráneas con `restrictOnDelete`, cada `CHECK` y cada `UNIQUE` de la tabla, e índices de lectura de `data-model.md`. Deja en verde T466.
- [ ] T473 Crear los 7 modelos (`ProcesoSeleccion`, `Evaluacion`, `MarcaRequisito`, `Acta`, `Publicacion`, `ResultadoPublicado`, `Reclamo`) con `BelongsToTenant`, `#[Table('...')]`, `#[Fillable]` (nada asignable en masa en `Evaluacion`, FR-039), `@property`, `casts()` (enums, `datetime`, `array`) y sus relaciones de `data-model.md`. Agregar a `Convocatoria` y `Postulacion` las relaciones nuevas (`evaluacion`, `publicaciones`, `reclamos`, `actas`).
- [ ] T474 [P] Crear las factories con los estados de R-115: `Evaluacion` (`apta`, `noApta`, `conEntrevista(...)`), `MarcaRequisito`, `ProcesoSeleccion`, `Acta` (`conEscaneoVerificado`), `Publicacion` (`curricular`, `finales`, `conPlazoAbierto`, `conPlazoVencido`), `ResultadoPublicado` y `Reclamo` (`presentado`, `fundado`, `infundado`).
- [ ] T475 Agregar los 7 modelos a `tests/Datasets/ModelosConTenant.php` (R-115, FR-037, SC-007). Las pruebas genéricas de aislamiento existentes los cubren sin escribir otras.
- [ ] T476 [P] Crear los objetos de valor en `app/Services`, como `AceptacionDeclarada` (contracts/servicios-y-trabajos.md): `MarcaDeclarada`, `DecisionDeBonificacion`, `PuntajesDeEntrevista`, `PlazoDeReclamos`, `ConfiguracionDeCalculo`, `EntradaDeCalculo`, `ResultadoDeCalculo`, `CalculoDeResultados`, `AvanceDeEtapa` y `ResultadoDelReclamo`. Todos inmutables y con tipos explícitos.
- [ ] T477 Crear `app/Services/CalculadoraDeResultados.php` (R-102): clase pura con `maximosDeCriterio(int)` y `calcular(ConfiguracionDeCalculo, list<EntradaDeCalculo>): CalculoDeResultados`, con las reglas de unidades, total con fracción exacta, bonificaciones por separado, orden con prioridad de desempate, condición, desierto y determinismo de R-102. Deja en verde T464.
- [ ] T478 Extraer `app/Services/RenderizadorDePdf.php` con `pdf(string $html, ?string $pie = null): string` y las opciones de dompdf de `GeneradorDeConstancia`, que pasa a usarlo sin cambiar su salida (R-104). Deja en verde T465.
- [ ] T479 Crear `app/Policies/EvaluacionPolicy.php` con `verAvance`, `evaluar`, `gestionar` y `resolverReclamo` (R-112): comparan `tenant_id`, el comité vigente se decide con `ComiteMiembro` (`reemplazado_en` nulo) y el cierre pasado con la hora de la BD. Registrarla. Deja en verde T467.
- [ ] T480 Crear `app/Actions/Evaluacion/GuardaDeEvaluacion.php` (R-100, R-101, R-109): `bloquear`, `comprobarVentana`, `comprobarComite` y `reclamoQueHabilita` (en esta tarea devuelve `null`; T553 lo completa). Los mensajes de plazo muestran la hora de Lima («terminó a las HH:MM:59 del DD/MM/AAAA»). Deja en verde T468.
- [ ] T481 Crear `app/Services/ResultadosDeEtapa.php` (R-103) con `instantanea`, `huella` (con `HuellaDeExpediente::canonica()`), `completa` y `actaVigente`, en esta tarea solo para la etapa curricular; T524, T533 y T567 agregan las otras. Deja en verde T469.

**Checkpoint**: el cálculo, el candado, la Policy y la instantánea están probados; las historias pueden empezar.

---

## Phase 3: User Story 1 — El comité hace la evaluación curricular por requisito (Priority: P1) 🎯 MVP

**Goal**: un miembro vigente del comité marca «cumple» o «no cumple» por requisito (con observación obligatoria si no cumple) y decide las bonificaciones; la postulación queda apta o no apta.

**Independent Test**: escenarios 1 a 6 de `quickstart.md`. Con la hora fijada dentro de la evaluación curricular, un miembro evalúa tres postulaciones de un puesto con cuatro requisitos; un evaluador fuera del comité recibe 403 y un RRHH de otra municipalidad, 404.

### Tests for User Story 1 ⚠️

- [ ] T482 [P] [US1] Prueba `tests/Feature/Evaluacion/CurricularTest.php` (rojo hasta T490 y T491) (FR-002 a FR-009, FR-038):
    - Con el cierre pasado y la ventana curricular en curso (hora de la BD), la lista muestra las postulaciones enviadas (sin la retirada) con código, nombres, avance y estado.
    - Todo «cumple» deja la postulación «Apta»; un «no cumple» con observación la deja «No apta»; «no cumple» sin observación da 422 en el requisito y no guarda nada.
    - Se puede guardar a medias (queda «En curso»).
    - Un `requisito_id` de otro puesto da 422.
    - Una hora anterior al inicio o igual o posterior al fin da 422 en `plazo` con las fechas en hora de Lima.
    - Un evaluador que no es del comité recibe 403; un RRHH de otra municipalidad, 404; la postulación de otra convocatoria con `scopeBindings`, 404.
    - Cada cambio audita con el miembro, el código de la postulación, el requisito, el valor anterior y el nuevo, sin DNI ni nombres.
    - Una postulación apta recibe el máximo de la etapa y una no apta no tiene puntaje (FR-009).
    - Abrir una postulación audita `expediente.abierto` como en la 005.
- [ ] T483 [P] [US1] Prueba `tests/Feature/Evaluacion/BonificacionesDecididasTest.php` (rojo hasta T490) (FR-007, FR-008):
    - Una bonificación declarada y activa debe decidirse; mientras falte, la postulación sigue «En curso» aunque todos los requisitos cumplan.
    - «No aceptada» sin observación da 422; «aceptada» queda registrada.
    - Una bonificación no activa en la convocatoria se ignora; un tipo no declarado da 422.
- [ ] T484 [P] [US1] Prueba `tests/Feature/Evaluacion/BloqueoOptimistaTest.php` (rojo hasta T490) (FR-039, R-100): dos miembros cargan la misma `version`; el primero guarda y el segundo recibe 422 en `version` con «Otro miembro del comité cambió esta evaluación. Recarga la página»; ninguna marca del primero se pierde.
- [ ] T485 [P] [US1] Prueba `tests/Migraciones/CandadoDelProcesoTest.php` (sin la transacción de `RefreshDatabase`, rojo hasta T490) (R-100, Regla 2): la primera sentencia de bloqueo de una escritura de evaluación es un `SELECT ... FOR UPDATE` sobre `procesos_seleccion` y ninguna sentencia de la acción bloquea `convocatorias`.
- [ ] T486 [P] [US1] Prueba `tests/Feature/Evaluacion/EvaluacionIndexTest.php` (rojo hasta T491) (FR-001, FR-002): `seleccion.evaluacion.index` responde con las props del contrato (etapas, avance por puesto, ventana con `abierta`, `puede`, `hora_servidor`, `es_comite`/`es_rrhh`); un evaluador fuera del comité recibe 403; antes del cierre responde 403 o 404 según la Policy; el Súper Admin no entra; otra municipalidad, 404.
- [ ] T487 [P] [US1] Prueba Vitest `resources/js/components/evaluacion/tarjeta-de-requisito.test.tsx` (rojo hasta T492) (FR-005, FR-040): al elegir «No cumple» aparece el campo de observación y pasa a obligatorio; el error se anuncia con `aria-live` y está ligado al campo; los sustentos se abren con enlace en otra pestaña; los textos libres se muestran como texto plano (sin HTML).
- [ ] T488 [P] [US1] Prueba Vitest `resources/js/pages/seleccion/evaluacion/curricular.test.tsx` y `postulacion.test.tsx` (rojo hasta T493): la lista muestra el avance «12 de 30 evaluadas» y los filtros; la pantalla de evaluación guarda por postulación (no por requisito), tiene «Anterior / Siguiente» y avisa de la versión cambiada.

### Implementation for User Story 1

- [ ] T489 [US1] Crear `app/Http/Requests/Evaluacion/GuardarEvaluacionCurricularRequest.php` (FR-005, FR-007): `version` (nulo si no hay evaluación), `marcas[]` {`requisito_id` del puesto de la versión, `cumple`, `observacion` ≤ 1 000, obligatoria si `cumple = false`}, `bonificaciones[]` {`tipo` declarado y activo, `aceptada`, `observacion`} y `reclamo_id?`. `authorize()` con `EvaluacionPolicy::evaluar`. Mensajes en español por requisito.
- [ ] T490 [US1] Crear `app/Actions/Evaluacion/GuardarEvaluacionCurricular.php` (R-99, R-100, FR-039): `bloquear`, ventana y comité con `GuardaDeEvaluacion`, `createOrFirst` de `evaluaciones` con la versión vigente al cierre, `UPDATE` condicional sobre `version`, upsert de `marcas_requisito`, recálculo de `estado_curricular` (FR-008) y auditoría con `antes`/`despues`. Deja en verde T482, T483, T484 y T485.
- [ ] T491 [US1] Crear `EvaluacionController@index` y `CurricularController` (`index`, `show`, `update`) en `app/Http/Controllers/Seleccion`, y las rutas de `contracts/rutas-http.md` en `routes/seleccion.php` (`seleccion.evaluacion.index`, `seleccion.curricular.index|show|update`) con `scopeBindings`, `whereNumber`, `sin.cache` y `leer.primary`. La lista pagina de a 25 por puesto con `?puesto=&estado=&buscar=`; `show` reutiliza las props del expediente de la 005 más la evaluación. Deja en verde T486.
- [ ] T492 [P] [US1] Crear `resources/js/components/evaluacion/tarjeta-de-requisito.tsx` y `avance-por-etapa.tsx` con shadcn/ui (`RadioGroup`, `Textarea`), tokens de `docs/design.md` y rutas Wayfinder (FR-006, FR-040, R-116). Deja en verde T487.
- [ ] T493 [US1] Crear `resources/js/pages/seleccion/evaluacion/curricular.tsx` y `postulacion.tsx`: una columna en el celular, una tarjeta por requisito con la declaración, las entradas copiadas y los sustentos con su estado, un botón «Guardar» por postulación, navegación «Anterior / Siguiente» y aviso de versión cambiada. Deja en verde T488.
- [ ] T494 [US1] Crear `resources/js/pages/seleccion/evaluacion/index.tsx` con el avance por etapa y la ventana (las acciones de acta, publicación y conclusión llegan con US2 y US4), y agregar el enlace «Evaluación» en la ficha de convocatoria de RRHH, en la lista de selección y en el inicio del evaluador (convocatorias con la evaluación en curso).

**Checkpoint**: el comité puede evaluar a todos los postulantes de una convocatoria. Probar con los escenarios 1 a 6.

---

## Phase 4: User Story 2 — RRHH genera el acta, sube el escaneo y publica (Priority: P1)

**Goal**: acta en PDF, escaneo firmado verificado, publicación congelada, página pública con `noindex` y resultado en «Mis postulaciones».

**Independent Test**: escenarios 7 a 14 de `quickstart.md`. RRHH no puede publicar sin acta firmada; con ella publica; un visitante sin sesión ve la lista con DNI parcial y `noindex`; el postulante ve su resultado y las observaciones.

### Tests for User Story 2 ⚠️

- [ ] T495 [P] [US2] Prueba `tests/Feature/Evaluacion/ActaTest.php` (rojo hasta T509 y T512), con cola `sync` y `Storage::fake('archivos')` (FR-020, FR-022):
    - Con una postulación sin evaluar, generar el acta da 422 con «Faltan N postulaciones del puesto X».
    - Con la etapa completa se crea el acta número 1 con `generada_en` de la BD y su huella, y el job deja `pdf_clave`, tamaño y SHA-256; se audita `acta.generada` y `acta.pdf_listo`.
    - Pedirla otra vez con los mismos resultados devuelve la misma (idempotente); cambiar una marca la deja no vigente y la siguiente es el número 2; la anterior se conserva.
    - Correr el job dos veces no cambia la clave; si pierde la carrera, borra su PDF.
    - `seleccion.actas.show` responde 302 a una URL temporal `inline` de 5 minutos; sin PDF listo vuelve al panel con «Estamos preparando el acta» y redespacha.
    - Evaluador y postulante reciben 403 al generar; un acta de otra convocatoria, 404.
- [ ] T496 [P] [US2] Prueba `tests/Feature/Evaluacion/GeneradorDeActaTest.php` (rojo hasta T507), con el HTML de la vista y los bytes del PDF (FR-020, R-104): trae la municipalidad con su logo, la convocatoria, la etapa, la fecha de generación en hora de Lima, una tabla por puesto, las observaciones de los requisitos no cumplidos, el DNI parcial, el bloque de firmas con nombre, cargo y resolución de cada miembro **vigente al generar**, el pie «Acta … N.° … — Página X de Y — huella» y la huella completa; solo lee `actas.resultados` (cambiar tablas vivas no cambia el acta ya generada).
- [ ] T497 [P] [US2] Prueba `tests/Feature/Evaluacion/EscaneoDeActaTest.php` (rojo hasta T510 y T512) (FR-021, FR-023, R-105):
    - Iniciar la subida con `TipoDocumento::ActaFirmada` devuelve URL prefirmada bajo `tenants/{tenant_id}/convocatorias/{convocatoria_id}/{uuid}.pdf`; un tamaño mayor que `acta_max_bytes` o un acta no vigente da 422.
    - Confirmar liga el documento al acta, reemplaza el escaneo anterior (`reemplazado_en`) y despacha la verificación.
    - `VerificarDocumento` toma el máximo según el tipo (20 MB para el acta, `documento_max_bytes` para el resto), rechaza un `.jpg` renombrado, deja `verificado` con su SHA-256 y audita `acta.escaneo_verificado` sin invalidar la caché del portal.
    - El escaneo solo lo ven RRHH y el comité con URL temporal; la descarga pública de documentos del portal responde 404 para `acta_firmada`.
    - Evaluador y postulante reciben 403.
- [ ] T498 [P] [US2] Prueba `tests/Feature/Evaluacion/PublicacionTest.php` (rojo hasta T511 y T512) (FR-024, FR-025, FR-029, SC-005):
    - Sin acta, con un acta no vigente o con el escaneo sin verificar, publicar da 422 en `acta` («Falta el acta firmada» o «El acta ya no coincide con los resultados: genera una nueva»).
    - Con un cambio de marca después de subir el escaneo, publicar se rechaza (escenario 10).
    - La curricular con el plazo del cronograma ya empezado da 422 en `plazo` («Primero mueve las fechas de reclamos en el cronograma»); el plazo de la publicación es la copia del cronograma.
    - Publicar inserta `publicaciones` con `publicada_en` de la BD y una fila congelada de `resultados_publicados` por postulación (parte pública en columnas y `publico`; observaciones solo en `detalle`), y `puede_reclamar` verdadero para todo evaluado.
    - Corregir una marca después de publicar no cambia lo publicado.
    - Se audita `etapa.publicada` con la etapa, el número, el acta y el plazo; se invalida el catálogo del portal.
    - Solo RRHH publica (403 para los demás); con la municipalidad suspendida, el personal no publica.
- [ ] T499 [P] [US2] Prueba `tests/Feature/Portal/ResultadosPublicosTest.php` (rojo hasta T506 y T513) (FR-025, FR-026, FR-028, SC-006, SC-008):
    - Sin sesión, la página muestra apellidos y nombres, `****1234` y «Apto» o «No apto» por puesto, con la fecha de publicación en hora de Lima y «Actualizado el …» si el número es mayor que 1.
    - Las props no traen observaciones, declaraciones, sustentos ni la bonificación declarada y no aceptada, y el DNI nunca viene completo.
    - La respuesta lleva `X-Robots-Tag: noindex, nofollow`, `Cache-Control: no-store, private` y la meta etiqueta robots en el HTML; no hay mapa del sitio que la liste.
    - Sin publicaciones o con la convocatoria en borrador, 404; el slug de otra municipalidad, 404.
    - Pagina de a 50 por puesto con `?etapa=&puesto=&page=`; la siguiente carga refleja una publicación nueva; `throttle:60,1`.
- [ ] T500 [P] [US2] Prueba `tests/Feature/Postulaciones/ResultadosTest.php` y ampliar `MisPostulacionesTest.php` (rojo hasta T516) (FR-027, R-111): antes de publicar solo «En evaluación» y nunca se leen las tablas de evaluación; publicada la curricular, el dueño ve el resultado por requisito con las observaciones de los no cumplidos, la decisión de bonificaciones y el plazo de reclamos en hora de Lima; otro postulante recibe 404; «Mis postulaciones» agrega el resumen de la última etapa publicada sin usar `sinAislamiento()` nuevo.
- [ ] T501 [P] [US2] Ampliar `tests/Feature/Portal/CatalogoTest.php` y `DetalleTest.php` (rojo hasta T513): el detalle expone `tiene_resultados` y se invalida al publicar.
- [ ] T502 [P] [US2] Prueba Vitest `resources/js/lib/plazo-de-reclamos.test.ts` (rojo hasta T514) (FR-029, R-115): la propuesta por defecto es el día siguiente a la publicación, de 08:00 a 11:59 de Lima; el fin ingresado es el último minuto incluido y se muestra como «hasta las 11:59:59»; con la publicación a las 23:30 de Lima, el día siguiente es el calendario de Lima y no el de UTC.
- [ ] T503 [P] [US2] Prueba Vitest `resources/js/pages/portal/resultados.test.tsx` (rojo hasta T515) (FR-025, FR-028, FR-040): la página pone `<meta name="robots" content="noindex, nofollow">` con `<Head>`, muestra el DNI parcial, el «Actualizado el …» y una tabla legible, tiene el botón «Copiar enlace» y no escribe URL a mano.
- [ ] T504 [P] [US2] Prueba Vitest `resources/js/pages/postulacion/resultados.test.tsx` (rojo hasta T517) (FR-027): muestra «En evaluación» para las etapas no publicadas, el detalle y las observaciones de las publicadas y el plazo en hora de Lima calculado con `hora_servidor`.
- [ ] T505 [P] [US2] Prueba Vitest `resources/js/components/evaluacion/etapa-de-resultados.test.tsx` (rojo hasta T518) (R-116): el panel de RRHH muestra el avance «evaluación → acta → escaneo → publicación → plazo de reclamos», habilita cada paso solo si el anterior está listo, explica por qué un botón está deshabilitado y anuncia los errores.

### Implementation for User Story 2

- [ ] T506 [US2] Crear `app/Http/Middleware/SinIndexar.php` (alias `sin.indexar` en `bootstrap/app.php`): agrega `X-Robots-Tag: noindex, nofollow` a toda respuesta (FR-028, R-107). `robots.txt` no cambia.
- [ ] T507 [US2] Crear `app/Services/GeneradorDeActa.php` y `resources/views/pdf/acta.blade.php` (FR-020, R-104): `html(Acta)` y `pdf(Acta)` con `RenderizadorDePdf`, A4 vertical, una tabla por puesto con encabezado repetido, observaciones, firmas y huella; solo leen `actas.resultados`. Deja en verde T496.
- [ ] T508 [US2] Crear `app/Jobs/GenerarActa.php` (cola `constancias`, 3 intentos con 30 s y 120 s, `ShouldBeUnique` por acta, `ConTenant`, `ShouldDispatchAfterCommit`, solo IDs): si el acta no tiene `pdf_clave`, genera el PDF, lo guarda con `AlmacenDeDocumentos::guardar()` y llena `pdf_*` con `whereNull`; si pierde la carrera, borra su PDF; audita `acta.pdf_listo`.
- [ ] T509 [US2] Crear `app/Actions/Evaluacion/GenerarActa.php` (FR-020, FR-022, R-103): bloquea, comprueba la etapa completa (mensaje con cuántas faltan y de qué puestos), arma `ResultadosDeEtapa::instantanea()` con el comité vigente, devuelve la última acta si su huella coincide o inserta el número siguiente con `generada_en` de la BD, audita `acta.generada` y despacha el job. Deja en verde T495 junto con T512.
- [ ] T510 [US2] Crear `app/Actions/Evaluacion/ConfirmarEscaneoDeActa.php` y ampliar el flujo de documentos de la 004 (R-105): valida tipo, convocatoria y acta vigente, llama a `ConfirmarSubidaDeDocumento` con `reemplazaId` del escaneo anterior y fija `escaneo_documento_id`; `VerificarDocumento` toma `acta_max_bytes` para `ActaFirmada` y audita `acta.escaneo_verificado` con el SHA-256; `IniciarSubidaDeDocumento` acepta el tipo. Deja en verde T497 junto con T512.
- [ ] T511 [US2] Crear `app/Actions/Evaluacion/PublicarEtapa.php` (R-106, R-101), en esta historia para la **primera publicación** de la etapa curricular (T554 y T539 la amplían): bloquea; comprueba etapa completa, acta vigente con escaneo verificado y el plazo del cronograma; inserta `publicaciones` con `publicada_en = expresionAhora()` (sin SQL crudo) y las filas de `resultados_publicados` desde la misma instantánea; fija `puede_reclamar`; audita e invalida `CatalogoDeConvocatorias::invalidarConvocatoria`. Deja en verde T498 junto con T512.
- [ ] T512 [US2] Crear en `app/Http/Controllers/Seleccion` `ActaController` (`store`, `show`), `EscaneoController` (`store`, `confirmar`, `show`) y `PublicacionController` (`store`), sus FormRequests en `app/Http/Requests/Evaluacion` y las rutas de `contracts/rutas-http.md` en `routes/seleccion.php`. Deja en verde T495, T497 y T498.
- [ ] T513 [US2] Crear `app/Http/Controllers/ResultadosPublicosController.php` y la ruta `portal.resultados.show` en `routes/portal.php` (antes de `/{municipalidad}`, R-72) con `municipalidad`, `sin.indexar`, `sin.cache`, `leer.primary` y `throttle:60,1`; ampliar `CatalogoDeConvocatorias` con `tiene_resultados`. Deja en verde T499 y T501.
- [ ] T514 [P] [US2] Crear `resources/js/lib/plazo-de-reclamos.ts` con la propuesta por defecto y el formato «hasta las HH:MM:59» en hora de Lima, usando `fecha.ts`. Deja en verde T502.
- [ ] T515 [US2] Crear `resources/js/pages/portal/resultados.tsx` (con `<Head>` y la meta `noindex`, tabla por puesto legible a 390 px, paginación, «Copiar enlace» y Web Share) y agregar el botón «Ver resultados» en `portal/convocatoria.tsx` cuando hay publicaciones. Deja en verde T503.
- [ ] T516 [US2] Crear `app/Http/Controllers/Postulacion/ResultadoController.php` (`show`) y la ruta `postulacion.resultados.show` en `routes/postulacion.php`; ampliar `PostulacionesDelPostulante` y `ResumenDePostulacion` con `resultado?` (ADR-10, sin llamadores nuevos de `sinAislamiento()`). Deja en verde T500.
- [ ] T517 [US2] Crear `resources/js/pages/postulacion/resultados.tsx` (tuteo, detalle por etapa, plazo en hora de Lima con `hora_servidor`) y el enlace desde «Mis postulaciones» («Puedes reclamar hasta las HH:MM:59 del DD/MM/AAAA»). Deja en verde T504.
- [ ] T518 [US2] Crear `resources/js/components/evaluacion/etapa-de-resultados.tsx` (avance, «Generar acta», descarga, subida del escaneo con `subida-directa.ts`, formulario de publicación con el plazo propuesto por `plazo-de-reclamos.ts`) y usarlo en `evaluacion/index.tsx`. Deja en verde T505.

**Checkpoint**: la etapa curricular se puede evaluar, firmar, publicar y consultar. Probar con los escenarios 7 a 14.

---

## Phase 5: User Story 3 — El comité registra la entrevista de los aptos (Priority: P1)

**Goal**: puntaje por cuatro criterios para cada apto, con aprobada o desaprobada según el mínimo, y «No se presentó».

**Independent Test**: escenarios 15 y 16 de `quickstart.md`. Con entrevista de máximo 50 y mínimo 30: 10, 8, 7 y 6 → 31 «Aprobada»; 5, 5, 5 y 5 → 20 «Desaprobada»; 13 en un criterio se rechaza; un no apto no aparece.

### Tests for User Story 3 ⚠️

- [ ] T519 [P] [US3] Prueba `tests/Feature/Evaluacion/EntrevistaTest.php` (rojo hasta T523 y T524) (FR-002, FR-010 a FR-013, FR-033, FR-038):
    - La lista trae solo las aptas, con los cuatro criterios, su máximo (`maximos[]`), la suma, el estado y la `version`; un no apto no aparece y su ruta da 404.
    - Un puntaje negativo, con más de dos decimales o mayor que el máximo da 422 en el criterio; 10, 8, 7 y 6 → 31 «Aprobada»; 5, 5, 5 y 5 → 20 «Desaprobada»; el mínimo exacto aprueba y una centésima menos desaprueba.
    - «No se presentó» deja «Desaprobada» sin puntajes.
    - Se rechaza, con el motivo en `plazo` o `bloqueo`, si la hora de la BD está fuera de [inicio, fin) de la entrevista, si los resultados curriculares no están publicados, si el plazo de su publicación sigue abierto, o si hay reclamos `presentado` (con la factory de `Reclamo`: «Hay N reclamos sin resolver de la evaluación curricular»).
    - Una versión cambiada da 422 en `version`; un evaluador fuera del comité, 403; otra municipalidad, 404.
    - Cada puntaje se audita con el miembro, el código, el criterio y los valores anterior y nuevo.
- [ ] T520 [P] [US3] Prueba Vitest `resources/js/lib/puntajes-de-entrevista.test.ts` (rojo hasta T525) (FR-011, FR-012): convierte texto como `12,5` o `12.5` a 1250 centésimas, rechaza más de dos decimales y negativos, suma los cuatro criterios y decide aprobada o desaprobada contra el mínimo, sin usar `float`.
- [ ] T521 [P] [US3] Prueba Vitest `resources/js/pages/seleccion/evaluacion/entrevista.test.tsx` (rojo hasta T526) (R-116, FR-040): tabla de aptos con cuatro campos y su máximo visible, que en el celular pasa a tarjetas; muestra la suma y el estado al escribir; el `bloqueo` deshabilita el guardado con su motivo; casilla «No se presentó».

### Implementation for User Story 3

- [ ] T522 [US3] Crear `PuntajesDeEntrevista` (conversión texto → centésimas, a lo sumo dos decimales) y `app/Http/Requests/Evaluacion/GuardarEntrevistaRequest.php`: `version`, `no_se_presento`, `criterios` {`experiencia`, `conocimiento`, `cultura`, `razonamiento`} y `reclamo_id?`, con el máximo de `CalculadoraDeResultados::maximosDeCriterio()` por criterio.
- [ ] T523 [US3] Crear `app/Actions/Evaluacion/GuardarEntrevista.php` (R-101, FR-012, FR-013): bloquea; guarda de tiempo y de etapa (curricular publicada, plazo vencido, sin reclamos `presentado`); solo aptas; `UPDATE` condicional sobre `version`; estado `aprobada` o `desaprobada` según el mínimo; audita `evaluacion.entrevista_registrada`. Deja en verde T519 junto con T524.
- [ ] T524 [US3] Crear `EntrevistaController` (`index`, `update`) y las rutas `seleccion.entrevista.index|update`; ampliar `ResultadosDeEtapa::completa()` para la etapa de entrevista (todas las aptas registradas, FR-014) y para el `bloqueo` de la pantalla. Deja en verde T519.
- [ ] T525 [P] [US3] Crear `resources/js/lib/puntajes-de-entrevista.ts`. Deja en verde T520.
- [ ] T526 [US3] Crear `resources/js/pages/seleccion/evaluacion/entrevista.tsx` y el enlace desde el panel de evaluación. Deja en verde T521.

**Checkpoint**: la entrevista se registra para todos los aptos. Probar con los escenarios 15 y 16.

---

## Phase 6: User Story 4 — El sistema calcula los resultados finales y RRHH los publica (Priority: P1)

**Goal**: puntaje total, bonificaciones de ley, desempate, orden de mérito, ganadores y accesitarios; acta, publicación y conclusión de la convocatoria (finalizada o desierta).

**Independent Test**: escenarios 17 a 20 y 27 de `quickstart.md`. Con el caso 1 de R-102 las cifras coinciden con el cálculo a mano; el primero es «Ganador», el segundo «Accesitario» y el tercero «Aprobado no seleccionado»; con el acta firmada RRHH publica y, vencido el plazo, concluye.

### Tests for User Story 4 ⚠️

- [ ] T527 [P] [US4] Prueba `tests/Feature/Evaluacion/FinalesTest.php` (rojo hasta T533, T535 y T539) (FR-014 a FR-019, FR-024, FR-029):
    - Con una entrevista apta sin evaluar, `finales.index` trae `bloqueo` con cuántas faltan y no calcula.
    - Con el caso 1 de R-102 (pesos 40/60), los totales, las bonificaciones y los finales coinciden con la tabla; una bonificación declarada y no aceptada, o no activa, no suma.
    - Las condiciones: 1 plaza ⇒ ganador, accesitario y aprobado no seleccionado; 2 plazas con tres aprobados; un puesto sin aprobados figura «Desierto»; los desaprobados y los no aptos van sin orden de mérito.
    - Un empate persistente que cruza el límite de ganadores impide generar el acta de finales (422) y la pantalla lo señala.
    - Publicar los finales exige el plazo ingresado con el inicio posterior a la hora de la BD (422 en `reclamos_inicio`) y propone por defecto el día siguiente de 08:00 a 11:59.
    - La página pública muestra el orden de mérito, el puntaje total, las bonificaciones y el final.
- [ ] T528 [P] [US4] Prueba `tests/Feature/Evaluacion/DesempateTest.php` (rojo hasta T534 y T535) (FR-017): `FijarDesempate` solo acepta postulaciones realmente empatadas (otras ⇒ 422); exige justificación (≤ 1 000); escribe `prioridad_desempate` 1..n; el acta imprime la justificación; se audita; el empate de la entrevista y de la curricular se resuelve antes, por la calculadora.
- [ ] T529 [P] [US4] Prueba `tests/Feature/Evaluacion/ConclusionTest.php` (rojo hasta T536 y T538) (FR-035, R-110): concluir con los finales publicados, el plazo vencido y sin reclamos `presentado` deja `finalizada` si hay al menos un ganador o `desierta` si ninguno; con el plazo abierto o un reclamo pendiente da 422 con el motivo; usa `UPDATE` condicional de estado y `version` (otra `version` ⇒ 422); audita `convocatoria.concluida`; invalida el catálogo; solo RRHH.
- [ ] T530 [P] [US4] Prueba `tests/Feature/Evaluacion/DeclararDesiertaTest.php` (rojo hasta T537 y T538) (FR-036): sin postulaciones enviadas, o con la curricular publicada, sus reclamos resueltos y ningún apto, RRHH declara «Desierta» con motivo obligatorio (≤ 1 000); crea el comunicado de sistema `Desierta` en la misma transacción; audita `convocatoria.desierta`; en otro caso 422; un puesto sin aptos con otros puestos que sí los tienen no permite declararla.
- [ ] T531 [P] [US4] Prueba `tests/Feature/Evaluacion/PuntaAPuntaTest.php` (rojo hasta T540) (SC-002, SC-003): recorre las historias P1 con las cifras del caso 1 de R-102 y dos puestos: evaluación curricular, acta, escaneo, publicación, entrevista, finales, acta, publicación y conclusión, con la hora fijada respecto de la BD en cada ventana, y comprueba el orden de mérito, la condición de cada postulante y la auditoría de cada paso.
- [ ] T532 [P] [US4] Prueba Vitest `resources/js/pages/seleccion/evaluacion/finales.test.tsx` (rojo hasta T540) (FR-014, FR-017, FR-040): muestra por puesto total, bonificaciones, final, orden y condición; señala los empates sin resolver de forma visible con el formulario de desempate (justificación obligatoria); muestra el `bloqueo` con cuántas entrevistas faltan; el botón «Concluir» explica por qué está deshabilitado.

### Implementation for User Story 4

- [ ] T533 [US4] Ampliar `ResultadosDeEtapa` con la etapa de finales y crear el armado de `ConfiguracionDeCalculo` desde la convocatoria (pesos, máximos, mínimo, bonificaciones activas, plazas por puesto) y de `EntradaDeCalculo` desde las evaluaciones (R-102, R-103, FR-019): la instantánea trae lo de la calculadora más la justificación de cada desempate. Deja en verde T527 junto con T535 y T539.
- [ ] T534 [US4] Crear `app/Actions/Evaluacion/FijarDesempate.php` y `app/Http/Requests/Evaluacion/FijarDesempateRequest.php`: comprueba con la calculadora que las postulaciones estén empatadas, escribe `prioridad_desempate` y la justificación y audita `evaluacion.desempate_fijado`. Deja en verde T528 junto con T535.
- [ ] T535 [US4] Crear `FinalesController` (`index`) y la ruta `seleccion.finales.index`, y `seleccion.desempates.update` para `FijarDesempate`, con las props del contrato (`empates[]`, `desierto`, `bloqueo`). Deja en verde T527 y T528.
- [ ] T536 [US4] Crear `app/Actions/Evaluacion/ConcluirConvocatoria.php` (R-110): bloquea, comprueba la publicación vigente de finales con su plazo vencido y sin reclamos `presentado` ni correcciones sin publicar, y hace el `UPDATE` condicional de estado y `version` a `finalizada` o `desierta`; audita e invalida el catálogo.
- [ ] T537 [US4] Crear `app/Actions/Evaluacion/DeclararDesierta.php` (R-110): mismo patrón que `CancelarConvocatoria` de la 004; el comunicado de sistema `Desierta` se crea en la misma transacción.
- [ ] T538 [US4] Crear `ConclusionController` y `DesiertaController` con sus FormRequests y las rutas `seleccion.conclusion.store` y `seleccion.desierta.store`. Deja en verde T529 y T530.
- [ ] T539 [US4] Ampliar `acta.blade.php` con la sección de finales (puntajes, bonificaciones, orden de mérito, condición y justificaciones de desempate) y `PublicarEtapa` con la etapa de finales: plazo ingresado por RRHH con el inicio posterior a la hora de la BD, y comprobación de que la entrevista esté completa. Deja en verde T527.
- [ ] T540 [US4] Crear `resources/js/pages/seleccion/evaluacion/finales.tsx` y ampliar `etapa-de-resultados.tsx` y `evaluacion/index.tsx` con «Concluir» y «Declarar desierta» (motivo obligatorio, confirmación). Deja en verde T531 y T532.

**Checkpoint**: el flujo P1 cierra de punta a punta, sin reclamos. **Todavía no se despliega**: el punto mínimo para producción es el final de la US5.

---

## Phase 7: User Story 5 — El postulante reclama y el comité resuelve (Priority: P2)

**Goal**: reclamo por etapa publicada con el plazo decidido por la hora de la BD, resolución del comité, corrección ligada al reclamo, nueva publicación con plazo solo para los afectados, y el bloqueo de la etapa siguiente.

**Independent Test**: escenarios 21 a 25 de `quickstart.md`. Un reclamo a las 11:59:59 se acepta y otro a las 12:00:00 se rechaza; un segundo reclamo devuelve el ya presentado; fundado + corrección + acta rectificada + nueva publicación solo abre plazo a los afectados.

### Tests for User Story 5 ⚠️

- [ ] T541 [P] [US5] Prueba `tests/Feature/Reclamos/RegistrarReclamoTest.php` (rojo hasta T551 y T555) (FR-029, FR-030, FR-041, SC-004), con la hora relativa a `SELECT CURRENT_TIMESTAMP(6)`:
    - Con `reclamos_fin_en = ahora + 2 s` se acepta, con `presentado_en` de la BD y el número «Reclamo N.° 000123»; con `reclamos_fin_en = ahora` se rechaza con «Los reclamos se recibieron hasta las 11:59:59 del DD/MM/AAAA»; antes del inicio también; `travelTo()` no cambia el resultado.
    - Un segundo envío devuelve el reclamo ya presentado, y una inserción duplicada directa lanza `UniqueConstraintViolationException`.
    - Sin derecho a reclamar (`puede_reclamar = 0`, por ejemplo un no apto en la entrevista), con una publicación no vigente o de otra etapa en la que no fue evaluado, 422 en `publicacion_id`.
    - El texto vacío o de más de 3 000 caracteres da 422 y se muestra como texto plano.
    - Con la municipalidad suspendida el postulante sí reclama dentro del plazo (FR-041).
    - Se audita `reclamo.presentado` y `reclamo.rechazado_por_plazo` con el código, sin datos personales; `throttle:10,1`.
    - En `tests/Migraciones/`, sin la transacción de `RefreshDatabase`: corre en `READ COMMITTED` y el `INSERT ... SELECT` filtra `tenant_id`.
- [ ] T542 [P] [US5] Prueba `tests/Feature/Reclamos/ResolverReclamoTest.php` (rojo hasta T552 y T555) (FR-031, FR-041): un miembro vigente resuelve «fundado» o «infundado» con una respuesta obligatoria (≤ 3 000); una segunda resolución da 422 (`UPDATE` condicional sobre `estado = 'presentado'`); `resuelto_en` sale de la BD; el postulante ve la resolución y la respuesta en «Mis postulaciones»; un evaluador fuera del comité recibe 403; con la municipalidad suspendida el personal no resuelve; se audita `reclamo.resuelto`.
- [ ] T543 [P] [US5] Prueba `tests/Feature/Reclamos/CorreccionPorReclamoTest.php` (rojo hasta T553) (FR-031, SC-010, R-109):
    - Con un reclamo `fundado` de esa postulación y etapa, el comité corrige la marca fuera de la ventana de la etapa y el postulante pasa a «Apto».
    - La auditoría trae el valor anterior, el nuevo y el número de reclamo (`detalle.reclamo_id`).
    - El reclamo no sirve para cambiar otra postulación (422), ni con uno `infundado` o `presentado`, ni tras una publicación posterior de esa etapa.
    - Un reclamo fundado sobre los finales permite corregir también la entrevista y las bonificaciones.
    - `FijarDesempate` acepta `reclamo_id`.
- [ ] T544 [P] [US5] Prueba `tests/Feature/Reclamos/NuevaPublicacionTest.php` (rojo hasta T554) (FR-032, R-106): tras una corrección, generar el acta da el número 2 y exige su escaneo; volver a publicar conserva la publicación 1 en el historial, la página dice «Actualizado el …», y `puede_reclamar` es verdadero solo para las postulaciones cuyo resultado cambió (incluida la que reclamó) y falso para el resto; el plazo nuevo lo fija RRHH con las reglas de FR-029; si nadie cambió, el plazo no es obligatorio; los reclamos de la publicación anterior no se pueden reenviar.
- [ ] T545 [P] [US5] Prueba `tests/Feature/Reclamos/BloqueoPorReclamosTest.php` (rojo hasta T553 y T554) (FR-033): con un reclamo `presentado` o un plazo abierto, registrar la entrevista, publicar los finales y concluir dan 422 con «Hay N reclamos sin resolver de la evaluación curricular»; un reclamo `fundado` con corrección sin publicar también bloquea la etapa siguiente; resueltos y con el plazo vencido, se levanta el bloqueo.
- [ ] T546 [P] [US5] Prueba `tests/Feature/Reclamos/AislamientoDeReclamosTest.php` (rojo hasta T550 y T555) (FR-037, SC-007): el reclamo de otra municipalidad o de otro postulante da 404; `ReclamoPolicy::presentar` solo para el dueño con la cuenta no bloqueada; `ver` solo para el dueño; las rutas nuevas de `seleccion.reclamos.*` y `postulacion.reclamos.*` responden 404 desde otra municipalidad.
- [ ] T547 [P] [US5] Prueba Vitest `resources/js/components/evaluacion/formulario-de-reclamo.test.tsx` (rojo hasta T556) (FR-030, FR-040): contador de 3 000 caracteres, el error de plazo se anuncia con el plazo en hora de Lima, se deshabilita cuando `puede_reclamar` es falso, no usa el reloj del dispositivo (usa `hora_servidor`) y muestra el reclamo ya presentado.
- [ ] T548 [P] [US5] Prueba Vitest `resources/js/pages/seleccion/reclamos/index.test.tsx` (rojo hasta T556): lista por etapa y publicación con código, nombres, texto, estado y respuesta; el formulario de resolución exige la respuesta; enlaza a la evaluación de la postulación; los textos libres se muestran como texto plano.
- [ ] T549 [P] [US5] Ampliar `tests/Feature/Console/SuprimirPostulacionesTest.php` (rojo hasta T557) (R-114): además de lo de la 005, vacía `nombres` y `detalle` de `resultados_publicados`, `texto` y `respuesta` de `reclamos` y la `observacion` de `marcas_requisito` de las postulaciones suprimidas; conserva código, DNI parcial, puntajes y condición; las actas y los escaneos no se tocan; una segunda corrida no cambia nada.

### Implementation for User Story 5

- [ ] T550 [US5] Crear `app/Policies/ReclamoPolicy.php` (`presentar`, `ver`; dueño de la postulación y cuenta no bloqueada) y registrarla; completar `ResultadoDelReclamo` (`aceptado | repetido | fuera_de_plazo | sin_derecho | publicacion_no_vigente`, con el mensaje para el postulante). Deja en verde la parte de la Policy de T546.
- [ ] T551 [US5] Crear `app/Actions/Reclamos/RegistrarReclamo.php` (R-108, **única acción nueva con SQL crudo**): `ConfirmarPostulacion::enLecturaConfirmada()`, búsqueda del reclamo existente, un solo `INSERT ... SELECT ... WHERE` con `CURRENT_TIMESTAMP(6)`, `tenant_id` explícito y el intervalo [inicio, fin) sobre la publicación vigente, captura del `1062` y diagnóstico del rechazo con el plazo en hora de Lima, auditado después del `ROLLBACK`. Deja en verde T541 junto con T555.
- [ ] T552 [US5] Crear `app/Actions/Reclamos/ResolverReclamo.php` (R-109): comité vigente dentro del candado, `UPDATE` condicional sobre `estado = 'presentado'`, `resuelto_en` de la BD y auditoría. Deja en verde T542 junto con T555.
- [ ] T553 [US5] Completar `GuardaDeEvaluacion::reclamoQueHabilita` (R-109) y aceptar `reclamo_id` en `GuardarEvaluacionCurricular`, `GuardarEntrevista` y `FijarDesempate` y sus FormRequests: la guarda de tiempo se sustituye por «reclamo `fundado` de esta postulación, de una publicación de esta etapa (o de los finales para la entrevista y las bonificaciones), sin una publicación posterior de esa etapa»; la etapa siguiente exige que la huella actual coincida con la de la publicación vigente. Deja en verde T543 y T545.
- [ ] T554 [US5] Completar `PublicarEtapa` para la **nueva publicación** (R-106, FR-032): número siguiente, conserva la anterior, `puede_reclamar` solo para quienes cambiaron respecto de la vigente (parte pública o `detalle`), plazo opcional si nadie cambió y rechazo si hay reclamos `presentado`. Deja en verde T544.
- [ ] T555 [US5] Crear `app/Http/Controllers/Postulacion/ReclamoController.php` (`store`, ruta `postulacion.reclamos.store` con `throttle:10,1`; aceptado o repetido redirige a `resultados` con el toast «Recibimos tu reclamo N.° 000123») y `app/Http/Controllers/Seleccion/ReclamoController.php` (`index`, `update`; rutas `seleccion.reclamos.index|update`), con sus FormRequests. Las rutas del postulante no pasan por `ModoSoloLectura` (FR-041). Deja en verde T541, T542 y T546.
- [ ] T556 [US5] Crear `resources/js/components/evaluacion/formulario-de-reclamo.tsx` y `resources/js/pages/seleccion/reclamos/index.tsx`; ampliar `postulacion/resultados.tsx` con el formulario, el reclamo presentado y su resolución; mostrar en `curricular`, `postulacion`, `entrevista` y `finales` el aviso «Reclamo N.° … fundado: puedes corregir esta evaluación» y enviar `reclamo_id`; y en el panel, los reclamos presentados y los fundados sin publicar. Deja en verde T547 y T548.
- [ ] T557 [US5] Ampliar `app/Console/Commands/SuprimirPostulaciones.php` (R-114). Deja en verde T549.

### Seguridad transversal, verificación y despliegue (cierre de la US5)

**Purpose**: dejar probado lo que protege datos personales antes de abrir la página pública en producción, y desplegar en el **punto mínimo**.

- [ ] T558 [P] [US5] Ampliar `tests/Feature/Postulaciones/SinCacheTest.php` para recorrer todas las rutas con nombre `seleccion.*` nuevas, `postulacion.resultados.*`, `postulacion.reclamos.*` y `portal.resultados.*` y exigir `sin.cache` y `leer.primary`, y `sin.indexar` en la pública; y en `tests/Arch/AislamientoTest.php`, que ningún archivo de `app/Http/Controllers/Seleccion`, `Postulacion`, `ResultadosPublicosController.php` ni `app/Actions/Evaluacion` y `Reclamos` usa `Cache::` salvo la invalidación del catálogo (R-93, R-107).
- [ ] T559 [P] [US5] Ampliar `tests/Feature/Aislamiento/AccesoCruzadoTest.php` y `ColasYConsolaTest.php` (FR-037, SC-007): cada ruta nueva de selección, de resultados y de reclamos responde 404 desde otra municipalidad y con la postulación de otro postulante; `GenerarActa` falla cerrado sin `tenantId`; el escaneo de otra municipalidad da 404.
- [ ] T560 [US5] Crear `specs/006-evaluacion-resultados-reclamos/checklists/verificacion-manual.md` con los escenarios 1 a 27 de `quickstart.md` (el 26 marcado «opcional, US6»), la revisión del acta impresa, el recorrido de accesibilidad (teclado, NVDA o Narrador, Lighthouse a 390, 768 y 1024 px) y los pasos de despliegue, con columnas Resultado, Evidencia y Fecha.
- [ ] T561 [US5] Verificación previa al despliegue: correr `composer check` y `npm run check`, y la suite completa con su salida **completa** a un archivo del directorio temporal de la sesión (nunca truncada); resumir resultados y pendientes, y confirmar que la migración de las 7 tablas es aditiva y que no hay colas, variables de entorno ni dependencias nuevas.
- [ ] T562 [US5] 🧑 USUARIO Recorrer en local los escenarios 1 a 25 de `quickstart.md` con las cuentas de prueba (las pantallas con sesión las revisa el usuario, Regla 11), con teclado y a 390 px, y registrar en `checklists/verificacion-manual.md` (SC-001, SC-004, SC-005, SC-006, SC-010). Revisar el acta impresa (legible, firmas, página y huella).
- [ ] T563 [US5] 🧑 USUARIO **Despliegue a producción (punto mínimo, a más tardar el 10 de diciembre de 2026)**, con T558 a T562 hechas y la 006 fusionada a `main`:
    - Desplegar con `deploy/desplegar.sh` (el mismo despliegue de la 003: migraciones aditivas de las 7 tablas, sin colas ni variables nuevas) y comprobar que `supervisorctl status` muestra procesos en las colas `verificacion` y `constancias`.
    - Con `curl -I` sobre la URL pública de resultados de una convocatoria con publicación, detrás de Cloudflare, comprobar `X-Robots-Tag: noindex, nofollow`, `Cache-Control: no-store, private` y `cf-cache-status: DYNAMIC` o `BYPASS` (nunca `HIT`).
    - Comprobar que el detalle del portal muestra «Ver resultados», que un acta se genera en la cola, que su escaneo se sube directo a R2 y que el escaneo no se puede abrir sin sesión.
    - Registrarlo en `checklists/verificacion-manual.md`.

**Checkpoint**: la P1 y los reclamos están en producción. La US6 es opcional.

---

## Phase 8: User Story 6 — RRHH publica por separado la entrevista (Priority: P3) _(opcional)_

**⚠️ OPCIONAL**: esta fase no bloquea el despliegue ni el cierre de la feature. Se hace solo si sobra tiempo después de T563. Sin ella, los resultados finales incluyen los puntajes de la entrevista y un reclamo sobre los finales puede referirse también a ella (FR-034).

**Goal**: publicar los resultados de la entrevista como etapa propia, con acta, escaneo y plazo de reclamos.

**Independent Test**: escenario 26 de `quickstart.md`. RRHH publica la entrevista con su acta y plazo; los finales no se pueden publicar hasta que ese plazo venza y sus reclamos estén resueltos; en otra convocatoria, los finales muestran los puntajes de la entrevista.

### Tests for User Story 6 ⚠️

- [ ] T564 [P] [US6] Prueba `tests/Feature/Evaluacion/PublicacionEntrevistaTest.php` (rojo hasta T567 a T569) (FR-034, escenario 26):
    - Con la entrevista completa y su acta firmada, RRHH publica; la página pública muestra el puntaje de cada apto y «Aprobada» o «Desaprobada»; el plazo de reclamos propuesto es el día siguiente de 08:00 a 11:59 y su inicio debe ser posterior a la hora de la BD.
    - Publicar los finales con ese plazo abierto o con reclamos pendientes da 422 con el motivo; vencido y resuelto, se permite.
    - Solo los aptos evaluados en la entrevista pueden reclamar sobre ella; un no apto no.
    - Sin publicar la entrevista, los finales incluyen los puntajes de la entrevista y un reclamo sobre los finales permite corregirla (R-109).
- [ ] T565 [P] [US6] Ampliar `tests/Feature/Evaluacion/GeneradorDeActaTest.php` (rojo hasta T567): la etapa de entrevista imprime los puntajes por criterio, la suma, el mínimo y el estado.
- [ ] T566 [P] [US6] Ampliar `resources/js/pages/portal/resultados.test.tsx` y `postulacion/resultados.test.tsx` (rojo hasta T570): aparece la etapa de entrevista con su plazo y el reclamo sobre ella.

### Implementation for User Story 6

- [ ] T567 [US6] Ampliar `ResultadosDeEtapa` con la etapa de entrevista (R-103) y `acta.blade.php` con su sección. Deja en verde T565.
- [ ] T568 [US6] Ampliar `PublicarEtapa` con la etapa de entrevista: plazo ingresado por RRHH, solo aptos con `puede_reclamar`, y etapa completa.
- [ ] T569 [US6] Agregar a las guardas de los finales (R-101) que, si la entrevista se publicó, su plazo esté vencido, sin reclamos `presentado` ni correcciones sin republicar; si no se publicó, que los finales incluyan los puntajes de la entrevista (FR-034). Deja en verde T564 junto con T568.
- [ ] T570 [US6] Mostrar la etapa de entrevista en el panel de RRHH, en la página pública y en «Mis postulaciones». Deja en verde T566.

**Checkpoint**: la entrevista se puede publicar por separado (si se eligió hacerla).

---

## Phase 9: Polish & Cross-Cutting Concerns

**Purpose**: carga, operación, verificación manual y cierre.

- [ ] T571 [P] Crear `tests/carga/resultados.js` (k6, SC-008, R-107): escenario de 500 visitantes simultáneos a la página pública de resultados, con umbrales `http_req_duration: p(95)<1000` y 0 % de errores, junto a `portal.js`, con instrucciones en la cabecera para preparar los datos (una convocatoria con unas 1 000 filas publicadas).
- [ ] T572 [P] Actualizar `docs/operacion.md`: la cabecera `X-Robots-Tag` y `no-store` de la página pública de resultados detrás de Cloudflare y cómo comprobarlas con `curl -I`, que `GenerarActa` corre en la cola `constancias`, y el aviso de memoria de dompdf con actas de más de 1 000 filas (si supera 256 MB, partir el acta por puesto).
- [ ] T573 Completar `checklists/verificacion-manual.md` con los escenarios de la US6 (si se hizo) y el resultado de T563.
- [ ] T574 🧑 USUARIO Recorrer los escenarios 1 a 27 de `quickstart.md` que falten, con teclado, NVDA o Narrador y Lighthouse a 390, 768 y 1024 px en las pantallas de evaluación, de resultados públicos y de reclamos (SC-009), y registrar en `checklists/verificacion-manual.md`.
- [ ] T575 🧑 USUARIO **Sesión de carga**, fuera de pico: ejecutar `tests/carga/resultados.js` (SC-008) y, pendiente de la 005, `tests/carga/postulacion.js` (T442 de la 005); registrar las cifras en `checklists/verificacion-manual.md`.
- [ ] T576 Cerrar la feature (SC-001 a SC-010): revisar que `checklists/verificacion-manual.md` esté completa, correr `composer check` y `npm run check` con la salida de la suite en un archivo, y resumir resultados y pendientes. La prueba en producción de T577 se registra en la misma checklist cuando el usuario la termine.
- [ ] T577 🧑 USUARIO **Convocatoria de prueba en producción** (recorrido completo, SC-002), con T563 hecha (si hiciste la US6 o cualquier ajuste después de T563, despliega de nuevo antes):
    - **Preparar**, en una municipalidad de prueba o de demostración y con datos ficticios, una convocatoria titulada «[PRUEBA] …» con dos puestos (A de 1 plaza y B de 2 plazas), las dos bonificaciones activas y la configuración de evaluación con pesos 40/60, entrevista con máximo 50 y mínimo 30, y un comité de tres miembros vigentes (un RRHH, un evaluador y otro evaluador) más un evaluador que no es del comité.
    - **Ajustar las fechas del cronograma** para recorrerlo en una sola sesión de menos de 45 minutos, con la hora del servidor como referencia: cierre de postulación unos minutos después de las postulaciones; evaluación curricular desde el cierre hasta ~1 h; inicio de reclamos de la curricular unos minutos **después** de publicar (FR-024); entrevista desde el fin de los reclamos. Si la validación de la 004 exige más margen, moverlas desde el panel de RRHH con comunicado (FR-006a de la 004).
    - **Recorrer**, con cuentas de prueba reales y sin crear sesiones a mano (Regla 11): 3 o más postulaciones enviadas por puesto, una con discapacidad y otra con licenciado de las FF. AA., y una retirada; evaluación curricular (con una «No apta»); acta, escaneo firmado y publicación; consulta de la página pública sin sesión (nombres, DNI parcial, `noindex`); reclamo de la «No apta» dentro del plazo y otro fuera de plazo; resolución «fundada», corrección, acta rectificada y nueva publicación; entrevista (31 «Aprobada», 20 «Desaprobada», un «No se presentó»); finales con el orden de mérito, acta, publicación; plazo de reclamos vencido; y **Concluir**.
    - **Comprobar** que las cifras coinciden con el cálculo a mano (SC-003), que la auditoría liga la corrección al reclamo (SC-010), que el portal muestra la convocatoria como «Finalizada» y que ninguna página pública muestra DNI completo ni observaciones (SC-006).
    - Registrar tiempos, capturas y hallazgos en `checklists/verificacion-manual.md`; al terminar, dejar la convocatoria de prueba fuera de la vista pública (por ejemplo, en la municipalidad de demostración) o avisar si debe retirarse.

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: sin dependencias. T462 y T463 se pueden hacer en cualquier momento antes de T471 y T472.
- **Foundational (Phase 2)**: depende de Setup; bloquea todas las historias. T471 va antes de T472; T472, antes de T473; T473, antes de T474 y T475; T476, antes de T477 y T480.
- **US1 (Phase 3)**: tras Foundational. Es el MVP del comité.
- **US2 (Phase 4)**: tras US1 (necesita evaluaciones completas para generar el acta).
- **US3 (Phase 5)**: tras US2 (necesita los resultados curriculares publicados).
- **US4 (Phase 6)**: tras US3 (necesita las entrevistas completas) y reutiliza el acta y la publicación de US2.
- **US5 (Phase 7)**: tras US4. Sus pruebas de bloqueo (T545) dependen de las guardas que ya dejaron US3 y US4; sus tareas T553 y T554 completan `GuardaDeEvaluacion` y `PublicarEtapa`.
    - T558 a T562 van después de T557; **T563 (despliegue) es la última de la US5** y requiere T558 a T562.
- **US6 (Phase 8)**: **opcional**, tras el despliegue (T563) para no retrasarlo; independiente de la US5 salvo por `PublicarEtapa` y `ResultadosDeEtapa`.
- **Polish (Phase 9)**: T571 a T573 tras las historias deseadas. T576 cierra la feature; **T577 (usuario, en producción) es la última tarea**.

### Within Each User Story

- Pruebas primero, en rojo hasta la tarea indicada; luego acciones, servicios, controladores y pantallas.
- Archivos compartidos, que no se tocan en paralelo:
    - `app/Actions/Evaluacion/PublicarEtapa.php`: T511, T539, T554 y T568.
    - `app/Services/ResultadosDeEtapa.php`: T481, T524, T533 y T567.
    - `app/Actions/Evaluacion/GuardaDeEvaluacion.php`: T480 y T553.
    - `resources/views/pdf/acta.blade.php`: T507, T539 y T567.
    - `routes/seleccion.php`: T491, T512, T524, T535, T538 y T555.
    - `routes/postulacion.php`: T516 y T555. `routes/portal.php`: T513.
    - `resources/js/pages/seleccion/evaluacion/index.tsx`: T494, T518, T540 y T570.
    - `resources/js/pages/postulacion/resultados.tsx`: T517 y T556.
    - `resources/js/pages/portal/resultados.tsx`: T515 y T570.
    - `tests/Arch/AislamientoTest.php`: T470 y T558. `tests/Datasets/ModelosConTenant.php`: T475.

### Parallel Opportunities

- Setup: T462 y T463.
- Foundational: las pruebas T464 a T470; luego T471, T474 y T476 entre sí.
- US1: las pruebas T482 a T488; T492 con T489.
- US2: las pruebas T495 a T505; T514 con T506 a T508.
- US3: las pruebas T519 a T521; T525 con T522.
- US4: las pruebas T527 a T532.
- US5: las pruebas T541 a T549; T558 con T559.
- US6: las pruebas T564 a T566.
- Polish: T571 y T572.

---

## Parallel Example: Foundational

```bash
# Pruebas de la base juntas (en rojo):
Task: "T464 CalculadoraDeResultadosTest en tests/Unit/"
Task: "T465 RenderizadorDePdfTest en tests/Unit/"
Task: "T466 EvaluacionTablasTest en tests/Migraciones/"
Task: "T467 EvaluacionPolicyTest en tests/Feature/Evaluacion/"
Task: "T468 GuardaDeEvaluacionTest en tests/Feature/Evaluacion/"
Task: "T469 ResultadosDeEtapaTest en tests/Feature/Evaluacion/"

# Sin dependencias entre sí (tras T473):
Task: "T474 Factories con estados"
Task: "T476 Objetos de valor en app/Services/"
```

## Parallel Example: User Story 2

```bash
Task: "T495 ActaTest en tests/Feature/Evaluacion/"
Task: "T497 EscaneoDeActaTest en tests/Feature/Evaluacion/"
Task: "T498 PublicacionTest en tests/Feature/Evaluacion/"
Task: "T499 ResultadosPublicosTest en tests/Feature/Portal/"
Task: "T502 plazo-de-reclamos.test.ts en resources/js/lib/"
Task: "T503 resultados.test.tsx en resources/js/pages/portal/"
```

---

## Implementation Strategy

### Corte mínimo para producción (US1 a US5)

1. Fases 1 y 2: configuración, tablas, cálculo puro, candado, Policy y instantánea.
2. US1: evaluación curricular.
3. US2: acta, escaneo, publicación, página pública y resultados del postulante.
4. US3: entrevista.
5. US4: finales, conclusión y desierta. **El flujo P1 ya cierra de punta a punta, pero aún no se despliega.**
6. US5: reclamos, corrección y nueva publicación; luego las pruebas de seguridad transversal, la verificación previa y el **despliegue (T563)**.
7. **Validar**: escenarios 1 a 25 de `quickstart.md` y `curl -I` en producción.

### Incremental Delivery

1. Base → US1 → US2 → US3 → US4 → US5 → **despliegue**.
2. US6 (opcional) y su redespliegue, solo si sobra tiempo.
3. Polish, accesibilidad, carga, cierre y la prueba de punta a punta en producción (T577).

### Recorte si falta tiempo

- Si la US5 no llega al 10 de diciembre, se despliega con las fases hasta la US4 y se informa que durante el plazo de la curricular los reclamos van por mesa de partes, fuera del sistema (Riesgos de `plan.md`). Es aceptable para la presentación del 15, pero no para producción real.
- La US6 nunca bloquea el despliegue.

---

## Notes

- [P] = archivos distintos y sin dependencias pendientes.
- La etiqueta [USn] traza cada tarea a su historia; cada historia se prueba sola con sus pruebas.
- Las pruebas fallan antes de implementar y el commit de la prueba lo declara («rojo esperado hasta Txxx»).
- Detente en cada checkpoint para validar la historia.
- Si una tarea exige una decisión que los documentos no cubren o contradice la constitución, DETENTE y pregunta (`tmp-impl-reglas.md`, regla 4).
