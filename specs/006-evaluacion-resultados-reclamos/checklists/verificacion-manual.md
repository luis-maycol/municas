# Verificación manual: evaluación, resultados y reclamos (feature 006)

Marca cada escenario con **OK**, **Falla** o **N/A**, y anota la evidencia (captura, enlace o nota) y la fecha. Las pantallas con sesión las revisa el usuario con sus cuentas de prueba (Regla 11): este documento no incluye pasos para crear sesiones a mano. Las ventanas del cronograma se fijan respecto de la hora de la BD (`SELECT CURRENT_TIMESTAMP(6)`), nunca con el reloj del equipo.

## 1. Escenarios de `quickstart.md`

Los escenarios 1 a 25 los recorre el usuario en local (T562), con teclado y a 390 px. El 26 es opcional (US6).

**T562 (revisión visual local), 09/12/2026:** hecha antes de fusionar el PR #13. Los defectos hallados se corrigieron con pruebas: aviso persistente (FR-039), SSR de `resultados.tsx`, republicación (FR-032) y trato neutro (`TextosEnEspanolTest`). Suite final: 1858 pruebas PHP y 235 JS en verde. No se registró escenario por escenario; las columnas de las tablas 1 a 3 quedan sin llenar salvo lo indicado.

| #   | Escenario                                                                                                                                            | Resultado esperado                                                                                                                                                                  | Requisito                 | Resultado | Evidencia | Fecha |
| --- | ---------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------- | --------- | --------- | ----- |
| 1   | Como vocal, a 390 px, abrir «Evaluación → Curricular» del puesto A                                                                                   | Lista de postulaciones enviadas (sin la retirada) con «Sin evaluar»                                                                                                                 | US1, FR-004, 008          |           |           |       |
| 2   | Abrir una postulación, marcar todo «Cumple», abrir un sustento y guardar                                                                             | El sustento abre en otra pestaña (URL temporal); la postulación queda «Apta»; el avance sube                                                                                        | US1, FR-005, 006, 008     |           |           |       |
| 3   | En otra postulación, marcar «No cumple» sin observación y guardar                                                                                    | Error anunciado en el requisito; nada se guarda                                                                                                                                     | US1, FR-005               |           |           |       |
| 4   | Abrir la misma postulación en dos pestañas como vocal y secretario y guardar en ambas                                                                | La segunda recibe «Otro miembro del comité cambió esta evaluación. Recarga la página»                                                                                               | FR-039                    |           |           |       |
| 5   | Como evaluador que no es del comité, abrir la evaluación; como RRHH de otra municipalidad, abrir la URL                                              | 403 y 404                                                                                                                                                                           | FR-001, 037               |           |           |       |
| 6   | Con la ventana curricular vencida (fin = ahora − 1 min), intentar guardar una marca                                                                  | 422 «La evaluación curricular terminó a las HH:MM:59 del …»                                                                                                                         | FR-002                    |           |           |       |
| 7   | Como RRHH, con una postulación sin evaluar, pulsar «Generar acta»                                                                                    | Rechazo con «Faltan 1 postulación del puesto A»                                                                                                                                     | US2, FR-020               |           |           |       |
| 8   | Completar la evaluación, generar el acta y descargarla                                                                                               | PDF de varias páginas con tabla por puesto, observaciones, firmas del comité vigente con resolución, pie con página y huella                                                        | US2, FR-020               |           |           |       |
| 9   | Intentar publicar sin escaneo; subir el `.jpg` renombrado; subir el de 21 MB; subir el de 2 MB                                                       | Rechazo «Falta el acta firmada»; «no es un PDF»; «supera 20 MB»; el de 2 MB queda «Verificado» con su SHA-256 en la auditoría                                                       | US2, FR-021, 024          |           |           |       |
| 10  | Cambiar una marca después de subir el escaneo e intentar publicar                                                                                    | «El acta ya no coincide con los resultados: genera una nueva»                                                                                                                       | FR-022                    |           |           |       |
| 11  | Generar el acta nueva, subir su escaneo y publicar                                                                                                   | Publicación con la hora de la BD; la página pública la muestra; el detalle del portal muestra «Ver resultados»                                                                      | US2, FR-024, 025          |           |           |       |
| 12  | Sin sesión, abrir el enlace de resultados; revisar la fuente y las cabeceras de la respuesta                                                         | Nombres, `****1234` y Apto/No apto por puesto; sin observaciones; `<meta name="robots" content="noindex, nofollow">` y `X-Robots-Tag: noindex, nofollow`; `Cache-Control: no-store` | FR-026, 028, SC-006       |           |           |       |
| 13  | Como postulante No apto, abrir «Mis postulaciones» y luego «Resultados»                                                                              | Resultado, observación de cada requisito no cumplido, plazo de reclamos en hora de Lima                                                                                             | FR-027                    |           |           |       |
| 14  | Antes de publicar la curricular, abrir «Mis postulaciones» y el portal                                                                               | Solo «En evaluación»; ningún dato de la evaluación                                                                                                                                  | FR-027                    |           |           |       |
| 15  | Con el plazo de reclamos vencido, abrir la entrevista dentro de su ventana y registrar 10, 8, 7 y 6 a un apto; 5, 5, 5 y 5 a otro; 13 en un criterio | 31 «Aprobada»; 20 «Desaprobada»; 13 > 12,50 rechazado                                                                                                                               | US3, FR-011, 012          |           |           |       |
| 16  | Marcar a un apto «No se presentó»                                                                                                                    | Desaprobada sin puntaje                                                                                                                                                             | FR-013                    |           |           |       |
| 17  | Abrir «Finales» del puesto A con los datos del caso 1 de R-102                                                                                       | Totales, bonificaciones y finales iguales a la tabla de R-102; ganador, accesitario y aprobado no seleccionado                                                                      | US4, FR-015 a 018, SC-003 |           |           |       |
| 18  | Forzar un empate persistente en el puesto B que cruza el límite de ganadores e intentar generar el acta                                              | Rechazo; tras «Fijar desempate» con justificación, el acta lo muestra                                                                                                               | FR-017                    |           |           |       |
| 19  | Publicar los finales con el plazo por defecto propuesto                                                                                              | El formulario propone el día siguiente, de 08:00 a 11:59; la página pública muestra el orden de mérito                                                                              | FR-029                    |           |           |       |
| 20  | Con el plazo vencido, «Concluir»                                                                                                                     | La convocatoria queda «Finalizada» en el portal; auditoría `convocatoria.concluida`                                                                                                 | US4, FR-035               |           |           |       |
| 21  | (US5) Como postulante, reclamar a las 11:59:59 (plazo con fin = ahora + 1 s) y otro a las 12:00:00 (fin = ahora)                                     | El primero se acepta con «Reclamo N.° …»; el segundo se rechaza con «Los reclamos se recibieron hasta las 11:59:59 del …»                                                           | US5, FR-030, SC-004       |           |           |       |
| 22  | (US5) Reenviar el mismo reclamo                                                                                                                      | Devuelve el ya presentado                                                                                                                                                           | FR-030                    |           |           |       |
| 23  | (US5) Como vocal, declarar fundado con respuesta, corregir el requisito a «Cumple»; generar el acta rectificada, subirla y volver a publicar         | El postulante pasa a Apto; la página dice «Actualizado el …»; solo él tiene un plazo nuevo; la auditoría liga la corrección al reclamo                                              | US5, FR-031, 032, SC-010  |           |           |       |
| 24  | (US5) Con un reclamo «presentado», intentar registrar la entrevista                                                                                  | 422 «Hay 1 reclamo sin resolver de la evaluación curricular»                                                                                                                        | FR-033                    |           |           |       |
| 25  | (US5) Suspender la municipalidad con un plazo abierto: el postulante reclama y el comité intenta resolver                                            | El reclamo se acepta; la resolución se rechaza con el aviso de solo lectura                                                                                                         | FR-041                    |           |           |       |
| 26  | **Opcional, US6.** Publicar la entrevista con su acta y plazo; intentar publicar los finales con ese plazo abierto                                   | Rechazo hasta que vence y se resuelven sus reclamos                                                                                                                                 | US6, FR-034               |           |           |       |
| 27  | Una convocatoria cerrada sin postulaciones: «Declarar desierta» con motivo                                                                           | Estado «Desierta» y comunicado de sistema en el detalle                                                                                                                             | FR-036                    |           |           |       |

