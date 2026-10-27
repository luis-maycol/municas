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
        Schema::create('invitaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->string('email');
            $table->string('nombre', 150);
            $table->enum('rol', ['rrhh', 'evaluador']);
            $table->char('token_hash', 64)->unique();
            $table->enum('estado', ['pendiente', 'usada', 'reemplazada']);
            $table->dateTime('vence_en', 6);
            $table->dateTime('usada_en', 6)->nullable();
            $table->foreignId('invitado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'email', 'estado']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invitaciones');
    }
};
