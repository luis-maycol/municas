<?php

namespace App\Listeners;

use App\Notifications\AvisoAlPostulante;
use App\Services\RegistroDeAvisos;
use Illuminate\Notifications\Events\NotificationSent;

/**
 * Marca como enviado el aviso al postulante cuando el canal confirma el envío (R-119): desde ese
 * momento ni un reintento del mismo job lo vuelve a enviar. Las demás notificaciones no se tocan.
 */
class MarcarAvisoEnviado
{
    public function __construct(private readonly RegistroDeAvisos $registro) {}

    public function handle(NotificationSent $event): void
    {
        $aviso = $event->notification;

        if (! $aviso instanceof AvisoAlPostulante) {
            return;
        }

        $aviso->ejecutarEnSuContexto(fn () => $this->registro->marcarEnviado((string) $aviso->id));
    }
}
