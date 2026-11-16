# Verificación manual: Despliegue base de MuniCAS en producción

Comprobaciones de la infraestructura de [quickstart.md](../quickstart.md) (tabla «Validación de la infraestructura»), que no cubre Pest (Complexity Tracking de [plan.md](../plan.md), research R-59). Cada fila se registra con su resultado, la evidencia y la fecha. `<DOMINIO>` es el dominio configurado (research R-60).

> Las capturas no van en el repositorio: van como anexo del informe y aquí solo se citan por nombre (`.png`). Ninguna fila lleva contraseñas, llaves, tokens ni la IP del servidor.

## 1. Comprobaciones del quickstart

| #   | Comprobación                                                                                      | Resultado esperado                                      | Requisito                   | Resultado | Evidencia | Fecha |
| --- | ------------------------------------------------------------------------------------------------- | ------------------------------------------------------- | --------------------------- | --------- | --------- | ----- |
| 1   | **PC**: `curl -sI https://<DOMINIO>`                                                              | 200, certificado válido                                 | FR-001, FR-003, SC-001      |           |           |       |
| 2   | **PC**: `curl -sIL "http://<DOMINIO>/login?x=1"` (y con `www.` si el dominio es raíz)             | Termina en `https://<DOMINIO>/login?x=1`                | FR-002, SC-001              |           |           |       |
| 3   | **PC**: `curl -s https://<DOMINIO>/ \| grep -c data-server-rendered`, también con `/login`        | Mayor que 0                                             | FR-004, SC-002              |           |           |       |
| 4   | **Servidor**: `sudo supervisorctl stop municas-ssr:*`; abrir la landing; volver a iniciarlo       | La página sigue funcionando                             | FR-004                      |           |           |       |
| 5   | **PC**: `curl -sI -H "Accept-Encoding: br"` a un archivo de `/build/`                             | `content-encoding: br`, `cf-cache-status` y `immutable` | FR-005                      |           |           |       |
| 6   | **PC**: `curl -sI https://<DOMINIO>/ \| grep -i cf-cache-status`                                  | No es `HIT`                                             | FR-005                      |           |           |       |
| 7   | **PC**: `curl -m 5 http://<IP_DEL_VPS>` y `https://` con `-k`                                     | Sin respuesta                                           | FR-008, SC-003              |           |           |       |
| 8   | **PC**: `ssh -o PubkeyAuthentication=no <ADMIN>@<IP_DEL_VPS>` y `ssh root@<IP_DEL_VPS>`           | Rechazados                                              | FR-009, SC-003              |           |           |       |
| 9   | **PC**: varios intentos fallidos desde otra red; **Servidor**: `sudo fail2ban-client status sshd` | IP bloqueada                                            | FR-011                      |           |           |       |
| 10  | **PC**: revisar con un escáner de puertos 3306, 6379 y 13714                                      | Cerrados                                                | FR-010                      |           |           |       |
| 11  | **Servidor**: `timedatectl`                                                                       | UTC y reloj sincronizado                                | FR-012                      |           |           |       |
| 12  | **Servidor**: `systemctl show mysql -p MemoryMax`                                                 | 4 GB                                                    | FR-013                      |           |           |       |
| 13  | Fusionar un cambio visible con una sonda de una petición por segundo a la landing                 | 0 fallos; publicado en menos de 20 min                  | FR-015, 016, SC-004, SC-005 |           |           |       |
| 14  | Fusionar una rama con el CI en rojo                                                               | No se despliega                                         | FR-015                      |           |           |       |
| 15  | Probar una versión con salud defectuosa en un despliegue controlado                               | Vuelve a la anterior en menos de 2 min                  | FR-020, SC-006              |           |           |       |
| 16  | Seguir el despliegue manual y la vuelta atrás de `docs/operacion.md`                              | Funcionan                                               | FR-024                      |           |           |       |
| 17  | **Servidor**: matar con `kill -9` un procesador, el SSR y Redis; reiniciar el servidor            | Todo vuelve en menos de 1 min                           | FR-026, SC-007              |           |           |       |
| 18  | Búsqueda de secretos en todo el historial                                                         | 0 hallazgos                                             | FR-028, SC-008              |           |           |       |
| 19  | Revisar 7 días de archivos en R2; descargar uno e intentar leerlo sin la llave                    | Uno por día, ilegible                                   | FR-030, SC-009              |           |           |       |
| 20  | Forzar un fallo del respaldo (`MUNICAS_RESPALDO_SIMULAR_FALLO=1`, fase 14)                        | Llega el correo de aviso                                | FR-033                      |           |           |       |
| 21  | Restaurar en `municas_restauracion` y comparar conteos                                            | Coinciden; duración registrada                          | FR-034, SC-009              |           |           |       |
| 22  | Enviar una invitación a Gmail y Outlook; ver «Mostrar original»                                   | Bandeja de entrada; SPF, DKIM y DMARC aprobados         | FR-036, SC-010              |           |           |       |
| 23  | Escribir desde fuera a `contacto@<DOMINIO>`                                                       | Llega al buzón                                          | FR-037                      |           |           |       |
| 24  | Con registro cerrado, abrir `/register`, y `/login`                                               | Aviso visible; sin «Crear cuenta»                       | FR-038a                     |           |           |       |
| 25  | `sudo -u deploy bash deploy/medir-landing.sh` con y sin caché                                     | Mediana y p95 registrados                               | FR-044, SC-011              |           |           |       |
| 26  | Lighthouse móvil, Slow 3G, 390 px, mediana de 3 corridas                                          | Resultado registrado, cumpla o no                       | FR-045, SC-012              |           |           |       |
| 27  | **PC**: `curl -sI` a `https://<DOMINIO>/`, `/login`, `/no-existe` y un archivo de `/build/`       | Las 5 cabeceras de `contracts/rutas-http.md` en las 4   | FR-005a, SC-014             |           |           |       |
