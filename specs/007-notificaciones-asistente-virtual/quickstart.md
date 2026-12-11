# Quickstart: validar los avisos por correo y el asistente virtual

## Requisitos previos

- Todo lo de la [quickstart de la 006](../006-evaluacion-resultados-reclamos/quickstart.md): MySQL `municas` y `municas_test`, la cola `database` con `default`, `verificacion` y `constancias`, y una convocatoria de prueba recorrida hasta los resultados (con al menos un reclamo).
- Correo local: `MAIL_MAILER=log` (los correos quedan en `storage/logs/laravel.log`) o el buzón de prueba que ya use el equipo. **No** se agregan variables de correo (FR-014).
- Node 22 (ya requerido por el frontend). No hay dependencias nuevas de Composer ni de npm.

```dotenv
QUEUE_CONNECTION=database
MUNICAS_ASISTENTE_URL=            # vacía en local salvo que se pruebe el Worker (paso 4)
```

## Preparación

```bash
php artisan migrate        # 1 tabla nueva: avisos_enviados
composer run dev           # incluye la cola por defecto
```

Las pantallas con sesión las revisa el usuario con sus cuentas de prueba (Regla 11): este documento no incluye pasos para crear sesiones a mano. Las ventanas del cronograma se fijan respecto de la hora de la BD (`SELECT CURRENT_TIMESTAMP(6)`).

## Escenarios de validación manual (local)

| #   | Escenario                                                                                                 | Resultado esperado                                                                                                                                                  | Requisito              |
| --- | --------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------- |
| 1   | Como postulante, confirmar una postulación nueva                                                          | Un correo «Postulación recibida · <código>» con municipalidad, puesto y código; botón a «Mis postulaciones»; nada de DNI                                            | US1, FR-001, FR-006    |
| 2   | Volver a confirmar la misma revisión y luego corregirla y reenviarla                                      | Ningún correo nuevo                                                                                                                                                 | FR-001                 |
| 3   | Como RRHH, publicar la evaluación curricular                                                              | Un correo por postulación incluida con el plazo «del … al …:59 (hora de Lima)»; sin «Apto» ni observaciones                                                         | FR-002, FR-006         |
| 4   | Como vocal, resolver un reclamo como fundado; corregir y volver a publicar                                | Al reclamante: «Reclamo resuelto» (número y «fundado», sin la respuesta) y luego «Resultados publicados» con el plazo nuevo; a nadie más                            | FR-003, FR-004         |
| 5   | Concluir la convocatoria; en otra, declararla desierta                                                    | Un «Convocatoria concluida» por postulación enviada, con «Finalizada» o «Desierta»; las retiradas no reciben                                                        | FR-005                 |
| 6   | `SELECT tipo, referencia, COUNT(*) FROM avisos_enviados GROUP BY 1, 2` y comparar con los correos del log | Una fila por postulación y hecho, todas con `enviado_en`; ninguna columna con correo ni contenido                                                                   | FR-010, FR-011, SC-001 |
| 7   | Detener la cola, publicar una etapa y arrancarla de nuevo                                                 | La publicación responde normal; los correos salen al arrancar la cola                                                                                               | FR-008, FR-009, SC-003 |
| 8   | Sin sesión, `GET /convocatorias/contexto-asistente` y con `?municipalidad=<slug>&convocatoria=<id>`       | JSON con cabeceras `X-Robots-Tag: noindex, nofollow` y `Cache-Control: public, max-age=300`, sin `Set-Cookie`, sin borradores ni canceladas, fechas en hora de Lima | FR-020, FR-021         |
| 9   | Con `MUNICAS_ASISTENTE_URL` vacía, abrir el catálogo, el detalle y la página de la municipalidad          | Sin botón del asistente; la fuente del HTML del SSR no cambia respecto de la 006                                                                                    | FR-026, SC-007         |

### Probar el Worker en local (opcional)

Requiere iniciar sesión en Cloudflare con `npx wrangler@<versión del CI> login` (lo hace el usuario). Gasta neuronas reales de la cuenta.

```bash
cd workers/asistente
npx wrangler@<versión del CI> dev --remote --var URL_CONTEXTO:http://municas.test/convocatorias/contexto-asistente
```

Con el Worker en otro puerto el origen no coincide; en local se prueba con `curl` enviando el `Origin` del propio Worker. La prueba completa del widget se hace en producción (paso 6 de Despliegue).

## Matriz de pruebas automáticas

- **Pest sobre MySQL** (`php artisan test --compact tests/Feature/Avisos tests/Feature/Portal/ContextoAsistenteTest.php tests/Feature/Portal/AsistenteEnElPortalTest.php`): ver [contracts/avisos.md](./contracts/avisos.md) y [contracts/asistente.md](./contracts/asistente.md). Más el dataset `modelos_con_tenant` con `AvisoEnviado` y `TextosEnEspanolTest`.
- **Vitest** (`npm run test:js`): widget y `lib/asistente.ts`; Worker en `workers/asistente/src/*.test.ts` con la IA simulada y la batería `workers/asistente/pruebas/bateria.json`.
- **Calidad**: `composer check` y `npm run check`, con la salida de la suite completa en un archivo.

