<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Concerns\GuardaMicrosegundos;
use App\Enums\CargoComite;
use Carbon\CarbonImmutable;
use Database\Factories\ComiteMiembroFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Miembro del comité de selección (FR-013, FR-014, R-75). `reemplazado_en` nulo = vigente; un
 * reemplazo cierra la fila y crea otra, así se conserva el historial. El portal no lo expone.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $convocatoria_id
 * @property int $user_id
 * @property CargoComite $cargo
 * @property string $resolucion_numero
 * @property CarbonImmutable $resolucion_fecha
 * @property CarbonImmutable|null $reemplazado_en
 * @property-read string|null $cargo_vigente
 * @property-read int|null $usuario_vigente
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Municipalidad $municipalidad
 * @property-read Convocatoria $convocatoria
 * @property-read User $usuario
 */
#[Table('comite_miembros')]
#[Fillable(['user_id', 'cargo', 'resolucion_numero', 'resolucion_fecha'])]
class ComiteMiembro extends Model
{
    /** @use HasFactory<ComiteMiembroFactory> */
    use BelongsToTenant, GuardaMicrosegundos, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cargo' => CargoComite::class,
            'resolucion_fecha' => 'immutable_date',
            'reemplazado_en' => 'immutable_datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
