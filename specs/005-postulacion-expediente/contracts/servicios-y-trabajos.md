# Contrato de servicios, acciones, comandos y trabajos

Puertos internos y procesos en segundo plano de la feature 005. Las integraciones (almacenamiento, firma) quedan detrás de una interfaz (Principio V). Toda hora de negocio sale de `RelojDeBaseDeDatos` (R-84).

## Acciones — `app/Actions/Postulaciones`

| Acción                      | Firma (resumen)                                                                                                                  | Notas                                                                                                                                                                                                                                                                   |
| --------------------------- | -------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `IniciarPostulacion`        | `ejecutar(Convocatoria, Puesto, Postulante): Postulacion`                                                                        | Guarda de plazo con `exists()` + `expresionAhora()`; `createOrFirst` (R-83)                                                                                                                                                                                             |
| `GuardarBorrador`           | `respuesta(...)`, `bonificaciones(...)`, `declaraciones(...)`, `puesto(...)`: `Postulacion`                                      | `UPDATE` condicional con `revision` esperada y `whereHas` de plazo; sube `revision` (R-84, R-85)                                                                                                                                                                        |
| `IniciarSubidaDeSustento`   | `ejecutar(Postulacion, DestinoDeSustento, string $nombre, int $tamano, string $sha256): array{sustento, url, headers, vence_en}` | Límites por archivo, expediente y cantidad (R-87)                                                                                                                                                                                                                       |
| `ConfirmarSubidaDeSustento` | `ejecutar(Sustento): Sustento`                                                                                                   | `pendiente → subido`; despacha `VerificarSustento`                                                                                                                                                                                                                      |
| `QuitarSustento`            | `ejecutar(Sustento): void`                                                                                                       | Marca `desvinculado_en`; sube `revision`                                                                                                                                                                                                                                |
| `ConfirmarPostulacion`      | `ejecutar(Postulacion, int $revision, list<AceptacionDeclarada>, string $ip): ResultadoDelEnvio`                                 | `READ COMMITTED`; `INSERT ... SELECT` con la hora de la BD; idempotente; sello; aceptaciones; `version_sustento`; auditoría; despacha `GenerarConstancia` (R-84, R-86, R-89). **Única acción de la feature con SQL crudo** (lista cerrada de la prueba de arquitectura) |
| `RetirarPostulacion`        | `ejecutar(Postulacion): Postulacion`                                                                                             | `UPDATE` condicional con plazo                                                                                                                                                                                                                                          |

`ResultadoDelEnvio` es un objeto de valor con `aceptado|repetido|fuera_de_plazo|municipalidad_inactiva|convocatoria_no_disponible|revision_cambiada|otra_version`, la versión (si la hay) y el mensaje para el postulante.

## Servicios — `app/Services`

| Servicio                     | Métodos                                                                                                                                                                                                                          | Notas                                                                                                                                           |
| ---------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| `AlmacenDeDocumentos` (004)  | `claveNueva(Convocatoria)`, `urlDeSubida(...)`, **`urlDeDescarga(string $clave, string $nombre)`** (generalizado), **`guardar(string $clave, string $contenido)`** (nuevo, solo para la constancia), `tamano`, `abrir`, `borrar` | El único que conoce el disco `archivos`. `urlDeDescarga(DocumentoConvocatoria)` se adapta a la firma nueva sin cambiar su comportamiento (T370) |
| `InspectorDePdf`             | `inspeccionar(string $clave): ?InspeccionDePdf` (`tamano`, `sha256`, `cabecera_valida`, `fin_valido`, `cifrado`, `paginas?`)                                                                                                     | Extraído de `VerificarDocumento`; lectura por partes de 1 MB (R-87)                                                                             |
| `HuellaDeExpediente`         | `contenido(Postulacion, Postulante, list<Sustento>, list<AceptacionDeclarada>): array`, `canonica(array): string`, `calcular(array): string`                                                                                     | Serialización canónica y SHA-256 (R-86); pura y con prueba unitaria                                                                             |
| `PostulacionesDelPostulante` | `listar(Postulante): list<ResumenDePostulacion>`; implementa `PostulacionesAbiertasDelPostulante::existe()` y `PostulacionesDelPeriodo::contar()`                                                                                | ADR-10: único llamador nuevo de `sinAislamiento()` (R-91)                                                                                       |
| `UsoDeAlmacenamiento`        | `bytes(Municipalidad): int`, `porMunicipalidad(): array<int, int>`, `aviso(Municipalidad): null                                                                                                                                  | 80                                                                                                                                              | 100` | Suma al leer (R-92); lo usan `MetricasDeUso`, «Mi plan» y el panel de RRHH |
| `ExportadorDePostulaciones`  | `flujo(Convocatoria, ?Puesto): StreamedResponse`                                                                                                                                                                                 | CSV UTF-8 con BOM, `lazyById()`, celdas con fórmula neutralizadas (R-90)                                                                        |
| `TextosLegalesVigentes`      | `vigentes(Municipalidad): list<TextoLegalRellenado>`                                                                                                                                                                             | Vigencia con la hora de la BD; rellena `{municipalidad}` y calcula su SHA-256 (R-89)                                                            |

