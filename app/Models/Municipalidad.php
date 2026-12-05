<?php

namespace App\Models;

use App\Enums\EstadoMunicipalidad;
use App\Enums\PeriodoContratado;
use App\Enums\TipoMunicipalidad;
use Database\Factories\MunicipalidadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * El tenant. No usa BelongsToTenant: es la entidad que define el aislamiento. `plan_id`,
 * `periodo` y `precio_pactado_centimos` no son asignables en masa: solo los escribe
 * `AsignarPlan` (R-23).
 *
 * @property int $id
 * @property string $razon_social
 * @property string $ruc
 * @property string $ubigeo
 * @property-read string $provincia_codigo
 * @property TipoMunicipalidad $tipo
 * @property string $slug
 * @property string|null $logo_ruta
 * @property EstadoMunicipalidad $estado
 * @property int $plan_id
 * @property PeriodoContratado $periodo
 * @property int $precio_pactado_centimos
 * @property int $almacenamiento_usado_bytes
 * @property Carbon|null $suspendida_en
 * @property Carbon|null $dada_de_baja_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Plan $plan
 * @property-read Provincia|null $provincia
 */
#[Table('municipalidades')]
#[Fillable(['razon_social', 'ruc', 'ubigeo', 'tipo', 'logo_ruta'])]
class Municipalidad extends Model
{
    /** @use HasFactory<MunicipalidadFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoMunicipalidad::class,
            'estado' => EstadoMunicipalidad::class,
            'periodo' => PeriodoContratado::class,
            'precio_pactado_centimos' => 'integer',
            'suspendida_en' => 'datetime',
            'dada_de_baja_en' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * Provincia del catálogo del INEI, por los 4 primeros dígitos del ubigeo (columna
     * generada, sin clave foránea). Es nula solo para datos anteriores al catálogo (R-62).
     *
     * @return BelongsTo<Provincia, $this>
     */
    public function provincia(): BelongsTo
    {
        return $this->belongsTo(Provincia::class, 'provincia_codigo', 'codigo');
    }

    /**
     * Cuentas de la municipalidad. Solo para conteos en contexto global (métricas del Súper
     * Admin); dentro de un tenant, `User` ya se filtra por su Global Scope.
     *
     * @return HasMany<User, $this>
     */
    public function personal(): HasMany
    {
        return $this->hasMany(User::class, 'tenant_id');
    }

    /**
     * Invitaciones de la municipalidad. Igual que `personal()`: solo para conteos en contexto
     * global.
     *
     * @return HasMany<Invitacion, $this>
     */
    public function invitaciones(): HasMany
    {
        return $this->hasMany(Invitacion::class, 'tenant_id');
    }

    /**
     * Convocatorias de la municipalidad. La usan las rutas con `scopeBindings` para resolver
     * `{convocatoria}` dentro de `{municipalidad}`; el Global Scope de `Convocatoria` sigue
     * filtrando por el tenant actual.
     *
     * @return HasMany<Convocatoria, $this>
     */
    public function convocatorias(): HasMany
    {
        return $this->hasMany(Convocatoria::class, 'tenant_id');
    }

    /**
     * Sustentos de las postulaciones de la municipalidad (feature 005), para sumar lo que ocupan
     * en el almacenamiento (R-92). El Global Scope de `Sustento` sigue filtrando por el tenant.
     *
     * @return HasMany<Sustento, $this>
     */
    public function sustentos(): HasMany
    {
        return $this->hasMany(Sustento::class, 'tenant_id');
    }

    /**
     * Documentos de las convocatorias de la municipalidad (R-92).
     *
     * @return HasMany<DocumentoConvocatoria, $this>
     */
    public function documentosDeConvocatoria(): HasMany
    {
        return $this->hasMany(DocumentoConvocatoria::class, 'tenant_id');
    }

    /**
     * Versiones enviadas de las postulaciones, con sus constancias (R-92).
     *
     * @return HasMany<VersionPostulacion, $this>
     */
    public function versionesDePostulacion(): HasMany
    {
        return $this->hasMany(VersionPostulacion::class, 'tenant_id');
    }

    public function estaActiva(): bool
    {
        return $this->estado === EstadoMunicipalidad::Activa;
    }

    public function estaSuspendida(): bool
    {
        return $this->estado === EstadoMunicipalidad::Suspendida;
    }

    public function estaDeBaja(): bool
    {
        return $this->estado === EstadoMunicipalidad::DeBaja;
    }

    /**
     * Solo una municipalidad activa recibe postulaciones nuevas (FR-004a).
     */
    public function aceptaPostulaciones(): bool
    {
        return $this->estaActiva();
    }
}
