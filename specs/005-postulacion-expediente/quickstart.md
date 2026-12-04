# Quickstart: validar la postulación y el expediente

## Requisitos previos

- Todo lo de la [quickstart de la 004](../004-convocatorias-portal/quickstart.md) (MySQL `municas` y `municas_test`, disco `archivos` local, cola `database`).
- `composer install`, que incluye `barryvdh/laravel-dompdf` (dependencia nueva aprobada) y declara `bacon/bacon-qr-code`.
- Una convocatoria de prueba de la 004 publicada con dos puestos, requisitos de los cinco grupos, las dos bonificaciones activas y un formato de declaración jurada verificado.
- Dos postulantes con correo verificado y perfil con formación y experiencia (001), un RRHH y dos evaluadores en el comité (004), y un RRHH de otra municipalidad.
- Varios PDF de prueba: uno de 2 MB, uno de 9 MB, uno de 11 MB, uno con contraseña y un `.jpg` renombrado a `.pdf`.

```dotenv
QUEUE_CONNECTION=database   # VerificarSustento y GenerarConstancia corren en la cola
```

## Preparación

```bash
php artisan migrate        # tablas nuevas y carga de textos legales desde database/data/textos-legales
php artisan schedule:list  # municas:limpiar-sustentos a las 03:45 de Lima
composer run dev           # incluye la cola con verificacion, constancias y default
```

Para probar el cierre, se fija el cierre de la convocatoria respecto de la hora de la BD (`SELECT CURRENT_TIMESTAMP(6)`), nunca con el reloj del equipo. Las pantallas que requieren sesión las revisa el usuario con sus cuentas de prueba (Regla 11).

## Escenarios de validación manual

| #   | Escenario                                                                                                                                                                                  | Resultado esperado                                                                                                                                             | Requisito                |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------ |
| 1   | Como postulante, a 390 px, abrir la convocatoria en el portal, pulsar «Postular» y elegir el puesto A                                                                                      | Asistente en el paso «Datos»; cuenta regresiva con la hora del servidor                                                                                        | US1, FR-001, 005         |
| 2   | En «Expediente», elegir formaciones del perfil, escribir declaraciones y subir el PDF de 2 MB y el `.jpg` renombrado                                                                       | Barra de progreso; el PDF pasa a «Verificado» con páginas (si se pueden leer); el falso, a «Rechazado» con motivo                                              | US2, FR-012, 014, 015    |
| 3   | Intentar subir el PDF de 11 MB y luego el PDF con contraseña                                                                                                                               | El de 11 MB se rechaza antes de subir con el límite; el cifrado termina «Rechazado: el PDF tiene contraseña»                                                   | FR-016, R-87             |
| 4   | Ir a «Revisión» con un requisito de experiencia sin sustento                                                                                                                               | Lista de lo que falta; no deja enviar                                                                                                                          | FR-012, US2-6            |
| 5   | Completar todo, dejar sin marcar la declaración de nepotismo y enviar; luego marcarla y enviar con doble clic                                                                              | Primero se impide; después una sola postulación y una constancia con código, versión 1, hora de Lima, huella y sello                                           | US3, FR-007, 019, SC-004 |
| 6   | Descargar la constancia                                                                                                                                                                    | Al principio «Estamos preparando tu constancia»; en segundos se abre el PDF con QR; el QR abre la verificación pública sin nombres ni DNI y dice «Coincide»    | FR-024, 026, R-88        |
| 7   | Cambiar al puesto B, completar su ficha y reenviar                                                                                                                                         | Mismo código, versión 2; la verificación muestra la versión 1 «Reemplazada»; la auditoría registra el puesto anterior y el nuevo                               | US4, FR-008a             |
| 8   | Retirar la postulación y reenviarla antes del cierre                                                                                                                                       | «Retirada» y luego «Enviada» con versión 3; ambas acciones en la auditoría                                                                                     | FR-010, 010a             |
| 9   | Fijar el cierre 60 s después de la hora de la BD, abrir el asistente, esperar a que pase el cierre y enviar                                                                                | Rechazo: «La postulación cerró a las HH:MM:59 del …»; la versión vigente no cambia                                                                             | FR-002, 003, SC-002      |
| 10  | Como RRHH, antes del cierre, abrir «Postulaciones» de la convocatoria y escribir a mano la dirección de un expediente                                                                      | Solo el conteo por puesto; el expediente responde «acceso denegado»                                                                                            | US6, FR-029              |
| 11  | Después del cierre, como evaluador del comité: abrir la lista, un expediente y un sustento; esperar 6 minutos y recargar el enlace del sustento                                            | Lista por puesto; expediente de la versión vigente; el sustento se abre en el navegador; el enlace vencido ya no funciona; la auditoría registra las aperturas | FR-030, 031, 035         |
| 12  | Exportar la lista y abrirla en Excel                                                                                                                                                       | Tildes y eñes correctas; una fila por postulación enviada; sin retiradas                                                                                       | FR-032                   |
| 13  | Como evaluador que no es del comité, y como RRHH de otra municipalidad, abrir la misma lista                                                                                               | 403 y 404                                                                                                                                                      | FR-033, 034, SC-005      |
| 14  | Como el otro postulante (sin postulación en esa convocatoria), abrir «Mis postulaciones»; luego abrir la dirección de la constancia v1 y la de un sustento del primero en esa convocatoria | Solo ve las suyas; ambas direcciones responden 404, porque la ruta siempre se refiere a su propia postulación                                                  | US5, FR-027, 028         |
| 15  | Suspender la municipalidad y tratar de enviar una corrección; luego retirar                                                                                                                | El envío se rechaza explicando la suspensión; el retiro sí se permite                                                                                          | FR-004                   |
| 16  | Con el plan en 1 MB de almacenamiento, subir un sustento de 2 MB                                                                                                                           | La subida y el envío funcionan; RRHH ve el aviso del 100 % y «Mi plan» muestra el exceso                                                                       | FR-017a, R-92            |
| 17  | En las herramientas del navegador, revisar las respuestas del asistente, de la lista y del CSV                                                                                             | `Cache-Control: no-store, private`; nada en `localStorage`                                                                                                     | R-93                     |
| 18  | Recorrer todo el asistente solo con teclado y con lector de pantalla a 390, 768 y 1024 px                                                                                                  | Foco visible, errores anunciados, progreso de subida anunciado, sin desplazamiento horizontal                                                                  | FR-038, SC-010           |
| 19  | Fuera de pico, con 2 procesos en la cola `verificacion`, subir al menos 20 sustentos válidos de hasta 10 MB y consultar `verificado_en - subido_en`                                        | El 95 % en menos de 2 minutos                                                                                                                                  | SC-009                   |

