# Quickstart: validar convocatorias CAS y portal público

## Requisitos previos

- Todo lo de la [quickstart de la 002](../002-planes-precios-landing/quickstart.md) (MySQL `municas` y `municas_test`, `MAIL_MAILER=log`, drivers `database` en local).
- `composer install`, que incluye `league/flysystem-aws-s3-v3`, la única dependencia nueva (aprobada).
- `.env` local:

```dotenv
ARCHIVOS_DRIVER=local             # disco `archivos` en storage/app/archivos (R-67)
MUNICAS_CACHE_CONVOCATORIAS=true  # interruptor de la caché del portal (R-69)
QUEUE_CONNECTION=database         # VerificarDocumento corre en la cola
```

## Preparación

```bash
php artisan migrate                          # tablas nuevas, municipalidades.provincia_codigo y
                                             # 25 departamentos y 196 provincias del CSV (R-62)
php artisan schedule:list                    # municas:avanzar-convocatorias cada minuto
                                             # y municas:limpiar-documentos-pendientes a las 03:30 de Lima
composer run dev                             # servidor, cola, Vite y SSR
php artisan schedule:work                    # en otra terminal, para ver las transiciones
```

Se usa la municipalidad de prueba de la 001 con un RRHH y dos evaluadores (para el comité hacen falta tres usuarios activos).

## Escenarios de validación manual

| #   | Escenario                                                                                                                                                          | Resultado esperado                                                                                                                                 | Requisito              |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------- |
| 1   | Como RRHH, crear el borrador «CAS N.° 004-2026-MDS/CS» con dos puestos y ocho requisitos                                                                           | Queda en «Borrador»; el portal no lo muestra; la auditoría registra la creación                                                                    | US1, FR-001 a 003      |
| 2   | Subir las bases (PDF de 2 MB) y un formato; luego intentar subir un `.docx` renombrado a `.pdf`                                                                    | Barra de progreso; el PDF pasa a «Verificado» con tamaño y huella; el falso queda «Rechazado» con motivo                                           | FR-015, R-67           |
| 3   | Completar cronograma, evaluación (60/40) y comité; poner la difusión en Talento Perú de solo 7 días hábiles y publicar                                             | Rechazo: «Faltan 3 días hábiles de difusión»; con 10, se publica                                                                                   | FR-009, 019, R-81      |
| 4   | Abrir `/convocatorias` sin sesión a 390 px; filtrar por provincia y por «Publicada»; abrir el detalle y descargar las bases                                        | Tarjeta con código, municipalidad y cargos; detalle completo en hora de Lima; la descarga redirige a una URL temporal y baja el PDF                | US3, FR-029 a 031, 016 |
| 5   | En el detalle, adelantar una hora el reloj del sistema operativo y recargar                                                                                        | La cuenta regresiva no cambia (hora del servidor)                                                                                                  | FR-032, SC-006         |
| 6   | Con la convocatoria publicada, editar la remuneración de un puesto sin fe de erratas; luego con fe de erratas                                                      | El primero se rechaza; el segundo guarda y la fe de erratas aparece en el detalle público                                                          | FR-006, R-73           |
| 7   | Fijar el inicio de postulación 2 minutos después de la hora de la BD (`SELECT CURRENT_TIMESTAMP(6)`), el cierre 2 minutos más tarde, y esperar con `schedule:work` | El portal muestra «En postulación» al cumplirse la hora (aunque el comando no haya corrido) y luego «Cerrada»; la cuenta llega a cero sin recargar | FR-018, 018a, SC-005   |
| 8   | En postulación, intentar adelantar el cierre; registrar una prórroga sin documento; registrar una con motivo y PDF                                                 | Los dos primeros se rechazan; la prórroga cambia el cierre y publica el comunicado con ambos cierres                                               | FR-022, 023, SC-007    |
| 9   | Publicar un comunicado y buscar cómo editarlo o borrarlo                                                                                                           | Aparece en el detalle; no hay opción de editar ni borrar                                                                                           | FR-025                 |
| 10  | Cancelar una convocatoria publicada con motivo y PDF                                                                                                               | Estado «Cancelada», comunicado de cancelación, deja de contar en «Mi plan»                                                                         | FR-027, 020            |
| 11  | Con el plan en 1 convocatoria activa y una publicada, intentar publicar otra                                                                                       | Rechazo con el límite, sin nombrar el plan                                                                                                         | FR-020                 |
| 12  | Crear una convocatoria a partir de una finalizada o cancelada                                                                                                      | Borrador con puestos y requisitos copiados; sin fechas, comité, documentos ni comunicados                                                          | US6, FR-028            |
| 13  | Abrir `/{slug}` de la municipalidad; luego, como Súper Admin, suspenderla y volver a abrir                                                                         | Página con logo y convocatorias; tras suspender, aviso de suspensión y RRHH en solo lectura                                                        | US7, FR-033, FR-004a   |
| 14  | Como RRHH de otra municipalidad, abrir la URL del panel de una convocatoria ajena y luego su detalle público                                                       | Panel: 404; portal: la ve como cualquier ciudadano (si no es borrador)                                                                             | FR-005, 038, R-70      |
| 15  | Recorrer el portal y el detalle con teclado y NVDA (o Narrador); Lighthouse móvil a 390, 768 y 1024 px, 3 corridas, como la fila 26 de la 003                      | Foco visible y en orden; la cuenta regresiva no se anuncia cada segundo; 0 errores A/AA; contenido útil y peso registrados                         | FR-035, SC-009, SC-010 |
| 16  | Ver el código fuente de `/convocatorias` y del detalle (Ctrl+U)                                                                                                    | El contenido viene renderizado del servidor (`data-server-rendered`)                                                                               | FR-035                 |
| 17  | Con `MUNICAS_CACHE_CONVOCATORIAS=true`, publicar un comunicado y recargar el detalle de inmediato                                                                  | El comunicado aparece en la siguiente carga                                                                                                        | FR-034, SC-004         |

