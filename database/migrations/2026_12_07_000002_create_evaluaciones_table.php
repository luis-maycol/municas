<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Una evaluación por postulación enviada y no retirada al cierre (R-99, data-model.md
 * §evaluaciones). Los puntajes de la entrevista son centésimas enteras (R-102). Los `CHECK`
 * repiten lo que la acción ya valida, como segunda barrera.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('evaluaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->foreignId('convocatoria_id')->constrained('convocatorias')->restrictOnDelete();
            $table->foreignId('postulacion_id')->constrained('postulaciones')->restrictOnDelete();
            $table->foreignId('version_postulacion_id')->constrained('versiones_postulacion')->restrictOnDelete();
            $table->foreignId('puesto_id')->constrained('puestos')->restrictOnDelete();
            $table->string('estado_curricular', 12)->default('sin_evaluar');
            $table->boolean('discapacidad_aceptada')->nullable();
            $table->string('discapacidad_observacion', 1000)->nullable();
            $table->boolean('ffaa_aceptada')->nullable();
            $table->string('ffaa_observacion', 1000)->nullable();
            $table->unsignedInteger('entrevista_experiencia')->nullable();
            $table->unsignedInteger('entrevista_conocimiento')->nullable();
            $table->unsignedInteger('entrevista_cultura')->nullable();
            $table->unsignedInteger('entrevista_razonamiento')->nullable();
            $table->string('estado_entrevista', 14)->default('pendiente');
            $table->unsignedSmallInteger('prioridad_desempate')->nullable();
            $table->string('justificacion_desempate', 1000)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique('postulacion_id');
            $table->index(['convocatoria_id', 'puesto_id', 'estado_curricular']);
        });

        $sinPuntajes = 'entrevista_experiencia IS NULL AND entrevista_conocimiento IS NULL AND entrevista_cultura IS NULL AND entrevista_razonamiento IS NULL';
        $conPuntajes = 'entrevista_experiencia IS NOT NULL AND entrevista_conocimiento IS NOT NULL AND entrevista_cultura IS NOT NULL AND entrevista_razonamiento IS NOT NULL';

        DB::statement('ALTER TABLE evaluaciones ADD CONSTRAINT evaluaciones_discapacidad_observada_check CHECK (discapacidad_aceptada IS NULL OR discapacidad_aceptada = 1 OR discapacidad_observacion IS NOT NULL)');
        DB::statement('ALTER TABLE evaluaciones ADD CONSTRAINT evaluaciones_ffaa_observada_check CHECK (ffaa_aceptada IS NULL OR ffaa_aceptada = 1 OR ffaa_observacion IS NOT NULL)');
        DB::statement("ALTER TABLE evaluaciones ADD CONSTRAINT evaluaciones_no_se_presento_sin_puntajes_check CHECK (estado_entrevista <> 'no_se_presento' OR ({$sinPuntajes}))");
        DB::statement("ALTER TABLE evaluaciones ADD CONSTRAINT evaluaciones_entrevista_con_puntajes_check CHECK (estado_entrevista NOT IN ('aprobada', 'desaprobada') OR ({$conPuntajes}))");
        DB::statement('ALTER TABLE evaluaciones ADD CONSTRAINT evaluaciones_prioridad_justificada_check CHECK (prioridad_desempate IS NULL OR justificacion_desempate IS NOT NULL)');
        DB::statement('ALTER TABLE evaluaciones ADD CONSTRAINT evaluaciones_version_check CHECK (version >= 1)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('evaluaciones');
    }
};
