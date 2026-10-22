<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    /**
     * Planes de ejemplo; se puede ejecutar varias veces sin duplicarlos (el nombre es único).
     */
    public function run(): void
    {
        $planes = [
            ['nombre' => 'Básico', 'max_convocatorias_activas' => 2, 'max_usuarios' => 5, 'max_almacenamiento_mb' => 1024],
            ['nombre' => 'Estándar', 'max_convocatorias_activas' => 5, 'max_usuarios' => 15, 'max_almacenamiento_mb' => 5120],
            ['nombre' => 'Provincial', 'max_convocatorias_activas' => 15, 'max_usuarios' => 50, 'max_almacenamiento_mb' => 20480],
        ];

        foreach ($planes as $plan) {
            Plan::query()->updateOrCreate(['nombre' => $plan['nombre']], $plan);
        }
    }
}
