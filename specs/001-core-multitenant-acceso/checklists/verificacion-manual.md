# Verificación manual: Core multitenant y acceso

Cierre de T123 y T126 de [tasks.md](../tasks.md). Verificado a mano entre el 24 y el 26 de octubre de 2026, siguiendo [quickstart.md](../quickstart.md).

> Las capturas de evidencia no están en el repositorio: van como anexo del informe (Cap. VII y VIII). Aquí solo se citan por nombre; todas son `.png`.

## 1. Escenarios del quickstart (T126)

| #   | Escenario                                                                                                                                                  | Historia / FR    | Resultado | Capturas de evidencia                                                                                  |
| --- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------- | --------- | ------------------------------------------------------------------------------------------------------ |
| 1   | Súper Admin con 2FA registra «Municipalidad de Prueba» e invita a RRHH                                                                                     | US1, FR-001/006  | Cumplido  | `us1-01.png`, `us1-02.png`                                                                             |
| 2   | Enlace de invitación: primera vez activa la cuenta; segunda, «inválida»                                                                                    | US1, FR-007      | Cumplido  | `us1-03.png`                                                                                           |
| 3   | RUC repetido y slug reservado (`admin`, `Lima`) rechazados                                                                                                 | FR-002/002a      | Cumplido  | `us1-04.png`, `us1-05.png` (el slug reservado se verificó sin captura)                                 |
| 4   | RRHH de A recibe 404 en `/b/rrhh/usuarios` y en un usuario de B                                                                                            | US2, FR-015      | Cumplido  | `us2-01.png`, `us2-02.png`, `us2-03.png`                                                               |
| 5   | Alta de evaluador por encima del límite de usuarios del plan                                                                                               | US3, FR-005      | Cumplido  | `us3-01.png`, `us3-02.png`, `us3-03.png`, `us3-11.png`                                                 |
| 6   | Desactivar evaluador con sesión abierta; único RRHH activo no se puede quitar                                                                              | FR-009, SC-007   | Cumplido  | `us3-07.png`, `us3-08.png`, `us3-09.png`                                                               |
| 7   | Ciudadano: DNI duplicado rechazado; sin verificar no puede `postular`                                                                                      | US4, FR-010/012  | Cumplido  | `us4-01.png`, `us4-02.png`, `us4-03.png`, `us4-05x.png`                                                |
| 8   | Formación y experiencia persisten al entrar desde otro navegador                                                                                           | FR-013           | Cumplido  | `us4-06.png`, `us4-07.png`                                                                             |
| 9   | Cambio de correo: vigente el actual hasta confirmar; aviso al anterior                                                                                     | FR-010b          | Cumplido  | `us4-08.png`, `us4-09.png`                                                                             |
| 10  | Suspensión: RRHH pasa a solo lectura; reactivar devuelve la edición                                                                                        | US6, FR-004      | Cumplido  | `us6-01.png`, `us6-02.png`, `us6-03.png`, `us6-03b.png`, `us6-04.png`                                  |
| 11  | Restablecer 2FA de un evaluador: sesiones invalidadas, aviso y auditoría                                                                                   | US5, FR-014a/b   | Cumplido  | `us5-02.png`, `us5-03.png`, `us5-04.png`, `us5-05.png`, `us5-06.png`                                   |
| 12  | Métricas del Súper Admin sin enlaces a expedientes                                                                                                         | FR-016, SC-006   | Cumplido  | `us6-05.png`, `us6-06.png`                                                                             |
| 13  | Límite de intentos (429 y bloqueo de 15 min); restablecimiento con mensaje neutro                                                                          | FR-014c, FR-010e | Cumplido  | `us5-07.png`, `us5-08.png`, `us5-09.png`, `us5-10.png`                                                 |
| 14  | Corrección de slug solo sin publicadas; eliminación de cuenta anonimizada                                                                                  | FR-002c, FR-019  | Cumplido  | `us6-07.png` (slug); `us4-10.png`, `us4-11.png`, `us4-12.png`, `us4-13.png` (corrección y eliminación) |
| 14c | En «Configuración», el personal no puede eliminar su cuenta; lee cómo darse de baja y la desactivación desde «Usuarios» sigue funcionando (T461 de la 005) | FR-009           | Pendiente |                                                                                                        |
| 14b | Baja de la municipalidad con la sesión abierta del personal                                                                                                | FR-004           | Cumplido  | `us6-08.png`, `us6-09.png` (hallazgo corregido en `1fa408b`)                                           |