## Matriz requisito → prueba automática

Pest sobre MySQL (`municas_test`); las pruebas de plazo crean fechas relativas a `SELECT CURRENT_TIMESTAMP(6)`, nunca con `travelTo()`. Ninguna prueba usa Redis, SSR ni R2 (restricción de la 003): la caché usa el almacén `array` y el disco, `Storage::fake('archivos')`.

| Requisito               | Pruebas                                                                                                                                                                                                                                          |
| ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| FR-001 a 004            | `Convocatorias/BorradorTest` (código único por municipalidad, puestos, requisitos, validaciones, eliminar solo borradores)                                                                                                                       |
| FR-005, 038             | `Convocatorias/AccesoTest` (403 a evaluador y postulante; 404 cruzado en cada ruta); dataset `modelos_con_tenant` con los 8 modelos nuevos con tenant                                                                                            |
| FR-006, 006a            | `Convocatorias/EdicionTrasPublicarTest` (fe de erratas obligatoria y publicada; todo fijo desde el inicio por hora de la BD; solo etapas posteriores)                                                                                            |
| FR-007 a 010            | `Convocatorias/CronogramaTest` (orden, `CHECK` de MySQL, inicio futuro, hora de Lima ↔ UTC, fin de plazo 23:59 → 00:00:00 del día siguiente y vuelta a 23:59 al editar); `Unit/DiasHabilesTest`                                                  |
| FR-011, 012             | `Convocatorias/EvaluacionTest`                                                                                                                                                                                                                   |
| FR-013, 014             | `Convocatorias/ComiteTest` (tres cargos distintos, usuario activo de la misma municipalidad, `UNIQUE` de vigentes, reemplazo auditado)                                                                                                           |
| FR-015, 016             | `Convocatorias/DocumentosTest` (URL prefirmada, `VerificarDocumento`: tamaño, `%PDF-`, huella, rechazo y borrado, job repetido); `Portal/DescargaTest` (302, `no-store`, 404 en borrador, ajeno o no verificado)                                 |
| FR-017, 018, 018a, 021  | `Convocatorias/TransicionesTest` (comando dos veces, puesta al día, transiciones no definidas, auditoría); `Unit/EstadoEfectivoTest`                                                                                                             |
| FR-019, 020             | `Convocatorias/PublicarTest` (lista de faltantes, municipalidad suspendida, límite con dos publicaciones simultáneas); `MetricasDeUso` y «Mi plan» con la misma cifra                                                                            |
| FR-022 a 024            | `Convocatorias/ProrrogaTest` (no adelantar, motivo y documento, comunicado, auditoría, reapertura solo tras suspensión); prueba que recorre todas las acciones                                                                                   |
| FR-025 a 027            | `Convocatorias/ComunicadosTest` (inmutables, tipos del sistema), `Convocatorias/CancelarTest`                                                                                                                                                    |
| FR-028                  | `Convocatorias/CopiarTest`                                                                                                                                                                                                                       |
| FR-029 a 033, 037       | `Portal/CatalogoTest` (solo no borradores, orden, filtros combinados, paginación, estado efectivo, aviso de suspendida o de baja, texto plano), `Portal/MunicipalidadTest`, `Portal/DetalleTest`                                                 |
| FR-034                  | `Portal/CacheTest` (acierto, falla de lectura y escritura, interruptor, invalidación después del commit por cada acción de la lista del contrato)                                                                                                |
| FR-036, 040             | `Landing/EnlaceConvocatoriasTest`; `Municipalidades/IdentificadorCortoTest` ampliado                                                                                                                                                             |
| R-62                    | `Migraciones/CatalogoUbigeoTest` (25 y 196, códigos, volver a correr el `upsert` no duplica); `Unit/Rules/UbigeoTest` ampliado                                                                                                                   |
| R-78                    | `Migraciones/ProvinciaDeMunicipalidadTest` (columna generada sobre filas existentes)                                                                                                                                                             |
| R-79                    | `Arch/AislamientoTest` (modelos sin tenant en lista cerrada; `sinAislamiento()` con `CatalogoDeConvocatorias`)                                                                                                                                   |
| FR-032, FR-010 (Vitest) | `resources/js/lib/cuenta-regresiva.test.ts` (desfase de 24 h, cero, hitos de anuncio); `resources/js/lib/fecha.test.ts` (`finDePlazo`: «hasta las 23:59:59»); `components/portal/cuenta-regresiva.test.tsx` (temporizadores falsos, sin recarga) |