## Firma documental — `app/Contracts` y `app/Services`

| Pieza                                  | Contrato                                                                                          | Notas                                                                                                                                                               |
| -------------------------------------- | ------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `App\Contracts\FirmadorDocumental`     | `sellar(DatosDeConstancia): SelloDocumental`; `verificar(DatosDeConstancia, string $sello): bool` | Regla 9                                                                                                                                                             |
| `App\Services\SelloIntegridadFirmador` | Adaptador por defecto: `sello = SHA-256(código                                                    | número                                                                                                                                                              | enviada_en UTC µs | huella)` | Registrado en `AppServiceProvider`; Firma Perú no se integra |
| `App\Services\GeneradorDeConstancia`   | `pdf(VersionPostulacion): string` (bytes del PDF)                                                 | Vista `resources/views/pdf/constancia.blade.php` de una sola página sin numeración, dompdf, QR SVG con `bacon/bacon-qr-code` (R-88); inmutable por versión (FR-026) |

## Trabajos en cola — `app/Jobs`

Todos con `ConTenant` (`tenantId` explícito), `ShouldQueue` y `ShouldDispatchAfterCommit` (Regla 5); solo IDs en la carga (R-93).

| Job                        | Cola                  | Intentos        | Qué hace                                                                                                                                                                                                                                                                                   |
| -------------------------- | --------------------- | --------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `VerificarSustento`        | `verificacion`        | 3 (10 s, 60 s)  | Con `InspectorDePdf`: tamaño ≤ `sustento_max_bytes`, `%PDF-`, `%%EOF`, sin `/Encrypt`, SHA-256 igual al declarado. `subido → verificado` (tamaño, huella, páginas) o `rechazado` con motivo y borra el objeto. Un sustento que ya no está `subido` no se toca. Audita sin datos personales |
| `GenerarConstancia`        | `constancias`         | 3 (30 s, 120 s) | Si la versión no tiene `constancia_clave`: genera el PDF, lo guarda con `AlmacenDeDocumentos::guardar()` y llena `constancia_clave` y `constancia_generada_en` con `whereNull` (idempotente)                                                                                               |
| `VerificarDocumento` (004) | pasa a `verificacion` | sin cambios     | Usa `InspectorDePdf`; mismo comportamiento                                                                                                                                                                                                                                                 |

## Comandos — `app/Console/Commands` y `routes/console.php`

| Comando                     | Programación                                | Qué hace                                                                                                                                                                                                                                                                                                          |
| --------------------------- | ------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `municas:limpiar-sustentos` | Diario, 03:45 de Lima, `withoutOverlapping` | Borra objetos y marca `borrado_en` según R-87 (pendientes > 24 h, desvinculados sin versión, borradores no enviados tras el cierre, versiones reemplazadas `sustentos_reemplazados_dias` después del cierre). Contexto global (lista de `Console/Commands/*`) con `tenant_id` explícito en cada fila; idempotente |

## Configuración — `config/municas.php`

| Clave                         | Valor por defecto | Uso           |
| ----------------------------- | ----------------- | ------------- |
| `sustento_max_bytes`          | 10 485 760        | FR-016, R-87  |
| `expediente_max_bytes`        | 52 428 800        | FR-016, R-87  |
| `expediente_max_archivos`     | 40                | FR-016, R-87  |
| `sustentos_reemplazados_dias` | 7                 | R-87          |
| `aviso_cierre_minutos`        | 15                | FR-005        |
| `aviso_almacenamiento`        | `[80, 100]`       | FR-017a, R-92 |

`slugs_reservados` no cambia: las rutas nuevas son de segundo nivel bajo `/{municipalidad}` o bajo `/postulante`.

## Dependencias

- **Nueva (aprobada el 2026-11-30)**: `barryvdh/laravel-dompdf` (^3, admite `illuminate/support ^13`) con `dompdf/dompdf ^3`.
- **Declarada, ya instalada**: `bacon/bacon-qr-code` (v3.1, hoy dependencia de Fortify) pasa a `require` con la misma restricción.
- **Frontend**: ninguna. La huella del archivo usa Web Crypto del navegador.
