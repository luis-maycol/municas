# Quickstart: validar la evaluación, los resultados y los reclamos

## Requisitos previos

- Todo lo de la [quickstart de la 005](../005-postulacion-expediente/quickstart.md): MySQL `municas` y `municas_test`, disco `archivos` local y la cola `database` con `verificacion`, `constancias` y `default`. No hay dependencias nuevas.
- Una convocatoria de prueba de la 004 con dos puestos (A con 1 plaza y B con 2 plazas), las dos bonificaciones activas y la configuración de evaluación con pesos 40/60, entrevista con máximo 50 y mínimo 30.
- Comité vigente: un RRHH como presidente, un evaluador como secretario y otro evaluador como vocal; además, un evaluador que **no** es del comité y un RRHH de otra municipalidad.
- Tres o más postulaciones enviadas por puesto (005): una con discapacidad declarada, otra con licenciado de FF. AA. y una retirada antes del cierre.
- Un PDF de 2 MB (escaneo), uno de 21 MB y un `.jpg` renombrado a `.pdf`.

```dotenv
QUEUE_CONNECTION=database   # GenerarActa y VerificarDocumento corren en la cola
```

## Preparación

```bash
php artisan migrate        # 7 tablas nuevas (procesos_seleccion, evaluaciones, marcas_requisito, actas, publicaciones, resultados_publicados, reclamos)
composer run dev           # incluye la cola
```

Las ventanas del cronograma se fijan respecto de la hora de la BD (`SELECT CURRENT_TIMESTAMP(6)`), nunca con el reloj del equipo. Ejemplo: `curricular_inicio_en = ahora − 1 h`, `curricular_fin_en = ahora + 2 h`. Las pantallas que requieren sesión las revisa el usuario con sus cuentas de prueba (Regla 11). Este documento no incluye pasos para crear sesiones a mano.

## Escenarios de validación manual

