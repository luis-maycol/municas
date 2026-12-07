<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Concerns\GuardaMicrosegundos;
use App\Enums\EstadoConvocatoria;
use App\Enums\EstadoDocumento;
use App\Enums\TipoDocumento;
use Carbon\CarbonImmutable;
use Database\Factories\ConvocatoriaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Convocatoria CAS de una municipalidad (FR-001 a FR-003, FR-007, R-63). Las fechas del
 * cronograma se guardan en UTC; los seis fines de plazo guardan el minuto siguiente al último
 * que ingresa RRHH. `estado`, `version`, `publicada_en`, `cancelada_en`, `origen_id` y
 * `afectada_por_suspension` no son asignables en masa: solo los escriben las acciones con la
 * guarda condicional de R-66. El estado que se muestra sale de `EstadoEfectivo::de()` (R-64).
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $codigo
 * @property string $objeto
 * @property EstadoConvocatoria $estado
 * @property int $version
 * @property int|null $origen_id
 * @property bool $bonificacion_discapacidad
 * @property bool $bonificacion_ffaa
 * @property bool $afectada_por_suspension
 * @property CarbonImmutable|null $publicada_en
 * @property CarbonImmutable|null $cancelada_en
 * @property CarbonImmutable|null $difusion_inicio_en
 * @property CarbonImmutable|null $difusion_fin_en
 * @property CarbonImmutable|null $postulacion_inicio_en
 * @property CarbonImmutable|null $postulacion_cierre_en
 * @property CarbonImmutable|null $curricular_inicio_en
 * @property CarbonImmutable|null $curricular_fin_en
 * @property CarbonImmutable|null $resultados_curriculares_en
 * @property CarbonImmutable|null $reclamos_inicio_en
 * @property CarbonImmutable|null $reclamos_fin_en
 * @property CarbonImmutable|null $absolucion_inicio_en
 * @property CarbonImmutable|null $absolucion_fin_en
 * @property CarbonImmutable|null $entrevista_inicio_en
 * @property CarbonImmutable|null $entrevista_fin_en
 * @property CarbonImmutable|null $resultados_finales_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Municipalidad $municipalidad
 * @property-read Convocatoria|null $origen
 * @property-read Collection<int, Puesto> $puestos
 * @property-read Collection<int, EtapaEvaluacion> $etapasEvaluacion
 * @property-read Collection<int, ComiteMiembro> $miembrosComite
 * @property-read Collection<int, DocumentoConvocatoria> $documentos
 * @property-read Collection<int, Comunicado> $comunicados
 * @property-read Collection<int, Prorroga> $prorrogas
 * @property-read Collection<int, Postulacion> $postulaciones
 * @property-read Collection<int, Evaluacion> $evaluaciones
 * @property-read Collection<int, Acta> $actas
 * @property-read Collection<int, Publicacion> $publicaciones
 * @property-read Collection<int, Reclamo> $reclamos
 */
#[Table('convocatorias')]
#[Fillable([
    'codigo',
    'objeto',
    'bonificacion_discapacidad',
    'bonificacion_ffaa',
    'difusion_inicio_en',
    'difusion_fin_en',
    'postulacion_inicio_en',
    'postulacion_cierre_en',
    'curricular_inicio_en',
    'curricular_fin_en',
    'resultados_curriculares_en',
    'reclamos_inicio_en',
    'reclamos_fin_en',
    'absolucion_inicio_en',
    'absolucion_fin_en',
    'entrevista_inicio_en',
    'entrevista_fin_en',
    'resultados_finales_en',
])]
class Convocatoria extends Model
{
    /** @use HasFactory<ConvocatoriaFactory> */
    use BelongsToTenant, GuardaMicrosegundos, HasFactory;

    /**
     * Las 14 columnas del cronograma, en el orden de sus etapas (FR-007).
     *
     * @var list<string>
     */
    public const array CRONOGRAMA = [
        'difusion_inicio_en',
        'difusion_fin_en',
        'postulacion_inicio_en',
        'postulacion_cierre_en',
        'curricular_inicio_en',
        'curricular_fin_en',
        'resultados_curriculares_en',
        'reclamos_inicio_en',
        'reclamos_fin_en',
        'absolucion_inicio_en',
        'absolucion_fin_en',
        'entrevista_inicio_en',
        'entrevista_fin_en',
        'resultados_finales_en',
    ];

