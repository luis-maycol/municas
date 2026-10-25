<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PostulanteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Datos de identidad del ciudadano. Es una cuenta global: no pertenece a ningún tenant
 * (R-01). DNI, nombres y fecha de nacimiento no están en `#[Fillable]`: el perfil no los
 * cambia y solo se corrigen por solicitud revisada (FR-010a). Son nulos únicamente tras la
 * anonimización (FR-019, R-18).
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $dni
 * @property string|null $nombres
 * @property CarbonImmutable $fecha_nacimiento
 * @property string|null $celular
 * @property CarbonImmutable $politica_aceptada_en
 * @property string $politica_version
 * @property CarbonImmutable|null $anonimizado_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
#[Table('postulantes')]
#[Fillable(['celular'])]
class Postulante extends Model
{
    /** @use HasFactory<PostulanteFactory> */
    use HasFactory;

    /**
     * Con microsegundos: `politica_aceptada_en` y `anonimizado_en` son `datetime(6)` y el
     * formato por defecto los truncaría a segundos al guardar.
     */
    protected $dateFormat = 'Y-m-d H:i:s.u';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'immutable_date',
            'politica_aceptada_en' => 'immutable_datetime',
            'anonimizado_en' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<FormacionAcademica, $this>
     */
    public function formaciones(): HasMany
    {
        return $this->hasMany(FormacionAcademica::class);
    }

    /**
     * @return HasMany<ExperienciaLaboral, $this>
     */
    public function experiencias(): HasMany
    {
        return $this->hasMany(ExperienciaLaboral::class);
    }

    /**
     * @return HasMany<SolicitudCorreccionIdentidad, $this>
     */
    public function solicitudesCorreccion(): HasMany
    {
        return $this->hasMany(SolicitudCorreccionIdentidad::class);
    }

    /**
     * @return HasMany<SolicitudEliminacionCuenta, $this>
     */
    public function solicitudesEliminacion(): HasMany
    {
        return $this->hasMany(SolicitudEliminacionCuenta::class);
    }
}
