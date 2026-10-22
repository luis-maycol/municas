<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use Database\Factories\AuditoriaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Registro de auditoría de solo inserción (FR-018, R-11). `tenant_id` nulo solo en acciones
 * de plataforma puras.
 *
 * @property int $id
 * @property int|null $tenant_id
 * @property int|null $actor_id
 * @property string $accion
 * @property string|null $sujeto_tipo
 * @property int|null $sujeto_id
 * @property array<string, mixed>|null $detalle
 * @property Carbon $creado_en
 * @property-read Municipalidad|null $municipalidad
 */
#[Table('auditorias')]
#[Fillable(['actor_id', 'accion', 'sujeto_tipo', 'sujeto_id', 'detalle'])]
class Auditoria extends Model
{
    /** @use HasFactory<AuditoriaFactory> */
    use BelongsToTenant, HasFactory;

    public const UPDATED_AT = null;

    public const CREATED_AT = 'creado_en';

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('La auditoría es de solo inserción: no se puede modificar.');
        });

        static::deleting(function (): never {
            throw new LogicException('La auditoría es de solo inserción: no se puede eliminar.');
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'detalle' => 'array',
            'creado_en' => 'datetime',
        ];
    }

    /**
     * Las acciones de plataforma puras (planes, cuentas de Súper Admin, solicitudes de
     * postulantes) se registran sin municipalidad.
     */
    public function admiteTenantNuloEnContextoGlobal(): bool
    {
        return true;
    }
}
