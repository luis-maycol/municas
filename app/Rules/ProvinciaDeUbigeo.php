<?php

namespace App\Rules;

use App\Models\Provincia;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * La provincia del ubigeo (sus 4 primeros dígitos) debe existir en el catálogo del INEI
 * (FR-030, R-62). Va junto a `Ubigeo`, que ya comprobó el formato: con un valor mal formado
 * no se pronuncia, para no repetir el error.
 */
class ProvinciaDeUbigeo implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^\d{6}$/', $value) !== 1) {
            return;
        }

        if (! Provincia::query()->whereKey(substr($value, 0, 4))->exists()) {
            $fail('La provincia del ubigeo no está en el catálogo del INEI.');
        }
    }
}