## Matriz de pruebas automáticas

| Prueba (Pest sobre MySQL salvo indicación)                                                        | Cubre                          |
| ------------------------------------------------------------------------------------------------- | ------------------------------ |
| `tests/Feature/Postulaciones/IniciarPostulacionTest.php`                                          | FR-001, 006, R-83              |
| `tests/Feature/Postulaciones/CierreDelEnvioTest.php` (hora relativa a la BD)                      | FR-002, 003, 004, SC-002, R-84 |
| `tests/Feature/Postulaciones/EnvioIdempotenteTest.php`                                            | FR-007, SC-004, R-83           |
| `tests/Feature/Postulaciones/VersionesTest.php` (corrección, cambio de puesto, retiro, reenvío)   | FR-008, 008a, 010, 010a, R-85  |
| `tests/Unit/HuellaDeExpedienteTest.php`                                                           | FR-025, SC-008, R-86           |
| `tests/Feature/Postulaciones/SustentosTest.php` (`Storage::fake`)                                 | FR-012, 014 a 017, R-87        |
| `tests/Unit/InspectorDePdfTest.php`                                                               | R-87                           |
| `tests/Feature/Postulaciones/DeclaracionesTest.php`                                               | FR-019 a 022, SC-007, R-89     |
| `tests/Feature/Postulaciones/ConstanciaTest.php` (cola `sync`, PDF con dompdf real)               | FR-024, 026, R-88              |
| `tests/Feature/Postulaciones/VerificacionPublicaTest.php`                                         | FR-024, 026, SC-008            |
| `tests/Feature/Postulaciones/MisPostulacionesTest.php` (y puertos de la 001)                      | FR-027, 028, R-91              |
| `tests/Feature/Seleccion/PostulacionesTest.php` (antes y después del cierre, comité, exportación) | FR-029 a 033, SC-006, R-90     |
| `tests/Feature/Aislamiento/*` (dataset `modelos_con_tenant` ampliado)                             | FR-034, SC-005                 |
| `tests/Feature/Postulaciones/SinCacheTest.php`                                                    | R-93                           |
| `tests/Feature/Postulaciones/AlmacenamientoTest.php`                                              | FR-017, 017a, R-92             |
| `tests/Feature/Console/LimpiarSustentosTest.php`                                                  | FR-017, R-87                   |
| `tests/Arch/AislamientoTest.php` (listas ampliadas)                                               | Reglas 1 y 2, R-96             |
| `resources/js/lib/huella-de-archivo.test.ts` (Vitest)                                             | R-86                           |
| `tests/carga/postulacion.js` (k6, en la sesión de carga)                                          | SC-003, R-94                   |

## Infraestructura manual (producción)

1. **CORS del bucket `municas-archivos`**: ya permite `PUT` con `content-type` desde el dominio (004); comprobar que también cubre las rutas del asistente (mismo origen).
2. **Supervisor**: agregar los procesos de las colas `verificacion` y `constancias` en `deploy/servidor/supervisor-municas.conf` y recargar, antes de desplegar la 005.
3. **Respaldo del bucket (R-95)**: crear en el panel de R2 un token de solo lectura limitado a `municas-archivos` y ponerlo en un remoto nuevo `r2-archivos` (el token de `r2` sigue solo en `municas-respaldos`); crear como `respaldos` el remoto `crypt` `archivos-cifrados` sobre `r2:municas-respaldos/archivos` (`rclone config`, contraseñas generadas) y guardar una copia de esas contraseñas fuera del servidor junto a la llave privada de `age`; desplegar el `respaldar.sh` nuevo y comprobar al día siguiente que `rclone ls archivos-cifrados:` lista los objetos y que en `r2:municas-respaldos/archivos/` los nombres aparecen cifrados. Crear la regla de ciclo de vida del prefijo `archivos/` a 29 días (R-95); `municas-archivos` no lleva ninguna. Pasos exactos del panel y de `rclone` en [`docs/operacion.md`](../../docs/operacion.md#respaldo-del-bucket-municas-archivos).
4. **Cloudflare**: con una postulación de prueba, comprobar `cf-cache-status: DYNAMIC` o `BYPASS` en el asistente, la lista y las redirecciones (R-93).
5. **MySQL**: comprobar `SELECT @@binlog_format` = `ROW` (requisito de `READ COMMITTED` con binlog, R-84).