## Despliegue

El usuario hace los pasos marcados con 🧑; el resto lo hace el CI.

1. **Fase US1 (avisos)**: se despliega sola con el flujo de la 003 (migración aditiva, sin colas ni variables nuevas). Verificar en producción el escenario 1 con una cuenta de prueba propia.
2. 🧑 **Token de API de Cloudflare** (panel → _My Profile_ → _API Tokens_ → _Create Token_ → _Custom token_), con permisos mínimos:
    - _Account_ → **Workers Scripts: Edit** (solo la cuenta de MuniCAS).
    - _Zone_ → **Workers Routes: Edit**, en _Zone Resources_ solo la zona de `<DOMINIO>`.
    - Sin _Workers AI_: el binding no usa el token. Si `wrangler deploy` pidiera otro permiso, agregar solo el que nombre el error.
3. 🧑 **Secretos del repositorio** (GitHub → _Settings_ → _Secrets and variables_ → _Actions_): `CLOUDFLARE_API_TOKEN` con el token del paso 2 y `CLOUDFLARE_ACCOUNT_ID` con el ID de la cuenta (panel → _Workers & Pages_, columna derecha).
4. 🧑 **Confirmar el dominio** en `workers/asistente/wrangler.jsonc` (`routes[0].pattern = "<DOMINIO>/asistente/*"` y `zone_name`). No se crea DNS: el dominio ya está detrás de Cloudflare (R-123).
5. **Fusionar a `main`**: el job `ci` corre las pruebas (incluidas las del Worker) y el job `workers` despliega `workers/asistente` con la versión de wrangler actualizada (≥ 4.36, R-125). Revisar en el panel → _Workers & Pages_ → `municas-asistente` → _Settings_ → _Domains & Routes_ que aparece `<DOMINIO>/asistente/*`.
6. 🧑 **Encender el widget**: en el `.env` del VPS, `MUNICAS_ASISTENTE_URL=/asistente/preguntar`; luego, como `deploy` desde `current`, `php artisan config:cache`. Para apagarlo en un incidente: vaciar la variable y repetir `config:cache` (no hace falta desplegar).
7. **Comprobaciones en producción**:
    - `curl -sI https://<DOMINIO>/convocatorias/contexto-asistente` ⇒ 200, `X-Robots-Tag: noindex, nofollow`, `Cache-Control: public, max-age=300`, sin `Set-Cookie`.
    - `curl -s -X POST https://<DOMINIO>/asistente/preguntar -H 'Origin: https://<DOMINIO>' -H 'Content-Type: application/json' -d '{"pregunta":"¿Qué convocatorias hay abiertas?"}'` ⇒ 200 con `respuesta` y `enlaces`; con `Origin: https://ejemplo.com` ⇒ 403; 12 envíos seguidos ⇒ 429.
    - `node workers/asistente/pruebas/medir.mjs https://<DOMINIO>` ⇒ p95 < 5 s (SC-004), 15/15 negativas personales (SC-005) y la lista de respuestas públicas para revisar contra el portal (SC-006).
    - `node workers/asistente/pruebas/medir.mjs https://<DOMINIO> --produccion` ⇒ sobre `PRUEBA-005` de `demoproduccion`: informa «Finalizada» con su enlace, y requisitos y cronograma salen del contexto.
    - Panel → _Workers AI_ → uso del día por debajo de 10 000 neuronas tras la batería (SC-009).

## Recorrido en producción (`demoproduccion`, como la T577 de la 006)

Con datos ficticios y cuentas de prueba reales, sin crear sesiones a mano (Regla 11):

1. En la municipalidad `demoproduccion`, una convocatoria «[PRUEBA] …» con un puesto; el cronograma ajustado a la hora del servidor para recorrerlo en una sesión.
2. Dos cuentas de postulante de prueba (con correos a los que el usuario tenga acceso) confirman su postulación ⇒ cada una recibe «Postulación recibida».
3. Evaluación curricular con una «No apta», acta, escaneo y publicación ⇒ las dos reciben «Resultados publicados» con el plazo en hora de Lima.
4. Reclamo de la «No apta», resolución fundada, corrección y nueva publicación ⇒ solo ella recibe «Reclamo resuelto» y el nuevo «Resultados publicados».
5. Entrevista, finales y **Concluir** ⇒ las dos reciben «Convocatoria concluida».
6. Revisar cada correo recibido: sin DNI, sin puntajes, con la municipalidad y el código correctos y con enlaces que piden iniciar sesión. Contar en `avisos_enviados` una fila por postulación y hecho.
7. En el catálogo, el detalle de la convocatoria de prueba y la página de `demoproduccion`, a 390 px y con teclado: abrir el asistente, preguntar por el cronograma y los requisitos de la convocatoria «[PRUEBA]», por cómo reclamar y «¿pasé la evaluación?»; cerrar con Escape y comprobar que el foco vuelve al botón. Con un lector de pantalla, confirmar que se anuncia cada respuesta.
8. Registrar tiempos, capturas y hallazgos en `checklists/verificacion-manual.md`; al terminar, dejar la convocatoria de prueba fuera de la vista pública o avisar si debe retirarse.
