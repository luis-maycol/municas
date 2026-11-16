<?php

namespace App\Listeners;

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Amplía la ruta de salud `/up` (FR-019, R-49): además de que la aplicación arranque, comprueba
 * que alcanza la base de datos (la conexión de escritura) y que la caché guarda y devuelve un
 * valor. Ante cualquier falla lanza la excepción: el framework responde 500 con su texto
 * genérico y el detalle solo va al registro.
 */
class ComprobarDependencias
{
    public function handle(DiagnosingHealth $event): void
    {
        DB::connection()->getPdo();

        // Clave propia de cada comprobación: dos sondas a la vez no se borran el valor.
        $valor = Str::random(16);
        $clave = "salud:{$valor}";

        Cache::put($clave, $valor, 10);

        if (Cache::get($clave) !== $valor) {
            throw new RuntimeException('La caché no devolvió el valor recién guardado.');
        }

        Cache::forget($clave);
    }
}
