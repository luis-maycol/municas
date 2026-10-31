<?php

namespace App\Actions\Municipalidades;

use App\Actions\Invitaciones\EmitirInvitacion;
use App\Enums\EstadoMunicipalidad;
use App\Enums\PeriodoContratado;
use App\Enums\Rol;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Services\Auditor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Da de alta una municipalidad con su logo y emite la invitación de su primer RRHH (FR-001,
 * FR-001a, FR-006, R-07). Todo ocurre en una transacción; si algo falla, el logo ya guardado
 * se elimina. La invitación y la auditoría llevan el `tenant_id` de la nueva municipalidad.
 */
class RegistrarMunicipalidad
{
    public function __construct(
        private readonly EmitirInvitacion $emitirInvitacion,
        private readonly AsignarPlan $asignarPlan,
        private readonly Auditor $auditor,
    ) {}

    /**
     * @param  array{razon_social: string, ruc: string, ubigeo: string, tipo: string, slug: string, plan_id: int, periodo: PeriodoContratado, admin_nombre: string, admin_email: string}  $datos
     */
    public function ejecutar(array $datos, ?UploadedFile $logo = null): Municipalidad
    {
        $disco = Storage::disk(config()->string('filesystems.default'));
        $rutaDelLogo = null;

        try {
            return DB::transaction(function () use ($datos, $logo, $disco, &$rutaDelLogo): Municipalidad {
                $municipalidad = new Municipalidad([
                    'razon_social' => $datos['razon_social'],
                    'ruc' => $datos['ruc'],
                    'ubigeo' => $datos['ubigeo'],
                    'tipo' => $datos['tipo'],
                ]);
                $municipalidad->forceFill([
                    'slug' => $datos['slug'],
                    'estado' => EstadoMunicipalidad::Activa,
                ]);
                $this->asignarPlan->ejecutar($municipalidad, Plan::query()->findOrFail($datos['plan_id']), $datos['periodo'], 'alta');

                if ($logo !== null) {
                    $rutaDelLogo = $disco->putFileAs(
                        "logos/{$municipalidad->id}",
                        $logo,
                        Str::uuid()->toString().'.'.$logo->extension(),
                    ) ?: null;
                    $municipalidad->update(['logo_ruta' => $rutaDelLogo]);
                }

                $this->auditor->registrar('municipalidad.registrada', $municipalidad, [
                    'razon_social' => $municipalidad->razon_social,
                    'ruc' => $municipalidad->ruc,
                    'slug' => $municipalidad->slug,
                    'plan_id' => $municipalidad->plan_id,
                ]);

                $this->emitirInvitacion->ejecutar(
                    $municipalidad,
                    $datos['admin_email'],
                    $datos['admin_nombre'],
                    Rol::Rrhh,
                );

                return $municipalidad;
            });
        } catch (Throwable $excepcion) {
            if ($rutaDelLogo !== null) {
                $disco->delete($rutaDelLogo);
            }

            throw $excepcion;
        }
    }
}
