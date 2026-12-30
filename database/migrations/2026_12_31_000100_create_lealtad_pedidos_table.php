<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Qué pedidos ya revisó lealtad, den o no puntos, y cuáles esperan que un
     * administrador decida (pagados sin un cobro verificado).
     */
    public function up(): void
    {
        Schema::create('lealtad_pedidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->unique()->constrained('pedidos')->cascadeOnDelete();
            $table->timestamp('registrado_en');
            $table->boolean('requiere_revision')->default(false)->index();
            $table->timestamps();
        });

        // Los pedidos que ya dieron puntos quedan como revisados.
        DB::table('lealtad_pedidos')->insertUsing(
            ['pedido_id', 'registrado_en', 'created_at', 'updated_at'],
            DB::table('lealtad_movimientos')
                ->where('tipo', 'acumulacion')
                ->whereNotNull('pedido_id')
                ->groupBy('pedido_id')
                ->selectRaw('pedido_id, MIN(created_at), MIN(created_at), MIN(created_at)'),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('lealtad_pedidos');
    }
};
