<?php

namespace App\Rules;

use App\Enums\Rol;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Personal activo (RRHH o evaluador) de la municipalidad actual (FR-013, R-75). Se busca con el
 * Global Scope de `User`: una persona de otra municipalidad no existe para esta regla.
 */
class PersonalActivo implements ValidationRule
{
    public const string MENSAJE = 'Debe ser una persona del personal activo de la municipalidad.';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $existe = (is_int($value) || (is_string($value) && ctype_digit($value)))
            && User::query()
                ->useWritePdo()
                ->whereKey((int) $value)
                ->whereIn('rol', [Rol::Rrhh, Rol::Evaluador])
                ->whereNull('desactivado_en')
                ->exists();

        if (! $existe) {
            $fail(self::MENSAJE);
        }
    }
}
