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

    /** Etiquetas en español de las acciones de data-model.md (`auditorias.accion`). */
    private const ETIQUETAS_DE_ACCION = [
        'municipalidad.registrada' => 'Municipalidad registrada',
        'municipalidad.actualizada' => 'Datos de la municipalidad actualizados',
        'municipalidad.suspendida' => 'Municipalidad suspendida',
        'municipalidad.reactivada' => 'Municipalidad reactivada',
        'municipalidad.dada_de_baja' => 'Municipalidad dada de baja',
        'municipalidad.slug_corregido' => 'Identificador corto corregido',
        'invitacion.emitida' => 'Invitación emitida',
        'invitacion.usada' => 'Invitación aceptada',
        'usuario.desactivado' => 'Usuario desactivado',
        'usuario.reactivado' => 'Usuario reactivado',
        'usuario.rol_cambiado' => 'Rol cambiado',
        'doble_factor.restablecido' => 'Doble factor restablecido',
        'plan.creado' => 'Plan creado',
        'plan.actualizado' => 'Plan actualizado',
        'identidad.corregida' => 'Corrección de identidad aprobada',
        'identidad.validacion_enviada' => 'Validación de corrección enviada',
        'cuenta.eliminacion_solicitada' => 'Eliminación de cuenta solicitada',
        'cuenta.eliminacion_aprobada' => 'Eliminación de cuenta aprobada',
        'cuenta.eliminacion_rechazada' => 'Eliminación de cuenta rechazada',
    ];

    /**
     * Etiqueta en español de la acción; si no tiene una, la acción tal como se guardó.
     */
    public static function etiquetaDeAccion(string $accion): string
    {
        return self::ETIQUETAS_DE_ACCION[$accion] ?? $accion;
    }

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
