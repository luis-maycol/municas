<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('municipalidades', function (Blueprint $table) {
            $table->id();
            $table->string('razon_social', 200);
            $table->char('ruc', 11)->unique();
            $table->char('ubigeo', 6);
            $table->enum('tipo', ['provincial', 'distrital']);
            $table->string('slug', 40)->unique();
            $table->string('logo_ruta')->nullable();
            $table->enum('estado', ['activa', 'suspendida', 'de_baja'])->default('activa');
            $table->foreignId('plan_id')->constrained('planes')->restrictOnDelete();
            $table->unsignedBigInteger('almacenamiento_usado_bytes')->default(0);
            $table->timestamp('suspendida_en')->nullable();
            $table->timestamp('dada_de_baja_en')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('municipalidades');
    }
};
