<?php

use App\Services\RelojDeBaseDeDatos;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Carga de datos de los textos legales desde database/data/textos-legales (FR-019, FR-020,
 * R-89). Cada archivo `{clave}-{version}.md` empieza con la línea `titulo: …` y sigue con el
 * contenido en texto plano. Los saltos de línea se normalizan a `\n` antes de calcular el
 * SHA-256, para que la huella no dependa del sistema donde se clonó el repositorio.
 *
 * Hace `upsert` por (`clave`, `version`), así que repetirla no duplica filas ni mueve
 * `vigente_desde`, que es la hora de la BD de la primera carga. Un texto nuevo es un archivo
 * nuevo y otra migración con el mismo `upsert`; esta no se edita. `down()` no borra nada.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $vigenteDesde = app(RelojDeBaseDeDatos::class)->ahora()->format('Y-m-d H:i:s.u');
        $textos = [];

        foreach (glob(database_path('data/textos-legales/*.md')) ?: [] as $archivo) {
            if (preg_match('/^([a-z_]+)-(\d{4}-\d{2})\.md$/', basename($archivo), $partes) !== 1) {
                throw new RuntimeException('El nombre de '.basename($archivo).' no sigue el formato {clave}-{AAAA-MM}.md.');
            }

            $lineas = explode("\n", str_replace("\r\n", "\n", (string) file_get_contents($archivo)), 2);

            if (! str_starts_with($lineas[0], 'titulo:')) {
                throw new RuntimeException(basename($archivo).' no empieza con la línea «titulo:».');
            }

            $contenido = trim($lineas[1] ?? '');

            $textos[] = [
                'clave' => $partes[1],
                'version' => $partes[2],
                'titulo' => trim(substr($lineas[0], strlen('titulo:'))),
                'contenido' => $contenido,
                'sha256' => hash('sha256', $contenido),
                'vigente_desde' => $vigenteDesde,
            ];
        }

        if ($textos === []) {
            throw new RuntimeException('No hay textos legales en database/data/textos-legales.');
        }

        DB::table('textos_legales')->upsert($textos, ['clave', 'version'], ['titulo', 'contenido', 'sha256']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
