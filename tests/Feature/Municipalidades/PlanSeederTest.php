<?php

use App\Models\Plan;
use Database\Seeders\PlanSeeder;

test('el seeder crea los tres planes de ejemplo y es idempotente', function () {
    $this->seed(PlanSeeder::class);
    $this->seed(PlanSeeder::class);

    expect(Plan::query()->orderBy('nombre')->pluck('nombre')->all())
        ->toBe(['Básico', 'Estándar', 'Provincial']);
});

// T152 (rojo esperado hasta T158; los datos se adelantaron en T142).
test('la carga inicial tiene precios, descripciones, orden, recomendado y los límites de la 001', function () {
    $this->seed(PlanSeeder::class);
    $this->seed(PlanSeeder::class);

    $planes = Plan::query()->orderBy('orden')->get()->map(fn (Plan $plan): array => [
        'nombre' => $plan->nombre,
        'descripcion' => $plan->descripcion,
        'precios' => [$plan->precio_mensual_centimos, $plan->precio_trimestral_centimos, $plan->precio_anual_centimos],
        'visible' => $plan->visible,
        'recomendado' => $plan->recomendado,
        'orden' => $plan->orden,
        'limites' => [$plan->max_convocatorias_activas, $plan->max_usuarios, $plan->max_almacenamiento_mb],
    ])->all();

    expect($planes)->toBe([
        [
            'nombre' => 'Básico',
            'descripcion' => 'Distritales con pocas convocatorias al año.',
            'precios' => [29000, 83000, 290000],
            'visible' => true,
            'recomendado' => false,
            'orden' => 1,
            'limites' => [2, 5, 1024],
        ],
        [
            'nombre' => 'Estándar',
            'descripcion' => 'Distritales con varias áreas que convocan.',
            'precios' => [59000, 168000, 590000],
            'visible' => true,
            'recomendado' => true,
            'orden' => 2,
            'limites' => [5, 15, 5120],
        ],
        [
            'nombre' => 'Provincial',
            'descripcion' => 'Provinciales y distritales grandes.',
            'precios' => [119000, 339000, 1190000],
            'visible' => true,
            'recomendado' => false,
            'orden' => 3,
            'limites' => [15, 50, 20480],
        ],
    ]);
});
