<?php

namespace App\Models;

use App\Concerns\GuardaMicrosegundos;
use App\Enums\EstadoSolicitud;
use Carbon\CarbonImmutable;
use Database\Factories\SolicitudCorreccionIdentidadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Solicitud de corrección de DNI, nombres o fecha de nacimiento, revisada por el Súper Admin
 * (FR-010a). Valor actual, valor solicitado y motivo son obligatorios al crearla; quedan
 * nulos solo cuando la anonimización de la cuenta los suprime (R-18). Global: sin tenant.
 *
 * @property int $id
 * @property int $postulante_id
 * @property string $campo
 * @property string|null $valor_actual
 * @property string|null $valor_solicitado
 * @property string|null $motivo
 * @property EstadoSolicitud $estado
 * @property int|null $revisada_por
 * @property CarbonImmutable|null $revisada_en
 * @property string|null $observacion
 * @property CarbonImmutable|null $notificada_en
 * @property CarbonImmutable $revision_vence_en
 * @property CarbonImmutable|null $datos_suprimidos_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Postulante $postulante
 * @property-read User|null $revisor
 */
#[Table('solicitudes_correccion_identidad')]
#[Fillable(['campo', 'valor_actual', 'valor_solicitado', 'motivo', 'estado', 'revision_vence_en'])]
class SolicitudCorreccionIdentidad extends Model
{
    /** @use HasFactory<SolicitudCorreccionIdentidadFactory> */
    use GuardaMicrosegundos, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoSolicitud::class,
            'revisada_en' => 'immutable_datetime',
            'notificada_en' => 'immutable_datetime',
            'revision_vence_en' => 'immutable_datetime',
            'datos_suprimidos_en' => 'immutable_datetime',
        ];
    }

    /**
     * Nombre del dato para los mensajes al ciudadano.
     */
    public function etiquetaDelCampo(): string
    {
        return match ($this->campo) {
            'dni' => 'DNI',
            'nombres' => 'nombres y apellidos',
            'fecha_nacimiento' => 'fecha de nacimiento',
            default => $this->campo,
        };
    }

    /**
     * @return BelongsTo<Postulante, $this>
     */
    public function postulante(): BelongsTo
    {
        return $this->belongsTo(Postulante::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function revisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revisada_por');
    }
}
