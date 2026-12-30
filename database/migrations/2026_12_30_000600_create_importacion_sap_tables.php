<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Importación desde SAP manejada en el panel: conexión (cifrada con la
 * APP_KEY), equivalencias de datos e historial.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sap_configuracion', function (Blueprint $table) {
            $table->id();
            $table->text('conexion')->nullable();
            $table->json('mapeo')->nullable();
            $table->unsignedInteger('cada_minutos')->default(0);
            $table->timestamps();
        });

        Schema::create('importaciones', function (Blueprint $table) {
            $table->id();
            $table->string('origen', 20)->default('sap');
            $table->string('estado', 20)->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('cuenta')->nullable();
            $table->json('errores')->nullable();
            $table->string('mensaje', 500)->nullable();
            $table->timestamp('termino_en')->nullable();
            $table->timestamps();
        });

        Schema::table('categorias', function (Blueprint $table) {
            // Grupo de artículos en SAP, o el código que use otro sistema.
            $table->string('codigo_externo', 60)->nullable()->unique()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('categorias', function (Blueprint $table) {
            $table->dropUnique(['codigo_externo']);
            $table->dropColumn('codigo_externo');
        });
        Schema::dropIfExists('importaciones');
        Schema::dropIfExists('sap_configuracion');
    }
};
