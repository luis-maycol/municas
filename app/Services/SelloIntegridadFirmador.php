<?php

namespace App\Services;

use App\Contracts\FirmadorDocumental;

/**
 * Adaptador por defecto de `FirmadorDocumental` (Regla 9, R-86, R-88): el sello es el SHA-256 de
 * `código|número|enviada_en|huella`, con la hora del envío en UTC y microsegundos
 * (`Y-m-d\TH:i:s.u\Z`). Cubre lo que la huella deja fuera porque lo fija la BD al enviar. No es
 * una firma digital oficial: la verificación pública lo recalcula con los datos guardados.
 */
class SelloIntegridadFirmador implements FirmadorDocumental
{
    public function sellar(DatosDeConstancia $datos): SelloDocumental
    {
        return new SelloDocumental(hash('sha256', $this->mensaje($datos)));
    }

    public function verificar(DatosDeConstancia $datos, string $sello): bool
    {
        return hash_equals($this->sellar($datos)->valor, $sello);
    }

    private function mensaje(DatosDeConstancia $datos): string
    {
        return implode('|', [
            $datos->codigo,
            (string) $datos->numero,
            $datos->enviadaEn->setTimezone('UTC')->format('Y-m-d\TH:i:s.u\Z'),
            $datos->huella,
        ]);
    }
}
