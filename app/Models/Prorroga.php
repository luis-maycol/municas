<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Concerns\GuardaMicrosegundos;
use Carbon\CarbonImmutable;
use Database\Factories\ProrrogaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Prórroga del cierre de la postulación (FR-022 a FR-024, R-74). La crea solo
 * `RegistrarProrroga`, en la misma transacción que mueve el cierre y publica el comunicado de
 * tipo `prorroga`. El motivo se guarda aquí y no en la auditoría.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $convocatoria_id
 * @property CarbonImmutable $cierre_anterior
 * @property CarbonImmutable $cierre_nuevo
 * @property bool $reapertura
 * @property string $motivo
 * @property int $documento_id
 * @property int $comunicado_id
 * @property int $registrada_por
 * @property CarbonImmutable $registrada_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Municipalidad $municipalidad
 * @property-read Convocatoria $convocatoria
 * @property-read DocumentoConvocatoria $documento
 * @property-read Comunicado $comunicado
 */
#[Table('prorrogas')]
#[Fillable(['cierre_anterior', 'cierre_nuevo', 'reapertura', 'motivo', 'documento_id', 'comunicado_id', 'registrada_por', 'registrada_en'])]
class Prorroga extends Model
{
    /** @use HasFactory<ProrrogaFactory> */
    use BelongsToTenant, GuardaMicrosegundos, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cierre_anterior' => 'immutable_datetime',
            'cierre_nuevo' => 'immutable_datetime',
            'reapertura' => 'boolean',
            'registrada_en' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Convocatoria, $this>
     */
    public function convocatoria(): BelongsTo
    {
        return $this->belongsTo(Convocatoria::class);
    }

    /**
     * @return BelongsTo<DocumentoConvocatoria, $this>
     */
    public function documento(): BelongsTo
    {
        return $this->belongsTo(DocumentoConvocatoria::class, 'documento_id');
    }

    /**
     * @return BelongsTo<Comunicado, $this>
     */
    public function comunicado(): BelongsTo
    {
        return $this->belongsTo(Comunicado::class);
    }
}
