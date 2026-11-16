# Operación de MuniCAS en producción

Procedimientos del servidor de producción (spec 003, [contrato de operación](../specs/003-despliegue-produccion/contracts/operacion.md)). La primera puesta en marcha está en el [quickstart de la 003](../specs/003-despliegue-produccion/quickstart.md).

- `<DOMINIO>` es el dominio configurado en `APP_URL` (research R-60).
- Las contraseñas, llaves y tokens nunca se escriben aquí: solo se nombran (FR-028, FR-029).
- **Servidor** indica un comando por SSH; **PC**, uno en Git Bash de tu computadora.

## Despliegue manual de emergencia

## Vuelta atrás

## Migraciones compatibles con la versión anterior

## Actualización de los rangos de Cloudflare

Cloudflare publica sus rangos en https://www.cloudflare.com/ips-v4 e https://www.cloudflare.com/ips-v6. La lista del repositorio, `deploy/servidor/rangos-cloudflare.txt`, alimenta a la vez el firewall (`ufw`) y los proxies de confianza de Laravel (FR-007, FR-008). Si Cloudflare agrega un rango y no se actualiza, el tráfico que llegue por ese rango no entra al servidor.

1. **PC**, una vez al mes o ante un aviso de Cloudflare, compara la lista con la publicada:

    ```bash
    diff <({ curl -s https://www.cloudflare.com/ips-v4; echo; curl -s https://www.cloudflare.com/ips-v6; echo; } | sed '/^$/d') deploy/servidor/rangos-cloudflare.txt
    ```

2. Si hay diferencias, reemplaza el archivo (un rango por línea, sin comentarios) en una rama, abre un pull request y fusiónalo. El despliegue regenera la configuración en caché de Laravel con la lista nueva.
3. **Servidor**, como administrador, cuando el despliegue termine:

    ```bash
    sudo bash /var/www/municas/current/deploy/servidor/aplicar-rangos-cloudflare.sh
    sudo ufw status numbered | grep -c cloudflare     # una regla por rango y por familia
    ```

4. Comprueba que `https://<DOMINIO>/up` responde 200.

## Separar la base de datos

`config/database.php` ya separa la conexión de escritura (`DB_HOST`) y la de lectura (`DB_READ_HOST`, con `sticky`), así que separar MySQL a otra máquina no cambia código (FR-014, research R-56).

1. **Servidor nuevo**: MySQL 8.4 con `mysql-municas.cnf`, pero `bind-address` en su IP de la red privada de Contabo, TLS activo y `ufw` que permita `3306/tcp` solo desde la IP privada del servidor de aplicación.
2. Crea `municas_app` y `respaldo` para la IP privada del servidor de aplicación (no `%`) con `REQUIRE SSL`, con los mismos permisos de la fase 6 del quickstart.
3. **Servidor de aplicación**, en una ventana sin convocatorias por cerrar: `php artisan down` desde `current`, como `deploy`; vuelca la base con el procedimiento de respaldo y cárgala en el servidor nuevo; compara conteos como en la restauración.
4. Edita `/var/www/municas/shared/.env`: `DB_HOST` con la IP privada, `MYSQL_ATTR_SSL_CA` con la ruta del certificado de la CA y, cuando exista réplica, `DB_READ_HOST`. Actualiza `host=` en `/etc/municas/respaldo.cnf`.
5. Como `deploy`, desde `current`: `php artisan config:cache`, `php artisan queue:restart`, `php artisan inertia:stop-ssr` y `php artisan up`.
6. Comprueba `/up`, un inicio de sesión y un respaldo manual. Deja el MySQL local detenido (no borrado) hasta validar una semana.

## Restauración de un respaldo

## Abrir y volver a cerrar el registro de postulantes

Producción no admite datos personales reales de postulantes hasta el acuerdo de tratamiento de datos: el registro está cerrado (FR-038). Para una demostración se abre de forma temporal y se vuelve a cerrar al terminar (FR-038b).

**Abrir**, como `deploy`:

