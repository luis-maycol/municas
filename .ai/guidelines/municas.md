# MuniCAS — reglas del proyecto

MuniCAS es un SaaS multitenant para que las municipalidades del Perú gestionen convocatorias CAS (D. Leg. 1057) sin papel. El problema central es el pico de postulaciones antes del cierre (23:59) con expedientes PDF de hasta 50 MB. Proyecto académico: curso Arquitectura de Software (IS-488), metodología Scrum + SDD con GitHub Spec Kit.

## Fuente de verdad
- Las especificaciones viven en la carpeta que crea Spec Kit (spec.md, plan.md, tasks.md por feature). No implementes nada que no esté en `tasks.md` de la feature activa.
- Si una tarea contradice la constitución, detente y avísame; no la "arregles" en silencio.

## Dominio (nombres en español, sin tildes en identificadores)
- `Municipalidad` (el tenant), `Convocatoria` (proceso CAS, tiene cronograma y bases), `Puesto` (pertenece a una convocatoria; una convocatoria tiene 1..N puestos), `Postulante` (cuenta global, no pertenece a un tenant), `Postulacion` (pertenece al tenant de la convocatoria), `Expediente` (metadatos del PDF en S3), `Reclamo`, `Evaluacion`, `ComiteMiembro`.
- `AppServiceProvider` usa `Pluralizer::useLanguage('spanish')`: Postulacion → postulaciones.
- Código, comentarios y mensajes al usuario en español claro; nombres técnicos de Laravel en inglés (Controller, Policy, Request).

## Reglas no negociables
1. **Multitenant:** todo modelo de negocio (salvo `Postulante`) usa el trait `BelongsToTenant` (Global Scope + `tenant_id` automático). Las Policies vuelven a comparar `tenant_id`. Un acceso cruzado responde 404. Prohibido `DB::table()` o SQL crudo en el dominio, excepto la acción `ConfirmarPostulacion` / `RegistrarReclamo`, que filtran `tenant_id` explícitamente, y las dos excepciones de la feature 001 justificadas en su `plan.md` (Complexity Tracking): `App\Services\RelojDeBaseDeDatos` (único lugar con SQL de hora, `CURRENT_TIMESTAMP(6)` del Primary) y `App\Actions\Invitaciones\AceptarInvitacion` (consumo atómico de la invitación con `tenant_id` explícito). Una prueba de arquitectura vigila esta lista.
2. **Hora de cierre:** la decisión de "en plazo" usa SOLO `CURRENT_TIMESTAMP(6)` del Primary dentro de la sentencia `INSERT ... SELECT ... WHERE` (intervalo semiabierto [inicio, cierre)). Nunca `now()` de PHP ni la hora del navegador. Nunca `lockForUpdate()` sobre la convocatoria.
3. **Unicidad:** índice `UNIQUE (convocatoria_id, postulante_id)`: un solo puesto por convocatoria. Duplicado ⇒ devolver el ticket existente (idempotencia).
4. **Archivos:** los PDF NUNCA pasan por PHP ni se guardan en MySQL o disco local. Flujo: URL prefirmada (`Storage::temporaryUploadUrl`) → PUT directo a S3 → job de verificación. MySQL guarda solo clave, tamaño, páginas y SHA-256. Ruta: `tenants/{tenant_id}/convocatorias/{convocatoria_id}/{uuid}.pdf`.
5. **Colas:** jobs con `ShouldDispatchAfterCommit` y `tenant_id` como propiedad explícita. Nada de lógica lenta dentro de la petición.
6. **Lectura/escritura:** listados y reportes pueden ir a la réplica (`sticky` activo). Cierre, unicidad y todo lo que decide estado: siempre Primary.
7. **Fechas:** se guardan en UTC; se muestran en `America/Lima`.
8. **Rutas:** en React solo funciones de Wayfinder (`@/actions/...`, `@/routes/...`). Cero URLs escritas a mano.
9. **Firma:** el acuse se emite a través de la interfaz `FirmadorDocumental`; el adaptador por defecto es `SelloIntegridadFirmador` (SHA-256 + QR). No integrar Firma Perú real.
10. **Tablas:** con el pluralizador en español, todo modelo declara su tabla con `#[Table('nombre')]` y su migración usa el mismo nombre.
11. **Sesiones:** Nunca crear sesiones, tokens ni marcas de 2FA a mano (tinker, SQL o código) para entrar al sistema. Si una pantalla requiere login, revísala con pruebas de Pest/Vitest o pídele al usuario que la revise y envíe capturas.

## Registro de usuarios
- El registro público de Fortify queda ACTIVO, pero solo crea cuentas de **postulante** (ciudadanos).
- El personal municipal (RRHH, evaluadores) y el Súper Admin NUNCA se registran solos: sus cuentas se crean desde un panel, por invitación, con su rol asignado.

## Módulo completo (usa la skill `municas-modulo-laravel`)
Patrón de siete piezas de la Guía Base del Stack: Migration → Model (`#[Fillable]`, `@property`, `casts()`) → Factory → Policy → FormRequest → Controller (`Inertia::render`, `Inertia::flash('toast')`) → Página Inertia; más pruebas Pest de aislamiento entre tenants.

## Calidad (antes de dar una tarea por terminada)
- `composer check`: `pint --test`, `phpstan analyse` (Larastan nivel 7, sin baseline) y `php artisan test` (Pest v4 sobre MySQL `municas_test`, nunca SQLite)
- `npm run check`: lint y formato del frontend con Vite+ (Oxlint y Oxfmt, no ESLint ni Prettier) más `tsc --noEmit`
- Las pruebas del cierre fijan la hora relativa a la BD (`SELECT CURRENT_TIMESTAMP(6)`): `travelTo()` no cambia el reloj de MySQL.
- Un commit por tarea de `tasks.md`, mensaje en español con el ID de la tarea (ej. `T012: política de convocatorias`).

## Interfaz
- Mobile-first: muchos postulantes usan celular con conexión lenta. Sin imágenes pesadas.
- WCAG 2.1 AA: contraste, foco visible, etiquetas en todos los campos, errores anunciados.
- Postulación como asistente de pasos: Puesto → Datos → Declaraciones → Expediente → Revisión → Confirmación.
- La cuenta regresiva usa la hora del servidor (desfase calculado), nunca el reloj del dispositivo.
- Identidad visual propia de MuniCAS + logo de cada municipalidad. No usar el escudo nacional ni la marca gob.pe.
- Sistema de diseño: `docs/design.md` es la fuente de verdad (colores, Public Sans, componentes shadcn/ui). Los tokens viven como variables CSS en `resources/css/app.css`; no escribir colores literales en componentes.
