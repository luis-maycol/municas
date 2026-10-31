---
description: 'Lista de tareas de la feature 002: planes con precio, cambio de plan y landing comercial'
---

# Tasks: Planes con precio, cambio de plan y landing comercial

**Input**: documentos de diseño en `/specs/002-planes-precios-landing/`

**Prerequisites**: [plan.md](./plan.md), [spec.md](./spec.md), [research.md](./research.md), [data-model.md](./data-model.md), [contracts/](./contracts/), [quickstart.md](./quickstart.md)

**Tests**: SÍ se incluyen. La constitución (Principio VI) exige pruebas Pest sobre MySQL (`municas_test`, nunca SQLite) para cada requisito; la matriz de [quickstart.md](./quickstart.md) fija los archivos de prueba. En cada historia las pruebas se escriben primero y cada una indica «(rojo esperado hasta Txxx)»: la tarea tras la cual debe pasar.

**Organization**: tareas agrupadas por historia de usuario. La numeración sigue a la 001 (T001–T133) y empieza en T134. Las tareas T218–T222 se añadieron tras `/speckit-analyze` (S3-04) y están ubicadas en su fase (T218 en Foundational; T219–T222 en Polish), no al final.

## Formato: `[ID] [P?] [Story] Descripción`

- **[P]**: puede ejecutarse en paralelo (archivos distintos, sin dependencias pendientes)
- **[Story]**: historia a la que pertenece (US1…US6)
- Cada tarea cita su requisito (FR/SC/R) y es un commit propio: `T1NN: descripción` en español (Principio IX)

## Convenciones que aplican a TODAS las tareas

- Las de la 001 siguen vigentes: `php artisan make:* --no-interaction`; `#[Table('...')]` igual a la migración (Regla 10); `#[Fillable]`, `@property` y `casts()` según la skill `municas-modulo-laravel`; FK con `restrictOnDelete()`; fechas UTC; mensajes en español con `Inertia::flash('toast', ...)`; Wayfinder en React y `php artisan wayfinder:generate` tras añadir rutas; `vendor/bin/pint --dirty --format agent` y las pruebas afectadas antes de cerrar cada tarea; `composer check` y `npm run check` al cerrar cada fase.
- **Sin SQL crudo nuevo en `app/`** y sin `now(` de PHP: la prueba de arquitectura de la 001 (`tests/Arch/AislamientoTest.php`) no se amplía. Las columnas generadas y los `CHECK` van en migraciones; las sentencias condicionales usan el constructor de Eloquent (`->where(...)->update([...])`). La hora de negocio (toda columna `*_en`) sale de `app(RelojDeBaseDeDatos::class)->ahora()` o de una instancia inyectada (`ahora()` es un método de instancia, no estático).
- **Respuestas de autorización** (contrato de la 001, sin tocar `EsRol`): rol insuficiente ⇒ **403**; acceso cruzado entre municipalidades o recurso ajeno ⇒ **404** idéntico al inexistente.
- **Ningún `lockForUpdate()` nuevo**: carreras resueltas con `UNIQUE`, versión optimista y sentencias condicionales (research R-22, R-25).
- Montos en céntimos enteros con IGV incluido; en pantalla siempre con `formatearSoles` (React) o `FormatoDeSoles` (PHP) y el texto «incluye IGV» (R-21).
- `detalle` de auditoría sin nombre, correo, celular, comentario, observación, nota ni mensaje; los diffs `antes`/`despues` nunca incluyen `version` ni `recomendado_unico`.
- Interfaz según `docs/design.md` 1.2.0 y `docs/design/prototipo/v2/`; colores solo como variables de `resources/css/app.css`; componentes de `resources/js/components/ui` (Radix ya instalado). Tuteo en lo público, trato neutro en el panel.
- Notificaciones: `ShouldQueue` + `ShouldDispatchAfterCommit` + trait `ConTenant` con `tenantId` explícito.
- Única dependencia nueva permitida: `@fontsource/instrument-serif`. Ninguna otra sin consultar.

---

## Phase 1: Setup (infraestructura compartida)

**Purpose**: configuración, enums y la dependencia aprobada.

