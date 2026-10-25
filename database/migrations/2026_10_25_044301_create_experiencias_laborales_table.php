<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('experiencias_laborales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('postulante_id')->constrained('postulantes')->restrictOnDelete();
            $table->string('entidad', 200);
            $table->string('cargo', 200);
            $table->text('funciones')->nullable();
            $table->date('fecha_inicio');
            $table->date('fecha_fin')->nullable();
            $table->boolean('actual');
            $table->boolean('es_sector_publico');
            $table->timestamps();
        });

        DB::statement('ALTER TABLE experiencias_laborales ADD CONSTRAINT experiencias_laborales_fecha_fin_check CHECK ((actual = 1 AND fecha_fin IS NULL) OR (actual = 0 AND fecha_fin IS NOT NULL AND fecha_fin >= fecha_inicio))');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('experiencias_laborales');
    }
};
