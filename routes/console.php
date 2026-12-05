<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Conservación de las solicitudes de demo (FR-022, R-27): diario a las 03:00 de Lima.
Schedule::command('municas:anonimizar-demos')
    ->dailyAt('03:00')
    ->timezone('America/Lima')
    ->withoutOverlapping();

// Documentos de convocatorias cuya subida no se confirmó (R-67): diario a las 03:30 de Lima.
Schedule::command('municas:limpiar-documentos-pendientes')
    ->dailyAt('03:30')
    ->timezone('America/Lima')
    ->withoutOverlapping();

// Sustentos de postulantes que ya no hacen falta (FR-017, R-87): diario a las 03:45 de Lima.
Schedule::command('municas:limpiar-sustentos')
    ->dailyAt('03:45')
    ->timezone('America/Lima')
    ->withoutOverlapping();

// Datos personales de postulaciones de cuentas eliminadas que cumplieron su retención (FR-040,
// R-98): diario a las 04:15 de Lima.
Schedule::command('municas:suprimir-postulaciones')
    ->dailyAt('04:15')
    ->timezone('America/Lima')
    ->withoutOverlapping();

// Transiciones automáticas del cronograma con la hora de la BD (FR-018, R-65): cada minuto.
Schedule::command('municas:avanzar-convocatorias')
    ->everyMinute()
    ->withoutOverlapping();
