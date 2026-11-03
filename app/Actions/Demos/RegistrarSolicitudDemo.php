<?php

namespace App\Actions\Demos;

use App\Enums\EstadoSolicitudDemo;
use App\Models\SolicitudDemo;
use App\Services\Auditor;
use App\Services\MunicipalidadActual;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\DB;

/**
 * Guarda una solicitud de demo válida (FR-017, FR-021, R-26): recepción y aceptación de la
 * política con la hora de la BD, versión vigente de la política y auditoría `demo.recibida`
 * solo con el identificador y sin actor. No envía correos al solicitante (FR-017a).
 *
 * `POST /demo` es público y no tiene contexto: solo la escritura de la auditoría (modelo con
 * tenant, aquí nulo) corre en `sinAislamiento()`; el resto de la petición sigue fallando
 * cerrado (R-32).
 */
class RegistrarSolicitudDemo
{
    public function __construct(
        private readonly Auditor $auditor,
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly MunicipalidadActual $municipalidadActual,
    ) {}

    /**
     * @param  array{nombre: string, cargo: string, municipalidad_declarada: string, correo: string, celular: string|null, mensaje: string}  $datos
     */
    public function ejecutar(array $datos): SolicitudDemo
    {
        return DB::transaction(function () use ($datos): SolicitudDemo {
            $ahora = $this->reloj->ahora();

            $solicitud = new SolicitudDemo($datos);
            $solicitud->forceFill([
                'politica_aceptada_en' => $ahora,
                'politica_version' => (string) config('municas.politica_privacidad_version'),
                'recibida_en' => $ahora,
                'estado' => EstadoSolicitudDemo::Pendiente,
            ])->save();

            $this->municipalidadActual->sinAislamiento(
                fn () => $this->auditor->registrar('demo.recibida', $solicitud, ['solicitud_id' => $solicitud->id], sinActor: true),
            );

            return $solicitud;
        });
    }
}