## 2. Revisión de accesibilidad WCAG 2.1 AA (T123)

Leyenda: ✔ verificado sin hallazgos pendientes; N/A no aplica.

| Página                 | Teclado | Foco visible | Errores anunciados    | 390 px | 768 px | 1024 px | Zoom 200 % | Lector de pantalla |
| ---------------------- | ------- | ------------ | --------------------- | ------ | ------ | ------- | ---------- | ------------------ |
| Inicio de sesión       | ✔       | ✔            | ✔                     | ✔      | ✔      | ✔       | ✔          | ✔                  |
| Registro de postulante | ✔       | ✔            | ✔                     | ✔      | ✔      | ✔       | ✔          | ✔                  |
| Perfil del postulante  | ✔       | ✔            | ✔                     | ✔      | ✔      | ✔       | ✔          | ✔                  |
| Usuarios de RRHH       | ✔       | ✔            | ✔                     | ✔      | ✔      | ✔       | ✔          | ✔                  |
| Listas del Súper Admin | ✔       | ✔            | N/A (sin formularios) | ✔      | ✔      | ✔       | ✔          | ✔                  |

## 3. Hallazgos corregidos

| Hallazgo                                                                                                          | Corrección                                                                                                                             | Commit    |
| ----------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- | --------- |
| Tablas de listas ilegibles en tablet y con zoom 200 % (cortes de palabra, desplazamiento horizontal de la página) | Tarjetas bajo `lg` y tabla desde `lg`; menú lateral desplegable bajo `lg`; celdas sin cortes; la tabla se desplaza solo en su recuadro | `73f3148` |
| Personal de una municipalidad dada de baja con la sesión abierta recibía un 403 crudo (escenario 14b)             | `ModoSoloLectura` cierra la sesión y lleva al login con un aviso genérico, sin revelar la baja                                         | `1fa408b` |
| `Alert` destructive sin contraste AA                                                                              | Variante con los tokens `danger` y `danger-soft`; la aceptación de invitación usa la variante                                          | `95ce096` |
| Botón de mostrar contraseña fuera del orden de tabulación                                                         | Vuelve al orden de tabulación                                                                                                          | `4c0e0e2` |
| Listado de municipalidades cortado a 390 px                                                                       | Tarjetas bajo `md`, sin desplazamiento horizontal                                                                                      | `4741a0a` |
| Logo sin iniciales con SSR                                                                                        | Muestra las iniciales si la imagen falló antes de hidratar                                                                             | `98508ee` |
| Aviso de cuenta desactivada en verde fijo en el login                                                             | `Alert` de aviso (`role=status`)                                                                                                       | `0bf30c7` |
| Etiqueta «Platform» en inglés en el menú lateral                                                                  | Pasa a «Menú»                                                                                                                          | `e21a727` |
| Invitación aceptada auditada como «Sistema»                                                                       | `invitacion.usada` se audita con el usuario creado como actor                                                                          | `c9f4009` |
| Postulante sin verificar atrapado en `/email/verify`                                                              | Inicia en su perfil aunque no haya verificado el correo                                                                                | `2919165` |
| Aviso de cambio de correo partido en dos líneas                                                                   | El correo va en línea con el texto                                                                                                     | `581f162` |
| Mensajes de estado en verde fijo en olvidé contraseña, verificación y perfil                                      | `Alert` en `forgot-password`, `verify-email` y `settings/profile`                                                                      | `64abd0a` |
| Escrituras en suspensión mostradas como página 403 cruda                                                          | Las acciones de escritura se muestran deshabilitadas con el motivo                                                                     | `9e51e37` |
| Toasts de configuración de la cuenta en inglés                                                                    | Toasts y avisos de error en español                                                                                                    | `c66b01e` |
| Detalle de `plan.actualizado` mostrado como JSON                                                                  | Se audita con límites enteros y la auditoría los muestra como pares legibles                                                           | `f615462` |
