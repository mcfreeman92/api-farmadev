<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sliders', function (Blueprint $table) {
            $table->id();
            $table->string('titulo')->nullable();
            $table->string('imagen');
            $table->string('enlace', 500)->nullable();
            $table->string('tipo', 30)->nullable();
            $table->string('dispositivo', 20)->default('todos');
            $table->unsignedInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->dateTime('inicia_en')->nullable();
            $table->dateTime('termina_en')->nullable();
            $table->timestamps();
        });

        Schema::create('producto_slider', function (Blueprint $table) {
            $table->foreignId('slider_id')->constrained('sliders')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->primary(['slider_id', 'producto_id']);
        });

        Schema::create('banners_login', function (Blueprint $table) {
            $table->id();
            $table->string('nombre_interno');
            $table->string('titulo')->nullable();
            $table->text('descripcion')->nullable();
            $table->string('etiqueta', 60)->nullable();
            $table->string('imagen_escritorio');
            $table->string('imagen_movil')->nullable();
            $table->string('boton_texto', 60)->nullable();
            $table->string('boton_enlace', 500)->nullable();
            $table->string('posicion_texto', 20)->default('izquierda');
            $table->decimal('opacidad', 3, 2)->default(0);
            $table->unsignedInteger('prioridad')->default(0);
            $table->unsignedInteger('orden')->default(0);
            $table->boolean('predeterminado')->default(false);
            $table->boolean('activo')->default(true);
            $table->dateTime('inicia_en')->nullable();
            $table->dateTime('termina_en')->nullable();
            $table->timestamps();
        });

        // Ventana de anuncio al abrir el ecommerce.
        Schema::create('avisos', function (Blueprint $table) {
            $table->id();
            $table->string('imagen');
            $table->string('enlace', 500)->nullable();
            $table->boolean('activo')->default(true);
            $table->dateTime('inicia_en')->nullable();
            $table->dateTime('termina_en')->nullable();
            $table->timestamps();
        });

        Schema::create('barras_promocion', function (Blueprint $table) {
            $table->id();
            $table->string('texto');
            $table->string('imagen')->nullable();
            $table->string('enlace', 500)->nullable();
            $table->dateTime('cuenta_hasta')->nullable();
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });

        // Avisos de "alguien compró..." que el ecommerce muestra.
        Schema::create('notificaciones_compra', function (Blueprint $table) {
            $table->id();
            $table->string('producto');
            $table->string('cliente');
            $table->string('imagen')->nullable();
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });

        Schema::create('campanas_correo', function (Blueprint $table) {
            $table->id();
            $table->string('asunto');
            $table->text('cuerpo');
            $table->string('imagen')->nullable();
            $table->string('enlace', 500)->nullable();
            $table->timestamp('enviada_en')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campanas_correo');
        Schema::dropIfExists('notificaciones_compra');
        Schema::dropIfExists('barras_promocion');
        Schema::dropIfExists('avisos');
        Schema::dropIfExists('banners_login');
        Schema::dropIfExists('producto_slider');
        Schema::dropIfExists('sliders');
    }
};
