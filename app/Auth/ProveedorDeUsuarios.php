<?php

namespace App\Auth;

use App\Services\MunicipalidadActual;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use SensitiveParameter;

/**
 * Recupera usuarios antes de conocer la municipalidad (login, sesión, remember token y
 * restablecimiento de contraseña) dentro de un contexto global declarado (FR-015a, R-03).
 *
 * MunicipalidadActual se resuelve en cada llamada: el proveedor vive tanto como el AuthManager
 * y la instancia `scoped` cambia en cada petición y en cada job.
 */
class ProveedorDeUsuarios extends EloquentUserProvider
{
    /**
     * @param  mixed  $identifier
     * @return (Authenticatable&Model)|null
     */
    public function retrieveById($identifier)
    {
        return app(MunicipalidadActual::class)->sinAislamiento(fn () => parent::retrieveById($identifier));
    }

    /**
     * @param  mixed  $identifier
     * @param  string  $token
     * @return (Authenticatable&Model)|null
     */
    public function retrieveByToken($identifier, #[SensitiveParameter] $token)
    {
        return app(MunicipalidadActual::class)->sinAislamiento(fn () => parent::retrieveByToken($identifier, $token));
    }

    /**
     * @param  Authenticatable&Model  $user
     * @param  string  $token
     */
    public function updateRememberToken(Authenticatable $user, #[SensitiveParameter] $token): void
    {
        app(MunicipalidadActual::class)->sinAislamiento(fn () => parent::updateRememberToken($user, $token));
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @return (Authenticatable&Model)|null
     */
    public function retrieveByCredentials(#[SensitiveParameter] array $credentials)
    {
        return app(MunicipalidadActual::class)->sinAislamiento(fn () => parent::retrieveByCredentials($credentials));
    }
}
