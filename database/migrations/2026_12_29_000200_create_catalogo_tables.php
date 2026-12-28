<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laboratorios', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('logo')->nullable();
            // Fabricante en SAP Business One.
            $table->string('codigo_fabricante', 50)->nullable()->unique();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('categorias', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->text('descripcion')->nullable();
            $table->string('imagen')->nullable();
            $table->unsignedInteger('orden')->default(0);
            $table->boolean('activa')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('principios_activos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->unique();
            $table->timestamps();
        });

        Schema::create('productos', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 60)->unique();
            $table->string('codigo_barras', 60)->nullable()->index();
            $table->string('codigo_sap', 60)->nullable()->unique();
            $table->string('slug')->unique();
            $table->string('nombre');
            $table->string('descripcion_corta', 500)->nullable();
            $table->text('descripcion')->nullable();
            $table->string('imagen')->nullable();
            $table->foreignId('laboratorio_id')->nullable()->constrained('laboratorios')->nullOnDelete();
            $table->string('departamento', 100)->nullable();
            $table->string('presentacion')->nullable();
            $table->unsignedInteger('piezas_por_caja')->nullable();
            $table->decimal('iva_tasa', 5, 2)->default(0);
            // Costo para medir ganancias en reportes; no sale por la API pública.
            $table->decimal('costo', 12, 2)->nullable();
            // Regla 6: piezas por cliente por día (compradas hoy + carrito). 0 = sin límite.
            $table->unsignedInteger('venta_maxima_diaria')->default(0);
            $table->boolean('temporada')->default(false);
            $table->boolean('remate')->default(false);
            $table->date('caducidad')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamp('sap_actualizado_en')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['activo', 'nombre']);
        });

        Schema::create('categoria_producto', function (Blueprint $table) {
            $table->foreignId('categoria_id')->constrained('categorias')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->primary(['categoria_id', 'producto_id']);
            $table->index('producto_id');
        });

        Schema::create('principio_activo_producto', function (Blueprint $table) {
            $table->foreignId('principio_activo_id')->constrained('principios_activos')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->unsignedTinyInteger('orden')->default(0);
            $table->primary(['principio_activo_id', 'producto_id']);
            $table->index('producto_id');
        });

        Schema::create('producto_imagenes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->string('ruta');
            $table->unsignedInteger('orden')->default(0);
            $table->timestamps();
        });

        Schema::create('producto_relacionado', function (Blueprint $table) {
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->foreignId('relacionado_id')->constrained('productos')->cascadeOnDelete();
            $table->primary(['producto_id', 'relacionado_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('producto_relacionado');
        Schema::dropIfExists('producto_imagenes');
        Schema::dropIfExists('principio_activo_producto');
        Schema::dropIfExists('categoria_producto');
        Schema::dropIfExists('productos');
        Schema::dropIfExists('principios_activos');
        Schema::dropIfExists('categorias');
        Schema::dropIfExists('laboratorios');
    }
};
