# Contexto para /speckit-plan (pegar después del comando, en cada feature)

/speckit-plan
Stack fijo del proyecto (no proponer alternativas): Laravel 13 con PHP 8.3+, React 19 + TypeScript con Inertia v3, Tailwind v4 + shadcn/ui, Laravel Fortify, Laravel Wayfinder, Pest v4, Larastan nivel 7, Pint. MySQL 8.4 con conexión read/write (sticky) preparada para Primary-Replica, Redis para caché, colas (Horizon) y sesiones, almacenamiento S3 (MinIO en desarrollo). Respeta CLAUDE.md y la skill municas-modulo-laravel para cada entidad. Monolito modular: código del dominio en app/Actions, app/Models, app/Policies, app/Enums; nada de microservicios.

## Notas específicas por feature (agrégalas al final del prompt de plan)

**001 core multitenant:** trait BelongsToTenant + TenantScope; middleware que resuelve la municipalidad por slug en la ruta del panel; Postulante como cuenta global separada del personal municipal (decidir en el plan: un solo modelo User con tipo o dos guards, y justificarlo); dataset Pest de aislamiento reutilizable.

**002 convocatorias:** tablas convocatorias y puestos (1..N); estados con enum y transiciones en una clase dedicada; caché del catálogo con Cache::flexible y claves `tenant:{id}:...`, invalidación por evento al publicar, modificar o cerrar.

**003 postulación:** URL prefirmada con Storage::temporaryUploadUrl (15 min) y PUT directo desde el navegador; job VerificarExpediente; confirmación con la sentencia INSERT ... SELECT ... WHERE CURRENT_TIMESTAMP(6) < postulacion_cierre y UNIQUE (convocatoria_id, postulante_id); ShouldDispatchAfterCommit para GenerarTicketVirtual y EnviarCorreoAcuse; limitador de tasa en las rutas de postulación; prueba de carga con k6 del escenario de 2 000 postulaciones en 10 minutos.

**004 reclamos:** reutilizar la misma acción de inserción condicionada por hora del Primary; UNIQUE (etapa_id, postulante_id).

**005 evaluación:** lecturas de listados desde la réplica; URL temporal de 5 minutos para el visor; cálculo del cuadro de méritos en una Action pura con pruebas unitarias de bonificaciones y desempate.

**006 firmas:** interfaz FirmadorDocumental con adaptadores SelloIntegridadFirmador (por defecto) y FirmadorPruebaAutofirmado (solo demo); OTP de 6 dígitos guardado con hash en Redis, 10 minutos, 5 intentos.

**007 notificaciones y auditoría:** tabla de auditoría append-only; exportación a Excel/PDF en cola.
