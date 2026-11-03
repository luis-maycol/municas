<?php

namespace App\Models;

use App\Concerns\GuardaMicrosegundos;
use App\Enums\EstadoSolicitudDemo;
use Carbon\CarbonImmutable;
use Database\Factories\SolicitudDemoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Solicitud de demostración enviada desde la landing (FR-017 a FR-022b, R-26). Dato de
 * plataforma: no pertenece a ningún tenant y solo la ve el Súper Admin. Al anonimizarse se
 * vacían los datos de contacto y se conservan la municipalidad declarada, fechas, estado y nota.
 *
 * @property int $id
 * @property string|null $nombre
 * @property string|null $cargo
 * @property string $municipalidad_declarada
 * @property string|null $correo
 * @property string|null $celular
 * @property string|null $mensaje
 * @property CarbonImmutable $politica_aceptada_en
 * @property string $politica_version
 * @property CarbonImmutable $recibida_en
 * @property EstadoSolicitudDemo $estado
 * @property int|null $atendida_por
 * @property CarbonImmutable|null $atendida_en
 * @property string|null $nota
 * @property CarbonImmutable|null $anonimizada_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $atendidaPor
 */
#[Table('solicitudes_demo')]
#[Fillable(['nombre', 'cargo', 'municipalidad_declarada', 'correo', 'celular', 'mensaje'])]
class SolicitudDemo extends Model
{
    /** @use HasFactory<SolicitudDemoFactory> */
    use GuardaMicrosegundos, HasFactory;

    /** Campos de contacto que se vacían al anonimizar (FR-022). */
    public const CAMPOS_DE_CONTACTO = ['nombre', 'cargo', 'correo', 'celular', 'mensaje'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoSolicitudDemo::class,
            'politica_aceptada_en' => 'immutable_datetime',
            'recibida_en' => 'immutable_datetime',
            'atendida_en' => 'immutable_datetime',
            'anonimizada_en' => 'immutable_datetime',
        ];
    }

    public function estaAnonimizada(): bool
    {
        return $this->anonimizada_en !== null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function atendidaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'atendida_por');
    }
}
