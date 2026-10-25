<?php

namespace App\Models;

use App\Concerns\GuardaMicrosegundos;
use Carbon\CarbonImmutable;
use Database\Factories\CambioCorreoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Cambio de correo pendiente de confirmar: `users.email` no cambia hasta que se confirma con
 * el token (FR-010b). Global: sin tenant.
 *
 * @property int $id
 * @property int $user_id
 * @property string $email_nuevo
 * @property string $token_hash
 * @property CarbonImmutable $vence_en
 * @property CarbonImmutable|null $confirmado_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
#[Table('cambios_correo')]
#[Fillable(['email_nuevo', 'token_hash', 'vence_en'])]
#[Hidden(['token_hash'])]
class CambioCorreo extends Model
{
    /** @use HasFactory<CambioCorreoFactory> */
    use GuardaMicrosegundos, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'vence_en' => 'immutable_datetime',
            'confirmado_en' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