## 2. Acta impresa (T562)

Imprime el acta de la curricular y la de los finales (A4) y revisa:

| Revisión                                                                                                               | Resultado | Evidencia | Fecha |
| ---------------------------------------------------------------------------------------------------------------------- | --------- | --------- | ----- |
| Se lee bien impresa en blanco y negro (tamaño de letra, contraste de la tabla)                                         |           |           |       |
| Cada puesto tiene su tabla con encabezado repetido en cada página                                                      |           |           |       |
| En los finales: columnas Curricular y Entrevista con su peso (p. ej. «Curricular (40 %)») y fila «Pesos de las etapas» |           |           |       |
| El bloque de firmas lista nombre, cargo y resolución de cada miembro vigente, con espacio para firmar                  |           |           |       |
| El pie dice «Acta … N.° … — huella …» y «Página X de Y» en todas las páginas                                           |           |           |       |
| La huella SHA-256 (etiqueta y valor) queda completa en un solo bloque, sin partirse entre páginas                      |           |           |       |
| El acta firmada y escaneada coincide con la huella del acta vigente (SC-005)                                           |           |           |       |

## 3. Accesibilidad

Recorrer «Mis resultados», la página pública de resultados, la bandeja de reclamos, la evaluación curricular, la entrevista y los finales.

