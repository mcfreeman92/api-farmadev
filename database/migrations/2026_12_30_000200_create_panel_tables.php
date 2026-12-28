<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tablas del panel (fase 5): listas de precios, horarios de rutas,
 * movimientos de inventario, calificaciones, solicitudes de facturación,
 * metas de vendedores, actividad de clientes y avisos de carrito abandonado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listas_precios', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->text('descripcion')->nullable();
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });

        Schema::create('lista_precio_productos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lista_precio_id')->constrained('listas_precios')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->decimal('precio', 12, 2);
            $table->timestamps();

            $table->unique(['lista_precio_id', 'producto_id']);
        });

        foreach (['clientes', 'rutas', 'sucursales'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->foreignId('lista_precio_id')->nullable()->constrained('listas_precios')->nullOnDelete();
            });
        }

        Schema::create('ruta_horarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ruta_id')->constrained('rutas')->cascadeOnDelete();
            $table->unsignedTinyInteger('dia');
            $table->time('hora_corte')->nullable();
            $table->time('entrega_desde')->nullable();
            $table->time('entrega_hasta')->nullable();
            $table->string('nota')->nullable();
            $table->timestamps();

            $table->unique(['ruta_id', 'dia']);
        });

        Schema::table('producto_sucursal', function (Blueprint $table) {
            $table->unsignedInteger('existencia_minima')->default(0);
        });

        Schema::create('inventario_movimientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->foreignId('sucursal_id')->constrained('sucursales')->cascadeOnDelete();
            $table->string('tipo', 20);
            $table->integer('cantidad');
            $table->integer('existencia_anterior');
            $table->integer('existencia_nueva');
            $table->string('motivo')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable()->index();

            $table->index(['producto_id', 'sucursal_id']);
        });

        Schema::create('pedido_calificaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->unique()->constrained('pedidos')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('estrellas');
            $table->text('comentario')->nullable();
            $table->text('respuesta')->nullable();
            $table->foreignId('respondido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('respondido_en')->nullable();
            $table->timestamps();
        });

        Schema::create('solicitudes_factura', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->unique()->constrained('pedidos')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('sucursal_id')->nullable()->constrained('sucursales')->nullOnDelete();
            $table->string('estado', 20)->default('pendiente')->index();
            $table->json('datos_facturacion')->nullable();
            $table->text('notas_cliente')->nullable();
            $table->text('respuesta')->nullable();
            $table->string('folio_fiscal', 60)->nullable();
            $table->string('archivo_pdf')->nullable();
            $table->string('archivo_xml')->nullable();
            $table->foreignId('atendida_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('atendida_en')->nullable();
            $table->timestamps();
        });

        Schema::create('vendedor_metas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('periodo', 7);
            $table->decimal('monto', 14, 2);
            $table->timestamps();

            $table->unique(['user_id', 'periodo']);
        });

        Schema::create('actividad_clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('plataforma', 20);
            $table->string('pantalla', 120)->nullable();
            $table->timestamp('visto_en')->index();
        });

        Schema::create('carrito_avisos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('canal', 20);
            $table->foreignId('enviado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('carrito_avisos');
        Schema::dropIfExists('actividad_clientes');
        Schema::dropIfExists('vendedor_metas');
        Schema::dropIfExists('solicitudes_factura');
        Schema::dropIfExists('pedido_calificaciones');
        Schema::dropIfExists('inventario_movimientos');
        Schema::table('producto_sucursal', fn (Blueprint $table) => $table->dropColumn('existencia_minima'));
        Schema::dropIfExists('ruta_horarios');

        foreach (['clientes', 'rutas', 'sucursales'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->dropConstrainedForeignId('lista_precio_id');
            });
        }

        Schema::dropIfExists('lista_precio_productos');
        Schema::dropIfExists('listas_precios');
    }
};
