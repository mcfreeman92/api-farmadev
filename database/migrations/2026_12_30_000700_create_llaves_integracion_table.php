<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Llaves de los sistemas externos que administran el catálogo por la API de
 * integración. No son usuarios: no entran al panel ni a la tienda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('llaves_integracion', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100);
            // Parte pública de la llave, para encontrarla; del secreto solo se guarda el hash.
            $table->string('identificador', 16)->unique();
            $table->string('hash', 64);
            $table->json('permisos');
            $table->json('ips')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('vence_en')->nullable();
            $table->timestamp('revocada_en')->nullable();
            $table->timestamp('usada_en')->nullable();
            $table->string('ultima_ip', 45)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('llaves_integracion');
    }
};
