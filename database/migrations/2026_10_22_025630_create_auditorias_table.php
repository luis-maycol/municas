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
        Schema::create('auditorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('municipalidades')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('accion', 60);
            $table->string('sujeto_tipo', 60)->nullable();
            $table->unsignedBigInteger('sujeto_id')->nullable();
            $table->json('detalle')->nullable();
            $table->dateTime('creado_en', 6)->useCurrent();

            $table->index(['tenant_id', 'creado_en']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('auditorias');
    }
};
