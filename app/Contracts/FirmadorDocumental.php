<?php

namespace App\Contracts;

use App\Services\DatosDeConstancia;
use App\Services\SelloDocumental;

/**
 * Puerto de la firma de las constancias (Regla 9, Principio V, R-88). El adaptador por defecto
 * es `SelloIntegridadFirmador` (SHA-256 + QR). Un adaptador de firma digital oficial (p. ej.
 * Firma Perú) implementaría esta misma interfaz; no se integra en esta versión.
 */
interface FirmadorDocumental
{
    public function sellar(DatosDeConstancia $datos): SelloDocumental;

    /**
     * Indica si el sello guardado corresponde a esos datos.
     */
    public function verificar(DatosDeConstancia $datos, string $sello): bool;
}
