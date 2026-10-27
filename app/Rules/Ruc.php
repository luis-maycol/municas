<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * RUC peruano: 11 dígitos, empieza con 20 (persona jurídica) y dígito verificador módulo 11.
 */
class Ruc implements ValidationRule
{
    private const PESOS = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^\d{11}$/', $value) !== 1) {
            $fail('El RUC debe tener exactamente 11 dígitos numéricos.');

            return;
        }

        if (! str_starts_with($value, '20')) {
            $fail('El RUC de una municipalidad debe empezar con 20.');

            return;
        }

        if ((int) $value[10] !== $this->digitoVerificador($value)) {
            $fail('El dígito verificador del RUC no es correcto.');
        }
    }

    private function digitoVerificador(string $ruc): int
    {
        $suma = 0;

        foreach (self::PESOS as $posicion => $peso) {
            $suma += (int) $ruc[$posicion] * $peso;
        }

        return (11 - $suma % 11) % 10;
    }
}
