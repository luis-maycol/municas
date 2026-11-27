<?php

namespace Database\Factories;

use App\Enums\EstadoMunicipalidad;
use App\Enums\PeriodoContratado;
use App\Enums\TipoMunicipalidad;
use App\Models\Municipalidad;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Municipalidad>
 */
class MunicipalidadFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $nombre = fake()->unique()->city();

        return [
            'razon_social' => 'Municipalidad '.fake()->randomElement(['Provincial', 'Distrital']).' de '.$nombre,
            'ruc' => $this->rucValido(),
            'ubigeo' => fake()->randomElement(self::codigosDeProvincia()).fake()->numerify('##'),
            'tipo' => fake()->randomElement(TipoMunicipalidad::cases()),
            'slug' => Str::slug($nombre).'-'.fake()->unique()->numerify('####'),
            'logo_ruta' => null,
            'estado' => EstadoMunicipalidad::Activa,
            'plan_id' => Plan::factory(),
            'periodo' => PeriodoContratado::Anual,
            'precio_pactado_centimos' => fn (array $atributos): int => Plan::query()->findOrFail($atributos['plan_id'])->precio(PeriodoContratado::Anual),
        ];
    }

    public function suspendida(): static
    {
        return $this->state(fn (): array => [
            'estado' => EstadoMunicipalidad::Suspendida,
            'suspendida_en' => now(),
        ]);
    }

    public function deBaja(): static
    {
        return $this->state(fn (): array => [
            'estado' => EstadoMunicipalidad::DeBaja,
            'dada_de_baja_en' => now(),
        ]);
    }

    /**
     * Códigos de provincia del catálogo del INEI (database/data/ubigeo-provincias.csv), para que
     * el ubigeo cumpla la regla ProvinciaDeUbigeo y su provincia exista (R-62). Se lee del CSV y
     * no de la BD: las pruebas de migraciones crean municipalidades antes del catálogo.
     *
     * @return list<string>
     */
    private static function codigosDeProvincia(): array
    {
        static $codigos = null;

        if ($codigos === null) {
            $filas = file(database_path('data/ubigeo-provincias.csv'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            $codigos = array_map(fn (string $fila): string => substr($fila, 0, 4), array_slice($filas, 1));
        }

        return $codigos;
    }

    /**
     * RUC de persona jurídica: empieza con 20 y su dígito verificador cumple el módulo 11.
     */
    private function rucValido(): string
    {
        $base = '20'.fake()->unique()->numerify('########');

        return $base.$this->digitoVerificador($base);
    }

    private function digitoVerificador(string $base): int
    {
        $pesos = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];
        $suma = 0;

        foreach ($pesos as $posicion => $peso) {
            $suma += (int) $base[$posicion] * $peso;
        }

        return (11 - $suma % 11) % 10;
    }
}
