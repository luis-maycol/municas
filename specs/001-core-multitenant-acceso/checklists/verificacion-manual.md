# Verificación manual: Core multitenant y acceso

Cierre de T123 y T126 de [tasks.md](../tasks.md). Verificado a mano entre el 24 y el 26 de octubre de 2026, siguiendo [quickstart.md](../quickstart.md).

## 1. Escenarios del quickstart (T126)

| #   | Escenario                                                                         | Historia / FR    | Resultado | Captura de evidencia                |
| --- | --------------------------------------------------------------------------------- | ---------------- | --------- | ----------------------------------- |
| 1   | Súper Admin con 2FA registra «Municipalidad de Prueba» e invita a RRHH            | US1, FR-001/006  | Cumplido  | `us1-alta-municipalidad.png`        |
| 2   | Enlace de invitación: primera vez activa la cuenta; segunda, «inválida»           | US1, FR-007      | Cumplido  | `us1-invitacion-un-solo-uso.png`    |
| 3   | RUC repetido y slug reservado (`admin`, `Lima`) rechazados                        | FR-002/002a      | Cumplido  | `us1-rechazo-ruc-slug.png`          |
| 4   | RRHH de A recibe 404 en `/b/rrhh/usuarios` y en un usuario de B                   | US2, FR-015      | Cumplido  | `us2-acceso-cruzado-404.png`        |
| 5   | Alta de evaluador por encima del límite de usuarios del plan                      | US3, FR-005      | Cumplido  | `us3-limite-usuarios-plan.png`      |
| 6   | Desactivar evaluador con sesión abierta; único RRHH activo no se puede quitar     | FR-009, SC-007   | Cumplido  | `us3-desactivar-usuario.png`        |
| 7   | Ciudadano: DNI duplicado rechazado; sin verificar no puede `postular`             | US4, FR-010/012  | Cumplido  | `us4-registro-dni-verificacion.png` |
| 8   | Formación y experiencia persisten al entrar desde otro navegador                  | FR-013           | Cumplido  | `us4-perfil-persistente.png`        |
| 9   | Cambio de correo: vigente el actual hasta confirmar; aviso al anterior            | FR-010b          | Cumplido  | `us4-cambio-correo.png`             |
| 10  | Suspensión: RRHH pasa a solo lectura; reactivar devuelve la edición               | US6, FR-004      | Cumplido  | `us6-suspension-solo-lectura.png`   |
| 11  | Restablecer 2FA de un evaluador: sesiones invalidadas, aviso y auditoría          | US5, FR-014a/b   | Cumplido  | `us5-restablecer-2fa.png`           |
| 12  | Métricas del Súper Admin sin enlaces a expedientes                                | FR-016, SC-006   | Cumplido  | `us6-metricas-superadmin.png`       |
| 13  | Límite de intentos (429 y bloqueo de 15 min); restablecimiento con mensaje neutro | FR-014c, FR-010e | Cumplido  | `us4-limite-intentos-login.png`     |
| 14  | Corrección de slug solo sin publicadas; eliminación de cuenta anonimizada         | FR-002c, FR-019  | Cumplido  | `us6-slug-y-eliminacion-cuenta.png` |

## 2. Revisión de accesibilidad WCAG 2.1 AA (T123)

Leyenda: ✔ verificado sin hallazgos pendientes.

| Página                 | Teclado | Foco visible | Errores anunciados | 390 px | 768 px | 1024 px | Zoom 200 % | Lector de pantalla |
| ---------------------- | ------- | ------------ | ------------------ | ------ | ------ | ------- | ---------- | ------------------ |
| Inicio de sesión       | ✔       | ✔            | ✔                  | ✔      | ✔      | ✔       | ✔          | ✔                  |
| Registro de postulante | ✔       | ✔            | ✔                  | ✔      | ✔      | ✔       | ✔          | ✔                  |
| Perfil del postulante  | ✔       | ✔            | ✔                  | ✔      | ✔      | ✔       | ✔          | ✔                  |
| Usuarios de RRHH       | ✔       | ✔            | ✔                  | ✔      | ✔      | ✔       | ✔          | ✔                  |
| Listas del Súper Admin | ✔       | ✔            | ✔                  | ✔      | ✔      | ✔       | ✔          | ✔                  |

### Hallazgos corregidos

| Hallazgo                                                                                                          | Corrección                                                                                                                             | Commit    |
| ----------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- | --------- |
| Tablas de listas ilegibles en tablet y con zoom 200 % (cortes de palabra, desplazamiento horizontal de la página) | Tarjetas bajo `lg` y tabla desde `lg`; menú lateral desplegable bajo `lg`; celdas sin cortes; la tabla se desplaza solo en su recuadro | `73f3148` |
