<?php

namespace Tests\Feature\Aislamiento\Soporte;

use App\Jobs\Concerns\ConTenant;
use App\Models\Invitacion;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Job de prueba (ColasYConsolaTest): marca las invitaciones que ve con su municipalidad.
 */
class TrabajoDePrueba implements ShouldDispatchAfterCommit, ShouldQueue
{
    use ConTenant, Queueable;

    public const MARCA = 'Tocada por un trabajo en cola';

    /**
     * Correos de las invitaciones que vio el último trabajo, o null si no se ejecutó.
     *
     * @var list<string>|null
     */
    public static ?array $correosVistos = null;

    public function __construct(?int $tenantId, bool $contextoGlobal = false)
    {
        $this->tenantId = $tenantId;
        $this->contextoGlobal = $contextoGlobal;
    }

    public function handle(): void
    {
        self::tocarInvitaciones();
    }

    public static function tocarInvitaciones(): void
    {
        self::$correosVistos = Invitacion::query()->orderBy('email')->pluck('email')->all();

        Invitacion::query()->update(['nombre' => self::MARCA]);
    }
}
