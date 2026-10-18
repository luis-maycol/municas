# Quickstart: validar Core multitenant y acceso

## Requisitos previos

- MySQL con las bases `municas` y `municas_test` (Laragon); `.env` con `DB_DATABASE=municas`, `MAIL_MAILER=log`, `SESSION_DRIVER=database`, `CACHE_STORE=database` y `QUEUE_CONNECTION=database` (hasta el Sprint 3; luego Redis cambiando solo `.env`).
- `composer install` y `npm install` ejecutados.

## Preparación

```bash
php artisan migrate
php artisan db:seed --class=PlanSeeder            # planes de ejemplo
php artisan municas:crear-super-admin tu@correo.pe # cuenta inicial (R-13)
composer run dev
```

## Escenarios de validación manual

| #   | Escenario                                                                                                                                | Resultado esperado                                                                                                                        | Historia / FR    |
| --- | ---------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- | ---------------- |
| 1   | Entrar como Súper Admin; configurar 2FA; registrar “Municipalidad de Prueba” (RUC válido, slug `prueba`) con un plan y un correo de RRHH | Queda activa; en `storage/logs/laravel.log` aparece el correo con enlace de invitación                                                    | US1, FR-001/006  |
| 2   | Abrir el enlace, definir contraseña; abrirlo de nuevo                                                                                    | La primera vez activa la cuenta y pide 2FA; la segunda muestra “invitación inválida, usada o vencida”                                     | US1, FR-007      |
| 3   | Registrar otra municipalidad con el mismo RUC o con slug `admin` o `Lima`                                                                | Rechazo indicando el campo y el motivo                                                                                                    | FR-002/002a      |
| 4   | Con dos municipalidades, como RRHH de A abrir `/b/rrhh/usuarios` y `/a/rrhh/usuarios/{id-de-un-usuario-de-B}`                            | 404 en ambos, igual que para un ID inexistente                                                                                            | US2, FR-015      |
| 5   | RRHH crea un evaluador, supera el límite de usuarios del plan                                                                            | Se bloquea la alta con el límite informado                                                                                                | US3, FR-005      |
| 6   | RRHH desactiva al evaluador con su sesión abierta                                                                                        | La siguiente petición del evaluador lo expulsa; intentar desactivar al único RRHH activo es rechazado                                     | FR-009, SC-007   |
| 7   | Registrar un ciudadano (DNI duplicado, luego válido); intentar la habilidad `postular` antes de verificar                                | DNI duplicado rechazado; sin verificar queda bloqueado con instrucciones                                                                  | US4, FR-010/012  |
| 8   | Cargar formación y experiencia; iniciar sesión con otro navegador                                                                        | Siguen en el perfil                                                                                                                       | FR-013           |
| 9   | Cambiar correo del ciudadano                                                                                                             | El correo actual sigue vigente hasta confirmar; el anterior recibe aviso                                                                  | FR-010b          |
| 10  | Súper Admin suspende la municipalidad con RRHH conectado                                                                                 | RRHH pasa a solo lectura desde su siguiente petición; reactivar devuelve la edición                                                       | US6, FR-004      |
| 11  | RRHH restablece el 2FA de un evaluador; el evaluador intenta entrar                                                                      | Sesiones y códigos previos invalidados; correo de aviso; debe configurar 2FA nuevo; existe registro en `auditorias`                       | US5, FR-014a/b   |
| 12  | Panel de métricas del Súper Admin                                                                                                        | Muestra usuarios, convocatorias y almacenamiento vs plan; no hay enlaces a expedientes                                                    | FR-016, SC-006   |
| 13  | Fallar 6 veces el login en un minuto y 10 veces seguidas; pedir restablecer contraseña con un correo existente y otro inexistente        | El 6.º intento da 429; tras 10 fallos hay bloqueo de 15 min con tiempo restante; ambos restablecimientos muestran el mismo mensaje neutro | FR-014c, FR-010e |
| 14  | Súper Admin corrige el slug sin y con convocatorias publicadas (simulado con el puerto); ciudadano solicita eliminar su cuenta           | La corrección solo procede sin publicadas; la solicitud queda pendiente, la revisa el Súper Admin y existe registro en `auditorias`       | FR-002c, FR-019  |

## Pruebas automatizadas

```bash
php artisan test --compact tests/Feature/Municipalidades tests/Feature/Invitaciones tests/Feature/Aislamiento
php artisan test --compact tests/Feature/Usuarios tests/Feature/Postulantes tests/Feature/DobleFactor tests/Feature/SoloLectura
composer check          # pint --test + phpstan nivel 7 + php artisan test
npm run check           # lint/formato del frontend + tsc --noEmit
```

Matriz de cobertura mínima (cada FR con al menos una prueba Pest sobre MySQL):

