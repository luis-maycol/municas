# Modelo de datos: Despliegue base de MuniCAS en producción

Esta feature **no agrega tablas, columnas ni migraciones**. Los modelos existentes no cambian. Solo define datos operativos fuera de MySQL y un valor en caché.

## Versión desplegada (sistema de archivos)

| Atributo    | Valor                                                                |
| ----------- | -------------------------------------------------------------------- |
| Ubicación   | `/var/www/municas/releases/<AAAAMMDD-HHMMSS-sha7>`                   |
| Identidad   | Fecha UTC y primeros 7 caracteres del commit                         |
| Compartidos | `.env` y `storage/`, enlaces simbólicos a `/var/www/municas/shared/` |
| Activa      | La que apunta el enlace `/var/www/municas/current`; solo una         |
| Retención   | Las 5 últimas; la activa nunca se borra (FR-023)                     |

**Estados**:

```text
preparada → (migraciones y cachés correctas) → activa → (salud correcta) → publicada
preparada → (falla un paso)  → descartada; la anterior sigue activa
activa    → (salud falla)    → revertida; se reactiva la anterior
publicada → (nueva versión)  → anterior; disponible para volver atrás
```

## Respaldo (bucket privado de R2)

| Atributo      | Valor                                                                                                              |
| ------------- | ------------------------------------------------------------------------------------------------------------------ |
| Bucket        | `municas-respaldos` (privado, sin acceso público)                                                                  |
| Nombre diario | `diario/municas-<AAAAMMDD-HHMMSS>.sql.gz.age`                                                                      |
| Copia semanal | `semanal/municas-<AAAAMMDD-HHMMSS>.sql.gz.age` (domingos, hora de Lima)                                            |
| Archivos      | `diario/` y `semanal/municas-archivos-<AAAAMMDD-HHMMSS>.tar.gz.age`: `shared/storage/app` (logos), FR-030a         |
| Cifrado       | `age` con destinatario X25519; llave privada fuera del servidor y de R2                                            |
| Vencimiento   | Reglas de ciclo de vida por prefijo: `diario/` a los 7 días y `semanal/` a los 28 ([research R-51](./research.md)) |

## Catálogo público en caché (Redis)

| Atributo     | Valor                                                                                    |
| ------------ | ---------------------------------------------------------------------------------------- |
| Clave        | `catalogo-planes:<nombre de la carpeta de la versión>`, más el prefijo de `CACHE_PREFIX` |
| Valor        | La lista que devuelve hoy `CatalogoDePlanes::visibles()` (tipo `PlanPublico`)            |
| Vencimiento  | 3 600 segundos                                                                           |
| Invalidación | Después del commit de `GuardarPlan` y `EliminarPlan`, y al terminar `PlanSeeder`         |
| Tenant       | Ninguno: `Plan` es dato de plataforma y el catálogo no lleva datos personales            |

## Configuración nueva de la aplicación

Se resuelve en `config/municas.php`; el detalle está en [contracts/operacion.md](./contracts/operacion.md).

| Clave                          | Tipo           | Origen                                                     |
| ------------------------------ | -------------- | ---------------------------------------------------------- |
| `registro_postulantes_abierto` | bool           | `MUNICAS_REGISTRO_POSTULANTES` y `APP_ENV` (research R-55) |
| `cache_planes`                 | bool           | `MUNICAS_CACHE_PLANES`, `true` por defecto                 |
| `cache_planes_segundos`        | int            | 3 600, fijo en el archivo                                  |
| `rangos_cloudflare`            | `list<string>` | Líneas de `deploy/servidor/rangos-cloudflare.txt`          |
