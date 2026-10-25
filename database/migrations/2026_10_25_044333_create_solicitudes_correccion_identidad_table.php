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
        Schema::create('solicitudes_correccion_identidad', function (Blueprint $table) {
            $table->id();
            $table->foreignId('postulante_id')->constrained('postulantes')->restrictOnDelete();
            $table->enum('campo', ['dni', 'nombres', 'fecha_nacimiento']);
            $table->string('valor_actual', 150)->nullable();
            $table->string('valor_solicitado', 150)->nullable();
            $table->text('motivo')->nullable();
            $table->enum('estado', ['pendiente', 'aprobada', 'rechazada']);
            $table->foreignId('revisada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('revisada_en', 6)->nullable();
            $table->text('observacion')->nullable();
            $table->dateTime('notificada_en', 6)->nullable();
            $table->dateTime('revision_vence_en', 6);
            $table->dateTime('datos_suprimidos_en', 6)->nullable();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE solicitudes_correccion_identidad ADD CONSTRAINT solicitudes_correccion_datos_o_suprimidos_check CHECK ((valor_actual IS NOT NULL AND valor_solicitado IS NOT NULL AND motivo IS NOT NULL) OR datos_suprimidos_en IS NOT NULL)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('solicitudes_correccion_identidad');
    }
};
