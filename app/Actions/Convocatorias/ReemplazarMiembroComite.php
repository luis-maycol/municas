<?php

namespace App\Actions\Convocatorias;

use App\Enums\CargoComite;
use App\Models\ComiteMiembro;
use App\Models\Convocatoria;
use App\Services\Auditor;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reemplaza un miembro del comité después de publicar (FR-014, R-75): en la misma transacción
 * cierra la fila vigente del cargo con `reemplazado_en` (hora de la BD) y crea la nueva con su
 * resolución. El historial se conserva; los `UNIQUE` de vigentes siguen valiendo.
 */
class ReemplazarMiembroComite
{
    public const string YA_EN_OTRO_CARGO = 'Esa persona ya integra el comité en otro cargo.';

    public const string MISMO_MIEMBRO = 'Esa persona ya ocupa este cargo.';

    public function __construct(
        private readonly Auditor $auditor,
        private readonly GuardaDeConvocatoria $guarda,
        private readonly RelojDeBaseDeDatos $reloj,
    ) {}

    /**
     * @throws ValidationException
     */
    public function ejecutar(Convocatoria $convocatoria, CargoComite $cargo, int $usuarioId, string $resolucionNumero, string $resolucionFecha, int $version): ComiteMiembro
    {
        return DB::transaction(function () use ($convocatoria, $cargo, $usuarioId, $resolucionNumero, $resolucionFecha, $version): ComiteMiembro {
            $this->guarda->paraReemplazarComite($convocatoria, $version);

            $vigentes = ComiteMiembro::query()->where('convocatoria_id', $convocatoria->id)->whereNull('reemplazado_en')->get();
            $anterior = $vigentes->first(fn (ComiteMiembro $miembro): bool => $miembro->cargo === $cargo);

            if ($anterior?->user_id === $usuarioId) {
                throw ValidationException::withMessages(['user_id' => self::MISMO_MIEMBRO]);
            }

            if ($vigentes->contains(fn (ComiteMiembro $miembro): bool => $miembro->user_id === $usuarioId)) {
                throw ValidationException::withMessages(['user_id' => self::YA_EN_OTRO_CARGO]);
            }

            if ($anterior !== null) {
                ComiteMiembro::query()->whereKey($anterior->id)->whereNull('reemplazado_en')->update(['reemplazado_en' => $this->reloj->expresionAhora()]);
            }

            $nuevo = $convocatoria->miembrosComite()->create([
                'user_id' => $usuarioId,
                'cargo' => $cargo,
                'resolucion_numero' => $resolucionNumero,
                'resolucion_fecha' => $resolucionFecha,
            ]);

            $this->auditor->registrar('comite.miembro_reemplazado', $convocatoria, [
                'cargo' => $cargo->value,
                'anterior_user_id' => $anterior?->user_id,
                'nuevo_user_id' => $usuarioId,
            ]);

            return $nuevo;
        });
    }
}
