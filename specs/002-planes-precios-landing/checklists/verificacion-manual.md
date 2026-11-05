# Verificación manual: Planes con precio, cambio de plan y landing comercial

Cierre de T215 y T216 de [tasks.md](../tasks.md), siguiendo [quickstart.md](../quickstart.md). Las revisiones manuales se hicieron por historia, entre el 31 de octubre y el 4 de noviembre de 2026, a cargo del responsable del proyecto (usuario de git `BALBIN`); cada hallazgo se corrigió en su propio commit (sección 4).

> **Pendiente de completar por quien revisó:** la columna «Resultado» y las capturas. Este documento se armó a partir del historial de commits: registra qué se revisó y qué se corrigió, pero no da por cumplido ningún escenario sin su confirmación. Las capturas no van en el repositorio: van como anexo del informe y aquí solo se citan por nombre (`.png`).

## 1. Escenarios del quickstart (T216)

| #   | Escenario                                                                      | Historia / FR                | Resultado     | Capturas | Hallazgos de la revisión (commits)                                          |
| --- | ------------------------------------------------------------------------------ | ---------------------------- | ------------- | -------- | --------------------------------------------------------------------------- |
| 1   | `/` sin sesión a 390 px, de arriba abajo                                       | US2, FR-011, 013, 015        | Por confirmar |          | `9b4a3fe`, `54355ed`, `b6a5dba`                                             |
| 2   | Selector Mensual / Trimestral / Anual en la sección de planes                  | US2, FR-007, 012, 012a, 001b | Por confirmar |          | `37ecfaa`, `b6a5dba`                                                        |
| 3   | Landing solo con teclado y con NVDA o Narrador                                 | US2-5, FR-015                | Por confirmar |          | — (parte de T215)                                                           |
| 4   | Lighthouse móvil «Slow 3G» a 390 px; accesibilidad a 768 y 1024 px             | SC-002, SC-003               | Por confirmar |          | — (parte de T215)                                                           |
| 5   | Editar el precio anual del Estándar a 6 200 y recargar `/`                     | US1, FR-005, SC-004          | Por confirmar |          | `f647caf`, `ae94041`                                                        |
| 6   | Mismo plan en dos pestañas: la segunda recibe el aviso                         | FR-008                       | Por confirmar |          | `3beb482`                                                                   |
| 7   | Recomendado, ocultar y eliminar un plan asignado                               | FR-001a, 004                 | Por confirmar |          | `9903968`                                                                   |
| 8   | Precios `-5`, `10.555` y vacío                                                 | US1-3, FR-003                | Por confirmar |          | `91e0309`                                                                   |
| 9   | Todos los planes ocultos: la sección invita a la demo                          | US2-7                        | Por confirmar |          | —                                                                           |
| 10  | Demo válida tras más de 3 s; sin correo en el log; pendiente en `/admin/demos` | US3-1, FR-017, 017a, 020     | Por confirmar |          | `8e92a01`                                                                   |
| 11  | Demo con el campo trampa lleno y otra antes de 3 s                             | US3-4, FR-019, SC-005        | Por confirmar |          | —                                                                           |
| 12  | Cuarta demo en una hora desde la misma IP                                      | US3-3, FR-018                | Por confirmar |          | —                                                                           |
| 13  | Atender con nota, descartar como spam y anonimizar                             | US3-5, 3-8, FR-020–022a      | Por confirmar |          | —                                                                           |
| 14  | `municas:anonimizar-demos` dos veces con una demo de 12 meses y 1 s            | US3-7, FR-022, 022b          | Por confirmar |          | —                                                                           |
| 15  | «Mi plan» como RRHH; el evaluador recibe 403                                   | US4-1, FR-023                | Por confirmar |          | `f72e9e4` (página 403 con el diseño de MuniCAS)                             |
| 16  | Solicitar, segunda solicitud rechazada, retirar y volver a solicitar           | US4-2/3/4, FR-024, 025       | Por confirmar |          | —                                                                           |
| 17  | Aprobar: precio a aplicar, límites superados, correo y auditoría               | US4-5, FR-028, 030, 031      | Por confirmar |          | —                                                                           |
| 18  | Bajar a un plan menor; rechazar sin y con observación                          | US4-6/7, FR-029              | Por confirmar |          | —                                                                           |
| 19  | Municipalidad suspendida con una solicitud pendiente                           | US4-8, FR-026                | Por confirmar |          | —                                                                           |
| 20  | RRHH de B abre la ruta de retirar de una solicitud de A                        | US4-9, FR-032, SC-007        | Por confirmar |          | `f72e9e4` (404 con el inicio según la sesión)                               |
| 21  | `/dashboard` y `/admin` del Súper Admin; cifras calculadas a mano              | US5, FR-033–035, SC-008      | Por confirmar |          | `085aaec`                                                                   |
| 22  | «Ir a mi panel» con sesión de postulante, RRHH y Súper Admin                   | US2-4, FR-014                | Por confirmar |          | `d862539`                                                                   |
| 23  | `/login` a 390, 768 y 1024 px; credenciales malas, 6 intentos y passkey        | US6, FR-037, SC-009          | Por confirmar |          | `90ca876`, `9d5da61`, `d93236c`, `225442f`, `cc39cd0`, `ede88b9`, `abc7574` |

