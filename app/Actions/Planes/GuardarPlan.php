<?php

namespace App\Actions\Planes;

use App\Models\Plan;
use App\Services\Auditor;
use App\Services\CatalogoDePlanes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crea o edita un plan (FR-001, FR-001a, FR-005, FR-008, R-22). La edición usa bloqueo
 * optimista: solo actualiza si la `version` sigue siendo la que leyó el formulario. A lo sumo
 * un plan visible es el recomendado: marcar uno quita la marca al anterior en la misma
 * transacción, y ocultarlo se la quita. La auditoría es de plataforma (`tenant_id` nulo) y
 * nunca guarda `version` ni `recomendado_unico`.
 *
 * @phpstan-type DatosDePlan array{nombre: string, descripcion: string, max_convocatorias_activas: int, max_usuarios: int, max_almacenamiento_mb: int, precio_mensual_centimos: int, precio_trimestral_centimos: int, precio_anual_centimos: int, visible?: bool, recomendado?: bool, orden?: int}
 */
class GuardarPlan
{
    /** Campos editables que se auditan, en el orden del formulario. */
    private const CAMPOS = [
        'nombre',
        'descripcion',
        'max_convocatorias_activas',
        'max_usuarios',
        'max_almacenamiento_mb',
        'precio_mensual_centimos',
        'precio_trimestral_centimos',
        'precio_anual_centimos',
        'visible',
        'recomendado',
        'orden',
    ];

    public function __construct(
        private readonly Auditor $auditor,
        private readonly CatalogoDePlanes $catalogo,
    ) {}

    /**
     * Sin `$plan` crea uno nuevo: visible, no recomendado y al final de la lista salvo que
     * `$datos` diga otra cosa.
     *
     * @param  DatosDePlan  $datos
     *
     * @throws ValidationException si otra persona guardó el plan después de que se leyó.
     */
    public function ejecutar(array $datos, ?Plan $plan = null, ?int $version = null): Plan
    {
        return DB::transaction(function () use ($datos, $plan, $version): Plan {
            // La landing ve el cambio en su siguiente carga, nunca antes del commit (spec 003,
            // FR-041). Si la transacción se revierte, la caché no se toca.
            DB::afterCommit(fn () => $this->catalogo->olvidarCache());

            return $plan === null
                ? $this->crear($datos)
                : $this->actualizar($plan, $datos, $version ?? $plan->version);
        });
    }

    /**
     * @param  DatosDePlan  $datos
     */
    private function crear(array $datos): Plan
    {
        $datos['visible'] ??= true;
        $datos['recomendado'] = $datos['visible'] && ($datos['recomendado'] ?? false);
        $datos['orden'] ??= min((int) Plan::query()->max('orden') + 1, 65535);

        if ($datos['recomendado']) {
            $this->quitarRecomendadoAlAnterior();
        }

        $plan = Plan::query()->create($datos);

        $this->auditor->registrar('plan.creado', $plan, $plan->only(self::CAMPOS));

        return $plan;
    }

    /**
     * @param  DatosDePlan  $datos
     */
    private function actualizar(Plan $plan, array $datos, int $version): Plan
    {
        $antes = $plan->only(self::CAMPOS);

        if (! ($datos['visible'] ?? $plan->visible)) {
            $datos['recomendado'] = false;
        }

        if (($datos['recomendado'] ?? false) && ! $plan->recomendado) {
            $this->quitarRecomendadoAlAnterior();
        }

        $actualizadas = Plan::query()
            ->whereKey($plan->id)
            ->where('version', $version)
            ->update([...$datos, 'version' => $version + 1]);

        if ($actualizadas === 0) {
            throw ValidationException::withMessages([
                'version' => 'Otra persona cambió este plan mientras lo editabas. Recarga la página para ver los valores actuales.',
            ]);
        }

        $despues = $plan->refresh()->only(self::CAMPOS);
        $modificados = array_keys(array_filter(
            $despues,
            fn (mixed $valor, string $campo): bool => $antes[$campo] !== $valor,
            ARRAY_FILTER_USE_BOTH,
        ));

        $this->auditor->registrar('plan.actualizado', $plan, [
            'antes' => array_intersect_key($antes, array_flip($modificados)),
            'despues' => array_intersect_key($despues, array_flip($modificados)),
        ]);

        return $plan;
    }

    /**
     * La columna generada `recomendado_unico` es `UNIQUE`: la marca anterior se quita antes de
     * poner la nueva. Sube su `version` para que una edición abierta de ese plan no la restaure.
     */
    private function quitarRecomendadoAlAnterior(): void
    {
        $anterior = Plan::query()->where('recomendado', true)->first();

        if ($anterior === null) {
            return;
        }

        Plan::query()->whereKey($anterior->id)->increment('version', 1, ['recomendado' => false]);

        $this->auditor->registrar('plan.actualizado', $anterior, [
            'antes' => ['recomendado' => true],
            'despues' => ['recomendado' => false],
        ]);
    }
}
