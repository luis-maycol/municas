<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Enums\Rol;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * Cuenta autenticable. El personal (rrhh, evaluador) pertenece a una municipalidad;
 * el postulante y el Súper Admin son cuentas globales con `tenant_id` nulo (R-01).
 *
 * @property int $id
 * @property int|null $tenant_id
 * @property Rol $rol
 * @property string $name
 * @property string|null $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $desactivado_en
 * @property string|null $sesiones_invalidadas_en
 * @property Carbon|null $anonimizado_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Municipalidad|null $municipalidad
 * @property-read Postulante|null $postulante
 */
#[Table('users')]
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use BelongsToTenant, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rol' => Rol::class,
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'desactivado_en' => 'datetime',
            'anonimizado_en' => 'datetime',
        ];
    }

    /**
     * El postulante y el Súper Admin se crean sin municipalidad (lo exige el CHECK de users).
     */
    public function exigeTenantNulo(): bool
    {
        $rol = $this->getAttribute('rol');

        return ! ($rol instanceof Rol && $rol->esPersonal());
    }

    /**
     * Datos de identidad de la cuenta de postulante; el personal y el Súper Admin no tienen.
     *
     * @return HasOne<Postulante, $this>
     */
    public function postulante(): HasOne
    {
        return $this->hasOne(Postulante::class);
    }

    public function esSuperAdmin(): bool
    {
        return $this->rol === Rol::SuperAdmin;
    }

    public function esPersonal(): bool
    {
        return $this->rol->esPersonal();
    }

    public function esPostulante(): bool
    {
        return $this->rol === Rol::Postulante;
    }

    /**
     * Una cuenta desactivada pierde el acceso desde su siguiente petición (FR-009).
     */
    public function estaActivo(): bool
    {
        return $this->desactivado_en === null;
    }
}
