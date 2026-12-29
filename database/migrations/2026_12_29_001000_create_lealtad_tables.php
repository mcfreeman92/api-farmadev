<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Regla 14: puntos = importe con IVA / pesos por punto x multiplicador,
     * nacen pendientes, se acreditan al pagar, vencen, y los canjes usan
     * primero los que vencen antes.
     */
    public function up(): void
    {
        // Bolsa general o de un laboratorio.
        Schema::create('lealtad_bolsas', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 20)->default('general');
            $table->foreignId('laboratorio_id')->nullable()->unique()->constrained('laboratorios')->nullOnDelete();
            $table->string('nombre');
            $table->text('descripcion')->nullable();
            $table->text('condiciones')->nullable();
            $table->string('logo')->nullable();
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });

        Schema::create('lealtad_campanas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bolsa_id')->constrained('lealtad_bolsas')->cascadeOnDelete();
            $table->string('nombre');
            $table->date('inicia_el');
            $table->date('termina_el');
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });

        Schema::create('lealtad_reglas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bolsa_id')->constrained('lealtad_bolsas')->cascadeOnDelete();
            $table->foreignId('campana_id')->nullable()->constrained('lealtad_campanas')->nullOnDelete();
            $table->string('nombre');
            $table->decimal('pesos_por_punto', 10, 2);
            $table->decimal('monto_minimo', 12, 2)->default(0);
            $table->decimal('multiplicador', 6, 2)->default(1);
            $table->unsignedInteger('maximo_por_pedido')->nullable();
            // todo | categorias | productos
            $table->string('alcance', 20)->default('todo');
            $table->unsignedInteger('dias_vigencia_puntos')->default(365);
            $table->unsignedInteger('prioridad')->default(1);
            $table->date('inicia_el');
            $table->date('termina_el');
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });

        Schema::create('lealtad_regla_producto', function (Blueprint $table) {
            $table->foreignId('regla_id')->constrained('lealtad_reglas')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->primary(['regla_id', 'producto_id']);
        });

        Schema::create('lealtad_regla_categoria', function (Blueprint $table) {
            $table->foreignId('regla_id')->constrained('lealtad_reglas')->cascadeOnDelete();
            $table->foreignId('categoria_id')->constrained('categorias')->cascadeOnDelete();
            $table->primary(['regla_id', 'categoria_id']);
        });

        Schema::create('lealtad_regla_sucursal', function (Blueprint $table) {
            $table->foreignId('regla_id')->constrained('lealtad_reglas')->cascadeOnDelete();
            $table->foreignId('sucursal_id')->constrained('sucursales')->cascadeOnDelete();
            $table->primary(['regla_id', 'sucursal_id']);
        });

        Schema::create('lealtad_premios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bolsa_id')->constrained('lealtad_bolsas')->cascadeOnDelete();
            $table->string('nombre');
            $table->string('categoria', 40)->nullable();
            $table->text('descripcion')->nullable();
            $table->string('imagen')->nullable();
            $table->unsignedInteger('puntos');
            $table->string('sku', 60)->nullable();
            $table->unsignedInteger('limite_por_cliente')->nullable();
            $table->decimal('costo_unitario', 12, 2)->default(0);
            $table->date('vigente_hasta')->nullable();
            $table->string('entrega')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('lealtad_premio_existencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('premio_id')->constrained('lealtad_premios')->cascadeOnDelete();
            $table->foreignId('sucursal_id')->constrained('sucursales')->cascadeOnDelete();
            $table->unsignedInteger('existencia')->default(0);
            $table->unsignedInteger('apartados')->default(0);
            $table->timestamps();

            $table->unique(['premio_id', 'sucursal_id']);
        });

        Schema::create('lealtad_canjes', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 20)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('sucursal_id')->nullable()->constrained('sucursales')->nullOnDelete();
            $table->foreignId('bolsa_id')->constrained('lealtad_bolsas')->restrictOnDelete();
            $table->foreignId('premio_id')->constrained('lealtad_premios')->restrictOnDelete();
            $table->unsignedInteger('puntos');
            $table->string('estado', 20)->default('solicitado');
            $table->text('notas')->nullable();
            $table->timestamps();
        });

        Schema::create('lealtad_canje_historial', function (Blueprint $table) {
            $table->id();
            $table->foreignId('canje_id')->constrained('lealtad_canjes')->cascadeOnDelete();
            $table->string('estado_anterior', 20)->nullable();
            $table->string('estado_nuevo', 20);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notas')->nullable();
            $table->timestamps();
        });

        // Libro de puntos: cada fila suma o resta. "restantes" guarda lo que
        // queda sin usar de una acumulación para consumir primero lo que vence antes.
        Schema::create('lealtad_movimientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('bolsa_id')->constrained('lealtad_bolsas')->restrictOnDelete();
            $table->string('tipo', 30);
            $table->string('estado', 20);
            $table->integer('puntos');
            $table->integer('restantes')->default(0);
            $table->decimal('importe_base', 12, 2)->nullable();
            $table->date('vence_el')->nullable();
            $table->foreignId('pedido_id')->nullable()->constrained('pedidos')->nullOnDelete();
            $table->foreignId('canje_id')->nullable()->constrained('lealtad_canjes')->nullOnDelete();
            $table->foreignId('regla_id')->nullable()->constrained('lealtad_reglas')->nullOnDelete();
            $table->foreignId('campana_id')->nullable()->constrained('lealtad_campanas')->nullOnDelete();
            $table->foreignId('movimiento_origen_id')->nullable()->constrained('lealtad_movimientos')->nullOnDelete();
            $table->json('asignaciones')->nullable();
            $table->text('notas')->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'bolsa_id', 'estado']);
            $table->index(['pedido_id', 'bolsa_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lealtad_movimientos');
        Schema::dropIfExists('lealtad_canje_historial');
        Schema::dropIfExists('lealtad_canjes');
        Schema::dropIfExists('lealtad_premio_existencias');
        Schema::dropIfExists('lealtad_premios');
        Schema::dropIfExists('lealtad_regla_sucursal');
        Schema::dropIfExists('lealtad_regla_categoria');
        Schema::dropIfExists('lealtad_regla_producto');
        Schema::dropIfExists('lealtad_reglas');
        Schema::dropIfExists('lealtad_campanas');
        Schema::dropIfExists('lealtad_bolsas');
    }
};
