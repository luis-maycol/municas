<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Concerns\GuardaMicrosegundos;
use App\Enums\EstadoPostulacion;
use App\Enums\TipoBonificacion;
use Carbon\CarbonImmutable;
use Database\Factories\PostulacionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Postulación de un postulante a una convocatoria, desde el borrador (FR-006, R-83, R-85). Una
 * sola por convocatoria y postulante (`UNIQUE`). El borrador vive en la propia fila (`puesto_id`
 * y `borrador`); cada envío aceptado es una `VersionPostulacion` inmutable. `estado`,
 * `revision`, las versiones y las fechas de envío no son asignables en masa: solo los escriben
 * las acciones con la guarda de hora de R-84.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $convocatoria_id
 * @property int $postulante_id
 * @property string $codigo
 * @property int $puesto_id
 * @property EstadoPostulacion $estado
 * @property array<string, mixed> $borrador
 * @property int $revision
 * @property int|null $revision_enviada
 * @property int $ultima_version
 * @property int|null $version_vigente_id
 * @property int|null $puesto_vigente_id
 * @property CarbonImmutable|null $primer_envio_en
 * @property CarbonImmutable|null $ultimo_envio_en
 * @property CarbonImmutable|null $retirada_en
 * @property CarbonImmutable|null $datos_suprimidos_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Municipalidad $municipalidad
 * @property-read Convocatoria $convocatoria
 * @property-read Postulante $postulante
 * @property-read Puesto $puesto
 * @property-read Puesto|null $puestoVigente
 * @property-read VersionPostulacion|null $versionVigente
 * @property-read Collection<int, VersionPostulacion> $versiones
 * @property-read Evaluacion|null $evaluacion
 * @property-read Collection<int, Reclamo> $reclamos
 * @property-read Collection<int, Sustento> $sustentos
 */
#[Table('postulaciones')]
#[Fillable(['convocatoria_id', 'postulante_id', 'puesto_id', 'codigo'])]
class Postulacion extends Model
{
    /** @use HasFactory<PostulacionFactory> */
    use BelongsToTenant, GuardaMicrosegundos, HasFactory;

    /** Alfabeto Crockford base32: sin I, L, O ni U, para que el código no se confunda al dictarlo. */
    public const string ALFABETO = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /**
     * Valores de una postulación nueva: borrador vacío, sin revisiones ni versiones.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'estado' => 'borrador',
        'borrador' => '{"respuestas":{},"bonificaciones":[],"declaraciones":[]}',
        'revision' => 0,
        'ultima_version' => 0,
    ];

    /**
     * Código aleatorio de 10 caracteres (unos 50 bits): no se puede adivinar ni recorrer (R-88).
     */
    public static function codigoNuevo(): string
    {
        $codigo = '';

        for ($posicion = 0; $posicion < 10; $posicion++) {
            $codigo .= self::ALFABETO[random_int(0, strlen(self::ALFABETO) - 1)];
        }

        return $codigo;
    }

    /**
     * La postulación del postulante en esa convocatoria, leída del Primary (R-82): la ruta nunca
     * lleva su ID, así que un postulante no puede nombrar la de otro. Lo demás sale de sus
     * relaciones.
     */
    public static function delPostulanteEn(Postulante $postulante, Convocatoria $convocatoria): ?self
    {
        return $convocatoria->postulaciones()->delPostulante($postulante)->useWritePdo()->first();
    }

    /**
     * Solo las postulaciones de ese postulante.
     *
     * @param  Builder<self>  $consulta
     */
    #[Scope]
    protected function delPostulante(Builder $consulta, Postulante $postulante): void
    {
        $consulta->where($this->qualifyColumn('postulante_id'), $postulante->id);
    }

    /**
     * Hay cambios guardados que todavía no se enviaron (R-85).
     */
    public function tieneCambiosSinEnviar(): bool
    {
        return $this->estado === EstadoPostulacion::Enviada && $this->revision > (int) $this->revision_enviada;
    }

    /**
     * El código como se muestra: `XXXXX-XXXXX`.
     */
    public function codigoVisible(): string
    {
        return substr($this->codigo, 0, 5).'-'.substr($this->codigo, 5);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoPostulacion::class,
            'borrador' => 'array',
            'revision' => 'integer',
            'revision_enviada' => 'integer',
            'ultima_version' => 'integer',
            'primer_envio_en' => 'immutable_datetime',
            'ultimo_envio_en' => 'immutable_datetime',
            'retirada_en' => 'immutable_datetime',
            'datos_suprimidos_en' => 'immutable_datetime',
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
     * @return BelongsTo<Postulante, $this>
     */
    public function postulante(): BelongsTo
    {
        return $this->belongsTo(Postulante::class);
    }

    /**
     * Puesto del borrador.
     *
     * @return BelongsTo<Puesto, $this>
     */
    public function puesto(): BelongsTo
    {
        return $this->belongsTo(Puesto::class);
    }

    /**
     * Puesto de la versión vigente, para los conteos y la lista por puesto.
     *
     * @return BelongsTo<Puesto, $this>
     */
    public function puestoVigente(): BelongsTo
    {
        return $this->belongsTo(Puesto::class, 'puesto_vigente_id');
    }

    /**
     * @return BelongsTo<VersionPostulacion, $this>
     */
    public function versionVigente(): BelongsTo
    {
        return $this->belongsTo(VersionPostulacion::class, 'version_vigente_id');
    }

    /**
     * @return HasOne<Evaluacion, $this>
     */
    public function evaluacion(): HasOne
    {
        return $this->hasOne(Evaluacion::class);
    }

    /**
     * @return HasMany<Reclamo, $this>
     */
    public function reclamos(): HasMany
    {
        return $this->hasMany(Reclamo::class);
    }

    /**
     * @return HasMany<VersionPostulacion, $this>
     */
    public function versiones(): HasMany
    {
        return $this->hasMany(VersionPostulacion::class)->orderBy('numero');
    }

    /**
     * @return HasMany<Sustento, $this>
     */
    public function sustentos(): HasMany
    {
        return $this->hasMany(Sustento::class);
    }

    /**
     * Sustentos del borrador: ni desvinculados (quitados o de otro puesto) ni borrados (R-87).
     *
     * @return HasMany<Sustento, $this>
     */
    public function sustentosVinculados(): HasMany
    {
        return $this->sustentos()->whereNull('desvinculado_en')->whereNull('borrado_en')->orderBy('id');
    }

    /**
     * Las bonificaciones que cuentan (FR-018): marcadas en el borrador y todavía activas en la
     * convocatoria. Una que la convocatoria desactivó después de marcarla no se envía.
     *
     * @return list<TipoBonificacion>
     */
    public function bonificacionesDeclaradas(): array
    {
        $marcadas = (array) data_get($this->borrador, 'bonificaciones', []);

        return array_values(array_filter(
            TipoBonificacion::activasEn($this->convocatoria),
            fn (TipoBonificacion $tipo): bool => in_array($tipo->value, $marcadas, true),
        ));
    }

    /**
     * Sustentos vinculados que forman el expediente: los de requisitos y los de las bonificaciones
     * declaradas.
     *
     * @return Collection<int, Sustento>
     */
    public function sustentosDelExpediente(): Collection
    {
        $declaradas = $this->bonificacionesDeclaradas();

        return $this->sustentosVinculados()->get()
            ->filter(fn (Sustento $sustento): bool => $sustento->bonificacion === null || in_array($sustento->bonificacion, $declaradas, true))
            ->values();
    }
}
