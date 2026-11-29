<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Puestos de una convocatoria (FR-002, data-model.md §puestos). La remuneración se guarda en
 * céntimos y se muestra en soles.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('puestos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->foreignId('convocatoria_id')->constrained('convocatorias')->restrictOnDelete();
            $table->string('cargo', 150)->index();
            $table->string('unidad_organica', 150);
            $table->unsignedTinyInteger('plazas');
            $table->unsignedInteger('remuneracion_centimos');
            $table->string('lugar_prestacion', 200);
            $table->string('duracion_contrato', 150);
            $table->unsignedSmallInteger('orden');
            $table->timestamps();
        });

        DB::statement('ALTER TABLE puestos ADD CONSTRAINT puestos_plazas_check CHECK (plazas BETWEEN 1 AND 99)');
        DB::statement('ALTER TABLE puestos ADD CONSTRAINT puestos_remuneracion_centimos_check CHECK (remuneracion_centimos > 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('puestos');
    }
};
