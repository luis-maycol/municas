# Sprint 1 — Configuración de la base (pegar en Claude Code tal cual)

Lee AGENTS.md (Boost ahí junta las reglas de MuniCAS). Vamos a configurar la base de MuniCAS siguiendo la Fase 3 de nuestra guía del stack, más las reglas propias del proyecto. No crees ninguna funcionalidad de negocio todavía. Haz una cosa a la vez y muéstrame la verificación de cada punto:

1. **AppServiceProvider, en `configureDefaults()`:**
    - `Schema::defaultStringLength(191)` (estándar de la guía).
    - `Pluralizer::useLanguage('spanish')`
    - `Model::shouldBeStrict(! app()->isProduction())`
    - `Date::use(CarbonImmutable::class)`
2. **Registro:** el registro público de Fortify queda activo, pero solo para cuentas de postulante. La regla del personal por invitación ya está en `.ai/guidelines/municas.md` y se implementa en la feature 001: no la implementes ahora.
3. **Larastan nivel 7:** `larastan/larastan` y `phpstan.neon` ya existen en el starter kit: sube a `level: 7` sobre `app/` y `routes/`, sin baseline. Corrige los errores del código del starter kit.
4. **Pint, ESLint, Prettier y TypeScript:** verifica que los scripts de lint del starter kit funcionen. Agrega el script de npm `check` que ejecute ESLint, Prettier en modo verificación y `tsc --noEmit`.
5. **Pest sobre MySQL:** en `phpunit.xml` usa `DB_CONNECTION=mysql`, `DB_DATABASE=municas_test`, `DB_USERNAME=root` y contraseña vacía (Laragon). Elimina el uso de SQLite en pruebas. Todas las pruebas del starter kit deben pasar.
6. **Base de datos:** en `config/database.php` (conexión mysql) agrega `read` con `DB_READ_HOST` (por defecto igual a `DB_HOST`), `write` con `DB_HOST`, `sticky => true` y `timezone => '+00:00'`.
7. **Verificación de correo:** activa `MustVerifyEmail` en `User` y el middleware `verified` en las rutas autenticadas. Comprueba que el correo de verificación llega a Mailpit (http://localhost:8025; en `.env`: `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025`).
8. **Script `check` de composer:** `pint --test`, `phpstan analyse` y `php artisan test`.
9. **Integración continua:** ya existe `.github/workflows/tests.yml` del starter kit. Amplíalo (no crees un segundo workflow) para ejecutar `composer check`, `npm run check` y `npm run build`, con un servicio MySQL 8.4.
10. **Vite en Windows:** en `vite.config.ts` agrega `server.watch.ignored` con `**/.ai/**`, `**/.claude/**` y `**/.specify/**`, porque el vigilante de archivos falla con `EBUSY` al actualizar esas carpetas.

El almacenamiento S3 NO se configura en este Sprint; queda para el Sprint 4.

Al final ejecuta `composer check` y `npm run check`, y resume qué archivos cambiaron y por qué. Haz un commit por punto con el mensaje `S1-0X: <descripción>`.
