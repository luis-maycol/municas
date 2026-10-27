<?php

namespace App\Models;

use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Plan comercial de la plataforma. Es global: no pertenece a ningún tenant.
 *
 * @property int $id
 * @property string $nombre
 * @property int $max_convocatorias_activas
 * @property int $max_usuarios
 * @property int $max_almacenamiento_mb
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('planes')]
#[Fillable(['nombre', 'max_convocatorias_activas', 'max_usuarios', 'max_almacenamiento_mb'])]
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    /**
     * Los límites llegan del formulario como texto: así se guardan y se auditan como enteros.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'max_convocatorias_activas' => 'integer',
            'max_usuarios' => 'integer',
            'max_almacenamiento_mb' => 'integer',
        ];
    }

    /**
     * @return HasMany<Municipalidad, $this>
     */
    public function municipalidades(): HasMany
    {
        return $this->hasMany(Municipalidad::class);
    }
}
