<?php

namespace App\Actions\Postulaciones;

use App\Enums\EstadoSustento;
use App\Jobs\VerificarSustento;
use App\Models\Sustento;
use App\Services\RelojDeBaseDeDatos;

/**
 * Segundo paso de la subida (FR-015, R-87): el navegador terminó el `PUT`. El sustento pasa de
 * `pendiente` a `subido` y la verificación corre en la cola `verificacion`; un sustento que ya no
 * está pendiente (doble confirmación) no se toca ni se vuelve a encolar.
 */
class ConfirmarSubidaDeSustento
{
    public function __construct(private readonly RelojDeBaseDeDatos $reloj) {}

    public function ejecutar(Sustento $sustento): Sustento
    {
        $subido = Sustento::query()
            ->whereKey($sustento->id)
            ->where('estado', EstadoSustento::Pendiente)
            ->update(['estado' => EstadoSustento::Subido, 'subido_en' => $this->reloj->expresionAhora()]);

        if ($subido === 1) {
            VerificarSustento::dispatch($sustento->tenant_id, $sustento->id);
        }

        return Sustento::query()->useWritePdo()->findOrFail($sustento->id);
    }
}
