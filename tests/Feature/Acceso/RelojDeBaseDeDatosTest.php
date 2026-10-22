<?php

use App\Services\RelojDeBaseDeDatos;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

test('ahora() coincide con la hora de MySQL en UTC', function () {
    $antes = CarbonImmutable::parse(DB::selectOne('SELECT UTC_TIMESTAMP(6) AS ahora', [], false)->ahora, 'UTC');
    $ahora = app(RelojDeBaseDeDatos::class)->ahora();
    $despues = CarbonImmutable::parse(DB::selectOne('SELECT UTC_TIMESTAMP(6) AS ahora', [], false)->ahora, 'UTC');

    expect($ahora->timezoneName)->toBe('UTC')
        ->and($ahora->betweenIncluded($antes, $despues))->toBeTrue();
});

test('ahora() no sigue a travelTo() porque lee el reloj de la BD', function () {
    $this->travelTo(now()->subYear());

    expect(app(RelojDeBaseDeDatos::class)->ahora()->diffInDays(CarbonImmutable::now('UTC'), absolute: true))->toBeGreaterThan(300);
});

test('expresionAhora() sirve para comparar columnas con la hora de la BD', function () {
    $reloj = app(RelojDeBaseDeDatos::class);

    $sql = DB::table('invitaciones')->where('vence_en', '>', $reloj->expresionAhora())->toRawSql();

    expect($sql)->toContain('`vence_en` > CURRENT_TIMESTAMP(6)');
});