```bash
cd /var/www/municas/current
sed -i 's/^MUNICAS_REGISTRO_POSTULANTES=.*/MUNICAS_REGISTRO_POSTULANTES=abierto/' /var/www/municas/shared/.env
php artisan config:cache
```

Comprueba que `/register` muestra el formulario con el aviso «usa solo datos ficticios» y que el inicio de sesión ofrece «Crear cuenta».

**Cerrar**, al terminar la demostración: igual, con `cerrado`, y `php artisan config:cache`. Comprueba que `/register` muestra «El registro de postulantes abrirá pronto». Las cuentas creadas en la demostración siguen existiendo y pueden iniciar sesión; si deben eliminarse, se hace desde su propia cuenta o con el procedimiento de eliminación de la 001.

Sin la variable, o con un valor no reconocido, el registro queda cerrado en producción. Cuando exista el acuerdo, el valor definitivo es `abierto`.

## Revisión de trabajos fallidos

## Reinicios por actualizaciones de seguridad

`unattended-upgrades` instala solo las actualizaciones de seguridad de Ubuntu y nunca reinicia solo (research R-43). MySQL viene del repositorio de Oracle, que queda fuera, así que no se actualiza ni se reinicia sin aviso.

1. **Servidor**, cada semana: `cat /var/run/reboot-required.pkgs 2>/dev/null` lista los paquetes que piden reinicio. `apt list --upgradable 2>/dev/null | grep -i mysql` muestra si hay versión nueva de MySQL.
2. Elige un momento sin cierres de convocatoria (nunca cerca de las 23:59 de Lima) y fuera de las 03:00 a 04:00 de Lima (anonimización y respaldo).
3. Para MySQL, actualiza con `sudo apt install --only-upgrade mysql-server` justo después de un respaldo correcto.
4. Reinicia con `sudo reboot`. Al volver: `sudo supervisorctl status` (todo `RUNNING`), `systemctl is-active mysql redis-server php8.3-fpm nginx` y `curl -sI https://<DOMINIO>/up`.

## Migrar a un dominio propio

El dominio es solo configuración (FR-006a, research R-60). Pasos para cambiar de `<DOMINIO>` a `<NUEVO>`, sin tocar el repositorio:

1. **Cloudflare**: zona y registro A con proxy para `<NUEVO>` (y `www` si es dominio raíz); Configuration, Cache y Compression Rules como en la fase 3 del quickstart; certificado de origen para `<NUEVO>` (y `www.<NUEVO>` si es raíz) en `/etc/ssl/municas/`.
2. **Correo**: `<NUEVO>` en Resend con DKIM, SPF y DMARC; `contacto@<NUEVO>` en Email Routing. Espera la verificación.
3. **Nginx**, como administrador:

    ```bash
    sed "s/__DOMINIO__/<NUEVO>/g" /var/www/municas/current/deploy/servidor/nginx-municas.conf | sudo tee /etc/nginx/sites-available/municas > /dev/null
    ```

    Agrega al final un bloque para el dominio anterior que solo redirija (`server_name <DOMINIO>;` con `listen 443 ssl`, su certificado de origen y `return 301 https://<NUEVO>$request_uri;`) y mantenlo algunos meses. `sudo nginx -t && sudo systemctl reload nginx`.

4. **`.env`**: `APP_URL`, `MAIL_FROM_ADDRESS` y `MUNICAS_CORREO_CONTACTO` con `<NUEVO>`; como `deploy`, desde `current`: `php artisan config:cache`, `php artisan queue:restart` y `php artisan inertia:stop-ssr`. Los scripts de despliegue y de medición leen el dominio de `APP_URL`.
5. **Efectos**: se pierden las sesiones abiertas, y las llaves de acceso registradas dejan de servir porque están ligadas al dominio de `APP_URL`. Esas cuentas entran con contraseña y doble factor y registran otra llave. Avisa al personal antes.
6. Repite las filas 1 a 6, 22, 23 y 27 de la verificación manual con `<NUEVO>`.
