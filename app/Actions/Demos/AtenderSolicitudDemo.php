<?php

namespace App\Actions\Demos;

use App\Enums\EstadoSolicitudDemo;
use App\Models\SolicitudDemo;
use App\Models\User;
use App\Services\Auditor;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Marca como atendida una solicitud de demo pendiente, con una nota opcional (FR-020, R-26).
 * La sentencia condicional `WHERE estado = 'pendiente'` resuelve las acciones simultáneas sin
 * bloquear filas. Una anonimizada que sigue pendiente también puede atenderse.
 */
class AtenderSolicitudDemo
{
    public function __construct(
        private readonly Auditor $auditor,
        private readonly RelojDeBaseDeDatos $reloj,
    ) {}

    /**
     * @throws ValidationException si ya no está pendiente
     */
    public function ejecutar(SolicitudDemo $solicitud, ?string $nota, User $superAdmin): void
    {
        DB::transaction(function () use ($solicitud, $nota, $superAdmin): void {
            $filas = SolicitudDemo::query()
                ->whereKey($solicitud->id)
                ->where('estado', EstadoSolicitudDemo::Pendiente)
                ->update([
                    'estado' => EstadoSolicitudDemo::Atendida,
                    'atendida_por' => $superAdmin->id,
                    'atendida_en' => $this->reloj->ahora()->format('Y-m-d H:i:s.u'),
                    'nota' => $nota,
                ]);

            if ($filas === 0) {
                throw ValidationException::withMessages(['estado' => 'Esta solicitud ya no está pendiente.']);
            }

            $this->auditor->registrar('demo.atendida', $solicitud->refresh(), ['solicitud_id' => $solicitud->id], actor: $superAdmin);
        });
    }
}
