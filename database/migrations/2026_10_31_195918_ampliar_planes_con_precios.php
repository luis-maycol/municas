<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Precios en céntimos con IGV incluido, descripción, visibilidad, orden, recomendado único y
     * versión para la edición concurrente (FR-001, FR-001a, FR-006, FR-008, R-22). Las columnas
     * obligatorias se añaden como nulables, se rellenan y luego se vuelven NOT NULL.
     */
    public function up(): void
    {
        Schema::table('planes', function (Blueprint $table) {
            $table->string('descripcion', 120)->nullable()->after('nombre');
            $table->unsignedInteger('precio_mensual_centimos')->nullable()->after('max_almacenamiento_mb');
            $table->unsignedInteger('precio_trimestral_centimos')->nullable()->after('precio_mensual_centimos');
            $table->unsignedInteger('precio_anual_centimos')->nullable()->after('precio_trimestral_centimos');
            $table->boolean('visible')->default(true)->after('precio_anual_centimos');
            $table->boolean('recomendado')->default(false)->after('visible');
            $table->unsignedSmallInteger('orden')->nullable()->after('recomendado');
            $table->unsignedInteger('version')->default(1)->after('orden');
        });

        $iniciales = [
            'Básico' => ['descripcion' => 'Distritales con pocas convocatorias al año.', 'precio_mensual_centimos' => 29000, 'precio_trimestral_centimos' => 83000, 'precio_anual_centimos' => 290000, 'orden' => 1, 'recomendado' => false],
            'Estándar' => ['descripcion' => 'Distritales con varias áreas que convocan.', 'precio_mensual_centimos' => 59000, 'precio_trimestral_centimos' => 168000, 'precio_anual_centimos' => 590000, 'orden' => 2, 'recomendado' => true],
            'Provincial' => ['descripcion' => 'Provinciales y distritales grandes.', 'precio_mensual_centimos' => 119000, 'precio_trimestral_centimos' => 339000, 'precio_anual_centimos' => 1190000, 'orden' => 3, 'recomendado' => false],
        ];

        foreach ($iniciales as $nombre => $valores) {
            DB::table('planes')->where('nombre', $nombre)->update([...$valores, 'visible' => true]);
        }

        DB::table('planes')->whereNotIn('nombre', array_keys($iniciales))->update([
            'descripcion' => 'Plan por revisar',
            'precio_mensual_centimos' => $iniciales['Básico']['precio_mensual_centimos'],
            'precio_trimestral_centimos' => $iniciales['Básico']['precio_trimestral_centimos'],
            'precio_anual_centimos' => $iniciales['Básico']['precio_anual_centimos'],
            'visible' => false,
            'recomendado' => false,
            'orden' => 99,
        ]);

        Schema::table('planes', function (Blueprint $table) {
            $table->string('descripcion', 120)->nullable(false)->change();
            $table->unsignedInteger('precio_mensual_centimos')->nullable(false)->change();
            $table->unsignedInteger('precio_trimestral_centimos')->nullable(false)->change();
            $table->unsignedInteger('precio_anual_centimos')->nullable(false)->change();
            $table->unsignedSmallInteger('orden')->nullable(false)->change();
            $table->unsignedTinyInteger('recomendado_unico')->nullable()->storedAs('IF(recomendado, 1, NULL)')->after('recomendado');
            $table->unique('recomendado_unico');
            $table->index(['visible', 'orden']);
        });

        DB::statement('ALTER TABLE planes ADD CONSTRAINT planes_precio_mensual_centimos_check CHECK (precio_mensual_centimos > 0)');
        DB::statement('ALTER TABLE planes ADD CONSTRAINT planes_precio_trimestral_centimos_check CHECK (precio_trimestral_centimos > 0)');
        DB::statement('ALTER TABLE planes ADD CONSTRAINT planes_precio_anual_centimos_check CHECK (precio_anual_centimos > 0)');
        DB::statement('ALTER TABLE planes ADD CONSTRAINT planes_recomendado_visible_check CHECK (recomendado = 0 OR visible = 1)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE planes DROP CHECK planes_recomendado_visible_check');
        DB::statement('ALTER TABLE planes DROP CHECK planes_precio_anual_centimos_check');
        DB::statement('ALTER TABLE planes DROP CHECK planes_precio_trimestral_centimos_check');
        DB::statement('ALTER TABLE planes DROP CHECK planes_precio_mensual_centimos_check');

        Schema::table('planes', function (Blueprint $table) {
            $table->dropIndex(['visible', 'orden']);
            $table->dropUnique(['recomendado_unico']);
            $table->dropColumn('recomendado_unico');
        });

        Schema::table('planes', function (Blueprint $table) {
            $table->dropColumn([
                'descripcion',
                'precio_mensual_centimos',
                'precio_trimestral_centimos',
                'precio_anual_centimos',
                'visible',
                'recomendado',
                'orden',
                'version',
            ]);
        });
    }
};
