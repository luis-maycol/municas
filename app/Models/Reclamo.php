<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Concerns\GuardaMicrosegundos;
use App\Enums\EstadoReclamo;
use Carbon\CarbonImmutable;
use Database\Factories\ReclamoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Reclamo de un postulante sobre una publicación (FR-030, FR-031). Lo inserta `RegistrarReclamo`
 * con un `INSERT ... SELECT` y lo resuelve `ResolverReclamo` una sola vez con un `UPDATE`
 * condicional. Nada es asignable en masa.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $convocatoria_id
 * @property int $publicacion_id
 * @property int $postulacion_id
 * @property string|null $texto
 * @property CarbonImmutable $presentado_en
 * @property EstadoReclamo $estado
 * @property string|null $respuesta
 * @property int|null $resuelto_por
 * @property CarbonImmutable|null $resuelto_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Municipalidad $municipalidad
 * @property-read Convocatoria $convocatoria
 * @property-read Publicacion $publicacion
 * @property-read Postulacion $postulacion
 * @property-read User|null $resueltoPor
 */
#[Table('reclamos')]
#[Fillable([])]
class Reclamo extends Model
{
    /** @use HasFactory<ReclamoFactory> */
    use BelongsToTenant, GuardaMicrosegundos, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoReclamo::class,
            'presentado_en' => 'immutable_datetime',
            'resuelto_en' => 'immutable_datetime',
        ];
    }

    /**
     * «Reclamo N.° 000123»: como se muestra al postulante y al comité.
     */
    public function numeroVisible(): string
    {
        return 'Reclamo N.° '.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    /**
     * @return BelongsTo<Convocatoria, $this>
     */
    public function convocatoria(): BelongsTo
    {
        return $this->belongsTo(Convocatoria::class);
    }

    /**
     * @return BelongsTo<Publicacion, $this>
     */
    public function publicacion(): BelongsTo
    {
        return $this->belongsTo(Publicacion::class);
    }

    /**
     * @return BelongsTo<Postulacion, $this>
     */
    public function postulacion(): BelongsTo
    {
        return $this->belongsTo(Postulacion::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resueltoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resuelto_por');
    }
}
