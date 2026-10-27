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
        Schema::create('postulantes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->char('dni', 8)->nullable()->unique();
            $table->string('nombres', 150)->nullable();
            $table->date('fecha_nacimiento');
            $table->char('celular', 9)->nullable();
            $table->dateTime('politica_aceptada_en', 6);
            $table->string('politica_version', 20);
            $table->dateTime('anonimizado_en', 6)->nullable();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE postulantes ADD CONSTRAINT postulantes_identidad_o_anonimizado_check CHECK ((dni IS NOT NULL AND nombres IS NOT NULL AND celular IS NOT NULL) OR anonimizado_en IS NOT NULL)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('postulantes');
    }
};