    /**
     * Fines de plazo: guardan el minuto siguiente al último minuto incluido (R-63).
     *
     * @var list<string>
     */
    public const array FINES_DE_PLAZO = [
        'difusion_fin_en',
        'postulacion_cierre_en',
        'curricular_fin_en',
        'reclamos_fin_en',
        'absolucion_fin_en',
        'entrevista_fin_en',
    ];

    /**
     * Fechas desde la evaluación curricular: las únicas que cambian desde el inicio de la
     * postulación, con una prórroga o con `CambiarEtapasPosteriores` (FR-006a, FR-023, R-73).
     *
     * @var list<string>
     */
    public const array POSTERIORES_AL_CIERRE = [
        'curricular_inicio_en',
        'curricular_fin_en',
        'resultados_curriculares_en',
        'reclamos_inicio_en',
        'reclamos_fin_en',
        'absolucion_inicio_en',
        'absolucion_fin_en',
        'entrevista_inicio_en',
        'entrevista_fin_en',
        'resultados_finales_en',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoConvocatoria::class,
            'version' => 'integer',
            'bonificacion_discapacidad' => 'boolean',
            'bonificacion_ffaa' => 'boolean',
            'afectada_por_suspension' => 'boolean',
            'publicada_en' => 'immutable_datetime',
            'cancelada_en' => 'immutable_datetime',
            ...array_fill_keys(self::CRONOGRAMA, 'immutable_datetime'),
        ];
    }

    /**
     * Convocatoria de la que se copió esta (FR-028).
     *
     * @return BelongsTo<Convocatoria, $this>
     */
    public function origen(): BelongsTo
    {
        return $this->belongsTo(Convocatoria::class, 'origen_id');
    }

    /**
     * @return HasMany<Puesto, $this>
     */
    public function puestos(): HasMany
    {
        return $this->hasMany(Puesto::class)->orderBy('orden')->orderBy('id');
    }

    /**
     * @return HasMany<EtapaEvaluacion, $this>
     */
    public function etapasEvaluacion(): HasMany
    {
        return $this->hasMany(EtapaEvaluacion::class);
    }

    /**
     * Miembros del comité, vigentes y reemplazados (R-75).
     *
     * @return HasMany<ComiteMiembro, $this>
     */
    public function miembrosComite(): HasMany
    {
        return $this->hasMany(ComiteMiembro::class);
    }

    /**
     * @return HasMany<DocumentoConvocatoria, $this>
     */
    public function documentos(): HasMany
    {
        return $this->hasMany(DocumentoConvocatoria::class);
    }

    /**
     * Formatos de declaración jurada verificados y no reemplazados: los que el postulante acepta
     * uno por uno al enviar (FR-019, R-89), en el orden en que se subieron.
     *
     * @return HasMany<DocumentoConvocatoria, $this>
     */
    public function formatosVigentes(): HasMany
    {
        return $this->documentos()
            ->where('tipo', TipoDocumento::FormatoDeclaracion)
            ->where('estado', EstadoDocumento::Verificado)
            ->whereNull('reemplazado_en')
            ->orderBy('id');
    }

    /**
     * @return HasMany<Comunicado, $this>
     */
    public function comunicados(): HasMany
    {
        return $this->hasMany(Comunicado::class)->orderBy('publicado_en')->orderBy('id');
    }

    /**
     * @return HasMany<Prorroga, $this>
     */
    public function prorrogas(): HasMany
    {
        return $this->hasMany(Prorroga::class)->orderBy('registrada_en')->orderBy('id');
    }

    /**
     * Postulaciones de esta convocatoria, una por postulante (feature 005, R-83).
     *
     * @return HasMany<Postulacion, $this>
     */
    public function postulaciones(): HasMany
    {
        return $this->hasMany(Postulacion::class);
    }

    /**
     * Evaluaciones de las postulaciones enviadas al cierre (feature 006).
     *
     * @return HasMany<Evaluacion, $this>
     */
    public function evaluaciones(): HasMany
    {
        return $this->hasMany(Evaluacion::class);
    }

    /**
     * @return HasMany<Acta, $this>
     */
    public function actas(): HasMany
    {
        return $this->hasMany(Acta::class)->orderBy('etapa')->orderBy('numero');
    }

    /**
     * @return HasMany<Publicacion, $this>
     */
    public function publicaciones(): HasMany
    {
        return $this->hasMany(Publicacion::class)->orderBy('etapa')->orderBy('numero');
    }

    /**
     * @return HasMany<Reclamo, $this>
     */
    public function reclamos(): HasMany
    {
        return $this->hasMany(Reclamo::class)->orderBy('presentado_en')->orderBy('id');
    }
}