| Revisión                                                                                                      | Resultado | Evidencia | Fecha |
| ------------------------------------------------------------------------------------------------------------- | --------- | --------- | ----- |
| Teclado: todo se alcanza con Tab, el foco se ve y el orden es lógico; los formularios se envían con Enter     |           |           |       |
| NVDA o Narrador: los errores (plazo vencido, reclamo rechazado, 422) se anuncian al aparecer (`role="alert"`) |           |           |       |
| NVDA o Narrador: los campos tienen etiqueta; la tabla de resultados tiene título y encabezados                |           |           |       |
| Lighthouse (accesibilidad) a 390 px, ≥ 90                                                                     |           |           |       |
| Lighthouse (accesibilidad) a 768 px, ≥ 90                                                                     |           |           |       |
| Lighthouse (accesibilidad) a 1024 px, ≥ 90                                                                    |           |           |       |
| A 390 px las tablas se desplazan sin romper la página y los botones miden al menos 44 px                      |           |           |       |
| Contraste AA en estados «Fundado», «Infundado», «Presentado» y avisos de plazo                                |           |           |       |

## 4. Despliegue (T563, usuario)

Con T558 a T562 hechas y la 006 fusionada a `main`.

| Paso                                                                                                   | Resultado    | Evidencia                                                                                 | Fecha      |
| ------------------------------------------------------------------------------------------------------ | ------------ | ----------------------------------------------------------------------------------------- | ---------- |
| `deploy/desplegar.sh`: migraciones aditivas de las 7 tablas, sin colas ni variables de entorno nuevas  | OK           | PR #13, run #99 verde (ci → desplegar → workers); las 7 migraciones `2026_12_07` en «Ran» | 09/12/2026 |
| `supervisorctl status` muestra procesos en las colas `verificacion` y `constancias`                    | OK           | Procesos de cola, `verificacion`, `constancias` y `ssr` en RUNNING                        | 09/12/2026 |
| `curl -I` sobre la URL pública de resultados (detrás de Cloudflare): `X-Robots-Tag: noindex, nofollow` | OK           | `X-Robots-Tag: noindex, nofollow`; cabeceras de seguridad presentes                       | 09/12/2026 |
| `curl -I`: `Cache-Control: no-store, private`                                                          | OK           | `Cache-Control: no-store, private`                                                        | 09/12/2026 |
| `curl -I`: `cf-cache-status: DYNAMIC` o `BYPASS` (nunca `HIT`)                                         | OK           | `cf-cache-status: DYNAMIC`                                                                | 09/12/2026 |
| El detalle del portal muestra «Ver resultados»                                                         | OK           | Detalle y resultados públicos visibles en incógnito (T577)                                | 09/12/2026 |
| Un acta se genera en la cola y su escaneo se sube directo a R2                                         | OK           | Acta generada en la cola `constancias` y servida desde R2; escaneo en R2 verificado       | 09/12/2026 |
| El escaneo no se puede abrir sin sesión                                                                | OK           | URL prefirmada caduca (`ExpiredRequest`); panel sin sesión redirige a login               | 09/12/2026 |
| Sesión de carga `tests/carga/resultados.js` (500 visitantes, SC-008), si se hizo                       | Sin registro | No se informó una sesión de carga                                                         | 09/12/2026 |

## 5. Recorrido en producción (T577)

Municipalidad `demoproduccion`, convocatoria 3 `PRUEBA-005`, 09/12/2026.

| Paso                                 | Resultado | Evidencia                                                                                               |
| ------------------------------------ | --------- | ------------------------------------------------------------------------------------------------------- |
| Evaluación curricular                | OK        | 2 postulaciones aptas                                                                                   |
| Acta curricular y publicación        | OK        | Acta N.° 1, escaneo verificado, publicada con plazo 11:36–11:44:46                                      |
| Entrevistas y pesos                  | OK        | Puntajes 80 y 75; pesos 60/40                                                                           |
| Resultados finales                   | OK        | María Quispe Prueba 92,00 Ganador; Postulante Prueba 90,00 Accesitario; sin bonificaciones              |
| Acta de finales y publicación        | OK        | Acta N.° 1 en 1 página con huella SHA-256, escaneo verificado, publicada 12:10 con plazo 12:17–12:32:29 |
| Reclamo                              | OK        | Reclamo N.° 000001 presentado 12:22 y resuelto Infundado, con respuesta visible al postulante           |
| Concluir                             | OK        | Habilitado solo tras vencer el plazo; estado Finalizada                                                 |
| Declarar desierta con aptas (FR-035) | OK        | Bloqueado por haber aptas                                                                               |
| Vista pública                        | OK        | Detalle y resultados visibles en incógnito con DNI enmascarado                                          |

### Notas de la prueba

- Las fechas del cronograma se acortaron con `UPDATE` controlados (con `SELECT` previo) para recorrer el flujo en un día; por eso el cronograma público aún muestra entrevista y resultados finales al 10/12.
- Observación de usabilidad: el plazo de finales se publicó por error con fecha del día siguiente (el campo datetime propone «día siguiente 08:00–11:59» y solo se cambió la hora). Se corrigió por SQL en la tabla `publicaciones`.
- El registro de postulantes se cerró tras la prueba.
