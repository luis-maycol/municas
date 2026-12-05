<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Una postulación por convocatoria y postulante, desde el borrador (FR-006, R-83, R-85, Regla 3,
 * data-model.md §postulaciones). El `UNIQUE (convocatoria_id, postulante_id)` sostiene la
 * unicidad bajo concurrencia. La clave foránea de `version_vigente_id` se agrega en una
 * migración posterior a `versiones_postulacion`.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('postulaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->foreignId('convocatoria_id')->constrained('convocatorias')->restrictOnDelete();
            $table->foreignId('postulante_id')->constrained('postulantes')->restrictOnDelete();
            $table->char('codigo', 10)->unique();
            $table->foreignId('puesto_id')->constrained('puestos')->restrictOnDelete();
            $table->string('estado', 12)->default('borrador');
            $table->json('borrador');
            $table->unsignedInteger('revision')->default(0);
            $table->unsignedInteger('revision_enviada')->nullable();
            $table->unsignedSmallInteger('ultima_version')->default(0);
            $table->unsignedBigInteger('version_vigente_id')->nullable();
            $table->foreignId('puesto_vigente_id')->nullable()->constrained('puestos')->restrictOnDelete();
            $table->dateTime('primer_envio_en', 6)->nullable();
            $table->dateTime('ultimo_envio_en', 6)->nullable();
            $table->dateTime('retirada_en', 6)->nullable();
            $table->timestamps();

            $table->unique(['convocatoria_id', 'postulante_id']);
            $table->index(['tenant_id', 'convocatoria_id', 'estado', 'puesto_vigente_id'], 'postulaciones_conteo_index');
            $table->index(['postulante_id', 'estado']);
        });

        DB::statement("ALTER TABLE postulaciones ADD CONSTRAINT postulaciones_borrador_check CHECK ((estado = 'borrador') = (ultima_version = 0))");
        DB::statement("ALTER TABLE postulaciones ADD CONSTRAINT postulaciones_retirada_check CHECK (estado <> 'retirada' OR retirada_en IS NOT NULL)");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('postulaciones');
    }
};
