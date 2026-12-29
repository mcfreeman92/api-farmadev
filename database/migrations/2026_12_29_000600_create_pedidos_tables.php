<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Regla 10: estados como catálogos cargados con un seeder.
        foreach (['estados_pago', 'estados_envio'] as $tabla) {
            Schema::create($tabla, function (Blueprint $table) {
                $table->id();
                $table->string('clave', 40)->unique();
                $table->string('nombre', 60);
                // Textos que los fronts actuales mandan y que significan este estado.
                $table->json('alias')->nullable();
                $table->unsignedInteger('orden')->default(0);
                $table->boolean('final')->default(false);
                $table->timestamps();
            });
        }

        Schema::create('pedidos', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 40)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            // Quién lo capturó (el cliente o un vendedor a su nombre).
            $table->foreignId('capturado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('vendedor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('forma_pago', 40)->nullable();
            // Regla 9: por defecto recogida y factura.
            $table->string('tipo_entrega', 20)->default('recogida');
            $table->string('tipo_comprobante', 20)->default('factura');
            $table->foreignId('estado_pago_id')->constrained('estados_pago');
            $table->foreignId('estado_envio_id')->constrained('estados_envio');
            $table->decimal('subtotal', 12, 2);
            $table->decimal('descuento', 12, 2)->default(0);
            $table->decimal('iva', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->foreignId('direccion_envio_id')->nullable()->constrained('direcciones_envio')->nullOnDelete();
            $table->foreignId('datos_facturacion_id')->nullable()->constrained('datos_facturacion')->nullOnDelete();
            // Copia de la dirección y los datos fiscales al momento de comprar.
            $table->json('direccion_envio')->nullable();
            $table->json('datos_facturacion')->nullable();
            $table->string('referencia_pago_url', 500)->nullable();
            $table->text('notas')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['sucursal_id', 'created_at']);
        });

        // Totales por línea guardados al comprar: el PDF, los reportes y la
        // lealtad leen de aquí y no recalculan.
        Schema::create('pedido_lineas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
            $table->foreignId('producto_id')->nullable()->constrained('productos')->nullOnDelete();
            $table->string('sku', 60);
            $table->string('nombre');
            $table->string('laboratorio')->nullable();
            $table->unsignedInteger('cantidad');
            $table->decimal('precio_unitario', 12, 2);
            $table->decimal('iva_tasa', 5, 2)->default(0);
            $table->decimal('subtotal', 12, 2);
            $table->decimal('descuento', 12, 2)->default(0);
            $table->decimal('iva', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->decimal('costo_unitario', 12, 2)->nullable();
            $table->foreignId('promocion_id')->nullable()->constrained('promociones')->nullOnDelete();
            $table->string('etiqueta_promocion')->nullable();
            $table->json('promocion')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pedido_lineas');
        Schema::dropIfExists('pedidos');
        Schema::dropIfExists('estados_envio');
        Schema::dropIfExists('estados_pago');
    }
};
