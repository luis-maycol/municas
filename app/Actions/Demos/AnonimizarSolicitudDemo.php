<?php

namespace App\Actions\Demos;

use App\Models\SolicitudDemo;
use App\Models\User;
use App\Services\Auditor;
use App\Services\RelojDeBaseDeDatos;

/**
 * Anonimiza una solicitud de demo (FR-022, FR-022a, R-27): vacía nombre, cargo, correo,
 * celular y mensaje y fija `anonimizada_en` con la hora de la BD; conserva la municipalidad
 * declarada, las fechas, el estado y la nota. Es irreversible e idempotente: la sentencia
 * condicional sobre `anonimizada_en IS NULL` hace que una segunda llamada no cambie nada.
 */
class AnonimizarSolicitudDemo
{
    public function __construct(
        private readonly Auditor $auditor,
        private readonly RelojDeBaseDeDatos $reloj,
    ) {}

    /**
     * `$auditar` en falso: el descarte y la tarea programada auditan con su propia acción.
     *
     * @return bool falso si ya estaba anonimizada
     */
    public function ejecutar(SolicitudDemo $solicitud, ?User $actor = null, bool $auditar = true): bool
    {
        $filas = SolicitudDemo::query()
            ->whereKey($solicitud->id)
            ->whereNull('anonimizada_en')
            ->update([
                ...array_fill_keys(SolicitudDemo::CAMPOS_DE_CONTACTO, null),
                'anonimizada_en' => $this->reloj->ahora()->format('Y-m-d H:i:s.u'),
            ]);

        if ($filas === 0) {
            return false;
        }

        $solicitud->refresh();

        if ($auditar) {
            $this->auditor->registrar('demo.anonimizada', $solicitud, ['solicitud_id' => $solicitud->id], actor: $actor);
        }

        return true;
    }
}