Confirmación de FR-039 (T216): no existe ruta ni dependencia de pagos, facturación ni SIAF; lo vigila `tests/Arch/SinPagosTest.php` (T220, `655dfdb`).

## 2. Revisión de accesibilidad y rendimiento (T215)

Leyenda: ✔ verificado sin hallazgos pendientes; N/A no aplica; vacío: por revisar.

| Página                           | Teclado | Foco visible | Errores anunciados    | 390 px | 768 px | 1024 px | Zoom 200 % | Lector de pantalla |
| -------------------------------- | ------- | ------------ | --------------------- | ------ | ------ | ------- | ---------- | ------------------ |
| Landing (con formulario de demo) |         |              |                       |        |        |         |            |                    |
| Inicio de sesión (dos columnas)  |         |              |                       |        |        |         |            |                    |
| Planes del Súper Admin           |         |              |                       |        |        |         |            |                    |
| Solicitudes de demo              |         |              |                       |        |        |         |            |                    |
| Cambios de plan                  |         |              |                       |        |        |         |            |                    |
| Mi plan (RRHH)                   |         |              |                       |        |        |         |            |                    |
| Resumen del Súper Admin          |         |              | N/A (sin formularios) |        |        |         |            |                    |
| Páginas de error                 |         |              | N/A (sin formularios) |        |        |         |            |                    |

Lighthouse sobre `/` (móvil, «Slow 3G», 390 px): contenido útil ___ s (meta < 3 s); transferencia ___ KB sin fuentes (meta < 500 KB); errores de accesibilidad A/AA a 390, 768 y 1024 px: ___ (meta 0).

## 3. Medición con cronómetro de SC-001 y SC-006 (T216)

Se mide a mano, con un cronómetro, sobre la base de desarrollo y con los datos de la carga inicial. Cada medición se repite tres veces; se cumple si las tres quedan bajo el umbral.

| Criterio | Escenario                                                                                                                                   | Empieza la medición                                | Termina la medición                                                                               | Umbral de la spec | Medición 1 | Medición 2 | Medición 3 | ¿Cumple? |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------- | ------------------------------------------------------------------------------------------------- | ----------------- | ---------- | ---------- | ---------- | -------- |
| SC-001   | Escenarios 1 y 2: un visitante sin sesión abre `/` a 390 px y busca, para cada plan, el precio anual y cómo se contrata (orden de servicio) | Al pulsar Enter en la barra de direcciones con `/` | Cuando la persona dice en voz alta los tres precios anuales y la forma de contratación, sin ayuda | < 1 minuto        |            |            |            |          |
| SC-006   | Escenario 16: un RRHH con sesión abierta en su panel solicita pasar de Básico mensual a Estándar anual con un comentario de una línea       | Al hacer clic en «Mi plan» en el menú lateral      | Cuando aparece la confirmación de la solicitud enviada (la solicitud figura pendiente)            | < 2 minutos       |            |            |            |          |

La segunda parte de SC-006 (los nuevos límites rigen en la siguiente operación en el 100 % de los casos) no se cronometra: la cubren `CambiosDePlan/AprobacionTest` y el escenario 17.

