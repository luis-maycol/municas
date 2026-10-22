<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Identificador corto de la municipalidad en la URL: `[a-z0-9-]{3,40}` y fuera de la lista
 * de primeros segmentos reservados por la plataforma (`municas.slugs_reservados`).
 */
class SlugMunicipalidad implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^[a-z0-9-]{3,40}$/', $value) !== 1) {
            $fail('El identificador corto debe tener de 3 a 40 caracteres, solo minúsculas, números y guiones.');

            return;
        }

        if (in_array($value, config('municas.slugs_reservados'), true)) {
            $fail('Ese identificador corto está reservado por la plataforma; elija otro.');
        }
    }
}
