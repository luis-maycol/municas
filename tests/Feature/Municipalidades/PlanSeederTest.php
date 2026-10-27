<?php

use App\Models\Plan;
use Database\Seeders\PlanSeeder;

test('el seeder crea los tres planes de ejemplo y es idempotente', function () {
    $this->seed(PlanSeeder::class);
    $this->seed(PlanSeeder::class);

    expect(Plan::query()->orderBy('nombre')->pluck('nombre')->all())
        ->toBe(['Básico', 'Estándar', 'Provincial']);
});