| #   | Escenario                                                                                                                                            | Resultado esperado                                                                                                                                                                  | Requisito                 |
| --- | ---------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------- |
| 1   | Como vocal, a 390 px, abrir «Evaluación → Curricular» del puesto A                                                                                   | Lista de postulaciones enviadas (sin la retirada) con «Sin evaluar»                                                                                                                 | US1, FR-004, 008          |
| 2   | Abrir una postulación, marcar todo «Cumple», abrir un sustento y guardar                                                                             | El sustento abre en otra pestaña (URL temporal); la postulación queda «Apta»; el avance sube                                                                                        | US1, FR-005, 006, 008     |
| 3   | En otra postulación, marcar «No cumple» sin observación y guardar                                                                                    | Error anunciado en el requisito; nada se guarda                                                                                                                                     | US1, FR-005               |
| 4   | Abrir la misma postulación en dos pestañas como vocal y secretario y guardar en ambas                                                                | La segunda recibe «Otro miembro del comité cambió esta evaluación. Recarga la página»                                                                                               | FR-039                    |
| 5   | Como evaluador que no es del comité, abrir la evaluación; como RRHH de otra municipalidad, abrir la URL                                              | 403 y 404                                                                                                                                                                           | FR-001, 037               |
| 6   | Con la ventana curricular vencida (fin = ahora − 1 min), intentar guardar una marca                                                                  | 422 «La evaluación curricular terminó a las HH:MM:59 del …»                                                                                                                         | FR-002                    |
| 7   | Como RRHH, con una postulación sin evaluar, pulsar «Generar acta»                                                                                    | Rechazo con «Faltan 1 postulación del puesto A»                                                                                                                                     | US2, FR-020               |
| 8   | Completar la evaluación, generar el acta y descargarla                                                                                               | PDF de varias páginas con tabla por puesto, observaciones, firmas del comité vigente con resolución, pie con página y huella                                                        | US2, FR-020               |
| 9   | Intentar publicar sin escaneo; subir el `.jpg` renombrado; subir el de 21 MB; subir el de 2 MB                                                       | Rechazo «Falta el acta firmada»; «no es un PDF»; «supera 20 MB»; el de 2 MB queda «Verificado» con su SHA-256 en la auditoría                                                       | US2, FR-021, 024          |
| 10  | Cambiar una marca después de subir el escaneo e intentar publicar                                                                                    | «El acta ya no coincide con los resultados: genera una nueva»                                                                                                                       | FR-022                    |
| 11  | Generar el acta nueva, subir su escaneo y publicar                                                                                                   | Publicación con la hora de la BD; la página pública la muestra; el detalle del portal muestra «Ver resultados»                                                                      | US2, FR-024, 025          |
| 12  | Sin sesión, abrir el enlace de resultados; revisar la fuente y las cabeceras de la respuesta                                                         | Nombres, `****1234` y Apto/No apto por puesto; sin observaciones; `<meta name="robots" content="noindex, nofollow">` y `X-Robots-Tag: noindex, nofollow`; `Cache-Control: no-store` | FR-026, 028, SC-006       |
| 13  | Como postulante No apto, abrir «Mis postulaciones» y luego «Resultados»                                                                              | Resultado, observación de cada requisito no cumplido, plazo de reclamos en hora de Lima                                                                                             | FR-027                    |
| 14  | Antes de publicar la curricular, abrir «Mis postulaciones» y el portal                                                                               | Solo «En evaluación»; ningún dato de la evaluación                                                                                                                                  | FR-027                    |
| 15  | Con el plazo de reclamos vencido, abrir la entrevista dentro de su ventana y registrar 10, 8, 7 y 6 a un apto; 5, 5, 5 y 5 a otro; 13 en un criterio | 31 «Aprobada»; 20 «Desaprobada»; 13 > 12,50 rechazado                                                                                                                               | US3, FR-011, 012          |
| 16  | Marcar a un apto «No se presentó»                                                                                                                    | Desaprobada sin puntaje                                                                                                                                                             | FR-013                    |
| 17  | Abrir «Finales» del puesto A con los datos del caso 1 de R-102                                                                                       | Totales, bonificaciones y finales iguales a la tabla de R-102; ganador, accesitario y aprobado no seleccionado                                                                      | US4, FR-015 a 018, SC-003 |
| 18  | Forzar un empate persistente en el puesto B que cruza el límite de ganadores e intentar generar el acta                                              | Rechazo; tras «Fijar desempate» con justificación, el acta lo muestra                                                                                                               | FR-017                    |
| 19  | Publicar los finales con el plazo por defecto propuesto                                                                                              | El formulario propone el día siguiente, de 08:00 a 11:59; la página pública muestra el orden de mérito                                                                              | FR-029                    |
| 20  | Con el plazo vencido, «Concluir»                                                                                                                     | La convocatoria queda «Finalizada» en el portal; auditoría `convocatoria.concluida`                                                                                                 | US4, FR-035               |
| 21  | (US5) Como postulante, reclamar a las 11:59:59 (plazo con fin = ahora + 1 s) y otro a las 12:00:00 (fin = ahora)                                     | El primero se acepta con «Reclamo N.° …»; el segundo se rechaza con «Los reclamos se recibieron hasta las 11:59:59 del …»                                                           | US5, FR-030, SC-004       |
| 22  | (US5) Reenviar el mismo reclamo                                                                                                                      | Devuelve el ya presentado                                                                                                                                                           | FR-030                    |
| 23  | (US5) Como vocal, declarar fundado con respuesta, corregir el requisito a «Cumple»; generar el acta rectificada, subirla y volver a publicar         | El postulante pasa a Apto; la página dice «Actualizado el …»; solo él tiene un plazo nuevo; la auditoría liga la corrección al reclamo                                              | US5, FR-031, 032, SC-010  |
| 24  | (US5) Con un reclamo «presentado», intentar registrar la entrevista                                                                                  | 422 «Hay 1 reclamo sin resolver de la evaluación curricular»                                                                                                                        | FR-033                    |
| 25  | (US5) Suspender la municipalidad con un plazo abierto: el postulante reclama y el comité intenta resolver                                            | El reclamo se acepta; la resolución se rechaza con el aviso de solo lectura                                                                                                         | FR-041                    |
| 26  | (US6, opcional) Publicar la entrevista con su acta y plazo; intentar publicar los finales con ese plazo abierto                                      | Rechazo hasta que vence y se resuelven sus reclamos                                                                                                                                 | US6, FR-034               |
| 27  | Una convocatoria cerrada sin postulaciones: «Declarar desierta» con motivo                                                                           | Estado «Desierta» y comunicado de sistema en el detalle                                                                                                                             | FR-036                    |

