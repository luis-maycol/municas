# Contrato HTTP (Inertia + Wayfinder)

Mismas reglas que la 001 ([contrato de la 001](../../001-core-multitenant-acceso/contracts/rutas-http.md)): el frontend solo usa funciones de Wayfinder; un acceso cruzado o de otro rol a un recurso responde **404** idéntico al inexistente; mensajes en español con `Inertia::flash('toast')`; `usuario.activo`, `doble.factor`, `solo.lectura` y `sesion.inactividad` siguen en el grupo `web`.

## Públicas

| Método | Ruta    | Nombre       | Acción                                                                                                                                                                                                                                                                                                                                                                                             | FR                          |
| ------ | ------- | ------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------- |
| GET    | `/`     | `home`       | `LandingController`: página `landing`. Props: `planes[]` (visibles, por `orden`: `id`, `nombre`, `descripcion`, `recomendado`, límites, y por periodo `{centimos, ahorro_porcentaje\|null}`), `precios_referenciales`, `marca` (anti-spam cifrada), `politica_version`, `conservacion_meses`, `correo_contacto`, `inicio` (`postulante`\|`panel`\|`null`)                                          | FR-007, 011–016, 012a, 022b |
| POST   | `/demo` | `demo.store` | `throttle:demo` (3/h por IP y 3/h por correo ⇒ 429 con minutos de espera). Campos: `nombre`, `cargo`, `municipalidad_declarada`, `correo`, `celular?`, `mensaje`, `acepta_politica`, `sitio_web` (trampa, debe venir vacío), `marca`. Válido o automatizado ⇒ mismo redirect a `home` con el toast «Recibimos tu solicitud; te escribiremos al correo que indicaste». Inválido ⇒ errores por campo | FR-017–019, 017a            |

`demo` se añade a `config('municas.slugs_reservados')`.

## Súper Admin — prefijo `/admin` (`auth`, `verified`, `rol:super_admin`, `contexto.global`)

| Método | Ruta                                                                      | Nombre                      | Acción                                                                                                                                                                                                                                                                          | FR            |
| ------ | ------------------------------------------------------------------------- | --------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------- |
| GET    | `/admin`                                                                  | `admin.inicio`              | `ResumenController`: indicadores, distribución por plan y tabla paginada (20). `/dashboard` redirige aquí al Súper Admin (`InicioSegunRol`)                                                                                                                                     | FR-033–036    |
| GET    | `/admin/planes`                                                           | `admin.planes.index`        | ahora por `orden`; muestra precios con «incluye IGV», visible, recomendado y municipalidades que lo usan                                                                                                                                                                        | FR-001, 001b  |
| POST   | `/admin/planes`                                                           | `admin.planes.store`        | `GuardarPlan`. Campos: `nombre`, `descripcion`, `max_*`, `precio_mensual`, `precio_trimestral`, `precio_anual` (soles, ≤ 2 decimales), `visible`, `recomendado`, `orden`                                                                                                        | FR-001–006    |
| PATCH  | `/admin/planes/{plan}`                                                    | `admin.planes.update`       | ídem + `version`; versión desfasada ⇒ 422 en `version` con aviso de recarga                                                                                                                                                                                                     | FR-008        |
| DELETE | `/admin/planes/{plan}`                                                    | `admin.planes.destroy`      | solo sin municipalidades ni solicitudes que lo refieran; si no ⇒ 422 «Este plan está en uso; solo puede ocultarse»                                                                                                                                                              | FR-004        |
| POST   | `/admin/municipalidades` · PATCH `/admin/municipalidades/{municipalidad}` | (existentes)                | añaden `periodo` obligatorio; si cambian plan o periodo ⇒ `AsignarPlan` (precio vigente, auditoría `municipalidad.plan_cambiado`)                                                                                                                                               | FR-009, 010   |
| GET    | `/admin/cambios-plan`                                                     | `admin.cambios-plan.index`  | filtro `?estado=` (pendiente por defecto, aprobada, rechazada, retirada); cada pendiente trae `precio_a_aplicar_centimos`, `limites_superados[]` y `municipalidad_activa`                                                                                                       | FR-027, 028   |
| PATCH  | `/admin/cambios-plan/{solicitud}`                                         | `admin.cambios-plan.update` | `ResolverCambioPlan`. Campos: `decision` ∈ {`aprobar`,`rechazar`}, `observacion` (1–1 000, obligatoria al rechazar), `precio_esperado_centimos` (al aprobar). Ya resuelta ⇒ 422 «La solicitud ya fue resuelta»; municipalidad no activa al aprobar ⇒ 422; precio cambiado ⇒ 422 | FR-026–031    |
| GET    | `/admin/demos`                                                            | `admin.demos.index`         | filtro `?estado=` (pendiente por defecto, atendida, descartada, todas); fechas en hora de Lima; marca «Anonimizada»                                                                                                                                                             | FR-020        |
| PATCH  | `/admin/demos/{solicitud}`                                                | `admin.demos.update`        | `decision` ∈ {`atender`,`descartar`}; `nota?` (≤ 1 000) al atender; no pendiente ⇒ 422                                                                                                                                                                                          | FR-020, 021   |
| POST   | `/admin/demos/{solicitud}/anonimizar`                                     | `admin.demos.anonimizar`    | `AnonimizarSolicitudDemo` con confirmación; ya anonimizada ⇒ toast informativo sin cambios                                                                                                                                                                                      | FR-022a, 022b |

