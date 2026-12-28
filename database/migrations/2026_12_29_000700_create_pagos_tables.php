<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('metodos_pago', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('imagen')->nullable();
            $table->unsignedInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        // Cada intento de cobro en una pasarela.
        Schema::create('pagos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->restrictOnDelete();
            $table->string('pasarela', 20);
            $table->string('referencia_externa', 120)->nullable();
            $table->string('estado', 20)->default('pendiente');
            $table->decimal('monto', 12, 2);
            $table->char('moneda', 3)->default('MXN');
            // Respuesta de la pasarela sin datos de tarjeta ni secretos.
            $table->json('respuesta')->nullable();
            $table->timestamps();

            $table->unique(['pasarela', 'referencia_externa']);
        });

        // Un aviso de pasarela se procesa una sola vez.
        Schema::create('webhook_eventos', function (Blueprint $table) {
            $table->id();
            $table->string('pasarela', 20);
            $table->string('evento_id', 120);
            $table->string('tipo', 80)->nullable();
            $table->json('carga')->nullable();
            $table->timestamp('procesado_en')->nullable();
            $table->timestamps();

            $table->unique(['pasarela', 'evento_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_eventos');
        Schema::dropIfExists('pagos');
        Schema::dropIfExists('metodos_pago');
    }
};
