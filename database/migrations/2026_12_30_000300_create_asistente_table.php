<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Configuración del asistente de IA: proveedor, modelo y llave de la API
 * (cifrada con la APP_KEY). Una sola fila por instalación.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asistente_configuracion', function (Blueprint $table) {
            $table->id();
            $table->string('proveedor', 30)->nullable();
            $table->string('modelo', 100)->nullable();
            $table->text('api_key')->nullable();
            $table->boolean('en_panel')->default(false);
            $table->boolean('en_tienda')->default(false);
            $table->text('instrucciones')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asistente_configuracion');
    }
};
