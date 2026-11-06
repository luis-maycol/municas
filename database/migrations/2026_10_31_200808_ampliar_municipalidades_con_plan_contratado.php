<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Plan contratado de cada municipalidad: periodo y precio pactado al asignar el plan
     * (FR-009, R-23). Las existentes quedan con periodo anual y el precio anual vigente de su
     * plan (Assumptions); las columnas se añaden nulables, se rellenan y luego son NOT NULL.
     */
    public function up(): void
    {
        Schema::table('municipalidades', function (Blueprint $table) {
            $table->enum('periodo', ['mensual', 'trimestral', 'anual'])->nullable()->after('plan_id');
            $table->unsignedInteger('precio_pactado_centimos')->nullable()->after('periodo');
        });

        foreach (DB::table('planes')->get(['id', 'precio_anual_centimos']) as $plan) {
            DB::table('municipalidades')->where('plan_id', $plan->id)->update([
                'periodo' => 'anual',
                'precio_pactado_centimos' => $plan->precio_anual_centimos,
            ]);
        }

        Schema::table('municipalidades', function (Blueprint $table) {
            $table->enum('periodo', ['mensual', 'trimestral', 'anual'])->nullable(false)->change();
            $table->unsignedInteger('precio_pactado_centimos')->nullable(false)->change();
        });

        DB::statement('ALTER TABLE municipalidades ADD CONSTRAINT municipalidades_precio_pactado_centimos_check CHECK (precio_pactado_centimos > 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE municipalidades DROP CHECK municipalidades_precio_pactado_centimos_check');

        Schema::table('municipalidades', function (Blueprint $table) {
            $table->dropColumn(['periodo', 'precio_pactado_centimos']);
        });
    }
};
