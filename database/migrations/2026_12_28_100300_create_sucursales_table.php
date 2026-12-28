<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Base mínima de sucursales para el alcance de roles y usuarios.
        // El resto de sus datos (dirección, horarios, rutas) llega en la fase 2.
        Schema::create('sucursales', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('sucursal_id')->nullable()->after('email')
                ->constrained('sucursales')->nullOnDelete();
            $table->boolean('activo')->default(true)->after('sucursal_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sucursal_id');
            $table->dropColumn('activo');
        });

        Schema::dropIfExists('sucursales');
    }
};
