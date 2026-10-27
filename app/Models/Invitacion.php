<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Enums\EstadoInvitacion;
use App\Enums\Rol;
use Carbon\CarbonImmutable;
use Database\Factories\InvitacionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Invitación de un solo uso para el personal de una municipalidad (FR-006, FR-007, R-04).
 * Vencida se deriva de `vence_en`; no es un estado guardado.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $email
 * @property string $nombre
 * @property Rol $rol
 * @property string $token_hash
 * @property EstadoInvitacion $estado
 * @property CarbonImmutable $vence_en
 * @property CarbonImmutable|null $usada_en
 * @property int|null $invitado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Municipalidad $municipalidad
 */
#[Table('invitaciones')]
#[Fillable(['email', 'nombre', 'rol', 'token_hash', 'estado', 'vence_en', 'invitado_por'])]
#[Hidden(['token_hash'])]
class Invitacion extends Model
{
    /** @use HasFactory<InvitacionFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rol' => Rol::class,
            'estado' => EstadoInvitacion::class,
            'vence_en' => 'immutable_datetime',
            'usada_en' => 'immutable_datetime',
        ];
    }
}
