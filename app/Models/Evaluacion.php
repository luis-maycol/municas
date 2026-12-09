<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Enums\EstadoCurricular;
use App\Enums\EstadoEntrevista;
use Database\Factories\EvaluacionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Evaluación de una postulación enviada y no retirada al cierre (R-99). Nada es asignable en
 * masa: las acciones la escriben con un `UPDATE` condicional sobre `version` (FR-039). Los
 * puntajes de la entrevista son centésimas enteras (R-102).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $convocatoria_id
 * @property int $postulacion_id
 * @property int $version_postulacion_id
 * @property int $puesto_id
 * @property EstadoCurricular $estado_curricular
 * @property bool|null $discapacidad_aceptada
 * @property string|null $discapacidad_observacion
 * @property bool|null $ffaa_aceptada
 * @property string|null $ffaa_observacion
 * @property int|null $entrevista_experiencia
 * @property int|null $entrevista_conocimiento
 * @property int|null $entrevista_cultura
 * @property int|null $entrevista_razonamiento
 * @property EstadoEntrevista $estado_entrevista
 * @property int|null $prioridad_desempate
 * @property string|null $justificacion_desempate
 * @property int $version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Municipalidad $municipalidad
 * @property-read Convocatoria $convocatoria
 * @property-read Postulacion $postulacion
 * @property-read VersionPostulacion $versionPostulacion
 * @property-read Puesto $puesto
 * @property-read Collection<int, MarcaRequisito> $marcas
 */
#[Table('evaluaciones')]
#[Fillable([])]
class Evaluacion extends Model
{
    /** @use HasFactory<EvaluacionFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado_curricular' => EstadoCurricular::class,
            'estado_entrevista' => EstadoEntrevista::class,
            'discapacidad_aceptada' => 'boolean',
            'ffaa_aceptada' => 'boolean',
            'entrevista_experiencia' => 'integer',
            'entrevista_conocimiento' => 'integer',
            'entrevista_cultura' => 'integer',
            'entrevista_razonamiento' => 'integer',
            'prioridad_desempate' => 'integer',
            'version' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Convocatoria, $this>
     */
    public function convocatoria(): BelongsTo
    {
        return $this->belongsTo(Convocatoria::class);
    }

    /**
     * @return BelongsTo<Postulacion, $this>
     */
    public function postulacion(): BelongsTo
    {
        return $this->belongsTo(Postulacion::class);
    }

    /**
     * @return BelongsTo<VersionPostulacion, $this>
     */
    public function versionPostulacion(): BelongsTo
    {
        return $this->belongsTo(VersionPostulacion::class);
    }

    /**
     * @return BelongsTo<Puesto, $this>
     */
    public function puesto(): BelongsTo
    {
        return $this->belongsTo(Puesto::class);
    }

    /**
     * @return HasMany<MarcaRequisito, $this>
     */
    public function marcas(): HasMany
    {
        return $this->hasMany(MarcaRequisito::class);
    }
}
