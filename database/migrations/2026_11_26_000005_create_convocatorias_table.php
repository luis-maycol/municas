<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Convocatorias CAS (FR-001, FR-007, FR-008, R-63, data-model.md §convocatorias). El
 * cronograma son 14 columnas en UTC, nulas en borrador; los fines de plazo guardan el minuto
 * siguiente al último que ingresa RRHH. Los `CHECK` del orden no se evalúan mientras una de
 * sus dos columnas sea nula, así que un borrador incompleto se guarda y un cronograma completo
 * fuera de orden nunca entra (Principio IV).
 */
return new class extends Migration
{
    /**
     * Pares (anterior, posterior) del cronograma: dentro de cada etapa es estricto (`<`) y
     * entre etapas admite el mismo instante (`<=`).
     *
     * @var list<array{0: string, 1: string, 2: string}>
     */
    private const array ORDEN_DEL_CRONOGRAMA = [
        ['difusion_inicio_en', '<', 'difusion_fin_en'],
        ['postulacion_inicio_en', '<', 'postulacion_cierre_en'],
        ['curricular_inicio_en', '<', 'curricular_fin_en'],
        ['reclamos_inicio_en', '<', 'reclamos_fin_en'],
        ['absolucion_inicio_en', '<', 'absolucion_fin_en'],
        ['entrevista_inicio_en', '<', 'entrevista_fin_en'],
        ['difusion_fin_en', '<=', 'postulacion_inicio_en'],
        ['postulacion_cierre_en', '<=', 'curricular_inicio_en'],
        ['curricular_fin_en', '<=', 'resultados_curriculares_en'],
        ['resultados_curriculares_en', '<=', 'reclamos_inicio_en'],
        ['reclamos_fin_en', '<=', 'absolucion_inicio_en'],
        ['absolucion_fin_en', '<=', 'entrevista_inicio_en'],
        ['entrevista_fin_en', '<=', 'resultados_finales_en'],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('convocatorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->string('codigo', 60);
            $table->text('objeto');
            $table->string('estado', 20)->default('borrador');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('origen_id')->nullable()->constrained('convocatorias')->restrictOnDelete();
            $table->boolean('bonificacion_discapacidad')->default(true);
            $table->boolean('bonificacion_ffaa')->default(true);
            $table->boolean('afectada_por_suspension')->default(false);
            $table->dateTime('publicada_en', 6)->nullable();
            $table->dateTime('cancelada_en', 6)->nullable();
            $table->dateTime('difusion_inicio_en', 6)->nullable();
            $table->dateTime('difusion_fin_en', 6)->nullable();
            $table->dateTime('postulacion_inicio_en', 6)->nullable();
            $table->dateTime('postulacion_cierre_en', 6)->nullable();
            $table->dateTime('curricular_inicio_en', 6)->nullable();
            $table->dateTime('curricular_fin_en', 6)->nullable();
            $table->dateTime('resultados_curriculares_en', 6)->nullable();
            $table->dateTime('reclamos_inicio_en', 6)->nullable();
            $table->dateTime('reclamos_fin_en', 6)->nullable();
            $table->dateTime('absolucion_inicio_en', 6)->nullable();
            $table->dateTime('absolucion_fin_en', 6)->nullable();
            $table->dateTime('entrevista_inicio_en', 6)->nullable();
            $table->dateTime('entrevista_fin_en', 6)->nullable();
            $table->dateTime('resultados_finales_en', 6)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'codigo']);
            $table->index(['estado', 'postulacion_inicio_en']);
            $table->index(['estado', 'postulacion_cierre_en']);
        });

        foreach (self::ORDEN_DEL_CRONOGRAMA as [$anterior, $operador, $posterior]) {
            // p. ej. convocatorias_postulacion_cierre_curricular_inicio_check (máximo 64 caracteres).
            $nombre = 'convocatorias_'.substr($anterior, 0, -3).'_'.substr($posterior, 0, -3).'_check';

            DB::statement("ALTER TABLE convocatorias ADD CONSTRAINT {$nombre} CHECK ({$anterior} {$operador} {$posterior})");
        }

        DB::statement('ALTER TABLE convocatorias ADD CONSTRAINT convocatorias_version_check CHECK (version >= 1)');
        DB::statement("ALTER TABLE convocatorias ADD CONSTRAINT convocatorias_publicada_con_fecha_check CHECK (estado = 'borrador' OR publicada_en IS NOT NULL)");
        DB::statement("ALTER TABLE convocatorias ADD CONSTRAINT convocatorias_cancelada_con_fecha_check CHECK (estado <> 'cancelada' OR cancelada_en IS NOT NULL)");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('convocatorias');
    }
};
