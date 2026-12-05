<?php

namespace App\Models;

use App\Concerns\GuardaMicrosegundos;
use App\Enums\ClaveTextoLegal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Texto legal versionado de la plataforma, sin tenant (FR-019, FR-020, FR-022, R-89). Lo carga
 * una migración de datos desde database/data/textos-legales; una versión publicada nunca se
 * edita. El consentimiento lleva el marcador `{municipalidad}`, que `TextosLegalesVigentes`
 * reemplaza por la razón social antes de mostrarlo y de calcular la huella de lo aceptado.
 *
 * @property int $id
 * @property ClaveTextoLegal $clave
 * @property string $version
 * @property string $titulo
 * @property string $contenido
 * @property string $sha256
 * @property CarbonImmutable $vigente_desde
 */
#[Table('textos_legales')]
#[Fillable(['clave', 'version', 'titulo', 'contenido', 'sha256', 'vigente_desde'])]
class TextoLegal extends Model
{
    use GuardaMicrosegundos;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'clave' => ClaveTextoLegal::class,
            'vigente_desde' => 'immutable_datetime',
        ];
    }
}
