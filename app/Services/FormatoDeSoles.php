<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Formato único de montos en soles (R-21): céntimos enteros con IGV incluido, mostrados con
 * coma para miles y punto decimal, como el SIAF y las órdenes de servicio. Todo se hace con
 * enteros y cadenas, nunca con `float`. Espejo en `resources/js/lib/moneda.ts`.
 */
class FormatoDeSoles
{
    /**
     * «S/ 2,900.00».
     */
    public static function formatear(int $centimos): string
    {
        return 'S/ '.self::miles(intdiv($centimos, 100)).'.'.self::centimos($centimos);
    }

    /**
     * Remuneración mensual de un puesto CAS: mismo formato, «S/ 2,500.00». Es un sueldo, no un
     * precio de MuniCAS, así que no lleva la nota «incluye IGV» de los planes. Espejo de
     * `formatearRemuneracion()` de resources/js/lib/moneda.ts; lo usa el asistente (feature 007).
     */
    public static function remuneracion(int $centimos): string
    {
        return self::formatear($centimos);
    }

    /**
     * Variante de la landing: «S/ 2,900» si los céntimos son 0; si no, igual que formatear().
     */
    public static function formatearCorto(int $centimos): string
    {
        if ($centimos % 100 === 0) {
            return 'S/ '.self::miles(intdiv($centimos, 100));
        }

        return self::formatear($centimos);
    }

    /**
     * Convierte soles escritos con coma o punto decimal («1680», «1680.5», «1680,50») a céntimos.
     *
     * @throws InvalidArgumentException si no es un monto no negativo con a lo sumo dos decimales.
     */
    public static function aCentimos(string $soles): int
    {
        $normalizado = str_replace(',', '.', (string) preg_replace('/\s+/u', '', $soles));

        if (preg_match('/^\d{1,7}(\.\d{1,2})?$/', $normalizado) !== 1) {
            throw new InvalidArgumentException('El monto debe estar en soles, con a lo sumo dos decimales.');
        }

        [$entero, $decimales] = array_pad(explode('.', $normalizado), 2, '');

        return (int) $entero * 100 + (int) str_pad($decimales, 2, '0');
    }

    private static function miles(int $soles): string
    {
        return strrev(implode(',', str_split(strrev((string) $soles), 3)));
    }

    private static function centimos(int $centimos): string
    {
        return str_pad((string) ($centimos % 100), 2, '0', STR_PAD_LEFT);
    }
}
