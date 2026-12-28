<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('avatar')->nullable()->after('email');
            $table->string('google_id')->nullable()->unique()->after('avatar');
        });

        Schema::table('sucursales', function (Blueprint $table) {
            $table->string('logo')->nullable()->after('nombre');
            $table->text('descripcion')->nullable()->after('logo');
            $table->string('direccion')->nullable()->after('descripcion');
            $table->string('telefono', 30)->nullable()->after('direccion');
            $table->string('whatsapp', 30)->nullable()->after('telefono');
            $table->string('correo')->nullable()->after('whatsapp');
            // Almacén en SAP Business One (módulo Integraciones).
            $table->string('codigo_almacen', 50)->nullable()->unique()->after('correo');
        });
    }

    public function down(): void
    {
        Schema::table('sucursales', function (Blueprint $table) {
            $table->dropUnique(['codigo_almacen']);
            $table->dropColumn(['logo', 'descripcion', 'direccion', 'telefono', 'whatsapp', 'correo', 'codigo_almacen']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_id']);
            $table->dropColumn(['avatar', 'google_id']);
        });
    }
};