## Matriz de pruebas automáticas (Pest sobre MySQL)

| Archivo                                               | Cubre                                                                                                                        |
| ----------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| `tests/Unit/CalculadoraDeResultadosTest.php`          | Casos hechos a mano de R-102 (SC-003): máximos por criterio, total, bonificaciones, redondeo, desempate, condición, desierto |
| `tests/Feature/Evaluacion/CurricularTest.php`         | FR-002 a 008, ventana con la hora de la BD, 403/404, retiradas excluidas, auditoría                                          |
| `tests/Feature/Evaluacion/BloqueoOptimistaTest.php`   | FR-039 (versión cambiada ⇒ 422) y candado de `procesos_seleccion`                                                            |
| `tests/Feature/Evaluacion/ActaTest.php`               | FR-020 a 023: generación, PDF en cola, escaneo (tipo, tamaño), vigencia por huella, escaneo nunca público                    |
| `tests/Feature/Evaluacion/PublicacionTest.php`        | FR-024, 025, 029: guardas, filas congeladas, plazo de la curricular, invalidación del catálogo                               |
| `tests/Feature/Evaluacion/EntrevistaTest.php`         | FR-010 a 013, bloqueo por reclamos o plazo abierto                                                                           |
| `tests/Feature/Evaluacion/FinalesTest.php`            | FR-014 a 019, desempate, conclusión y desierta (FR-035, 036)                                                                 |
| `tests/Feature/Evaluacion/PuntaAPuntaTest.php`        | Historias P1 completas con el caso 1 de R-102 (SC-002, SC-003)                                                               |
| `tests/Feature/Portal/ResultadosPublicosTest.php`     | FR-025, 026, 028: datos mínimos, `noindex` en la cabecera y en el HTML, `no-store`, 404 sin publicación                      |
| `tests/Feature/Postulaciones/ResultadosTest.php`      | FR-027: «En evaluación» antes de publicar, `detalle` solo para el dueño, 404 para otro postulante                            |
| `tests/Feature/Reclamos/RegistrarReclamoTest.php`     | FR-029, 030, 041: último segundo, fin exacto, idempotencia, sin derecho, municipalidad suspendida                            |
| `tests/Feature/Reclamos/ResolverReclamoTest.php`      | FR-031 a 033: resolución única, corrección ligada, nueva publicación y `puede_reclamar` solo de afectados                    |
| `tests/Feature/Aislamiento/*` (dataset)               | Los 7 modelos nuevos en `modelos_con_tenant` (FR-037, SC-007)                                                                |
| `tests/Arch/AislamientoTest.php`                      | `RegistrarReclamo` en la lista de SQL crudo; sin `now()` ni `sinAislamiento()` nuevos                                        |
| `tests/Feature/Console/SuprimirPostulacionesTest.php` | R-114                                                                                                                        |

```bash
php artisan test --compact tests/Unit/CalculadoraDeResultadosTest.php
php artisan test --compact tests/Feature/Evaluacion tests/Feature/Reclamos tests/Feature/Portal/ResultadosPublicosTest.php
composer check && npm run check   # antes de cerrar cada tarea
```

La suite completa la ejecuta el usuario y su salida se guarda en un archivo.

## Despliegue

1. Con las fases de base y US1 a US5 terminadas, el flujo cierra de punta a punta con reclamos y se puede desplegar (R-117, decisión del 2026-12-07), aunque falte la US6 (opcional). El despliegue es el mismo de la 003: migraciones aditivas, sin colas ni variables de entorno nuevas (`acta_max_bytes` es un valor fijo de `config/municas.php`, como `documento_max_bytes`).
2. En producción, comprobar con `curl -I` la cabecera `X-Robots-Tag` de la página pública de resultados detrás de Cloudflare.
3. Sesión de carga con k6: se agrega `tests/carga/resultados.js` (500 visitantes a la página de resultados, SC-008), junto a `portal.js`.
