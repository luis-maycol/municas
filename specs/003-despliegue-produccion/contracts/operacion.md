# Contrato de operación

Los valores secretos nunca aparecen aquí ni en el repositorio: solo sus nombres (FR-028, FR-029). `<DOMINIO>` es el dominio configurado: un subdominio de un dominio existente del usuario o un dominio raíz propio con su registro `www` (research R-60).

## Variables del `.env` de producción

El archivo vive solo en `/var/www/municas/shared/.env` (modo 640, `deploy:www-data`).

| Variable                          | Valor                                | Secreto |
| --------------------------------- | ------------------------------------ | ------- |
| `APP_NAME`                        | `MuniCAS`                            | No      |
| `APP_ENV`                         | `production`                         | No      |
| `APP_DEBUG`                       | `false`                              | No      |
| `APP_URL`                         | `https://<DOMINIO>`                  | No      |
| `APP_KEY`                         | Clave generada una sola vez          | **Sí**  |
| `APP_LOCALE`                      | `es`                                 | No      |
| `LOG_STACK`, `LOG_DAILY_DAYS`     | `daily`, `14`                        | No      |
| `LOG_LEVEL`                       | `warning`                            | No      |
| `DB_CONNECTION`                   | `mysql`                              | No      |
| `DB_HOST`                         | `127.0.0.1`                          | No      |
| `DB_READ_HOST`                    | Sin definir hasta que exista réplica | No      |
| `DB_PORT`, `DB_DATABASE`          | `3306`, `municas`                    | No      |
| `DB_USERNAME`                     | `municas_app`                        | No      |
| `DB_PASSWORD`                     | Contraseña de `municas_app`          | **Sí**  |
| `SESSION_DRIVER`                  | `redis` (ver research R-45)          | No      |
| `SESSION_SECURE_COOKIE`           | `true`                               | No      |
| `CACHE_STORE`, `QUEUE_CONNECTION` | `redis`                              | No      |
| `REDIS_CLIENT`, `REDIS_HOST`      | `phpredis`, `127.0.0.1`              | No      |
| `REDIS_PASSWORD`                  | Contraseña de Redis                  | **Sí**  |
| `MAIL_MAILER`                     | `smtp`                               | No      |
| `MAIL_HOST`, `MAIL_PORT`          | `smtp.resend.com`, `587`             | No      |
| `MAIL_USERNAME`                   | `resend`                             | No      |
| `MAIL_PASSWORD`                   | Clave de la API de Resend            | **Sí**  |
| `MAIL_FROM_ADDRESS`               | `notificaciones@<DOMINIO>`           | No      |
| `MAIL_FROM_NAME`                  | `MuniCAS`                            | No      |
| `INERTIA_SSR_ENABLED`             | `true`                               | No      |
| `MUNICAS_CORREO_CONTACTO`         | `contacto@<DOMINIO>`                 | No      |
| `MUNICAS_PRECIOS_REFERENCIALES`   | `true`                               | No      |
| `MUNICAS_REGISTRO_POSTULANTES`    | `cerrado`                            | No      |
| `MUNICAS_CACHE_PLANES`            | `true`                               | No      |

## Secretos de GitHub Actions

| Secreto                                         | Contenido                                   | Cuándo                      |
| ----------------------------------------------- | ------------------------------------------- | --------------------------- |
| `DEPLOY_HOST`                                   | IP del VPS                                  | Antes del primer despliegue |
| `DEPLOY_USER`                                   | `deploy`                                    | Antes del primer despliegue |
| `DEPLOY_SSH_KEY`                                | Llave **privada** de despliegue             | Antes del primer despliegue |
| `DEPLOY_KNOWN_HOSTS`                            | Línea `known_hosts` verificada del servidor | Antes del primer despliegue |
| `CLOUDFLARE_API_TOKEN`, `CLOUDFLARE_ACCOUNT_ID` | Para Workers                                | Con la spec del chatbot     |

## Scripts

| Script                                         | Quién lo ejecuta           | Entrada                                      | Salida                                                               |
| ---------------------------------------------- | -------------------------- | -------------------------------------------- | -------------------------------------------------------------------- |
| `deploy/desplegar.sh`                          | `deploy` (CI o a mano)     | Nombre de la versión                         | 0 publicada; distinto de 0 fallida, con vuelta atrás si ya se activó |
| `deploy/revertir.sh`                           | `deploy`                   | Versión (opcional; por defecto, la anterior) | 0 si la salud pasa                                                   |
| `deploy/medir-landing.sh`                      | Operador                   | Etiqueta del caso                            | Mediana y percentil 95 en segundos                                   |
| `deploy/servidor/aplicar-rangos-cloudflare.sh` | Administrador (`sudo`)     | Lista del repositorio                        | Reglas de `ufw` sincronizadas                                        |
| `deploy/servidor/respaldar.sh`                 | Usuario `respaldos` (cron) | Ninguna                                      | 0 subido; distinto de 0 y correo al operador                         |

## Tareas periódicas

| Tarea                      | Mecanismo              | Frecuencia                        |
| -------------------------- | ---------------------- | --------------------------------- |
| `schedule:run`             | `/etc/cron.d/municas`  | Cada minuto                       |
| `municas:anonimizar-demos` | Programador de Laravel | Diaria, 03:00 de Lima (ya existe) |
| `respaldar.sh`             | `/etc/cron.d/municas`  | Diaria, 03:30 de Lima (08:30 UTC) |

## Registros DNS en Cloudflare

Los nombres se escriben completos. Con un **subdominio**, los registros van en la zona del dominio existente; con un **dominio raíz**, en su propia zona, que es solo de MuniCAS. En Resend, «Enable receiving» queda apagado: no se crea ningún MX de Resend, para no chocar con el de Email Routing.

| Tipo  | Nombre                          | Contenido                                                      | Proxy     |
| ----- | ------------------------------- | -------------------------------------------------------------- | --------- |
| A     | `<DOMINIO>`                     | IP del VPS                                                     | Activado  |
| CNAME | `www.<DOMINIO>`                 | `<DOMINIO>` (solo si el dominio configurado es raíz)           | Activado  |
| CNAME | `send.<DOMINIO>`                | El que indique Resend                                          | Sin proxy |
| CNAME | `rsend.<DOMINIO>`               | El que indique Resend                                          | Sin proxy |
| TXT   | `resend._domainkey.<DOMINIO>`   | El que indique Resend (DKIM)                                   | Sin proxy |
| MX    | `<DOMINIO>`                     | Los de Email Routing (automático)                              | Sin proxy |
| TXT   | `<DOMINIO>`                     | SPF de Email Routing (automático)                              | Sin proxy |
| TXT   | `cf2024-1._domainkey.<DOMINIO>` | DKIM de Email Routing (automático)                             | Sin proxy |
| TXT   | `_dmarc.<DOMINIO>`              | `v=DMARC1; p=none; rua=mailto:contacto@<DOMINIO>` (**a mano**) | Sin proxy |

## Procedimientos de `docs/operacion.md`

Despliegue manual de emergencia (FR-024) · vuelta atrás (FR-024) · regla de migraciones compatibles (FR-021) · actualización de rangos de Cloudflare (FR-008) · separar la base de datos (FR-014) · restauración de respaldos (FR-034) · abrir y volver a cerrar el registro (FR-038b) · revisión de trabajos fallidos (FR-027) · reinicios por actualizaciones de seguridad · migrar a un dominio propio sin cambiar código (FR-006a).
