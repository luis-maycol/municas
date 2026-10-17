---
name: municas-modulo-laravel
description: Use when creating or extending a business entity in MuniCAS (convocatorias, puestos, postulaciones, reclamos, evaluaciones, etc.). Builds the seven-piece Laravel + Inertia React module with tenant isolation and Pest tests.
---

# Módulo completo de MuniCAS

Base: el patrón de siete piezas de la Guía Base del Stack (Migration, Model, Factory, Policy, FormRequest, Controller, Página Inertia), más las reglas propias de MuniCAS marcadas con **[MuniCAS]**. Sigue los pasos en orden y no omitas ninguno.

Si la entidad NO pertenece a una municipalidad (solo `Postulante`), indícalo y salta los pasos marcados con [tenant].

## 1. Migration
- Tabla en snake_case plural (`postulaciones`; el Pluralizer está en español).
- [tenant] `foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete()` e índices compuestos que empiecen por `tenant_id`.
- Regla de borrado decidida a propósito, como dice la guía: `cascadeOnDelete()` si el hijo no existe sin el padre, `restrictOnDelete()` si borrar el padre debe fallar con hijos activos, `nullOnDelete()` si la relación es opcional.
- **[MuniCAS]** Todo lo que sea evidencia de un proceso público (convocatorias publicadas, puestos, postulaciones, expedientes, calificaciones, reclamos, auditoría) usa `restrictOnDelete()`. Nunca `cascadeOnDelete()` sobre esos datos.
- **[MuniCAS]** Restricciones de negocio en la BD (`unique`), no solo en PHP. Fechas de negocio con precisión: `dateTime('...', 6)`.

## 2. Model
- Atributo `#[Fillable([...])]`, PHPDoc `@property` para Larastan y método `casts()` (no la propiedad `$casts`).
- Estados como enum de PHP respaldado (`app/Enums`), casteado en `casts()`.
- [tenant] `use BelongsToTenant;`

## 3. Factory
- Siempre, aunque todavía no haya pruebas. Estados nombrados (`->publicada()`, `->cerrada()`).
- [tenant] Por defecto crea su propia `Municipalidad`; acepta `->for($municipalidad)`.

## 4. Policy
- Una por modelo, aunque algún método devuelva `true` por ahora.
- [tenant] Cada método compara `$user->tenant_id === $model->tenant_id`, además del rol.

## 5. FormRequest
- `Store...Request` / `Update...Request`. `authorize()` delega en la Policy; `rules()` explícitas, `Rule::enum(...)` para enums.
- Mensajes en español (`lang/es/validation.php`). Las reglas del cronograma (orden de fechas) se validan aquí.

## 6. Controller
- Inyecta el FormRequest, llama a una Action (`app/Actions/...`), usa `Inertia::render()` para páginas y redirige con `Inertia::flash('toast', [...])` en éxito.
- **[MuniCAS]** Nunca lógica de cierre de plazo ni de archivos dentro del controller.

## 7. Página Inertia
- `resources/js/pages/<modulo>/<Pagina>.tsx`, componentes de `resources/js/components/ui/` (shadcn), tipos en `resources/js/types/models.ts`.
- Rutas solo con Wayfinder.
- Patrones UX de la guía: fechas con Popover + Calendar (react-day-picker, locale `es`) + `input type="time"`; nunca un `<form>` dentro de otro; "crear al vuelo" en diálogo con `fetch()` y `Accept: application/json`; grids `grid-cols-1 sm:grid-cols-[...]`.
- **[MuniCAS]** Accesibilidad: `<Label htmlFor>`, errores asociados con `aria-describedby`, foco al primer error.

## 8. Pruebas Pest (obligatorias)
- Feature: camino feliz, validaciones y autorización por rol.
- [tenant] Aislamiento: datos en dos municipalidades y 404 al ver, editar o eliminar desde la otra. Agrega la entidad al dataset `tests/Datasets/ModelosTenant.php`.
- **[MuniCAS]** Si la entidad tiene plazo (postulación, reclamo): pruebas de borde con la hora de MySQL, un segundo antes y un segundo después del cierre.

## 9. Cierre de la tarea
Ejecuta `composer check` (Pint, Larastan 7, Pest) y `npm run check` (ESLint, Prettier, `tsc --noEmit`). Muestra el resultado y marca la tarea en `tasks.md`.
