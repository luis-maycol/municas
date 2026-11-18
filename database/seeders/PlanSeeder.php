<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Services\CatalogoDePlanes;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    /**
     * Planes de la carga inicial con precios en céntimos e IGV incluido (FR-006); se puede ejecutar varias veces sin duplicarlos (el nombre es único).
     */
    public function run(): void
    {
        $planes = [
            ['nombre' => 'Básico', 'descripcion' => 'Distritales con pocas convocatorias al año.', 'max_convocatorias_activas' => 2, 'max_usuarios' => 5, 'max_almacenamiento_mb' => 1024, 'precio_mensual_centimos' => 29000, 'precio_trimestral_centimos' => 83000, 'precio_anual_centimos' => 290000, 'visible' => true, 'recomendado' => false, 'orden' => 1],
            ['nombre' => 'Estándar', 'descripcion' => 'Distritales con varias áreas que convocan.', 'max_convocatorias_activas' => 5, 'max_usuarios' => 15, 'max_almacenamiento_mb' => 5120, 'precio_mensual_centimos' => 59000, 'precio_trimestral_centimos' => 168000, 'precio_anual_centimos' => 590000, 'visible' => true, 'recomendado' => true, 'orden' => 2],
            ['nombre' => 'Provincial', 'descripcion' => 'Provinciales y distritales grandes.', 'max_convocatorias_activas' => 15, 'max_usuarios' => 50, 'max_almacenamiento_mb' => 20480, 'precio_mensual_centimos' => 119000, 'precio_trimestral_centimos' => 339000, 'precio_anual_centimos' => 1190000, 'visible' => true, 'recomendado' => false, 'orden' => 3],
        ];

        foreach ($planes as $plan) {
            Plan::query()->updateOrCreate(['nombre' => $plan['nombre']], $plan);
        }

        // La landing no debe seguir mostrando el catálogo anterior (spec 003, FR-041).
        app(CatalogoDePlanes::class)->olvidarCache();
    }
}
