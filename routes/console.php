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
