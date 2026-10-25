<?php

namespace App\Models;

use App\Enums\NivelFormacion;
use Carbon\CarbonImmutable;
use Database\Factories\FormacionAcademicaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Formación del postulante, reutilizable en cualquier municipalidad. Global: sin tenant
 * (FR-013).
 *
 * @property int $id
 * @property int $postulante_id
 * @property NivelFormacion $nivel
 * @property string $institucion
 * @property string $carrera
 * @property CarbonImmutable $fecha_obtencion
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Postulante $postulante
 */
#[Table('formaciones_academicas')]
#[Fillable(['nivel', 'institucion', 'carrera', 'fecha_obtencion'])]
class FormacionAcademica extends Model
{
    /** @use HasFactory<FormacionAcademicaFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'nivel' => NivelFormacion::class,
            'fecha_obtencion' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<Postulante, $this>
     */
    public function postulante(): BelongsTo
    {
        return $this->belongsTo(Postulante::class);
    }
}
