# Contrato HTTP: rutas que cambian en la 003

No hay rutas nuevas. Los nombres de ruta y las funciones de Wayfinder no cambian.

## Cabeceras de seguridad (todas las respuestas HTTPS, FR-005a)

Las agrega Nginx, no la aplicación (research R-61). Aparecen también en errores, redirecciones y `/build/`.

| Cabecera                    | Valor                             |
| --------------------------- | --------------------------------- |
| `Strict-Transport-Security` | `max-age=31536000`                |
| `X-Content-Type-Options`    | `nosniff`                         |
| `X-Frame-Options`           | `DENY`                            |
| `Content-Security-Policy`   | `frame-ancestors 'none'`          |
| `Referrer-Policy`           | `strict-origin-when-cross-origin` |

## `GET /up` (salud, FR-019)

| Estado del sistema                 | Respuesta                                        |
| ---------------------------------- | ------------------------------------------------ |
| App, base de datos y caché activas | 200                                              |
| Falla la base de datos o la caché  | 500 con el texto genérico, sin detalles internos |

El detalle del error solo va al registro de la aplicación. No pasa por el grupo `web`: no usa sesión ni se guarda en la caché del borde.

## `GET /register` (FR-038a, FR-038b)

| Estado                     | Componente Inertia      | Props                                                                                                    |
| -------------------------- | ----------------------- | -------------------------------------------------------------------------------------------------------- |
| Abierto en local o pruebas | `auth/register`         | Las actuales y `avisoDatosFicticios: false`                                                              |
| Abierto en producción      | `auth/register`         | Las actuales y `avisoDatosFicticios: true`: muestra «usa solo datos ficticios»                           |
| Cerrado                    | `auth/registro-cerrado` | Ninguna; muestra «El registro de postulantes abrirá pronto» y enlaces a la landing y al inicio de sesión |

## `POST /register` (`register.store`, FR-038a, SC-013)

| Estado  | Petición             | Respuesta                                                     | Efecto             |
| ------- | -------------------- | ------------------------------------------------------------- | ------------------ |
| Abierto | Cualquiera           | La actual (validación, creación y redirección)                | Crea la cuenta     |
| Cerrado | Inertia o formulario | Redirección a `/register` (303), que muestra el aviso         | Ninguna fila nueva |
| Cerrado | JSON                 | 403 con `message: "El registro de postulantes abrirá pronto"` | Ninguna fila nueva |

El middleware `registro.abierto` actúa antes de validar, de modo que un envío directo no recibe mensajes de validación sobre el DNI o el correo.

## `GET /login` (FR-038a)

Se agrega la prop `registroAbierto: bool`. Con `false`, la página omite «¿Sin cuenta de postulante? Crear cuenta». Las props existentes y la ausencia de `canRegister` no cambian (`PaginaDeLoginTest`).

## `GET /` (FR-038a, FR-040 a FR-043)

Las props no cambian. `planes` llega desde la caché cuando está activa. La landing no ofrece «Crear cuenta» en ningún estado.

## IP y esquema de cualquier petición (FR-007)

| `REMOTE_ADDR`        | `X-Forwarded-For`      | `$request->ip()` |
| -------------------- | ---------------------- | ---------------- |
| Rango de Cloudflare  | `1.1.1.1, 203.0.113.9` | `203.0.113.9`    |
| Fuera de esos rangos | `203.0.113.9`          | El `REMOTE_ADDR` |

`X-Forwarded-Host` nunca se toma en cuenta.
