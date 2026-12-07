<?php

namespace App\Services;

/**
 * Cuántas postulaciones de una etapa ya están evaluadas, en total y por puesto (FR-020).
 * `ResultadosDeEtapa::completa()` lo arma; sin postulaciones no hay nada que firmar.
 */
final readonly class AvanceDeEtapa
{
    /**
     * @param  array<int, array{cargo: string, total: int, evaluadas: int}>  $porPuesto  por id de puesto
     */
    public function __construct(
        public int $total,
        public int $evaluadas,
        public array $porPuesto,
    ) {}

    public function faltan(): int
    {
        return $this->total - $this->evaluadas;
    }

    public function completa(): bool
    {
        return $this->total > 0 && $this->faltan() === 0;
    }

    /**
     * «Faltan 2 postulaciones: 1 del puesto A y 1 del puesto B.»; vacío si no falta ninguna.
     */
    public function mensajeDeFaltantes(): string
    {
        $faltan = $this->faltan();

        if ($faltan <= 0) {
            return '';
        }

        $partes = [];

        foreach ($this->porPuesto as $puesto) {
            $pendientes = $puesto['total'] - $puesto['evaluadas'];

            if ($pendientes > 0) {
                $partes[] = "{$pendientes} del puesto {$puesto['cargo']}";
            }
        }

        if ($faltan === 1) {
            return 'Falta 1 postulación '.substr($partes[0], strlen('1 ')).'.';
        }

        $ultima = array_pop($partes);
        $lista = $partes === [] ? $ultima : implode(', ', $partes).' y '.$ultima;

        return "Faltan {$faltan} postulaciones: {$lista}.";
    }
}
