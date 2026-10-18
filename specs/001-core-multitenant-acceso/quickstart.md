# Quickstart: validar Core multitenant y acceso

## Requisitos previos

- MySQL con las bases `municas` y `municas_test` (Laragon); `.env` con `DB_DATABASE=municas`, `MAIL_MAILER=log`, `QUEUE_CONNECTION=database`.
- `composer install` y `npm install` ejecutados.

## Preparación

```bash
php artisan migrate
php artisan db:seed --class=PlanSeeder            # planes de ejemplo
php artisan municas:crear-super-admin tu@correo.pe # cuenta inicial (R-13)
composer run dev
```

## Escenarios de validación manual

| # | Escenario | Resultado esperado | Historia / FR |
|---|-----------|--------------------|---------------|
| 1 | Entrar como Súper Admin; configurar 2FA; registrar “Municipalidad de Prueba” (RUC válido, slug `prueba`) con un plan y un correo de RRHH | Queda activa; en `storage/logs/laravel.log` aparece el correo con enlace de invitación | US1, FR-001/006 |
| 2 | Abrir el enlace, definir contraseña; abrirlo de nuevo | La primera vez activa la cuenta y pide 2FA; la segunda muestra “invitación inválida, usada o vencida” | US1, FR-007 |
| 3 | Registrar otra municipalidad con el mismo RUC o con slug `admin` o `Lima` | Rechazo indicando el campo y el motivo | FR-002/002a |
| 4 | Con dos municipalidades, como RRHH de A abrir `/b/rrhh/usuarios` y `/a/rrhh/usuarios/{id-de-un-usuario-de-B}` | 404 en ambos, igual que para un ID inexistente | US2, FR-015 |
| 5 | RRHH crea un evaluador, supera el límite de usuarios del plan | Se bloquea la alta con el límite informado | US3, FR-005 |
| 6 | RRHH desactiva al evaluador con su sesión abierta | La siguiente petición del evaluador lo expulsa (< 1 min); intentar desactivar al único RRHH activo es rechazado | FR-009, SC-007 |
| 7 | Registrar un ciudadano (DNI duplicado, luego válido); intentar la habilidad `postular` antes de verificar | DNI duplicado rechazado; sin verificar queda bloqueado con instrucciones | US4, FR-010/012 |
| 8 | Cargar formación y experiencia; iniciar sesión con otro navegador | Siguen en el perfil | FR-013 |
| 9 | Cambiar correo del ciudadano | El correo actual sigue vigente hasta confirmar; el anterior recibe aviso | FR-010b |
| 10 | Súper Admin suspende la municipalidad con RRHH conectado | RRHH pasa a solo lectura de inmediato; reactivar devuelve la edición | US6, FR-004 |
| 11 | RRHH restablece el 2FA de un evaluador; el evaluador intenta entrar | Sesiones y códigos previos invalidados; correo de aviso; debe configurar 2FA nuevo; existe registro en `auditorias` | US5, FR-014a/b |
| 12 | Panel de métricas del Súper Admin | Muestra usuarios, convocatorias y almacenamiento vs plan; no hay enlaces a expedientes | FR-016, SC-006 |

## Pruebas automatizadas

```bash
php artisan test --compact tests/Feature/Municipalidades tests/Feature/Invitaciones tests/Feature/Aislamiento
php artisan test --compact tests/Feature/Usuarios tests/Feature/Postulantes tests/Feature/DobleFactor tests/Feature/SoloLectura
composer check          # pint --test + phpstan nivel 7 + php artisan test
npm run check           # lint/formato del frontend + tsc --noEmit
```

Matriz de cobertura mínima (cada FR con al menos una prueba Pest sobre MySQL):

| Requisito | Prueba |
|-----------|--------|
| FR-001/002/002a | `Municipalidades/RegistroTest`, `Unit/Rules/*` (RUC, ubigeo, slug reservado y paridad con rutas) |
| FR-003/004/004b | `SoloLectura/SuspensionTest` (suspendida: GET 200, POST 403; baja: todo 403; cronograma intacto vía contrato `aceptaPostulaciones`) |
| FR-005 | `Usuarios/LimitesDelPlanTest` |
| FR-006/007 | `Invitaciones/UnSoloUsoTest` (incluye dos aceptaciones concurrentes y vencida fijada con la hora de la BD) |
| FR-008/009 | `Usuarios/GestionTest`, `Usuarios/UltimoAdministradorTest` |
| FR-010/010a-c/011/011a/012/013 | `Postulantes/*` (registro solo crea postulante, correo exclusivo, cambio de correo, corrección de identidad con el puerto, gate `postular`) |
| FR-014/014a/014b | `DobleFactor/ExigenciaTest`, `DobleFactor/RestablecimientoTest` |
| FR-015, SC-002 | `Aislamiento/*` (por cada modelo con tenant: listado, show, update, delete cruzados ⇒ 404; `tenant_id` del request ignorado) |
| FR-016, SC-006 | `Aislamiento/MetricasTest` (agregados correctos; no existe ruta de expedientes bajo `/admin`) |
| FR-017 | prueba de formato de hora en frontend (helper `fecha.ts`) y `tsc` |
| FR-018 | `Auditoria/RegistroTest` |
| Arquitectura | `Arch/ModelosTest` (tabla declarada) + nueva: modelos con `tenant_id` usan `BelongsToTenant` |

## Criterio de “terminado”

`composer check` y `npm run check` sin errores; los 12 escenarios manuales cumplidos; cada tarea de `tasks.md` en su propio commit con ID y FR.
