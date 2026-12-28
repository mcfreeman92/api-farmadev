<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Registro de cada correo que sale y su resultado.
        Schema::create('correo_envios', function (Blueprint $table) {
            $table->id();
            $table->string('destinatario');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tipo', 60);
            $table->foreignId('pedido_id')->nullable()->constrained('pedidos')->nullOnDelete();
            $table->string('asunto')->nullable();
            $table->string('estado', 20);
            $table->string('tipo_error', 40)->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['destinatario', 'created_at']);
        });

        // Direcciones que fallan seguido se suspenden para no insistir.
        Schema::create('correo_supresiones', function (Blueprint $table) {
            $table->id();
            $table->string('correo')->unique();
            $table->unsignedInteger('fallos_seguidos')->default(0);
            $table->timestamp('suspendido_en')->nullable();
            $table->text('motivo')->nullable();
            $table->text('ultimo_error')->nullable();
            $table->timestamp('ultimo_fallo_en')->nullable();
            $table->timestamp('reactivado_en')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('correo_supresiones');
        Schema::dropIfExists('correo_envios');
    }
};
