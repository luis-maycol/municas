<?php

namespace App\Services;

use App\Enums\CriterioEntrevista;
use InvalidArgumentException;

/**
 * Los cuatro puntajes de una entrevista, en centésimas enteras (R-102, FR-011): nunca `float`.
 * Convierte el texto que escribe el miembro («12,5» o «12.5») y da el formato de lectura
 * («12,50») que usan los mensajes.
 */
final readonly class PuntajesDeEntrevista
{
    /**
     * @param  array<string, int>  $centesimas  por valor de `CriterioEntrevista`
     */
    public function __construct(public array $centesimas)
    {
        foreach (CriterioEntrevista::cases() as $criterio) {
            if (! isset($centesimas[$criterio->value])) {
                throw new InvalidArgumentException("Falta el puntaje del criterio {$criterio->value}.");
            }
        }
    }

    public function de(CriterioEntrevista $criterio): int
    {
        return $this->centesimas[$criterio->value];
    }

    public function suma(): int
    {
        return array_sum($this->centesimas);
    }

    /**
     * Texto de un puntaje a centésimas, o `null` si no es un número no negativo con a lo sumo dos
     * decimales (coma o punto).
     */
    public static function convertir(mixed $texto): ?int
    {
        if (is_int($texto) || is_float($texto)) {
            $texto = (string) $texto;
        }

        if (! is_string($texto) || preg_match('/^(\d{1,7})(?:[.,](\d{1,2}))?$/', trim($texto), $partes) !== 1) {
            return null;
        }

        return (int) $partes[1] * 100 + (int) str_pad($partes[2] ?? '', 2, '0');
    }

    /**
     * Decimal de la base («50.00») a centésimas.
     */
    public static function desdeDecimal(string $decimal): int
    {
        return self::convertir($decimal) ?? throw new InvalidArgumentException("«{$decimal}» no es un decimal con dos decimales.");
    }

    /**
     * Centésimas como se leen en pantalla: «12,50».
     */
    public static function formatear(int $centesimas): string
    {
        return intdiv($centesimas, 100).','.str_pad((string) ($centesimas % 100), 2, '0', STR_PAD_LEFT);
    }
}