| Requisito                      | Prueba                                                                                                                                                                                                                                                                                   |
| ------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| FR-001/002/002a                | `Municipalidades/RegistroTest`, `Unit/Rules/*` (RUC, ubigeo, slug reservado y paridad con rutas)                                                                                                                                                                                         |
| FR-003/004/004b/004c           | `SoloLectura/SuspensionTest` (suspendida: GET 200, escritura 403, login/logout/doble factor permitidos (la descarga de documentos propios es extensión futura); baja: todo 403 al personal; `aceptaPostulaciones()` falso; la parte pública de FR-004a/004c se prueba en la feature 002) |
| FR-005                         | `Usuarios/LimitesDelPlanTest` (activos + invitaciones pendientes cuentan; desactivados no; reactivar respeta el límite)                                                                                                                                                                  |
| FR-006/007                     | `Invitaciones/UnSoloUsoTest` (incluye dos aceptaciones concurrentes y vencida fijada con la hora de la BD)                                                                                                                                                                               |
| FR-008/009                     | `Usuarios/GestionTest`, `Usuarios/UltimoAdministradorTest`                                                                                                                                                                                                                               |
| FR-010/010a-c/011/011a/012/013 | `Postulantes/*` (registro solo crea postulante, correo exclusivo, cambio de correo, corrección de identidad con el puerto, gate `postular`)                                                                                                                                              |
| FR-014/014a/014b               | `DobleFactor/ExigenciaTest`, `DobleFactor/RestablecimientoTest`                                                                                                                                                                                                                          |
| FR-014c, FR-010e               | `Acceso/LimitacionDeIntentosTest`, `Acceso/MensajesNeutrosTest`                                                                                                                                                                                                                          |
| FR-014d/014e, FR-012a          | `Acceso/ContrasenaYSesionTest` (11 vs 12 caracteres; personal expira a 60 min de inactividad y postulante a 120), `Postulantes/VerificacionCorreoTest` (enlace de 60 min; 7.º reenvío en una hora ⇒ 429)                                                                                 |
| FR-001a                        | `Municipalidades/LogoTest` (SVG y > 1 MB rechazados; PNG/JPG/WebP aceptados)                                                                                                                                                                                                             |
| FR-010/010f                    | `Postulantes/RegistroTest` (normalización de correo y nombres; sin aceptar la política no se crea la cuenta; se guardan fecha y versión)                                                                                                                                                 |
| FR-013                         | `Postulantes/FormacionExperienciaTest` (tope 20 y 30; campos obligatorios; solo el dueño edita y elimina)                                                                                                                                                                                |
| FR-002c                        | `Municipalidades/IdentificadorInmutableTest`                                                                                                                                                                                                                                             |
| FR-019                         | `Postulantes/EliminacionCuentaTest`                                                                                                                                                                                                                                                      |
| FR-015, SC-002                 | `Aislamiento/*` (por cada modelo con tenant: listado, show, update, delete cruzados ⇒ 404; `tenant_id` del request ignorado)                                                                                                                                                             |
| FR-016, SC-006                 | `Aislamiento/MetricasTest` (agregados correctos; no existe ruta de expedientes bajo `/admin`)                                                                                                                                                                                            |
| FR-017                         | prueba de formato de hora en frontend (helper `fecha.ts`) y `tsc`; accesibilidad (WCAG 2.1 AA, errores anunciados, `alt` e iniciales del logo de FR-001a) por revisión manual en T123/T126, sin dependencias nuevas                                                                      |
| FR-018                         | `Auditoria/RegistroTest`                                                                                                                                                                                                                                                                 |
| Arquitectura                   | `Arch/ModelosTest` (tabla declarada) + nueva: modelos con `tenant_id` usan `BelongsToTenant`                                                                                                                                                                                             |

## Protocolo de medición de SC-008 (usabilidad del registro)

SC-008: al menos el 90 % de los ciudadanos de prueba completa el registro a la primera, sin ayuda. Solo se usan las cifras de la spec; lo que falta queda marcado.

| Elemento                    | Definición                                                                                                                                                                                                                                                             |
| --------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Tarea**                   | Desde un celular, registrarse como ciudadano con sus datos reales de prueba (DNI, nombres, fecha de nacimiento, correo, celular, contraseña), aceptar la política de privacidad y enviar el formulario; después abrir el enlace de verificación recibido en su correo. |
| **Participantes**           | Ciudadanos de prueba sin experiencia previa con MuniCAS. Perfil y conexión (incluida conexión lenta): por definir en la prueba de usabilidad.                                                                                                                          |
| **Muestra**                 | Tamaño de la muestra: por definir en la prueba de usabilidad.                                                                                                                                                                                                          |
| **Sin ayuda**               | El moderador no da indicaciones ni toca el dispositivo durante la tarea.                                                                                                                                                                                               |
| **A la primera**            | La persona termina la tarea en su primer intento, sin abandonar ni reiniciar el formulario. Si los errores de validación corregidos en el mismo intento cuentan como éxito: por definir en la prueba de usabilidad.                                                    |
| **Criterio de éxito**       | Éxito = tarea completada sin ayuda y a la primera. SC-008 se cumple si la proporción de éxitos es ≥ 90 %.                                                                                                                                                              |
| **Medidas complementarias** | Tiempo total, que SC-003 fija en menos de 5 minutos desde un celular; errores de validación mostrados y campos donde ocurren.                                                                                                                                          |
| **Registro**                | Se anota por participante: éxito o fracaso, tiempo, errores y el motivo de cualquier abandono. Los datos de la prueba no incluyen DNI reales.                                                                                                                          |

## Criterio de “terminado”

`composer check` y `npm run check` sin errores; los 14 escenarios manuales cumplidos; cada tarea de `tasks.md` en su propio commit con ID y FR.
