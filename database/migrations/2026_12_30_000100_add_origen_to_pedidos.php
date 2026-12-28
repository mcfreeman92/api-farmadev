<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            // De dónde vino: legado (fronts actuales), v2 o panel.
            $table->string('canal', 20)->default('legado')->after('folio');
            // Textos tal como los mandó un front anterior (tipo_envio, tipo_pago)
            // para devolverlos igual en la API legado.
            $table->json('datos_legado')->nullable()->after('notas');
            // Llave de idempotencia de la API v2: el mismo cliente con la misma
            // llave recibe el mismo pedido.
            $table->string('clave_idempotencia', 80)->nullable()->after('datos_legado');
            $table->unique(['user_id', 'clave_idempotencia']);
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'clave_idempotencia']);
            $table->dropColumn(['canal', 'datos_legado', 'clave_idempotencia']);
        });
    }
};
