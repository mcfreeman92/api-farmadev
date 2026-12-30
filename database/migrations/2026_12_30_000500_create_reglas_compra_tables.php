<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reglas de compra que arma el administrador: máximos de piezas o de compras
 * por periodo y mínimos por pedido, para todos o para ciertos productos y
 * clientes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reglas_compra', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 120);
            $table->string('tipo', 20);
            $table->decimal('valor', 12, 2);
            $table->string('periodo', 10)->default('pedido');
            // Sin productos elegidos aplica a todos; aquí se dice si se
            // cuentan por separado o sumados.
            $table->boolean('sumar_productos')->default(false);
            $table->foreignId('sucursal_id')->nullable()->constrained('sucursales')->cascadeOnDelete();
            $table->date('inicia_el')->nullable();
            $table->date('termina_el')->nullable();
            $table->string('mensaje', 255)->nullable();
            $table->boolean('activa')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('regla_compra_producto', function (Blueprint $table) {
            $table->foreignId('regla_compra_id')->constrained('reglas_compra')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->primary(['regla_compra_id', 'producto_id']);
        });

        Schema::create('regla_compra_cliente', function (Blueprint $table) {
            $table->foreignId('regla_compra_id')->constrained('reglas_compra')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['regla_compra_id', 'user_id']);
        });

        // La compra mínima de Configuraciones pasa a ser una regla más.
        $minimo = (float) json_decode((string) DB::table('ajustes')->where('clave', 'pedido_monto_minimo')->value('valor'));

        if ($minimo > 0) {
            DB::table('reglas_compra')->insert([
                'nombre' => 'Compra mínima', 'tipo' => 'min_monto', 'valor' => $minimo, 'periodo' => 'pedido',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        DB::table('ajustes')->where('clave', 'pedido_monto_minimo')->delete();
    }

    public function down(): void
    {
        Schema::dropIfExists('regla_compra_cliente');
        Schema::dropIfExists('regla_compra_producto');
        Schema::dropIfExists('reglas_compra');
    }
};
