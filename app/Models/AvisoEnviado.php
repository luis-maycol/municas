<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Concerns\GuardaMicrosegundos;
use App\Enums\TipoAviso;
use Carbon\CarbonImmutable;
use Database\Factories\AvisoEnviadoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aviso por correo reclamado y, luego, enviado (FR-010, FR-011, R-119). No guarda el contenido
 * ni la dirección. Lo escribe solo `RegistroDeAvisos`: la fila nace con `insertOrIgnore` (sin
 * eventos de modelo, con `tenant_id` explícito) y la única actualización es `enviado_en`.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $postulacion_id
 * @property TipoAviso $tipo
 * @property int $referencia
 * @property string $notificacion_id
 * @property CarbonImmutable|null $enviado_en
 * @property CarbonImmutable|null $created_at
 * @property-read Municipalidad $municipalidad
 * @property-read Postulacion $postulacion
 */
#[Table('avisos_enviados')]
#[Fillable([])]
class AvisoEnviado extends Model
{
    /** @use HasFactory<AvisoEnviadoFactory> */
    use BelongsToTenant, GuardaMicrosegundos, HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoAviso::class,
            'referencia' => 'integer',
            'enviado_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Postulacion, $this>
     */
    public function postulacion(): BelongsTo
    {
        return $this->belongsTo(Postulacion::class);
    }
}