- [x] T134 Ampliar `config/municas.php`: `precios_referenciales` = `env('MUNICAS_PRECIOS_REFERENCIALES', true)`, `demo_segundos_minimos` = 3, `demo_conservacion_meses` = 12, `correo_contacto` = `env('MUNICAS_CORREO_CONTACTO')`, y añadir `'demo'` a `slugs_reservados`; documentar ambas variables en `.env.example` (la versión de la política **no** cambia aquí: lo hace T188) (FR-007, FR-019, FR-022, FR-022b; contracts/puertos-y-notificaciones.md §Configuración)
- [x] T135 [P] Instalar `@fontsource/instrument-serif` (`npm install @fontsource/instrument-serif`; única dependencia nueva, aprobada) y añadir a `resources/css/app.css` las variables `--landing-lienzo` (#CFE5E6), `--landing-contenedor` (#F4F5F4) y `--landing-contraste` (#1F4A4F) expuestas como colores de Tailwind v4 (`@theme`); no importar la fuente en `app.css` (se importa `@fontsource/instrument-serif/400-italic.css` solo desde las páginas públicas en T170 y T212) (R-28, Principio VIII, Complexity Tracking)
- [x] T136 [P] Crear enums respaldados por `string` en `app/Enums/`: `PeriodoContratado` (`mensual`, `trimestral`, `anual`; `meses(): int` 1/3/12, `factorAnual(): int` 12/4/1, `columnaDePrecio(): string` `precio_mensual_centimos`/`precio_trimestral_centimos`/`precio_anual_centimos`, `etiqueta(): string` «Mensual»/«Trimestral»/«Anual»), `EstadoSolicitudCambioPlan` (`pendiente`, `aprobada`, `rechazada`, `retirada`) y `EstadoSolicitudDemo` (`pendiente`, `atendida`, `descartada`), cada uno con `etiqueta()` en español (data-model.md §Enums)

---

## Phase 2: Foundational (prerrequisitos que bloquean las historias)

**Purpose**: precios en la BD, plan contratado de la municipalidad, formato de soles y el catálogo público de planes que comparten la landing (US2) y «Mi plan» (US4).

**⚠️ CRITICAL**: ninguna historia empieza hasta terminar esta fase.

### Pruebas fundacionales (escribir primero)

- [x] T137 [P] Prueba unitaria `tests/Unit/FormatoDeSolesTest.php` (rojo esperado hasta T140): `formatear(290000)` ⇒ «S/ 2,900.00» (coma para miles y punto decimal, como SIAF); `formatear(168050)` ⇒ «S/ 1,680.50»; `formatear(5)` ⇒ «S/ 0.05»; `formatear(119000000)` ⇒ «S/ 1,190,000.00»; `formatearCorto(290000)` ⇒ «S/ 2,900» (omite «.00» si los céntimos son 0) y `formatearCorto(168050)` ⇒ «S/ 1,680.50»; `aCentimos` acepta «1680», «1680.5», «1680,50» y « 1680,50 » ⇒ 168000/168050/168050/168050 sin usar `float`; rechaza «-5», «10.555», «» y «abc» con `InvalidArgumentException` (FR-001, FR-003, R-21)
- [x] T138 [P] Prueba `resources/js/lib/moneda.test.ts` con `vp test` (rojo esperado hasta T141): los mismos casos de `formatear` y `formatearCorto` que T137 para `formatearSoles(centimos)` y `formatearSolesCorto(centimos)` (FR-001, R-21)
- [x] T139 [P] Prueba `tests/Feature/Planes/CatalogoDePlanesTest.php` (rojo esperado hasta T145): `visibles()` devuelve solo planes con `visible = true`, por `orden` y luego `id`; cada elemento tiene **exactamente** las claves `id`, `nombre`, `descripcion`, `recomendado`, `max_usuarios`, `max_convocatorias_activas`, `max_almacenamiento_mb` y `precios` (`mensual`, `trimestral`, `anual`, cada uno `{centimos, ahorro_porcentaje}`) y nunca `version`, `visible`, `orden` ni timestamps; `ahorro_porcentaje` con los precios iniciales: anual 16 en los tres planes, trimestral 4 (Básico) y 5 (Estándar y Provincial), mensual `null`; un precio trimestral ≥ 3 × mensual ⇒ `null` (FR-012, FR-012a, R-24)
- [x] T218 [P] Prueba `tests/Migraciones/RellenoDeMigracionesTest.php` (rojo esperado hasta T143), en una carpeta base de pruebas nueva aprobada por el usuario: registrar en `tests/Pest.php` `pest()->extend(TestCase::class)->use(DatabaseMigrations::class)->in('Migraciones')`, de modo que `DatabaseMigrations` se use **solo** en esa carpeta y `RefreshDatabase` siga aplicándose a `tests/Feature` (en MySQL los cambios de esquema confirman la transacción al instante, así que `RefreshDatabase` no podría deshacer el rollback). Con `migrate:rollback --step=2` sobre `municas_test` y filas sembradas sin los campos nuevos (planes «Básico», «Estándar», «Provincial» y uno «Plan Antiguo»; una municipalidad en cada uno), al volver a migrar: los tres planes por nombre quedan con los precios, orden, descripciones y recomendado de FR-006; «Plan Antiguo» queda con los precios del Básico, `visible = false`, `descripcion` «Plan por revisar» y `orden` 99; cada municipalidad existente queda con `periodo = anual` y `precio_pactado_centimos` = precio anual de su plan; las columnas terminan NOT NULL (FR-006, FR-009, Assumptions; T142, T143)

### Esquema, modelos y servicios

- [x] T140 [P] Servicio `app/Services/FormatoDeSoles.php` con `formatear(int $centimos): string` («S/ 2,900.00»), `formatearCorto(int $centimos): string` («S/ 2,900» si los céntimos son 0; si no, igual que `formatear`) y `aCentimos(string $soles): int` (normaliza coma a punto y quita espacios, valida `^\d{1,7}(\.\d{1,2})?$`, convierte por cadenas) (FR-001, FR-001b, FR-003, R-21)
- [x] T141 [P] Helper `resources/js/lib/moneda.ts` con `formatearSoles(centimos: number): string` y `formatearSolesCorto(centimos: number): string`, mismos formatos que `formatear` y `formatearCorto` de T140, sin `Intl.NumberFormat` (R-21)
- [x] T142 Migración `ampliar_planes_con_precios` sobre `planes`: `descripcion` varchar(120), `precio_mensual_centimos`, `precio_trimestral_centimos`, `precio_anual_centimos` unsigned int, `visible` boolean default `true`, `recomendado` boolean default `false`, `orden` smallint unsigned, `version` unsigned int default 1; columna generada `recomendado_unico` = `IF(recomendado, 1, NULL)` con `UNIQUE`; `CHECK` de los tres precios `> 0` y `CHECK (recomendado = 0 OR visible = 1)`; índice `(visible, orden)`. Datos: rellena los tres planes por nombre con los valores de la carga inicial (Básico 29 000/83 000/290 000, orden 1; Estándar 59 000/168 000/590 000, orden 2, recomendado; Provincial 119 000/339 000/1 190 000, orden 3, con sus descripciones de FR-006) y cualquier otro plan con los precios del Básico, `visible = false`, `descripcion` «Plan por revisar» y `orden` 99; añade columnas como nulables, rellena y luego las vuelve obligatorias (FR-001, FR-001a, FR-006, FR-008, R-22; data-model.md §planes)
- [ ] T143 Migración `ampliar_municipalidades_con_plan_contratado`: `periodo` enum(`mensual`,`trimestral`,`anual`) y `precio_pactado_centimos` unsigned int con `CHECK > 0`; las existentes quedan con `periodo = anual` y `precio_pactado_centimos` = `precio_anual_centimos` de su plan (rellenar nulable y luego obligatoria) (depende de T142) (FR-009, R-23; Assumptions)
- [ ] T144 Ampliar `app/Models/Plan.php` (`@property` y `casts()` de los campos nuevos; `#[Fillable]` con `nombre`, `descripcion`, límites, los tres precios, `visible`, `recomendado`, `orden`, sin `version` ni `recomendado_unico`; método `precio(PeriodoContratado): int`) y `app/Models/Municipalidad.php` (`periodo` como `PeriodoContratado`, `precio_pactado_centimos`; **quitar `plan_id` de `#[Fillable]`**: solo `AsignarPlan` lo escribe, T159); ampliar `database/factories/PlanFactory.php` (precios válidos, `visible = true`, descripción) con estados `oculto()`, `recomendado()` y `conPrecios(int $mensual, int $trimestral, int $anual)`, y `MunicipalidadFactory` (periodo `anual` y precio pactado del plan) (depende de T142, T143) (data-model.md) — **Adelantado en T142** (decisión del usuario, para mantener verde la suite de la 001): los campos nuevos en la `definition()` de `PlanFactory` (descripción, tres precios válidos, `visible = true`, `orden`). **Adelantado en T143**: periodo `anual` y precio pactado del plan en la `definition()` de `MunicipalidadFactory`. T144 conserva el modelo, los estados `oculto()`, `recomendado()` y `conPrecios()`, y lo demás
- [ ] T145 Servicio `app/Services/CatalogoDePlanes.php`: `visibles(): array` con la forma exacta de T139 (`@phpstan-type PlanPublico`), único lugar que construye los datos públicos de un plan para la landing y «Mi plan»; `ahorro(Plan, PeriodoContratado): ?int` con `intdiv(100 × (mensual × meses − precio), mensual × meses)` y `null` si ≤ 0 o si el periodo es mensual; lectura sin `useWritePdo` (puede ir a la réplica) (depende de T144) (FR-012, FR-012a, R-24)

**Checkpoint**: T137–T139 y T218 en verde; `php artisan migrate:fresh --seed` sin errores.

---

## Phase 3: User Story 1 — El Súper Admin define los planes y sus precios (Priority: P1) 🎯 MVP

**Goal**: el Súper Admin crea, edita, oculta, ordena, recomienda y elimina (si no está en uso) planes con precios en soles, todo auditado; cada municipalidad tiene periodo y precio pactado.

**Independent Test**: editar el precio anual del Estándar; la lista muestra el nuevo monto con «incluye IGV», la auditoría guarda antes y después, y un RRHH que intenta lo mismo recibe 403 (quickstart escenarios 5–8).

### Tests for User Story 1 ⚠️

- [ ] T146 [P] [US1] Prueba `tests/Feature/Planes/GuardarPlanTest.php` (rojo esperado hasta T157): crear y editar con precios «1680», «1680,5» y «1680.50» guarda céntimos; `index` devuelve los planes por `orden` con precios formateables, `visible`, `recomendado` y municipalidades que lo usan; dataset de inválidos (precio negativo, cero, «10.555», vacío, texto; `descripcion` vacía o de 121 caracteres; `nombre` repetido ⇒ «Ya existe un plan con ese nombre.») ⇒ error en el campo con motivo y sin cambios; ocultar un plan asignado no cambia `plan_id` de ninguna municipalidad. Ajustar `tests/Feature/Municipalidades/PlanesTest.php` de la 001 **solo con campos nuevos**: `datosDePlan()` y los `PATCH` añaden `descripcion`, `precio_mensual`, `precio_trimestral`, `precio_anual` y `version` con los **valores actuales del plan** (así el diff auditado no crece y la aserción exacta de `cambios` sigue igual); la prueba de RRHH y postulantes **mantiene `assertForbidden()`** (403); ninguna aserción se quita ni se debilita (FR-001, FR-001b, FR-002, FR-003, FR-004, US1 escenarios 2–4)
- [ ] T147 [P] [US1] Prueba `tests/Feature/Planes/RecomendadoTest.php` (rojo esperado hasta T157): marcar Provincial como recomendado quita la marca a Estándar en la misma operación y audita `plan.actualizado` de ambos (`recomendado` antes/después); ocultar el recomendado le quita la marca; marcar un plan oculto como recomendado ⇒ error en `recomendado`; insertar directo dos recomendados choca con el `UNIQUE` de `recomendado_unico` (FR-001a, R-22)
- [ ] T148 [P] [US1] Prueba `tests/Feature/Planes/EdicionConcurrenteTest.php` (rojo esperado hasta T157): dos `PATCH` con la misma `version`: el primero guarda y sube `version` a 2; el segundo ⇒ 422 en `version` con «Otra persona cambió este plan mientras lo editabas. Recarga la página para ver los valores actuales.» y el valor del primero se conserva (FR-008, R-22)
- [ ] T149 [P] [US1] Prueba `tests/Feature/Planes/EliminarPlanTest.php` (rojo esperado hasta T157): plan sin referencias ⇒ eliminado y auditado `plan.eliminado` (`detalle` con `nombre`, `tenant_id` nulo); plan asignado a una municipalidad ⇒ 422 «Este plan está en uso; solo puede ocultarse» y sigue existiendo (la referencia por solicitudes se prueba en T192) (FR-004, R-22)
- [ ] T150 [P] [US1] Prueba `tests/Feature/Planes/AccesoTest.php` (rojo esperado hasta T157): RRHH, evaluador y postulante reciben **403** (rol insuficiente, `rol:super_admin`) en `GET /admin/planes`, `POST /admin/planes`, `PATCH /admin/planes/{plan}` y `DELETE /admin/planes/{plan}`, sin cambios en la BD ni auditorías nuevas (FR-002, US1 escenario 5)
- [ ] T151 [P] [US1] Prueba `tests/Feature/Planes/AuditoriaDePlanesTest.php` (rojo esperado hasta T157): `plan.creado` guarda todos los campos; `plan.actualizado` guarda en `antes`/`despues` **solo** los campos modificados (precios en céntimos) y **nunca** `version` ni `recomendado_unico`, aunque `version` suba, con `actor_id`, `sujeto` el plan y `tenant_id` nulo (FR-005)
- [ ] T152 [P] [US1] Ampliar `tests/Feature/Municipalidades/PlanSeederTest.php` (rojo esperado hasta T158): tras el seeder existen Básico (29 000/83 000/290 000), Estándar (59 000/168 000/590 000) y Provincial (119 000/339 000/1 190 000), visibles, con orden 1/2/3, las descripciones de FR-006, solo Estándar recomendado y los límites de la 001 sin cambios; ejecutarlo dos veces no duplica (FR-006)
- [ ] T153 [P] [US1] Prueba `tests/Feature/Municipalidades/PlanContratadoTest.php` (rojo esperado hasta T160): el alta exige `periodo` (falta ⇒ 422) y copia el precio vigente de ese periodo a `precio_pactado_centimos`; editar después el precio de lista no cambia el pactado; la edición directa con otro plan o periodo fija el nuevo precio vigente y audita `municipalidad.plan_cambiado` con `origen: edicion` y plan, periodo y precio antes/después; el alta audita con `origen: alta`; editar sin cambiar plan ni periodo no audita el cambio de plan; se puede asignar un plan oculto. Ajustar de la 001, **solo con campos nuevos y sin quitar ni debilitar aserciones**: el helper `datosDeAltaDeMunicipalidad` de `tests/Pest.php` añade `periodo`; `tests/Feature/Municipalidades/IdentificadorInmutableTest.php` envía en su `PATCH` el `periodo` actual; `tests/Feature/Municipalidades/RegistroTest.php` añade `municipalidad.plan_cambiado` a la **lista exacta** de acciones auditadas, que sigue comparándose con `toBe` (nunca `toContain`). `MunicipalidadTest.php` no se toca (no hace peticiones HTTP) (FR-009, FR-010, R-23)

### Implementation for User Story 1

- [ ] T154 [US1] Ampliar `app/Http/Requests/Admin/GuardarPlanRequest.php`: `prepareForValidation` normaliza los precios (coma decimal a punto, sin espacios); reglas `descripcion` requerida, string, máx. 120; `precio_mensual`, `precio_trimestral`, `precio_anual` requeridos con `regex:/^\d{1,7}(\.\d{1,2})?$/` y mayor que 0; `visible` y `recomendado` booleanos; `orden` entero 0–65535; `version` requerida en `update` (entero ≥ 1); mensajes y atributos en español que dicen el motivo («a lo sumo dos decimales», «debe ser mayor que cero»); método `datos(): array` que devuelve los precios ya en céntimos con `FormatoDeSoles::aCentimos` (FR-001, FR-003, R-21)
- [ ] T155 [US1] Acción `app/Actions/Planes/GuardarPlan.php`: en una transacción crea o actualiza; en la edición usa `Plan::whereKey($id)->where('version', $version)->update([...$datos, 'version' => $version + 1])` y, si afecta 0 filas, lanza `ValidationException` en `version` con el mensaje de T148; si `visible` es falso fuerza `recomendado = false`; si `recomendado` es verdadero, antes quita la marca al plan que la tenga (`update`) y audita su `plan.actualizado`; audita `plan.creado` (todos los campos editables) o `plan.actualizado` (solo los campos modificados en `antes`/`despues`, excluyendo siempre `version` y `recomendado_unico`) con `Auditor` (depende de T154) (FR-001a, FR-005, FR-008, R-22)
- [ ] T156 [US1] Acción `app/Actions/Planes/EliminarPlan.php` (rechaza con `ValidationException` «Este plan está en uso; solo puede ocultarse» si tiene municipalidades o solicitudes de cambio que lo refieran; si no, borra y audita `plan.eliminado`) y ampliar `app/Policies/PlanPolicy.php`: `delete` solo `super_admin` (FR-004, R-22)
- [ ] T157 [US1] Ampliar `app/Http/Controllers/Admin/PlanController.php`: `index` por `orden` con precios en céntimos, `visible`, `recomendado`, `version` y conteo de municipalidades; `edit` envía `version`; `store`/`update` delegan en `GuardarPlan`; nuevo `destroy` → `EliminarPlan`; quitar `'destroy'` del `except` de la ruta en `routes/admin.php`; toasts «Plan creado.», «Plan actualizado.», «Plan eliminado.»; `php artisan wayfinder:generate` (depende de T155, T156) (FR-001–FR-005, FR-008; contracts/rutas-http.md)
- [ ] T158 [P] [US1] Ampliar `database/seeders/PlanSeeder.php` (sigue idempotente con `updateOrCreate` por nombre) con descripciones, precios en céntimos, `visible`, `orden` y Estándar `recomendado`, conservando los límites de la 001 (FR-006) — **Adelantado en T142** (decisión del usuario): los datos de la carga inicial (descripciones, precios en céntimos, `visible`, `orden` y Estándar `recomendado`); T158 conserva su prueba (T152) y la revisión final del seeder
- [ ] T159 [US1] Acción `app/Actions/Municipalidades/AsignarPlan.php`: `ejecutar(Municipalidad, Plan, PeriodoContratado, string $origen): void` (origen ∈ `alta`, `edicion`, `solicitud`) que fija `plan_id`, `periodo` y `precio_pactado_centimos` = `$plan->precio($periodo)` y audita `municipalidad.plan_cambiado` con `origen` y plan, periodo y precio antes/después (en `alta`, `antes` nulo); único escritor de esos tres campos. En `alta` recibe la municipalidad **aún sin guardar**: fija los tres campos con `forceFill` **antes del primer `save()`** (son NOT NULL sin valor por defecto), la guarda y audita **después**, cuando ya tiene `id`; en `edicion` y `solicitud` actualiza la fila existente y audita (FR-009, R-23)
- [ ] T160 [US1] Usar `AsignarPlan` en `app/Actions/Municipalidades/RegistrarMunicipalidad.php` (origen `alta`, sobre el modelo nuevo antes de su primer `save()`, dentro de la transacción del alta) y en la actualización de `app/Http/Controllers/Admin/MunicipalidadController.php` (origen `edicion`, solo si cambian plan o periodo); añadir `periodo` requerido con `Rule::enum(PeriodoContratado::class)` a `RegistrarMunicipalidadRequest` y `ActualizarMunicipalidadRequest`; `create`/`edit`/`show` envían plan, periodo, precio pactado y los planes (incluidos ocultos, marcados) con sus tres precios (depende de T159) (FR-009, FR-010)
- [ ] T161 [P] [US1] Ampliar `resources/js/components/plan-formulario.tsx` y las páginas `resources/js/pages/admin/planes/{index,create,edit}.tsx`: descripción con contador de 120, tres precios en soles (`inputMode="decimal"`, etiqueta con «incluye IGV»), casillas visible y recomendado, orden, `version` oculta; aviso de edición concurrente con botón «Recargar»; lista con precios por `formatearSoles`, insignias «Oculto» y «Recomendado» con texto, y botón «Eliminar» con diálogo de confirmación (`dialogo-de-accion.tsx`) (depende de T157) (FR-001–FR-005, FR-008, FR-038)
- [ ] T162 [P] [US1] Ampliar `resources/js/components/municipalidad-formulario.tsx` y `resources/js/pages/admin/municipalidades/{create,edit,show}.tsx`: selector de periodo junto al plan, precio que se pactará (formateado, «incluye IGV») según plan y periodo elegidos, y en `show` el plan contratado con periodo y precio pactado (depende de T160) (FR-009, FR-010, FR-001b)

**Checkpoint**: T146–T153 en verde; quickstart escenarios 5–8.

---

## Phase 4: User Story 2 — Landing comercial pública para municipalidades (Priority: P1)

**Goal**: `/` muestra la landing comercial del prototipo v2 con planes de la BD, selector de periodo, ahorro calculado y «Ir a mi panel» para quien tiene sesión.

**Independent Test**: abrir `/` sin sesión a 390 px, recorrerla con teclado y cambiar a «Anual» viendo los precios de la BD (quickstart escenarios 1–4, 9 y 22).

### Tests for User Story 2 ⚠️

- [ ] T163 [P] [US2] Prueba `tests/Feature/Landing/LandingTest.php` (rojo esperado hasta T170): `GET /` sin sesión renderiza el componente Inertia `landing` (ya no `welcome`) con `precios_referenciales`, `correo_contacto` y `conservacion_meses`; responde 200 también cuando no hay planes visibles; los textos fijos enviados por el servidor usan tuteo (FR-011, FR-013, FR-038)
- [ ] T164 [P] [US2] Prueba `tests/Feature/Landing/PlanesEnLandingTest.php` (rojo esperado hasta T170): `planes` contiene solo los visibles, en orden, con la forma exacta de `CatalogoDePlanes` (sin `version`); ahorro 16/4/5 con los datos iniciales; sin planes visibles ⇒ lista vacía; `precios_referenciales` sigue a la configuración en `true` y en `false` (`config()->set`); un precio cambiado se ve en la siguiente petición (sin caché) (FR-007, FR-012, FR-012a, SC-004)
- [ ] T165 [P] [US2] Prueba `tests/Feature/Landing/IrAMiPanelTest.php` (rojo esperado hasta T170): dataset por tipo de cuenta: sin sesión ⇒ `inicio` nulo; postulante ⇒ `postulante`; RRHH, evaluador y Súper Admin ⇒ `panel` (FR-014, US2 escenario 4, contracts/rutas-http.md §Destino)

### Implementation for User Story 2

- [ ] T166 [US2] Controlador `app/Http/Controllers/LandingController.php` (`__invoke`): props `planes` (`CatalogoDePlanes::visibles()`), `precios_referenciales`, `correo_contacto`, `conservacion_meses` e `inicio` (`postulante` si `esPostulante()`, `panel` para cualquier otra cuenta autenticada, `null` sin sesión); reemplazar en `routes/web.php` `Route::inertia('/', 'welcome')` por `Route::get('/', LandingController::class)->name('home')` y eliminar `resources/js/pages/welcome.tsx`; `php artisan wayfinder:generate` (depende de T145) (FR-011, FR-012, FR-014, R-28)
- [ ] T167 [P] [US2] Componentes `resources/js/components/landing/barra-landing.tsx` (píldora flotante con logo, enlaces de ancla Producto, Cómo funciona, Planes, Preguntas; «Iniciar sesión» o «Ir a mi panel» según `inicio` con `login()`, `postulante.perfil.show()` o `dashboard()`; botón «Solicitar demo» a `#demo`; en móvil menú compacto con `Sheet` de `components/ui`, botón con `aria-label` y `aria-expanded`), `titular.tsx` (56–68 px, peso 800, una o dos palabras en Instrument Serif cursiva con la clase de la fuente), `franja-normas.tsx` (D. Leg. 1057, Ley 29733, WCAG 2.1 AA, doble factor, auditoría, datos aislados por municipalidad; sin logos de clientes) y `pie-landing.tsx` (enlace a `politica-privacidad()`, correo de contacto); botones en píldora de alto ≥ 44 px (FR-011, FR-013, FR-014, FR-015)
- [ ] T168 [P] [US2] Componentes `resources/js/components/landing/vistas-de-ejemplo.tsx` (vistas del producto dibujadas con componentes y datos fijos, etiqueta visible «Datos de ejemplo», partes decorativas con `aria-hidden` y un resumen en texto para lectores de pantalla), `como-funciona.tsx`, `preguntas-frecuentes.tsx` (con `Collapsible`, botón con `aria-expanded` y `aria-controls`; incluye la pregunta de contratación por orden de servicio por debajo de 8 UIT y, solo como texto, el plazo de conservación de la demo y el correo para pedir la eliminación) y `llamada-final.tsx`; sección de contraste con `--landing-contraste` y texto blanco (FR-011, FR-013, FR-015, FR-016, FR-022b)
- [ ] T169 [P] [US2] Componentes `resources/js/components/landing/selector-de-periodo.tsx` (`ToggleGroup` `type="single"` con `aria-label="Periodo de pago"`, opciones Mensual, Trimestral, Anual; por defecto Anual; anuncia la elegida), `tarjeta-de-plan.tsx` (nombre, descripción, precio con `formatearSoles` y sufijo «al mes»/«por trimestre»/«al año», «incluye IGV», «N % menos que pagar mes a mes» solo si `ahorro_porcentaje` no es nulo, límites de usuarios, convocatorias activas y almacenamiento, recomendado destacado con texto «Recomendado», no solo color) y `seccion-planes.tsx` (marca «Precios referenciales» si la configuración está activa; sin planes ⇒ frase que invita a solicitar una demo con botón a `#demo`) (FR-007, FR-012, FR-012a, FR-001b, US2 escenario 7)
- [ ] T170 [US2] Página `resources/js/pages/landing.tsx` con layout `publico-layout` y lienzo `--landing-lienzo`/contenedor `--landing-contenedor` (radio 28 px): barra, titular, franja de normas, producto, cómo funciona, planes, preguntas, llamada final con la sección `#demo` (por ahora el correo de contacto; T186 pone el formulario) y pie, en ese orden; importa `@fontsource/instrument-serif/400-italic.css`; un solo `h1`; sin imágenes de foto ni video; sin desplazamiento horizontal a 390 px (depende de T166–T169) (FR-011, FR-015, FR-016, US2 escenarios 1, 2, 6)

**Checkpoint**: T163–T165 en verde; quickstart escenarios 1–4, 9 y 22.

---

## Phase 5: User Story 3 — Solicitud de demostración desde la landing (Priority: P2)

**Goal**: el formulario público de demo guarda solicitudes válidas, descarta las automatizadas sin delatarse, limita los envíos y el Súper Admin las atiende, descarta o anonimiza; una tarea diaria anonimiza a los 12 meses.

**Independent Test**: enviar una demo válida, verla pendiente como Súper Admin, atenderla y comprobar que la auditoría no tiene datos personales (quickstart escenarios 10–14).

### Tests for User Story 3 ⚠️

- [ ] T171 [P] [US3] Prueba `tests/Feature/Demos/SolicitudDemoTest.php` (rojo esperado hasta T181): envío válido (marca de hace ≥ 3 s) ⇒ redirect a `home` con el toast «Recibimos tu solicitud; te escribiremos al correo que indicaste», fila `pendiente` con `recibida_en` de la BD, correo en minúsculas, `politica_aceptada_en` y `politica_version` = `config('municas.politica_privacidad_version')`, y auditoría `demo.recibida` con `detalle` solo `solicitud_id` y `tenant_id` nulo; dataset de inválidos ⇒ error en el campo: `nombre` vacío o > 150, `cargo` vacío o > 100, `municipalidad_declarada` vacía o > 200, `correo` inválido, `celular` que no cumple `^9\d{8}$` (p. ej. `812345678`, `91234567`), `mensaje` vacío o > 2 000, `acepta_politica` ausente; un correo repetido de otra solicitud pendiente se registra igual; `Notification::fake()` y `Mail::fake()` sin envíos (FR-017, FR-017a, FR-021, US3 escenarios 1–2)
- [ ] T172 [P] [US3] Prueba `tests/Feature/Demos/LimiteDeDemosTest.php` (rojo esperado hasta T181): el 4.º envío en una hora desde la misma IP ⇒ 429 con mensaje en español que indica los minutos de espera; el 4.º con el mismo correo desde otra IP ⇒ 429; otra IP con otro correo no se afecta; los envíos descartados por el anti-spam también cuentan (FR-018, US3 escenario 3)
- [ ] T173 [P] [US3] Prueba `tests/Feature/Demos/AntiSpamTest.php` (rojo esperado hasta T181): `sitio_web` con texto, `marca` ausente, `marca` alterada (no descifrable) y marca de hace 2 s ⇒ misma respuesta (estado, redirect y toast) que un envío válido, 0 filas en `solicitudes_demo` y 0 auditorías; marca de exactamente 3 s ⇒ se guarda. La hora se controla con `withServerVariables(['REQUEST_TIME' => ...])` y una marca generada con `Crypt::encryptString` (FR-019, SC-005, US3 escenario 4)
- [ ] T174 [P] [US3] Prueba `tests/Feature/Demos/AtencionDeDemosTest.php` (rojo esperado hasta T184): `GET /admin/demos` filtra por `estado` (pendiente por defecto, atendida, descartada, todas) y envía fechas ISO para mostrarlas en hora de Lima; atender con nota (≤ 1 000; 1 001 ⇒ 422) ⇒ `atendida`, `atendida_por`, `atendida_en` y auditoría `demo.atendida`; descartar ⇒ `descartada` y datos de contacto vaciados en la misma operación, auditoría `demo.descartada`; `atendida_en` sale de la hora de la BD; atender o descartar una no pendiente ⇒ 422; una anonimizada pendiente puede atenderse; RRHH, evaluador y postulante ⇒ **403** (rol insuficiente) en index, update y anonimizar, sin cambios; ninguna auditoría contiene nombre, correo, celular, mensaje ni nota (FR-020, FR-020a, FR-021, R-26, US3 escenarios 5–6)
- [ ] T175 [P] [US3] Prueba `tests/Feature/Demos/ConservacionTest.php` (rojo esperado hasta T185): fijar `recibida_en` con SQL de la BD de pruebas (`UPDATE solicitudes_demo SET recibida_en = CURRENT_TIMESTAMP(6) - INTERVAL 12 MONTH + INTERVAL 1 SECOND` y `... - INTERVAL 1 SECOND`, nunca `travelTo()`); `php artisan municas:anonimizar-demos` anonimiza solo la vencida (vacía `nombre`, `cargo`, `correo`, `celular`, `mensaje`; conserva `municipalidad_declarada`, fechas, estado y `nota`; fija `anonimizada_en`); una pendiente vencida sigue pendiente; varias vencidas de días distintos se anonimizan en una sola ejecución; la segunda ejecución no cambia nada; cada ejecución audita `demo.anonimizacion_programada` con `cantidad` (1, luego 0); con `demo_conservacion_meses` = 6 cambia el límite; `Schedule::events()` contiene el comando diario a las 03:00 de `America/Lima` (FR-022, FR-022b, US3 escenario 7)
- [ ] T176 [P] [US3] Prueba `tests/Feature/Demos/AnonimizacionManualTest.php` (rojo esperado hasta T184): `POST /admin/demos/{solicitud}/anonimizar` vacía los cinco campos, conserva el resto y audita `demo.anonimizada` sin datos personales; repetirlo ⇒ toast «Esta solicitud ya estaba anonimizada», sin cambios ni auditoría nueva (FR-022a, FR-022b, US3 escenario 8)
- [ ] T177 [P] [US3] Prueba `tests/Feature/Postulantes/PoliticaVersionTest.php` (rojo esperado hasta T188): con `politica_privacidad_version` = `2026-11`, un postulante existente con `politica_version` = `2026-10` inicia sesión, abre su perfil y edita su formación sin redirecciones ni avisos para aceptar de nuevo, y su `politica_version` sigue en `2026-10`; la habilidad `postular` no depende de la versión; RRHH y Súper Admin no se ven afectados; una solicitud de demo nueva guarda `2026-11`; la página `/politica-privacidad` muestra la versión `2026-11` (condición del usuario: el cambio de versión no obliga a aceptar de nuevo ni bloquea; FR-017, Assumptions)

### Implementation for User Story 3

- [ ] T178 [US3] Migración, modelo y factory de `solicitudes_demo` (`app/Models/SolicitudDemo.php`, sin `tenant_id` ni `BelongsToTenant`, `#[Table('solicitudes_demo')]`): `nombre` varchar(150) null, `cargo` varchar(100) null, `municipalidad_declarada` varchar(200), `correo` varchar(255) null, `celular` char(9) null, `mensaje` varchar(2000) null, `politica_aceptada_en` datetime(6), `politica_version` varchar(20), `recibida_en` datetime(6), `estado` enum(`pendiente`,`atendida`,`descartada`) default `pendiente`, `atendida_por` FK users null `restrictOnDelete`, `atendida_en` datetime(6) null, `nota` varchar(1000) null, `anonimizada_en` datetime(6) null, timestamps; `CHECK ((nombre IS NOT NULL AND cargo IS NOT NULL AND correo IS NOT NULL AND mensaje IS NOT NULL) OR anonimizada_en IS NOT NULL)`; índices `(estado, recibida_en)` y `(anonimizada_en, recibida_en)`; casts del enum `EstadoSolicitudDemo`; método `estaAnonimizada(): bool`; factory con estados `atendida()`, `descartada()`, `anonimizada()` (FR-017, FR-022; data-model.md §solicitudes_demo)
- [ ] T179 [US3] Limitador `demo` en `app/Providers/AppServiceProvider.php` con `RateLimiter::for('demo', ...)`: `Limit::perHour(3)->by('ip:'.$ip)` y `Limit::perHour(3)->by('correo:'.mb_strtolower(trim(correo)))`, con respuesta 429 en español que indica los minutos de espera (FR-018, R-26)
- [ ] T180 [US3] FormRequest `app/Http/Requests/SolicitarDemoRequest.php` (normaliza `correo` a minúsculas y quita espacios; reglas: `nombre` requerido máx. 150, `cargo` requerido máx. 100, `municipalidad_declarada` requerida máx. 200, `correo` requerido `email` máx. 255, `celular` nullable `regex:/^9\d{8}$/`, `mensaje` requerido máx. 2000, `acepta_politica` `accepted`; mensajes en español; método `esAutomatizada(): bool` verdadero si `sitio_web` no está vacío, si `marca` falta o `Crypt::decryptString` falla, o si `REQUEST_TIME` − marca < `config('municas.demo_segundos_minimos')`; la trampa y la marca se evalúan **antes** de validar para no delatar con errores) y acción `app/Actions/Demos/RegistrarSolicitudDemo.php` (guarda con `recibida_en` y `politica_aceptada_en` de `RelojDeBaseDeDatos` inyectado (`$this->reloj->ahora()`) y `politica_version` de la configuración; audita `demo.recibida` solo con `solicitud_id`; no envía notificaciones) (FR-017, FR-017a, FR-019, FR-021, R-26)
- [ ] T181 [US3] Controlador `app/Http/Controllers/SolicitudDemoController.php` (`store`: si `esAutomatizada()` responde igual que un envío válido sin llamar a la acción; si no, valida y llama a `RegistrarSolicitudDemo`; ambos casos redirigen a `home` con el mismo toast) y ruta `POST /demo` `demo.store` con `throttle:demo` en `routes/web.php`; `LandingController` añade la prop `marca` = `Crypt::encryptString((string) $request->server('REQUEST_TIME'))` y `politica_version`; `php artisan wayfinder:generate` (depende de T166, T178–T180) (FR-017–FR-019, R-26)
- [ ] T182 [US3] Policy `app/Policies/SolicitudDemoPolicy.php` (`viewAny`, `atender`, `descartar`, `anonimizar`: solo `super_admin`) y FormRequest `app/Http/Requests/Admin/AtenderDemoRequest.php` (`decision` ∈ {`atender`, `descartar`}; `nota` nullable string máx. 1000, solo con `atender`) (FR-020, contracts §Policies)
- [ ] T183 [US3] Acciones en `app/Actions/Demos/`: `AnonimizarSolicitudDemo` (idempotente: si ya está anonimizada no hace nada y devuelve `false`; si no, vacía `nombre`, `cargo`, `correo`, `celular`, `mensaje`, fija `anonimizada_en` con `RelojDeBaseDeDatos` inyectado (`$this->reloj->ahora()`) y audita `demo.anonimizada` salvo que reciba `auditar: false`, que usan `DescartarSolicitudDemo` y el comando de T185), `AtenderSolicitudDemo` (solo pendiente con `->where('estado', 'pendiente')->update(...)`; 0 filas ⇒ `ValidationException` «Esta solicitud ya no está pendiente»; fija `atendida_por`, `atendida_en` (de `$this->reloj->ahora()`) y `nota`; audita `demo.atendida`) y `DescartarSolicitudDemo` (solo pendiente con la misma sentencia condicional; en una transacción cambia a `descartada`, fija `atendida_por` y `atendida_en` (de `$this->reloj->ahora()`) y anonimiza; audita `demo.descartada`) (depende de T178) (FR-020, FR-020a, FR-021, FR-022a, R-26)
- [ ] T184 [US3] Controlador `app/Http/Controllers/Admin/SolicitudDemoController.php` (`index` con filtro `estado` y paginación de 20, columnas: municipalidad declarada, nombre, cargo, correo, celular, mensaje, fechas, estado, nota y `anonimizada`; `update` → atender o descartar; `anonimizar` → `AnonimizarSolicitudDemo` con toast según el resultado) y rutas `admin.demos.index`, `admin.demos.update`, `admin.demos.anonimizar` en `routes/admin.php`; `php artisan wayfinder:generate` (depende de T182, T183) (FR-020, FR-022a)
- [ ] T185 [US3] Comando `app/Console/Commands/AnonimizarDemos.php` (`municas:anonimizar-demos`): `$limite = $reloj->ahora()->subMonthsNoOverflow(config('municas.demo_conservacion_meses'))` con `RelojDeBaseDeDatos $reloj` inyectado en `handle()` (sin desbordamiento de mes, igual que `INTERVAL n MONTH` de MySQL que usa T175); `SolicitudDemo::whereNull('anonimizada_en')->where('recibida_en', '<=', $limite)->chunkById(...)` anonimizando cada una con `AnonimizarSolicitudDemo` sin auditoría individual; al final audita una sola vez `demo.anonimizacion_programada` con `cantidad` e `ids` (también con 0); programarlo en `routes/console.php` con `Schedule::command('municas:anonimizar-demos')->dailyAt('03:00')->timezone('America/Lima')->withoutOverlapping()` (depende de T183) (FR-022, FR-022b, R-27)
- [ ] T186 [P] [US3] Componente `resources/js/components/landing/formulario-demo.tsx` en la sección `#demo` de `landing.tsx`: `<Form>` de Inertia con la acción de Wayfinder de `demo.store`, campos con etiqueta visible (nombre, cargo, municipalidad, correo, celular opcional con `inputMode="numeric"`, mensaje), casilla de aceptación con enlace a la política, aviso del plazo de conservación (`conservacion_meses`) y del correo para pedir la eliminación, campo trampa `sitio_web` fuera de pantalla con `tabindex={-1}`, `autoComplete="off"` y contenedor `aria-hidden`, `marca` oculta; errores con `InputError` y `aria-live`; botón de 44 px; tuteo (depende de T181) (FR-015, FR-017, FR-019, FR-022b, US3 escenarios 1–2)
- [ ] T187 [P] [US3] Página `resources/js/pages/admin/demos/index.tsx` (filtro por estado, tabla con fechas en hora de Lima con `formatearFechaHora`, insignias de estado con texto, marca «Anonimizada», acciones Atender con nota opcional, Descartar como spam y Anonimizar, ambas con diálogo de confirmación que dice que no se puede deshacer; estado vacío con una frase; textos con `white-space: pre-line` sin interpretar HTML) y enlace «Solicitudes de demo» en `resources/js/components/app-sidebar.tsx` para el Súper Admin (depende de T184) (FR-020, FR-022a, FR-038, edge case de HTML)
- [ ] T188 [US3] Subir `politica_privacidad_version` a `'2026-11'` en `config/municas.php` y ampliar `resources/js/pages/legal/politica-privacidad.tsx` con una sección sobre los datos de la solicitud de demo (qué se guarda, finalidad, plazo de `conservacion_meses` meses, anonimización automática y correo de contacto para pedir la eliminación antes), con props desde `PoliticaPrivacidadController`; **sin** ningún mecanismo que obligue a los postulantes existentes a aceptar de nuevo (FR-017, FR-022b, Assumptions; condición del usuario)

**Checkpoint**: T171–T177 en verde; quickstart escenarios 10–14.

---

## Phase 6: User Story 4 — RRHH solicita un cambio de plan (Priority: P2)

**Goal**: RRHH ve su plan y su uso, pide otro plan y periodo; el Súper Admin aprueba (se aplica al instante con el precio vigente) o rechaza con observación; RRHH recibe un correo.

**Independent Test**: un RRHH pide pasar de Básico mensual a Estándar anual; el Súper Admin aprueba; la siguiente alta respeta el nuevo límite, llega el correo y hay auditoría (quickstart escenarios 15–20).

### Tests for User Story 4 ⚠️

- [ ] T189 [P] [US4] Prueba `tests/Feature/CambiosDePlan/MiPlanTest.php` (rojo esperado hasta T199): `GET /{municipalidad}/rrhh/plan` envía `plan_contratado` (nombre, periodo, `precio_pactado_centimos` y límites del plan propio) y `uso` (usuarios, convocatorias activas, almacenamiento frente a cada límite, de `MetricasDeUso`); `planes` contiene **solo** planes visibles con **exactamente** los campos de la landing (`CatalogoDePlanes`: nombre, descripción, precios, límites, recomendado), nunca `version` ni planes ocultos (un plan oculto con nombre único no aparece en ninguna parte del JSON salvo que sea el plan contratado propio); `solicitud` pendiente o última resuelta y `puede_solicitar`; evaluador ⇒ **403** (rol insuficiente, `rol:rrhh`); RRHH de otra municipalidad con el slug ajeno ⇒ 404 (condición (a) del usuario; FR-023, US4 escenarios 1 y 9)
- [ ] T190 [P] [US4] Ajustar `tests/Feature/Aislamiento/DatosGlobalesTest.php` de la 001 (verde desde el inicio; vigila T199). **Relajación aceptada de forma explícita** (justificada por FR-023 y R-25; ver Notes): la prueba de la 001 prohibía el nombre de cualquier plan en todas las rutas de RRHH; ahora **solo el plan propio** puede aparecer y **solo en `rrhh.plan.show`** (en cualquier otra ruta GET de `/{municipalidad}/rrhh` sigue prohibido). Se mantienen sin cambios las prohibiciones de municipalidades ajenas (razón social, RUC, slug) y de datos de postulantes (nombre, correo). El plan ajeno de la prueba existente se crea `oculto()`. **Prueba nueva** en el mismo archivo: «un plan oculto ajeno no aparece en ninguna ruta de RRHH, incluida `rrhh.plan.show`» (nombre único, ningún GET de `/{municipalidad}/rrhh` lo contiene). Nueva comprobación: un RRHH recibe **403** en `GET /admin/planes` (rol insuficiente) (condición (a); FR-002, FR-023, FR-016 de la 001, R-25)
- [ ] T191 [P] [US4] Prueba `tests/Feature/CambiosDePlan/SolicitarTest.php` (rojo esperado hasta T199): RRHH de una municipalidad activa envía `plan_id` visible, `periodo` y `comentario` ⇒ solicitud `pendiente` con copias de plan, periodo y precio actuales, `enviada_en` de la BD y auditoría `cambio_plan.solicitado` sin el comentario; plan oculto, misma combinación de plan y periodo, `comentario` vacío o de 1 001 caracteres ⇒ 422 con motivo; evaluador ⇒ 403 (rol insuficiente); el `tenant_id` enviado en el request se ignora; retirar la propia (o la de otro RRHH de la misma municipalidad) ⇒ `retirada` con `retirada_por`/`retirada_en` (hora de la BD) y auditoría; retirar la de otra municipalidad ⇒ 404; retirar una no pendiente ⇒ 422 (FR-024, FR-025, FR-031, US4 escenarios 2 y 4)
- [ ] T192 [P] [US4] Prueba `tests/Feature/CambiosDePlan/UnicidadTest.php` (rojo esperado hasta T199): con una pendiente, otro RRHH de la misma municipalidad recibe 422 «Ya hay una solicitud de cambio de plan pendiente»; una inserción directa de una segunda pendiente choca con el `UNIQUE` de `pendiente_por_tenant`; tras retirar se puede enviar otra; otra municipalidad no se afecta; eliminar un plan referido por una solicitud ⇒ 422 de T156 (FR-025, FR-004, US4 escenario 3)
- [ ] T193 [P] [US4] Prueba `tests/Feature/CambiosDePlan/MunicipalidadNoActivaTest.php` (rojo esperado hasta T200): suspendida ⇒ el `POST` de solicitud queda bloqueado por `solo.lectura` y «Mi plan» se ve en lectura con su pendiente; de baja ⇒ el RRHH no puede enviar (`solo.lectura` cierra su sesión) y, llamada directa a `SolicitarCambioPlan` con una municipalidad de baja, la acción rechaza por `estaActiva()` sin crear filas; la pendiente de una municipalidad suspendida o de baja no se aprueba (422 «La municipalidad no está activa; la solicitud solo puede rechazarse», sin cambios en la municipalidad) pero sí se rechaza (FR-026, US4 escenario 8)
- [ ] T194 [P] [US4] Prueba `tests/Feature/CambiosDePlan/ResolverTest.php` y `AprobacionTest.php` (rojo esperado hasta T200): lista con filtro por estado (pendiente por defecto); cada pendiente trae `precio_a_aplicar_centimos`, `limites_superados` y `municipalidad_activa`; aprobar con el `precio_esperado_centimos` correcto ⇒ municipalidad con plan, periodo y precio vigente en la misma operación, solicitud `aprobada` con `precio_aplicado_centimos`, `resuelta_por`, `resuelta_en`, y la siguiente invitación respeta el nuevo `max_usuarios`; precio esperado distinto ⇒ 422 sin cambios; bajar a un plan con menos usuarios que los actuales ⇒ se aprueba, nada se elimina y la siguiente alta se bloquea; rechazar sin observación ⇒ 422; con observación (≤ 1 000) ⇒ `rechazada` y la municipalidad conserva su plan; `resuelta_en` sale de la hora de la BD; resolver una ya resuelta ⇒ 422 «La solicitud ya fue resuelta»; RRHH y evaluador ⇒ **403** (rol insuficiente) en `/admin/cambios-plan` (FR-027, FR-028, FR-029, SC-006, US4 escenarios 5–7)
- [ ] T195 [P] [US4] Pruebas `tests/Feature/CambiosDePlan/CorreoDeResolucionTest.php` y `AuditoriaTest.php` (rojo esperado hasta T200): con `Notification::fake()`, aprobar y rechazar notifican `CambioPlanResuelto` a cada RRHH activo de la municipalidad (no a evaluadores ni desactivados) con `tenantId` explícito; si la transacción hace rollback no se envía nada; la notificación usa `ShouldQueue`, `ShouldDispatchAfterCommit` y `ConTenant`; `cambio_plan.solicitado`, `cambio_plan.retirado`, `cambio_plan.aprobado` (plan y periodo antes/después y precio aplicado) y `cambio_plan.rechazado` llevan el `tenant_id` de la municipalidad y no contienen comentario ni observación (FR-030, FR-031, US4 escenarios 5–6)

### Implementation for User Story 4

- [ ] T196 [US4] Migración, modelo, factory y policy de `solicitudes_cambio_plan` (`app/Models/SolicitudCambioPlan.php` con `BelongsToTenant`, `#[Table('solicitudes_cambio_plan')]`): `tenant_id` FK municipalidades, `solicitada_por` FK users, `plan_actual_id` FK planes, `periodo_actual` enum periodo, `precio_actual_centimos` unsigned int, `plan_solicitado_id` FK planes, `periodo_solicitado` enum periodo, `comentario` varchar(1000), `estado` enum(`pendiente`,`aprobada`,`rechazada`,`retirada`) default `pendiente`, columna generada `pendiente_por_tenant` = `IF(estado = 'pendiente', tenant_id, NULL)` con `UNIQUE`, `enviada_en` datetime(6), `resuelta_por` FK users null, `resuelta_en` datetime(6) null, `observacion` varchar(1000) null, `precio_aplicado_centimos` unsigned int null, `retirada_por` FK users null, `retirada_en` datetime(6) null, timestamps; todas las FK `restrictOnDelete`; `CHECK (estado <> 'rechazada' OR observacion IS NOT NULL)` y `CHECK ((estado = 'aprobada') = (precio_aplicado_centimos IS NOT NULL))`; índice `(estado, enviada_en)`; factory con estados de cada estado; añadir el modelo a `tests/Datasets/ModelosConTenant.php` (hereda las pruebas de aislamiento de la 001); `app/Policies/SolicitudCambioPlanPolicy.php` (`create`/`retirar`: `rrhh` con `tenant_id` igual; `viewAny`/`resolver`: `super_admin`) (FR-025, FR-032; data-model.md §solicitudes_cambio_plan)
- [ ] T197 [US4] FormRequest `app/Http/Requests/Rrhh/SolicitarCambioPlanRequest.php` (`plan_id` existente y visible; `periodo` con `Rule::enum(PeriodoContratado::class)`; `comentario` requerido string 1–1000; combinación distinta de la actual leída del Primary) y acciones `app/Actions/CambiosDePlan/SolicitarCambioPlan.php` (comprueba `estaActiva()`; guarda copias y `enviada_en` de `RelojDeBaseDeDatos` inyectado (`$this->reloj->ahora()`); captura `UniqueConstraintViolationException` ⇒ `ValidationException` «Ya hay una solicitud de cambio de plan pendiente»; audita) y `RetirarCambioPlan.php` (sentencia condicional `where('estado', 'pendiente')` que fija `retirada_por` y `retirada_en` de `$this->reloj->ahora()`; 0 filas ⇒ «La solicitud ya no está pendiente»; audita) (depende de T196) (FR-024, FR-025, FR-026, FR-031, R-25)
- [ ] T198 [US4] Notificación `app/Notifications/CambioPlanResuelto.php` (`ShouldQueue`, `ShouldDispatchAfterCommit`, `ConTenant` con `tenantId`; correo en trato neutro con el resultado y, si se aprobó, plan, periodo y precio con `FormatoDeSoles` y «incluye IGV», o la observación si se rechazó); método `limitesSuperados(Municipalidad, Plan): list<string>` en `app/Services/MetricasDeUso.php`; FormRequest `app/Http/Requests/Admin/ResolverCambioPlanRequest.php` (`decision` ∈ {`aprobar`, `rechazar`}; `observacion` requerida string 1–1000 al rechazar y prohibida al aprobar; `precio_esperado_centimos` entero requerido al aprobar); acción `app/Actions/CambiosDePlan/ResolverCambioPlan.php`: en una transacción, `where('estado', 'pendiente')->update(...)` que fija `estado`, `resuelta_por` y `resuelta_en` de `RelojDeBaseDeDatos` inyectado (`$this->reloj->ahora()`) (0 filas ⇒ «La solicitud ya fue resuelta»); al aprobar compara el precio vigente con el esperado y luego `Municipalidad::whereKey($tenantId)->where('estado', 'activa')->update([plan_id, periodo, precio_pactado_centimos])` (0 filas ⇒ excepción y rollback) y audita `municipalidad.plan_cambiado` con `origen: solicitud` y `cambio_plan.aprobado`; al rechazar audita `cambio_plan.rechazado`; notifica a cada RRHH activo (depende de T196) (FR-026–FR-031, R-25)
- [ ] T199 [US4] Controlador `app/Http/Controllers/Rrhh/MiPlanController.php` (`show`: plan contratado, uso, `CatalogoDePlanes::visibles()`, solicitud pendiente o última, `puede_solicitar`; `store` → `SolicitarCambioPlan`; `retirar` → `RetirarCambioPlan` con autorización por Policy y 404 si es ajena) y rutas `rrhh.plan.show`, `rrhh.plan.solicitudes.store`, `rrhh.plan.solicitudes.retirar` en `routes/rrhh.php`; `php artisan wayfinder:generate` (depende de T145, T197) (FR-023–FR-025, FR-032)
- [ ] T200 [US4] Controlador `app/Http/Controllers/Admin/CambioPlanController.php` (`index` con filtro `estado`, paginado de 20, con razón social, plan y periodo actuales y solicitados, comentario, fechas, `precio_a_aplicar_centimos`, `limites_superados` y `municipalidad_activa`; `update` → `ResolverCambioPlan`) y rutas `admin.cambios-plan.index` y `admin.cambios-plan.update` en `routes/admin.php`; `php artisan wayfinder:generate` (depende de T198) (FR-027, FR-028)
- [ ] T201 [P] [US4] Página `resources/js/pages/rrhh/plan/show.tsx` (plan contratado con periodo y precio pactado, barras de uso con cifra en texto, tarjetas de los planes visibles reutilizando `tarjeta-de-plan.tsx`, formulario de solicitud con plan, periodo y comentario con contador de 1 000, solicitud pendiente con fecha de envío en hora de Lima y botón «Retirar solicitud» con confirmación, última resolución con su observación; en solo lectura sin formulario) y enlace «Mi plan» en `app-sidebar.tsx` para RRHH (depende de T199) (FR-023–FR-025, FR-038)
- [ ] T202 [P] [US4] Página `resources/js/pages/admin/cambios-plan/index.tsx` (filtro por estado, tabla, diálogo de aprobación que muestra el precio a aplicar y los límites que quedarían superados antes de confirmar y envía `precio_esperado_centimos`; diálogo de rechazo con observación obligatoria; aviso cuando la municipalidad no está activa y solo se puede rechazar) y enlace «Cambios de plan» en `app-sidebar.tsx` para el Súper Admin (depende de T200) (FR-027, FR-028)

**Checkpoint**: T189–T195 en verde; quickstart escenarios 15–20.

---

## Phase 7: User Story 5 — Resumen del Súper Admin (Priority: P3)

**Goal**: el inicio del Súper Admin muestra indicadores agregados, distribución por plan y la tabla de municipalidades, sin datos de postulantes.

**Independent Test**: con datos de prueba en distintos planes, periodos y estados, el resumen muestra los totales calculados a mano (quickstart escenario 21).

### Tests for User Story 5 ⚠️

- [ ] T203 [P] [US5] Prueba `tests/Feature/Resumen/ResumenTest.php` (rojo esperado hasta T209): con municipalidades activas, suspendidas y de baja en distintos planes y periodos y pendientes de cada tipo, `GET /admin` envía `activas`, `postulaciones_mes` (0 con el adaptador por defecto; con un doble del puerto que registra los límites recibidos, son el inicio del mes en hora de Lima convertido a UTC y el inicio del siguiente, calculados desde `RelojDeBaseDeDatos`), pendientes por tipo (correcciones, eliminaciones, cambios de plan, demos), `ingreso_anual_estimado_centimos` = Σ precio pactado × 12/4/1 solo de activas, distribución de activas por plan y tabla paginada con razón social, tipo, plan, periodo, estado, usuarios y convocatorias activas; el JSON no contiene DNI, nombres ni correos de postulantes; RRHH, evaluador y postulante ⇒ **403** (rol insuficiente) en `/admin`. Enlaces de los indicadores pendientes: cada lista destino responde 200 al Súper Admin y solo devuelve pendientes (`admin.correcciones.index` y `admin.eliminaciones.index` de la 001 ya listan solo pendientes; `admin.cambios-plan.index` y `admin.demos.index` con `?estado=pendiente`), y un escaneo de `resources/js/pages/admin/inicio.tsx` comprueba que los cuatro enlaces usan las funciones de Wayfinder de esas rutas (`@/actions/...` o `@/routes/...`, con `query: { estado: 'pendiente' }` en las dos nuevas) y que el archivo no contiene `'/admin` escrito a mano (FR-033–FR-036, SC-008, US5 escenarios 1–4)
- [ ] T204 [P] [US5] Prueba `tests/Feature/Resumen/InicioSegunRolTest.php` (rojo esperado hasta T208): `/dashboard` del Súper Admin redirige a `admin.inicio`; postulante sigue yendo a su perfil; RRHH y evaluador ven `dashboard`; las pruebas de la 001 que usan `PostulanteAlPerfil` siguen pasando tras el cambio de nombre (FR-014, US5 escenario 5, R-29)

### Implementation for User Story 5

- [ ] T205 [P] [US5] Puerto `app/Contracts/PostulacionesDelPeriodo.php` (`contar(CarbonImmutable $desde, CarbonImmutable $hasta): int`) implementado también por `app/Services/SinPostulaciones.php` (devuelve 0) y enlazado en `AppServiceProvider` (FR-033, R-29)
- [ ] T206 [US5] Servicio `app/Services/ResumenDePlataforma.php`: `indicadores()` con los conteos por estado, pendientes por tipo, ingreso anual estimado (tres `sum('precio_pactado_centimos')` de activas por periodo × `factorAnual()`), distribución (`Plan::withCount` de activas) y postulaciones del mes con límites desde `RelojDeBaseDeDatos` inyectado (`$this->reloj->ahora()`) en `America/Lima`; solo agregados; lecturas sin `useWritePdo` (depende de T205) (FR-033–FR-036, R-29)
- [ ] T207 [US5] Controlador `app/Http/Controllers/Admin/ResumenController.php` (`__invoke`: indicadores, distribución y tabla con `MetricasDeUso::porMunicipalidades` más tipo, plan y periodo, paginada de 20) y ruta `GET /admin` `admin.inicio` en `routes/admin.php`; `php artisan wayfinder:generate` (depende de T206) (FR-033)
- [ ] T208 [US5] Renombrar `app/Http/Middleware/PostulanteAlPerfil.php` a `InicioSegunRol.php` (postulante ⇒ perfil; Súper Admin ⇒ `admin.inicio`; personal ⇒ sigue) y actualizar `routes/web.php` y las referencias en `tests/` sin cambiar lo que verifican: en `tests/Feature/Auth/TextosEnEspanolTest.php` solo se renombra `'PostulanteAlPerfil.php'` por `'InicioSegunRol.php'` en la lista del área del postulante; `tests/Feature/DashboardTest.php` («authenticated staff can visit the dashboard») cambia el actor a un **RRHH** con doble factor y **sigue verificando 200** en `dashboard` (la redirección del Súper Admin la cubre T204) (depende de T207) (FR-014, R-29)
- [ ] T209 [P] [US5] Página `resources/js/pages/admin/inicio.tsx` según `docs/design/prototipo/v2/admin-resumen.html` (tarjetas de indicadores con tintes de `docs/design.md`, cada pendiente con enlace de Wayfinder a su lista filtrada por pendientes, ingreso rotulado «estimado» con «incluye IGV», distribución por plan con cifra en texto y `role="img"` si se dibuja, tabla con estado como insignia con texto; sin gráfico de postulaciones ni variación mensual, R-29) y enlace «Resumen» como primer elemento del menú del Súper Admin en `app-sidebar.tsx` (depende de T207) (FR-033, FR-034, FR-038)

**Checkpoint**: T203–T204 en verde; quickstart escenario 21.

---

## Phase 8: User Story 6 — Inicio de sesión rediseñado (Priority: P3)

**Goal**: la pantalla de inicio de sesión adopta el diseño de dos columnas del prototipo v2 sin cambiar su comportamiento.

**Independent Test**: las pruebas de la 001 de inicio de sesión, doble factor, passkey, limitación y mensajes neutros pasan sin cambios (quickstart escenario 23).

### Tests for User Story 6 ⚠️

- [ ] T210 [P] [US6] Prueba `tests/Feature/Auth/PaginaDeLoginTest.php` (verde desde el inicio; vigila T212): `GET /login` renderiza `auth/login` con los mismos props que antes del rediseño (`canResetPassword`, `canRegister`, `status` y los de passkeys que ya envía Fortify); `tests/Feature/Auth/*` y `tests/Feature/Acceso/*` de la 001 se ejecutan **sin modificarlos**, con **una única excepción declarada**: `tests/Feature/Auth/TextosEnEspanolTest.php`, que no verifica el comportamiento del inicio de sesión y solo cambia por el renombre de T208 y la ampliación de T214; `auth/login.tsx` sigue sujeto al control de trato neutro (FR-037, FR-038, SC-009)

### Implementation for User Story 6

- [ ] T211 [P] [US6] Layout `resources/js/layouts/auth/auth-dos-columnas-layout.tsx`: panel de marca (logo de MuniCAS, beneficios en texto, fondo `--landing-contraste` con texto blanco) y columna del formulario; en móvil el formulario va primero y el panel se reduce a una franja con lo esencial; importa `@fontsource/instrument-serif/400-italic.css` (FR-037, `docs/design/prototipo/v2/login-v2.html`)
- [ ] T212 [US6] Rediseñar `resources/js/pages/auth/login.tsx` con el nuevo layout sin cambiar campos, nombres, acción de Fortify, passkey, enlace de registro de postulante («¿Sin cuenta de postulante? Crear cuenta») ni mensajes, y **conservando los textos actuales en trato neutro**: «Olvidé mi contraseña» y «Recordarme»; añadir el aviso en trato neutro «El personal municipal entra por invitación»; el panel de marca de T211 también usa trato neutro (depende de T211) (FR-037, FR-038, US6 escenarios 1–3)

**Checkpoint**: T210 y las pruebas de autenticación de la 001 en verde; quickstart escenario 23.

---

## Phase 9: Polish & Cross-Cutting Concerns

- [ ] T213 [P] Prueba `tests/Feature/Auditoria/SinDatosPersonalesTest.php`: ejecuta los flujos de la feature (plan, demo recibida, atendida, descartada, anonimizada y programada, cambio de plan solicitado, retirado, aprobado y rechazado, plan de municipalidad cambiado) con valores reconocibles y comprueba que ninguna fila de `auditorias` contiene en `detalle` esos nombres, correos, celulares, comentarios, observaciones, notas ni mensajes (SC-008, FR-021, FR-022b, FR-031)
- [ ] T214 [P] Ampliar `tests/Feature/Auth/TextosEnEspanolTest.php` (excepción declarada en T210) a la landing, la demo y las pantallas nuevas del panel: sin textos en inglés de la plantilla; `pages/landing.tsx`, `components/landing/` y los textos de `SolicitudDemoController`/`SolicitarDemoRequest` se añaden a la lista del área pública con tuteo; `auth/login.tsx` y `layouts/auth/auth-dos-columnas-layout.tsx` **siguen** en el control de trato neutro; no se quita ninguna otra comprobación (FR-038)
- [ ] T219 [P] Prueba `tests/Feature/Planes/IncluyeIgvTest.php` (escaneo de textos, con `textosDe()` como en `TextosEnEspanolTest`): «incluye IGV» aparece junto al precio en `components/landing/tarjeta-de-plan.tsx`, `pages/rrhh/plan/show.tsx`, `pages/admin/planes/index.tsx`, `components/plan-formulario.tsx`, el diálogo de aprobación de `pages/admin/cambios-plan/index.tsx`, `pages/admin/inicio.tsx` y `Notifications/CambioPlanResuelto.php`; cada archivo que llama a `formatearSoles` o `FormatoDeSoles` contiene también «incluye IGV» (FR-001b)
- [ ] T220 [P] Prueba `tests/Arch/SinPagosTest.php`: ninguna URI ni nombre de ruta de `Route::getRoutes()` contiene `pago`, `cobro`, `factura`, `checkout`, `payment`, `billing` ni `siaf`; `composer.json` y `package.json` no declaran paquetes de pagos o facturación (p. ej. `laravel/cashier*`, `stripe`, `culqi`, `mercadopago`, `izipay`, `niubiz`, `nubefact`) (FR-039)
- [ ] T221 [P] Prueba `tests/Feature/Auditoria/EtiquetasDeLa002Test.php` (rojo esperado hasta T222): la página `admin.auditoria.index` muestra en español las acciones `plan.eliminado`, `municipalidad.plan_cambiado`, `demo.recibida`, `demo.atendida`, `demo.descartada`, `demo.anonimizada`, `demo.anonimizacion_programada`, `cambio_plan.solicitado`, `cambio_plan.retirado`, `cambio_plan.aprobado` y `cambio_plan.rechazado`; los cambios de `descripcion`, `visible`, `recomendado`, `orden`, `periodo` y de los precios llevan etiqueta legible, y los precios (`precio_*_centimos`, `precio_pactado_centimos`, `precio_aplicado_centimos`) se muestran con `FormatoDeSoles` («S/ 1 680,00»), no en céntimos; ningún par muestra `version` ni `recomendado_unico` (FR-005, FR-001, FR-031)
- [ ] T222 Ampliar las etiquetas de acciones y campos de `app/Models/Auditoria.php` con las de T221 y formatear en soles, en `app/Http/Controllers/Admin/AuditoriaController.php`, los valores de los campos de precio en céntimos con `FormatoDeSoles` (depende de T140, T221) (FR-005, FR-001b)
- [ ] T215 Revisión manual de accesibilidad y rendimiento (quickstart escenarios 1, 3, 4 y 23): teclado, NVDA o Narrador, Lighthouse (accesibilidad a 390, 768 y 1024 px; rendimiento móvil con «Slow 3G»: contenido útil < 3 s y < 500 KB sin fuentes); corregir lo que falle y anotar los resultados en la descripción del PR (FR-015, FR-016, SC-002, SC-003, R-31)
- [ ] T216 Recorrer los 23 escenarios de [quickstart.md](./quickstart.md) y anotar el resultado de cada uno en el PR; confirmar que no existe ruta ni dependencia de pagos, facturación ni SIAF (FR-039)
- [ ] T217 Cierre: `composer check` y `npm run check` sin errores; pedir al usuario la ejecución completa de `php artisan test --compact`; marcar las tareas en este archivo

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: sin dependencias.
- **Foundational (Phase 2)**: depende de Setup; bloquea todas las historias.
- **US1 (Phase 3)**: tras Foundational.
- **US2 (Phase 4)**: tras Foundational; usa `CatalogoDePlanes` (T145). Puede ir en paralelo con US1, pero conviene tras US1 para ver precios editables.
- **US3 (Phase 5)**: requiere la landing (T166, T170) para el formulario público y la marca anti-spam.
- **US4 (Phase 6)**: tras Foundational; usa `CatalogoDePlanes` y `tarjeta-de-plan.tsx` (T169); `EliminarPlan` (T156) para la prueba de plan referido.
- **US5 (Phase 7)**: cuenta pendientes de US3 y US4; puede empezar antes contando 0, pero la prueba T203 necesita ambas tablas (T178, T196).
- **US6 (Phase 8)**: solo de Setup (T135); independiente del resto.
- **Polish (Phase 9)**: al final.

### Within Each User Story

- Pruebas primero, en rojo hasta la tarea indicada; migraciones y modelos → acciones y requests → controladores y rutas (con `wayfinder:generate`) → páginas.
- `app-sidebar.tsx` lo tocan T187, T201, T202 y T209: no se hacen en paralelo entre sí.

### Parallel Opportunities

- Setup: T135 y T136 en paralelo tras T134.
- Foundational: T137–T139 y T218 en paralelo; T140 y T141 en paralelo.
- US1: T146–T153 en paralelo; T158 en paralelo con T154–T157; T161 y T162 en paralelo.
- US2: T163–T165 en paralelo; T167–T169 en paralelo.
- US3: T171–T177 en paralelo; T186 y T187 en paralelo.
- US4: T189–T195 en paralelo; T201 y T202 no (ambas tocan el menú), salvo que el menú se deje para el final.
- US6 entera puede hacerse en paralelo con US3–US5 por otra persona.
- Polish: T213, T214, T219, T220 y T221 en paralelo; T222 tras T221.

---

## Parallel Example: User Story 1

```bash
# Pruebas de US1 juntas:
Task: "T146 GuardarPlanTest en tests/Feature/Planes/GuardarPlanTest.php"
Task: "T147 RecomendadoTest en tests/Feature/Planes/RecomendadoTest.php"
Task: "T148 EdicionConcurrenteTest en tests/Feature/Planes/EdicionConcurrenteTest.php"
Task: "T150 AccesoTest en tests/Feature/Planes/AccesoTest.php"

# Piezas independientes:
Task: "T158 PlanSeeder en database/seeders/PlanSeeder.php"
Task: "T159 AsignarPlan en app/Actions/Municipalidades/AsignarPlan.php"
```

## Parallel Example: User Story 3

```bash
Task: "T171 SolicitudDemoTest"
Task: "T173 AntiSpamTest"
Task: "T175 ConservacionTest"
Task: "T177 PoliticaVersionTest"
```

---

## Implementation Strategy

### MVP First (US1 + US2)

1. Phase 1: Setup.
2. Phase 2: Foundational (precios en la BD, formato de soles, catálogo público).
3. Phase 3: US1 (planes con precio y plan contratado).
4. Phase 4: US2 (landing con planes de la BD).
5. **PARAR y VALIDAR**: quickstart escenarios 1–9 y 22; `composer check` y `npm run check`.

### Incremental Delivery

1. Setup + Foundational → base de precios.
2. US1 + US2 → MVP comercial (demo en la Sprint Review).
3. US3 → contactos comerciales con anti-spam y conservación.
4. US4 → cambio de plan dentro del sistema.
5. US5 → resumen de la plataforma.
6. US6 → inicio de sesión con el diseño nuevo.

---

## Notes

- [P] = archivos distintos, sin dependencias pendientes.
- Las pruebas de conservación fijan la antigüedad con la hora de MySQL, no con `travelTo()`; las del anti-spam controlan `REQUEST_TIME`.
- Pruebas de la 001 que se ajustan: T146 (`PlanesTest`), T152 (`PlanSeederTest`), T153 (`tests/Pest.php`, `IdentificadorInmutableTest`, `RegistroTest`), T196 (dataset `ModelosConTenant`), T208 (`DashboardTest`, `TextosEnEspanolTest`) y T214 (`TextosEnEspanolTest`) solo cambian por campos nuevos, renombres o ampliaciones, sin quitar ni debilitar aserciones. **Única relajación aceptada de forma explícita**: T190 (`DatosGlobalesTest`) permite el plan propio en `rrhh.plan.show`, justificado por FR-023 y R-25, y la compensa con la prueba nueva del plan oculto ajeno. Si cualquier otra tuviera que relajarse, detenerse y avisar.
- Si una tarea contradice la constitución, detenerse y avisar; no corregir en silencio.
