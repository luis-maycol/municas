<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comunicados y fe de erratas de una convocatoria (FR-025, FR-026, R-73, data-model.md
 * §comunicados). Son inmutables: no hay rutas de edición ni borrado, la Policy los niega y el
 * modelo lanza una excepción en `updating` y `deleting`.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('comunicados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->foreignId('convocatoria_id')->constrained('convocatorias')->restrictOnDelete();
            $table->string('tipo', 30);
            $table->string('titulo', 150);
            $table->text('texto');
            $table->foreignId('documento_id')->nullable()->constrained('documentos_convocatoria')->restrictOnDelete();
            $table->foreignId('publicado_por')->constrained('users')->restrictOnDelete();
            $table->dateTime('publicado_en', 6);
            $table->timestamps();

            $table->index(['convocatoria_id', 'publicado_en']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('comunicados');
    }
};
