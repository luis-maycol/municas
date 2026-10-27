<!--
Sync Impact Report
- Version change: 1.0.0 → 1.1.0 (2026-10-19)
- Principios modificados: VIII (se añade el deber de seguir `docs/design.md`)
- Motivo: evitar una interfaz genérica; el diseño queda como requisito verificable
- Impacto: las tareas de interfaz deben usar los tokens de `docs/design.md`; revisar con /speckit-analyze
--- Historial anterior ---
- Version change: (plantilla sin ratificar) → 1.0.0
- Principios modificados: ninguno renombrado; se definen I–IX por primera vez
- Secciones añadidas: Principios Fundamentales (I–IX), Stack y Restricciones Técnicas,
  Flujo de Desarrollo y Puertas de Calidad, Gobernanza
- Secciones eliminadas: ninguna
- TODOs diferidos: ninguno
-->
# Constitución de MuniCAS

MuniCAS es un SaaS multitenant para que las municipalidades del Perú gestionen convocatorias CAS
(D. Leg. 1057) de forma 100 % digital.

## Principios Fundamentales

### I. Aislamiento multitenant (NO NEGOCIABLE)
La base de datos y el esquema son compartidos, con `tenant_id` en cada fila. Toda entidad de
negocio, salvo la cuenta global del postulante, MUST filtrarse con Global Scope y MUST volver a
verificarse en la Policy. Un acceso cruzado entre municipalidades MUST responder 404. Cada entidad
nueva MUST incluir pruebas de aislamiento entre tenants.

### II. Fuente única de tiempo (NO NEGOCIABLE)
Que una postulación o un reclamo esté en plazo lo decide únicamente `CURRENT_TIMESTAMP(6)` del
nodo Primary, sincronizado por NTP, dentro de la misma sentencia que registra el dato, con
intervalo semiabierto [inicio, cierre). Está prohibido usar la hora de PHP o del navegador para
esa decisión y está prohibido bloquear la fila de la convocatoria (`lockForUpdate()`).

### III. Expedientes fuera del servidor de aplicación
Los PDF (máx. 50 MB) MUST subirse directo a S3 con URL prefirmadas. Nunca pasan por PHP ni se
guardan en MySQL o en el disco local. La base de datos guarda solo metadatos y la huella SHA-256.

### IV. Integridad en la base de datos
Las reglas que no pueden fallar (una postulación por convocatoria y postulante; claves foráneas
con `restrictOnDelete`) MUST expresarse como restricciones de MySQL, no solo como validaciones en
PHP. Las operaciones críticas MUST ser transacciones ACID y los jobs MUST despacharse después del
commit.

### V. Monolito modular y simplicidad
No hay microservicios. No se añaden dependencias sin justificación escrita en `plan.md`. Las
integraciones externas (firma digital, correo, almacenamiento) MUST usarse detrás de interfaces
(puertos y adaptadores).

### VI. Pruebas primero y calidad automática
Cada requisito MUST tener pruebas Pest ejecutadas sobre MySQL. Nada se integra si falla Pest,
Larastan nivel 7 o Pint. Las pruebas de plazo MUST fijar la hora con la base de datos, no con
el reloj de PHP.

### VII. Seguridad y datos personales
Se cumple la Ley N.° 29733: mínimo privilegio, doble factor para el personal municipal, DNI
parcialmente oculto en publicaciones, y auditoría de accesos a expedientes y de cambios de
puntajes.

### VIII. Accesibilidad y uso real
La interfaz MUST ser mobile-first, cumplir WCAG 2.1 AA, usar español claro y sin jerga, y estar
pensada para conexiones lentas. La hora mostrada al ciudadano MUST provenir del servidor.
La interfaz MUST seguir el sistema de diseño de `docs/design.md` (tokens, tipografía y
componentes); no se admiten colores ni estilos propios fuera de esos tokens.

### IX. Trazabilidad SDD
Ningún código sin tarea en `tasks.md`. Cada tarea MUST referenciar su requisito (RF/RNF) y
integrarse en un commit propio.

## Stack y Restricciones Técnicas

Stack fijo: Laravel 13 (PHP 8.3+), React 19 + TypeScript con Inertia v3, Tailwind v4 + shadcn/ui,
Laravel Fortify, Laravel Wayfinder, Pest v4, MySQL 8 (Primary-Replica), Redis (caché, colas,
sesiones) y almacenamiento compatible con S3. Cambiar o ampliar este stack exige enmendar esta
constitución o justificarlo en `plan.md` (Principio V).

## Flujo de Desarrollo y Puertas de Calidad

- El flujo es Spec Kit: `spec.md` → `plan.md` → `tasks.md` → implementación.
- Una tarea de `tasks.md` equivale a un commit, con el ID de la tarea en el mensaje.
- Antes de dar una tarea por terminada MUST pasar Pest, Larastan nivel 7 y Pint.
- Si una tarea contradice esta constitución, MUST detenerse y escalarse; no se corrige en silencio.

## Gobernanza

Esta constitución prevalece sobre cualquier otra práctica. Toda enmienda MUST registrarse con
fecha, motivo e impacto, y aumentar la versión según semver: MAJOR por eliminar o redefinir un
principio de forma incompatible, MINOR por añadir o ampliar un principio o sección, PATCH por
aclaraciones. Toda revisión de código y de plan MUST verificar el cumplimiento de estos
principios; las desviaciones se justifican por escrito en `plan.md`.

**Version**: 1.1.0 | **Ratified**: 2026-10-18 | **Last Amended**: 2026-10-19
