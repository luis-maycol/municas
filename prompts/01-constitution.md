# Pegar después de escribir /speckit-constitution

Crea la constitución de MuniCAS, un SaaS multitenant para que las municipalidades del Perú gestionen convocatorias CAS (D. Leg. 1057) de forma 100 % digital. Stack fijo: Laravel 13 (PHP 8.3+), React 19 + TypeScript con Inertia v3, Tailwind v4 + shadcn/ui, Laravel Fortify, Laravel Wayfinder, Pest v4, MySQL 8 (Primary-Replica), Redis (caché, colas, sesiones) y almacenamiento compatible con S3. Principios:

I. Aislamiento multitenant (NO NEGOCIABLE). Base de datos y esquema compartidos con `tenant_id`. Toda entidad de negocio, salvo la cuenta global del postulante, se filtra con Global Scope y se vuelve a verificar en la Policy. Un acceso cruzado entre municipalidades responde 404. Cada entidad nueva incluye pruebas de aislamiento.

II. Fuente única de tiempo (NO NEGOCIABLE). Que una postulación o un reclamo esté en plazo lo decide únicamente `CURRENT_TIMESTAMP(6)` del nodo Primary, sincronizado por NTP, dentro de la misma sentencia que registra el dato, con intervalo semiabierto [inicio, cierre). Prohibido usar la hora de PHP o del navegador para esa decisión y prohibido bloquear la fila de la convocatoria.

III. Expedientes fuera del servidor de aplicación. Los PDF (máx. 50 MB) se suben directo a S3 con URL prefirmadas. Nunca pasan por PHP, ni se guardan en MySQL o en el disco local. La base de datos guarda solo metadatos y la huella SHA-256.

IV. Integridad en la base de datos. Las reglas que no pueden fallar (una postulación por convocatoria y postulante, claves foráneas con restrictOnDelete) se expresan como restricciones de MySQL, no solo como validaciones en PHP. Las operaciones críticas son transacciones ACID y los jobs se despachan después del commit.

V. Monolito modular y simplicidad. Sin microservicios ni dependencias nuevas sin justificación escrita en plan.md. Las integraciones externas (firma digital, correo, almacenamiento) se usan detrás de interfaces (puertos y adaptadores).

VI. Pruebas primero y calidad automática. Cada requisito tiene pruebas Pest que se ejecutan en MySQL. Nada se integra si falla Pest, Larastan nivel 7 o Pint. Las pruebas de plazo usan la hora de la base de datos.

VII. Seguridad y datos personales. Cumplimiento de la Ley N.° 29733: mínimo privilegio, doble factor para el personal municipal, DNI parcialmente oculto en publicaciones, auditoría de accesos a expedientes y de cambios de puntajes.

VIII. Accesibilidad y uso real. Interfaz mobile-first, WCAG 2.1 AA, español claro y sin jerga, pensada para conexiones lentas. La hora mostrada al ciudadano proviene del servidor.

IX. Trazabilidad SDD. Ningún código sin tarea en tasks.md; cada tarea referencia su requisito (RF/RNF) y se integra en un commit propio.

Gobernanza: esta constitución prevalece sobre cualquier otra práctica. Toda enmienda se registra con fecha, motivo e impacto, y aumenta la versión (semver).