| SC-003 (k6) | `tests/carga/portal.js` (umbral `p(95)<1000` y 0 % de errores); se ejecuta en la sesión de pruebas de carga (P5) |

Antes de cerrar cada tarea: `composer check` y `npm run check`.

## Tareas manuales de infraestructura (producción)

Las hace el usuario; ninguna clave va al chat ni al repositorio.

**Panel de Cloudflare**, R2:

1. Crea el bucket privado `municas-archivos` (separado de `municas-respaldos`). No actives el acceso público ni un dominio público (`r2.dev` ni dominio propio).
2. En el bucket, **Settings → CORS Policy**, agrega:

    ```json
    [
        {
            "AllowedOrigins": ["https://<DOMINIO>"],
            "AllowedMethods": ["PUT"],
            "AllowedHeaders": ["content-type"],
            "MaxAgeSeconds": 3600
        }
    ]
    ```

3. Crea un token de API de R2 «Object Read & Write» **limitado al bucket `municas-archivos`**. Anota el Access Key ID, el Secret Access Key y el endpoint S3 de la cuenta (`https://<ID_DE_CUENTA>.r2.cloudflarestorage.com`).

**Servidor** (como en la fase 6 de la 003, sin mostrar valores en la terminal):

```bash
sudo -u deploy tee -a /var/www/municas/shared/.env > /dev/null <<'EOF'
ARCHIVOS_DRIVER=s3
R2_ARCHIVOS_BUCKET=municas-archivos
R2_ARCHIVOS_ENDPOINT=https://<ID_DE_CUENTA>.r2.cloudflarestorage.com
R2_ARCHIVOS_REGION=auto
MUNICAS_CACHE_CONVOCATORIAS=true
EOF
read -rs CLAVE; echo "R2_ARCHIVOS_ACCESS_KEY_ID=$CLAVE" | sudo -u deploy tee -a /var/www/municas/shared/.env > /dev/null
read -rs CLAVE; echo "R2_ARCHIVOS_SECRET_ACCESS_KEY=$CLAVE" | sudo -u deploy tee -a /var/www/municas/shared/.env > /dev/null
unset CLAVE
sudo -u deploy cut -d= -f1 /var/www/municas/shared/.env | sort | uniq -d   # no debe imprimir nada
```

**Después del primer despliegue de la 004** no hay que cargar nada a mano: `desplegar.sh` corre las migraciones, incluida la del catálogo del INEI (R-62, R-78). Solo se comprueba:

```bash
cd /var/www/municas/current
sudo -u deploy php artisan schedule:list | grep convocatorias     # avanzar cada minuto, limpiar a las 03:30
sudo -u deploy php artisan tinker --execute 'echo App\Models\Provincia::count();'   # 196
```

**Comprobaciones en producción**:

| #   | Comprobación                                                                                                                                                                                                                                                    | Resultado esperado                                                                            |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| P1  | Subir unas bases desde el panel y revisar el bucket en el panel de R2                                                                                                                                                                                           | El objeto está en `tenants/<id>/convocatorias/<id>/<uuid>.pdf`                                |
| P2  | `curl -sI` a la URL pública del objeto en R2 sin firma                                                                                                                                                                                                          | Denegado (el bucket es privado)                                                               |
| P3  | `curl -sI https://<DOMINIO>/<slug>/convocatorias/<id>/documentos/<id>`                                                                                                                                                                                          | `302` con `cache-control: no-store`; la URL de destino vence a los 5 min                      |
| P4  | `curl -sI https://<DOMINIO>/convocatorias` dos veces                                                                                                                                                                                                            | `cf-cache-status` distinto de `HIT` (página dinámica); las 5 cabeceras de seguridad de la 003 |
| P5  | Ejecutar `k6 run tests/carga/portal.js` (k6 aprobado el 2026-11-14) contra `https://<DOMINIO>`: 1 000 visitantes en el último minuto antes de un cierre, sobre el catálogo y un detalle. **Se ejecuta en la sesión de pruebas de carga**, no en esta validación | p95 < 1 s y 0 % de errores (SC-003). Si el índice pasa de 5 000 entradas, revisar R-69        |
