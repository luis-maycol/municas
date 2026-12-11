<?php

namespace App\Services;

use App\Jobs\Concerns\ConTenant;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\User;
use LogicException;

/**
 * Cuentas de los postulantes a quienes van los avisos por correo (feature 007, R-130). La cuenta
 * es global (`tenant_id` nulo, R-01): con la municipalidad fijada, el Global Scope de User la
 * ocultaría. Por eso se lee en el contexto global declarado de ConTenant (`contextoGlobal`), que
 * limpia la municipalidad y la restaura en un `finally` aunque la lectura falle.
 *
 * Solo recibe postulaciones de la municipalidad actual, leídas con su Global Scope: de ellas
 * salen los `postulante_id`, así que nunca lee una cuenta que esa municipalidad no tenga entre
 * sus postulantes. Omite las cuentas anonimizadas o sin correo.
 */
class CuentasDePostulantes
{
    use ConTenant;

    public function __construct(private readonly MunicipalidadActual $municipalidadActual)
    {
        $this->contextoGlobal = true;
    }

    /**
     * La cuenta del postulante de cada postulación, por `postulacion_id`.
     *
     * @param  iterable<Postulacion>  $postulaciones
     * @return array<int, User>
     *
     * @throws LogicException si no hay municipalidad fijada o una postulación es de otra
     */
    public function dePostulaciones(iterable $postulaciones): array
    {
        $tenantId = $this->municipalidadActual->id();
        $postulantes = [];

        foreach ($postulaciones as $postulacion) {
            if ($tenantId === null || $postulacion->tenant_id !== $tenantId) {
                throw new LogicException('Las cuentas de los postulantes solo se leen para postulaciones de la municipalidad actual.');
            }

            $postulantes[$postulacion->id] = $postulacion->postulante_id;
        }

        if ($postulantes === []) {
            return [];
        }

        $cuentas = $this->ejecutarEnSuContexto(fn (): array => Postulante::query()
            ->useWritePdo()
            ->whereKey(array_values(array_unique($postulantes)))
            ->with('user')
            ->get(['id', 'user_id'])
            ->mapWithKeys(fn (Postulante $postulante): array => [$postulante->id => $postulante->user])
            ->all());

        $porPostulacion = [];

        foreach ($postulantes as $postulacionId => $postulanteId) {
            $cuenta = $cuentas[$postulanteId] ?? null;

            if ($cuenta !== null && $cuenta->email !== null && $cuenta->anonimizado_en === null) {
                $porPostulacion[$postulacionId] = $cuenta->withoutRelations();
            }
        }

        return $porPostulacion;
    }

    /**
     * La cuenta del postulante de una postulación de la municipalidad actual, o nula si está
     * anonimizada o sin correo.
     */
    public function cuentaDe(Postulacion $postulacion): ?User
    {
        return $this->dePostulaciones([$postulacion])[$postulacion->id] ?? null;
    }
}
