<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Solicitudes de cambio de plan de una municipalidad (FR-023 a FR-032, R-25,
 * data-model.md §solicitudes_cambio_plan). La columna generada `pendiente_por_tenant` con
 * `UNIQUE` garantiza una sola pendiente por municipalidad, también ante envíos simultáneos.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('solicitudes_cambio_plan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->foreignId('solicitada_por')->constrained('users')->restrictOnDelete();
            $table->foreignId('plan_actual_id')->constrained('planes')->restrictOnDelete();
            $table->enum('periodo_actual', ['mensual', 'trimestral', 'anual']);
            $table->unsignedInteger('precio_actual_centimos');
            $table->foreignId('plan_solicitado_id')->constrained('planes')->restrictOnDelete();
            $table->enum('periodo_solicitado', ['mensual', 'trimestral', 'anual']);
            $table->string('comentario', 1000);
            $table->enum('estado', ['pendiente', 'aprobada', 'rechazada', 'retirada'])->default('pendiente');
            $table->unsignedBigInteger('pendiente_por_tenant')->nullable()->storedAs("IF(estado = 'pendiente', tenant_id, NULL)");
            $table->dateTime('enviada_en', 6);
            $table->foreignId('resuelta_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('resuelta_en', 6)->nullable();
            $table->string('observacion', 1000)->nullable();
            $table->unsignedInteger('precio_aplicado_centimos')->nullable();
            $table->foreignId('retirada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('retirada_en', 6)->nullable();
            $table->timestamps();

            $table->unique('pendiente_por_tenant');
            $table->index(['estado', 'enviada_en']);
        });

        DB::statement("ALTER TABLE solicitudes_cambio_plan ADD CONSTRAINT solicitudes_cambio_plan_rechazo_con_observacion_check CHECK (estado <> 'rechazada' OR observacion IS NOT NULL)");
        DB::statement("ALTER TABLE solicitudes_cambio_plan ADD CONSTRAINT solicitudes_cambio_plan_precio_aplicado_check CHECK ((estado = 'aprobada') = (precio_aplicado_centimos IS NOT NULL))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('solicitudes_cambio_plan');
    }
};
