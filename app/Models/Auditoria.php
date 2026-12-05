<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use Closure;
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
        'plan.eliminado' => 'Plan eliminado',
        'municipalidad.plan_cambiado' => 'Plan de la municipalidad cambiado',
        'demo.recibida' => 'Solicitud de demo recibida',
        'demo.atendida' => 'Solicitud de demo atendida',
        'demo.descartada' => 'Solicitud de demo descartada',
        'demo.anonimizada' => 'Solicitud de demo anonimizada',
        'demo.anonimizacion_programada' => 'Anonimización programada de solicitudes de demo',
        'cambio_plan.solicitado' => 'Cambio de plan solicitado',
        'cambio_plan.retirado' => 'Solicitud de cambio de plan retirada',
        'cambio_plan.aprobado' => 'Cambio de plan aprobado',
        'cambio_plan.rechazado' => 'Cambio de plan rechazado',
        'identidad.corregida' => 'Corrección de identidad aprobada',
        'identidad.validacion_enviada' => 'Validación de corrección enviada',
        'cuenta.eliminacion_solicitada' => 'Eliminación de cuenta solicitada',
        'cuenta.eliminacion_aprobada' => 'Eliminación de cuenta aprobada',
        'cuenta.eliminacion_rechazada' => 'Eliminación de cuenta rechazada',
        'postulacion.datos_suprimidos' => 'Datos personales de la postulación eliminados',
    ];

    /**
     * Etiquetas en español de los campos que se auditan con `antes` y `despues` como objetos.
     * `version` y `recomendado_unico` no tienen etiqueta: nunca se muestran.
     */
    private const ETIQUETAS_DE_CAMPO = [
        'nombre' => 'Nombre',
        'descripcion' => 'Descripción',
        'max_convocatorias_activas' => 'Máx. convocatorias activas',
        'max_usuarios' => 'Máx. usuarios',
        'max_almacenamiento_mb' => 'Máx. almacenamiento (MB)',
        'precio_mensual_centimos' => 'Precio mensual',
        'precio_trimestral_centimos' => 'Precio trimestral',
        'precio_anual_centimos' => 'Precio anual',
        'visible' => 'Visible al público',
        'recomendado' => 'Recomendado',
        'orden' => 'Orden',
        'periodo' => 'Periodo',
        'precio_pactado_centimos' => 'Precio pactado',
        'precio_aplicado_centimos' => 'Precio aplicado',
    ];

    /**
     * Pares legibles de los campos que cambiaron cuando `detalle` guarda `despues` como objeto
     * y `antes` como objeto o nulo (p. ej., `plan.actualizado` o el alta de
     * `municipalidad.plan_cambiado`); nulo en cualquier otro caso. Los campos sin etiqueta, como
     * `id` o `version`, no se muestran. `$formatear` recibe la clave y el valor (p. ej., para
     * mostrar los céntimos en soles).
     *
     * @param  array<string, mixed>|null  $detalle
     * @param  (Closure(string, mixed): mixed)|null  $formatear
     * @return list<array{campo: string, antes: mixed, despues: mixed}>|null
     */
    public static function cambiosLegibles(?array $detalle, ?Closure $formatear = null): ?array
    {
        $antes = $detalle['antes'] ?? null;
        $despues = $detalle['despues'] ?? null;

        if (! is_array($despues) || ($antes !== null && ! is_array($antes))) {
            return null;
        }

        $antes ??= [];
        $formatear ??= fn (string $campo, mixed $valor): mixed => $valor;

        $cambios = [];

        foreach (self::ETIQUETAS_DE_CAMPO as $campo => $etiqueta) {
            $valorAntes = self::normalizar($antes[$campo] ?? null);
            $valorDespues = self::normalizar($despues[$campo] ?? null);

            if ($valorAntes !== $valorDespues) {
                $cambios[] = [
                    'campo' => $etiqueta,
                    'antes' => $valorAntes === null ? null : $formatear($campo, $valorAntes),
                    'despues' => $valorDespues === null ? null : $formatear($campo, $valorDespues),
                ];
            }
        }

        return $cambios;
    }

    /**
     * Las filas anteriores a la corrección guardaron los límites como texto («15»).
     */
    private static function normalizar(mixed $valor): mixed
    {
        return is_string($valor) && ctype_digit($valor) ? (int) $valor : $valor;
    }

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
