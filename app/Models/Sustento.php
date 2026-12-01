<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Concerns\GuardaMicrosegundos;
use App\Enums\EstadoSustento;
use App\Enums\TipoBonificacion;
use Carbon\CarbonImmutable;
use Database\Factories\SustentoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Metadatos de un PDF del postulante (FR-014 a FR-017, R-87, Regla 4): la clave del objeto en el
 * disco `archivos`, el tamaño y el SHA-256 declarados por el navegador y, tras verificarlo, los
 * reales. El archivo nunca pasa por PHP ni se guarda en MySQL. Sustenta un requisito o una
 * bonificación, nunca ambos. `clave`, `estado`, los datos reales y las fechas solo los escriben
 * las acciones de subida y `VerificarSustento`. Un sustento usado por una versión nunca se
 * modifica.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $postulacion_id
 * @property int|null $requisito_id
 * @property TipoBonificacion|null $bonificacion
 * @property string $nombre
 * @property string $clave
 * @property int $tamano_declarado_bytes
 * @property string $sha256_declarado
 * @property EstadoSustento $estado
 * @property int|null $tamano_bytes
 * @property string|null $sha256
 * @property int|null $paginas
 * @property string|null $motivo_rechazo
 * @property CarbonImmutable|null $subido_en
 * @property CarbonImmutable|null $verificado_en
 * @property CarbonImmutable|null $desvinculado_en
 * @property CarbonImmutable|null $borrado_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Municipalidad $municipalidad
 * @property-read Postulacion $postulacion
 * @property-read Requisito|null $requisito
 * @property-read Collection<int, VersionPostulacion> $versiones
 */
#[Table('sustentos')]
#[Fillable(['requisito_id', 'bonificacion', 'nombre', 'tamano_declarado_bytes', 'sha256_declarado'])]
class Sustento extends Model
{
    /** @use HasFactory<SustentoFactory> */
    use BelongsToTenant, GuardaMicrosegundos, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bonificacion' => TipoBonificacion::class,
            'estado' => EstadoSustento::class,
            'tamano_declarado_bytes' => 'integer',
            'tamano_bytes' => 'integer',
            'paginas' => 'integer',
            'subido_en' => 'immutable_datetime',
            'verificado_en' => 'immutable_datetime',
            'desvinculado_en' => 'immutable_datetime',
            'borrado_en' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Postulacion, $this>
     */
    public function postulacion(): BelongsTo
    {
        return $this->belongsTo(Postulacion::class);
    }

    /**
     * @return BelongsTo<Requisito, $this>
     */
    public function requisito(): BelongsTo
    {
        return $this->belongsTo(Requisito::class);
    }

    /**
     * Versiones enviadas que incluyen este sustento (`version_sustento`).
     *
     * @return BelongsToMany<VersionPostulacion, $this>
     */
    public function versiones(): BelongsToMany
    {
        return $this->belongsToMany(VersionPostulacion::class, 'version_sustento', 'sustento_id', 'version_postulacion_id');
    }
}
