<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Precio y existencia de cada producto en cada sucursal.
        // El precio se interpreta con o sin IVA según Configuraciones (regla 4).
        Schema::create('producto_sucursal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->foreignId('sucursal_id')->constrained('sucursales')->cascadeOnDelete();
            $table->decimal('precio', 12, 2)->nullable();
            $table->integer('existencia')->default(0);
            $table->timestamps();

            $table->unique(['sucursal_id', 'producto_id']);
            $table->index('producto_id');
        });

        // Reglas 1 a 3: normal (% de descuento), volumen (descuento a grupos
        // completos de N piezas) y AxB (de cada X se pagan Y). Gana la vigente
        // de mayor jerarquía; dentro de una jerarquía puede haber escalones de
        // volumen por cantidad mínima.
        Schema::create('promociones', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->text('descripcion')->nullable();
            $table->string('tipo', 20);
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->foreignId('sucursal_id')->nullable()->constrained('sucursales')->cascadeOnDelete();
            $table->decimal('descuento', 5, 2)->default(0);
            $table->unsignedInteger('cantidad_minima')->default(1);
            $table->unsignedInteger('piezas_lleva')->nullable();
            $table->unsignedInteger('piezas_paga')->nullable();
            $table->unsignedInteger('jerarquia')->default(0);
            $table->date('inicia_el');
            $table->date('termina_el');
            $table->string('origen', 20)->default('manual');
            $table->string('codigo_externo', 60)->nullable();
            $table->timestamps();

            $table->index(['producto_id', 'sucursal_id', 'inicia_el', 'termina_el'], 'promociones_vigencia_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promociones');
        Schema::dropIfExists('producto_sucursal');
    }
};
