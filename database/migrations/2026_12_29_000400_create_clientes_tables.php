<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rutas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sucursal_id')->nullable()->constrained('sucursales')->nullOnDelete();
            $table->string('nombre');
            $table->text('descripcion')->nullable();
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });

        // Datos de negocio del cliente del ecommerce. La cuenta (correo,
        // contraseña, sucursal) vive en users; aquí lo propio del cliente.
        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('numero', 50)->nullable()->unique();
            $table->string('apellidos')->nullable();
            $table->string('nombre_farmacia')->nullable();
            $table->string('rfc', 13)->nullable();
            $table->string('celular', 30)->nullable();
            $table->string('telefono', 30)->nullable();
            $table->foreignId('ruta_id')->nullable()->constrained('rutas')->nullOnDelete();
            $table->foreignId('vendedor_id')->nullable()->constrained('users')->nullOnDelete();
            // Regla 12: el registro espera aprobación.
            $table->string('estado', 20)->default('pendiente')->index();
            $table->foreignId('aprobado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('aprobado_en')->nullable();
            $table->boolean('restringido')->default(false);
            $table->timestamps();
        });

        Schema::create('direcciones_envio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('nombre')->nullable();
            $table->string('calle');
            $table->string('numero_exterior', 30)->nullable();
            $table->string('numero_interior', 30)->nullable();
            $table->string('colonia')->nullable();
            $table->string('codigo_postal', 10);
            $table->string('ciudad');
            $table->string('estado');
            $table->text('referencias')->nullable();
            $table->boolean('predeterminada')->default(false);
            $table->timestamps();
        });

        Schema::create('datos_facturacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('rfc', 13);
            $table->string('razon_social');
            $table->string('regimen_fiscal', 10);
            $table->string('uso_cfdi', 10);
            $table->string('calle')->nullable();
            $table->string('numero_exterior', 30)->nullable();
            $table->string('numero_interior', 30)->nullable();
            $table->string('colonia')->nullable();
            $table->string('codigo_postal', 10);
            $table->string('ciudad')->nullable();
            $table->string('estado')->nullable();
            $table->boolean('predeterminada')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('datos_facturacion');
        Schema::dropIfExists('direcciones_envio');
        Schema::dropIfExists('clientes');
        Schema::dropIfExists('rutas');
    }
};
