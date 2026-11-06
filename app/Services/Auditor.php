<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\Municipalidad;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Único punto que escribe en `auditorias` (FR-018, R-11). Quita secretos del `detalle` y
 * enmascara todo DNI antes de insertar, de modo que ninguna fila guarda un DNI completo
 * (FR-019).
 */
class Auditor
{
    /** Claves del `detalle` que nunca se guardan. */
    private const CLAVES_PROHIBIDAS = ['token', 'token_hash', 'password'];

    /** Claves con el valor antes/después de una corrección de identidad. */
    private const CLAVES_DE_CORRECCION = ['antes', 'despues', 'valor_actual', 'valor_solicitado'];

    public function __construct(private readonly MunicipalidadActual $municipalidadActual) {}

    /**
     * `tenant_id`: el de la municipalidad actual; en contexto global, el `$tenantId` explícito
     * o el que se deriva del sujeto; nulo solo en acciones de plataforma puras.
     * `$actor`: quien ejecuta la acción cuando aún no hay sesión (p. ej. al aceptar una
     * invitación); por omisión, el usuario autenticado. `$sinActor`: acción anónima aunque
     * haya sesión (p. ej. la solicitud de demo desde la landing, R-26).
     *
     * @param  array<string, mixed>  $detalle
     */
    public function registrar(string $accion, ?Model $sujeto, array $detalle = [], ?int $tenantId = null, ?User $actor = null, bool $sinActor = false): void
    {
        $auditoria = new Auditoria([
            'actor_id' => match (true) {
                $sinActor => null,
                $actor !== null => $actor->id,
                default => auth()->id(),
            },
            'accion' => $accion,
            'sujeto_tipo' => $sujeto?->getMorphClass(),
            'sujeto_id' => $sujeto?->getKey(),
            'detalle' => $detalle === [] ? null : $this->depurar($detalle),
        ]);

        $auditoria->setAttribute('tenant_id', $this->municipalidadActual->id() ?? $tenantId ?? $this->tenantDelSujeto($sujeto));
        $auditoria->save();
    }

    private function tenantDelSujeto(?Model $sujeto): ?int
    {
        if ($sujeto instanceof Municipalidad) {
            return $sujeto->id;
        }

        // Los modelos globales (p. ej. Plan) no tienen la columna: leerla fallaría en modo estricto.
        $tenantId = $sujeto?->getAttributes()['tenant_id'] ?? null;

        return is_int($tenantId) ? $tenantId : null;
    }

    /**
     * @param  array<string, mixed>  $detalle
     * @return array<string, mixed>
     */
    private function depurar(array $detalle): array
    {
        $esCorreccionDeDni = ($detalle['campo'] ?? null) === 'dni';
        $depurado = [];

        foreach ($detalle as $clave => $valor) {
            if (in_array($clave, self::CLAVES_PROHIBIDAS, true) || str_starts_with($clave, 'two_factor_')) {
                continue;
            }

            if (is_array($valor)) {
                $valor = $this->depurar($valor);
            }

            $esDni = $clave === 'dni' || ($esCorreccionDeDni && in_array($clave, self::CLAVES_DE_CORRECCION, true));
            $depurado[$clave] = $esDni ? $this->enmascararDni($valor) : $valor;
        }

        return $depurado;
    }

    private function enmascararDni(mixed $valor): mixed
    {
        if (is_array($valor)) {
            return array_map($this->enmascararDni(...), $valor);
        }

        if (! is_string($valor) && ! is_int($valor)) {
            return $valor;
        }

        return '****'.substr((string) $valor, -4);
    }
}
