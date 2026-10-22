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
        Schema::create('planes', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 60)->unique();
            $table->unsignedInteger('max_convocatorias_activas');
            $table->unsignedInteger('max_usuarios');
            $table->unsignedInteger('max_almacenamiento_mb');
            $table->timestamps();
        });

        DB::statement('ALTER TABLE planes ADD CONSTRAINT planes_max_convocatorias_activas_check CHECK (max_convocatorias_activas >= 1)');
        DB::statement('ALTER TABLE planes ADD CONSTRAINT planes_max_usuarios_check CHECK (max_usuarios >= 1)');
        DB::statement('ALTER TABLE planes ADD CONSTRAINT planes_max_almacenamiento_mb_check CHECK (max_almacenamiento_mb >= 1)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('planes');
    }
};
