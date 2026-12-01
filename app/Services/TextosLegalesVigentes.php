<?php

namespace App\Services;

use App\Enums\ClaveTextoLegal;
use App\Models\Municipalidad;
use App\Models\TextoLegal;

/**
 * Textos legales vigentes para una municipalidad (FR-019, FR-020, FR-022, R-89). Por cada clave
 * toma la versión de mayor `vigente_desde` que ya empezó según la hora de la BD (nunca la de
 * PHP), reemplaza `{municipalidad}` por la razón social y calcula el SHA-256 del texto rellenado.
 * Devuelve las declaraciones de ley en el orden de `ClaveTextoLegal`, con el consentimiento al
 * final.
 */
class TextosLegalesVigentes
{
    public function __construct(private readonly RelojDeBaseDeDatos $reloj) {}

    /**
     * @return list<TextoLegalRellenado>
     */
    public function vigentes(Municipalidad $municipalidad): array
    {
        $porClave = TextoLegal::query()
            ->where('vigente_desde', '<=', $this->reloj->expresionAhora())
            ->orderByDesc('vigente_desde')
            ->orderByDesc('id')
            ->get()
            ->unique(fn (TextoLegal $texto): string => $texto->clave->value)
            ->keyBy(fn (TextoLegal $texto): string => $texto->clave->value);

        $vigentes = [];

        foreach (ClaveTextoLegal::cases() as $clave) {
            $texto = $porClave->get($clave->value);

            if ($texto === null) {
                continue;
            }

            $contenido = str_replace('{municipalidad}', $municipalidad->razon_social, $texto->contenido);

            $vigentes[] = new TextoLegalRellenado(
                id: $texto->id,
                clave: $clave,
                version: $texto->version,
                titulo: $texto->titulo,
                contenido: $contenido,
                sha256: hash('sha256', $contenido),
            );
        }

        return $vigentes;
    }
}
