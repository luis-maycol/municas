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
        Schema::table('users', function (Blueprint $table) {
            $table->enum('rol', ['super_admin', 'rrhh', 'evaluador', 'postulante'])->default('postulante')->after('password');
            $table->foreignId('tenant_id')->nullable()->after('rol')->constrained('municipalidades')->restrictOnDelete();
            $table->timestamp('desactivado_en')->nullable()->after('tenant_id');
            $table->timestamp('sesiones_invalidadas_en')->nullable()->after('desactivado_en');
            $table->timestamp('anonimizado_en')->nullable()->after('sesiones_invalidadas_en');
            $table->string('email')->nullable()->change();

            $table->index(['tenant_id', 'rol']);
            $table->index(['tenant_id', 'desactivado_en']);
        });

        DB::statement('ALTER TABLE users ADD CONSTRAINT users_email_o_anonimizado_check CHECK (email IS NOT NULL OR anonimizado_en IS NOT NULL)');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_rol_tenant_check CHECK ((rol IN ('super_admin','postulante') AND tenant_id IS NULL) OR (rol IN ('rrhh','evaluador') AND tenant_id IS NOT NULL))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CHECK users_rol_tenant_check');
        DB::statement('ALTER TABLE users DROP CHECK users_email_o_anonimizado_check');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tenant_id');
            $table->dropColumn(['rol', 'desactivado_en', 'sesiones_invalidadas_en', 'anonimizado_en']);
            $table->string('email')->nullable(false)->change();
        });
    }
};