Las rutas de demos y planes devuelven 404 a cualquier otro rol (el grupo exige `rol:super_admin`).

## RRHH — prefijo `/{municipalidad}/rrhh` (`municipalidad`, `rol:rrhh`; `solo.lectura` del grupo `web`)

| Método | Ruta                                                         | Nombre                          | Acción                                                                                                                                                                                                                            | FR          |
| ------ | ------------------------------------------------------------ | ------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------- |
| GET    | `/{municipalidad}/rrhh/plan`                                 | `rrhh.plan.show`                | «Mi plan»: plan, periodo, precio pactado, uso frente a cada límite, planes visibles con sus precios, solicitud pendiente (o la última resuelta) y si la municipalidad puede solicitar                                             | FR-023      |
| POST   | `/{municipalidad}/rrhh/plan/solicitudes`                     | `rrhh.plan.solicitudes.store`   | `SolicitarCambioPlan`. Campos: `plan_id` (visible), `periodo`, `comentario` (1–1 000). Igual a lo actual ⇒ 422; ya hay pendiente ⇒ 422 «Ya hay una solicitud de cambio de plan pendiente»; suspendida ⇒ bloqueo de `solo.lectura` | FR-024–026  |
| POST   | `/{municipalidad}/rrhh/plan/solicitudes/{solicitud}/retirar` | `rrhh.plan.solicitudes.retirar` | `RetirarCambioPlan`; `{solicitud}` se resuelve con el Global Scope (ajena ⇒ 404); no pendiente ⇒ 422                                                                                                                              | FR-025, 032 |

Los evaluadores no tienen estas rutas (`rol:rrhh` ⇒ 404 por la regla de la 001).

## Inicio de sesión

`GET /login` sigue siendo la ruta de Fortify; solo cambia la página `auth/login` (diseño de dos columnas). Mismos props, campos y mensajes (FR-037, SC-009).

## Destino de «Ir a mi panel» (FR-014)

| `inicio`     | Función de Wayfinder                                                                         |
| ------------ | -------------------------------------------------------------------------------------------- |
| `postulante` | `postulante.perfil.show()`                                                                   |
| `panel`      | `dashboard()` (personal; el Súper Admin pasa por ahí y `InicioSegunRol` lo lleva al resumen) |
| `null`       | se muestra «Iniciar sesión» (`login()`)                                                      |

Así la landing no depende de la ruta `admin.inicio`, que nace con la historia 5.
