<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Publicaciones de resultados por etapa, inmutables (R-106, data-model.md §publicaciones). Un
 * acta se publica una sola vez; las nuevas publicaciones tras reclamos fundados suben `numero`.
 * Sin `updated_at`.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('publicaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->foreignId('convocatoria_id')->constrained('convocatorias')->restrictOnDelete();
            $table->string('etapa', 12);
            $table->unsignedSmallInteger('numero');
            $table->foreignId('acta_id')->constrained('actas')->restrictOnDelete();
            $table->foreignId('publicada_por')->constrained('users')->restrictOnDelete();
            $table->dateTime('publicada_en', 6);
            $table->dateTime('reclamos_inicio_en', 6)->nullable();
            $table->dateTime('reclamos_fin_en', 6)->nullable();
            $table->dateTime('created_at', 6);

            $table->unique('acta_id');
            $table->unique(['convocatoria_id', 'etapa', 'numero']);
        });

        DB::statement('ALTER TABLE publicaciones ADD CONSTRAINT publicaciones_plazo_completo_check CHECK ((reclamos_inicio_en IS NULL) = (reclamos_fin_en IS NULL))');
        DB::statement('ALTER TABLE publicaciones ADD CONSTRAINT publicaciones_plazo_orden_check CHECK (reclamos_inicio_en IS NULL OR reclamos_inicio_en < reclamos_fin_en)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('publicaciones');
    }
};
