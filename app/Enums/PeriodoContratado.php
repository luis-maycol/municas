<?php

namespace App\Enums;

enum PeriodoContratado: string
{
    case Mensual = 'mensual';
    case Trimestral = 'trimestral';
    case Anual = 'anual';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Mensual => 'Mensual',
            self::Trimestral => 'Trimestral',
            self::Anual => 'Anual',
        };
    }

    /**
     * Meses que cubre un pago del periodo.
     */
    public function meses(): int
    {
        return match ($this) {
            self::Mensual => 1,
            self::Trimestral => 3,
            self::Anual => 12,
        };
    }

    /**
     * Pagos del periodo que caben en un año.
     */
    public function factorAnual(): int
    {
        return match ($this) {
            self::Mensual => 12,
            self::Trimestral => 4,
            self::Anual => 1,
        };
    }

    /**
     * Columna de `planes` que guarda el precio del periodo, en céntimos.
     */
    public function columnaDePrecio(): string
    {
        return match ($this) {
            self::Mensual => 'precio_mensual_centimos',
            self::Trimestral => 'precio_trimestral_centimos',
            self::Anual => 'precio_anual_centimos',
        };
    }
}