## 4. Hallazgos corregidos

| Hallazgo                                                                                               | Corrección                                                                                                  | Commit                                     |
| ------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------- | ------------------------------------------ |
| La edición concurrente de planes no avisaba en la interfaz (escenario 6)                               | Aviso visible al guardar sobre una versión vieja (FR-008)                                                   | `3beb482`                                  |
| El botón Eliminar de un plan en uso no explicaba por qué no se podía (escenario 7)                     | Muestra su motivo                                                                                           | `9903968`                                  |
| Menú lateral sin agrupar, distinto del prototipo v2                                                    | Menú agrupado por secciones                                                                                 | `b41ffed`                                  |
| Detalle de municipalidad apretado; booleanos crudos en la auditoría                                    | Detalle en dos columnas y «Sí/No» en la auditoría                                                           | `f647caf`                                  |
| Formularios del panel angostos                                                                         | Formularios más anchos y agrupados                                                                          | `91e0309`                                  |
| Escala tipográfica pequeña para el panel y el celular                                                  | Escala 1.3.0 en el panel, el área del postulante, la configuración y el inicio                              | `5fb010e`, `b2b21b2`, `14ec66a`            |
| Datos de prueba inconsistentes y disponibles fuera de local                                            | Datos consistentes y solo en local                                                                          | `23ec9aa`                                  |
| Logo provisional; emblema ilegible bajo 48 px                                                          | Logo definitivo, versión simplificada bajo 48 px y emblema con margen uniforme                              | `c936158`, `6f397b1`, `fcc403f`, `c7660ea` |
| Primario distinto del verde de la marca                                                                | Primario unificado con `#22392F` y su tinte suave                                                           | `7a53dcf`, `4d647ca`                       |
| La landing usaba un verde aparte                                                                       | Verde de la marca y dorado solo como acento (escenario 1)                                                   | `9b4a3fe`                                  |
| Selector de periodo y barra desbordaban a 390 px (escenarios 1 y 2)                                    | Caben a 390 px; «Anual» conserva la forma de píldora                                                        | `54355ed`, `b6a5dba`                       |
| Texto del ahorro poco claro (escenario 2)                                                              | «Ahorras N % frente al pago mensual» (FR-012a)                                                              | `37ecfaa`                                  |
| La demo se ofrecía sin correo de contacto configurado                                                  | Solo se ofrece si hay correo de contacto                                                                    | `8e92a01`                                  |
| El postulante veía su configuración con el layout del panel (escenario 22)                             | Configuración en su propio layout                                                                           | `d862539`                                  |
| Conteos por estado del resumen incorrectos (escenario 21)                                              | Conteos por estado corregidos                                                                               | `085aaec`                                  |
| Llave de acceso fuera de la tarjeta del login (escenario 23)                                           | Dentro de la tarjeta                                                                                        | `90ca876`                                  |
| Doble factor, «Olvidé mi contraseña» y restablecer con el layout antiguo (escenario 23)                | Layout de dos columnas (R-34)                                                                               | `9d5da61`, `d93236c`, `225442f`            |
| Panel de marca y tarjeta del login distintos del prototipo (escenario 23)                              | Logo sobre-oscuro, panel y tarjeta según `login-v3` (design.md 1.4.0)                                       | `cc39cd0`, `ede88b9`, `abc7574`            |
| Pie del panel desalineado con el contenido                                                             | Pie alineado                                                                                                | `76701a6`                                  |
| Precios de la auditoría sin indicar el IGV                                                             | Nota única «Los montos en soles incluyen IGV» en la auditoría de plataforma (decisión de T219)              | `ae94041`                                  |
| 403, 419, 429, 500 y 503 con la página de Laravel; 404 sin conocer la sesión                           | Páginas de error con el diseño de MuniCAS y «Volver al inicio» según la sesión y el rol, sin datos internos | `f72e9e4`                                  |
| La aserción del plan propio fuera de «Mi plan» en `DatosGlobalesTest` nunca podía fallar (análisis F1) | `str_contains(...)->toBeFalse(mensaje)`; verificado con mutaciones en `rrhh/usuarios`                       | `1b3e018`                                  |
