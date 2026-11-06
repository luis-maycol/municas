<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Solicitudes de demostración de la landing (FR-017 a FR-022b, data-model.md §solicitudes_demo).
 * Dato de plataforma: sin `tenant_id`. Los datos de contacto quedan nulos solo al anonimizar.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('solicitudes_demo', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 150)->nullable();
            $table->string('cargo', 100)->nullable();
            $table->string('municipalidad_declarada', 200);
            $table->string('correo', 255)->nullable();
            $table->char('celular', 9)->nullable();
            $table->string('mensaje', 2000)->nullable();
            $table->dateTime('politica_aceptada_en', 6);
            $table->string('politica_version', 20);
            $table->dateTime('recibida_en', 6);
            $table->enum('estado', ['pendiente', 'atendida', 'descartada'])->default('pendiente');
            $table->foreignId('atendida_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('atendida_en', 6)->nullable();
            $table->string('nota', 1000)->nullable();
            $table->dateTime('anonimizada_en', 6)->nullable();
            $table->timestamps();

            $table->index(['estado', 'recibida_en']);
            $table->index(['anonimizada_en', 'recibida_en']);
        });

        DB::statement('ALTER TABLE solicitudes_demo ADD CONSTRAINT solicitudes_demo_contacto_o_anonimizada_check CHECK ((nombre IS NOT NULL AND cargo IS NOT NULL AND correo IS NOT NULL AND mensaje IS NOT NULL) OR anonimizada_en IS NOT NULL)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('solicitudes_demo');
    }
};
