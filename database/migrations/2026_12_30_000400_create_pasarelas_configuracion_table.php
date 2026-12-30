<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Credenciales de las formas de pago, editables en el panel y cifradas con
 * la APP_KEY. Una fila por pasarela.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pasarelas_configuracion', function (Blueprint $table) {
            $table->id();
            $table->string('pasarela', 20)->unique();
            $table->boolean('activa')->default(false);
            $table->text('credenciales')->nullable();
            $table->timestamps();
        });

        // Las formas de pago ya no se encienden en Configuraciones.
        DB::table('ajustes')->where('clave', 'pasarelas')->delete();
    }

    public function down(): void
    {
        Schema::dropIfExists('pasarelas_configuracion');
    }
};
